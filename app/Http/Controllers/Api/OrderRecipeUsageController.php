<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FoodRecipe;
use App\Models\TblSoftBranch;
use App\Library\Utilities;
use App\Models\OrderRecipeUsage;
use App\Models\TblPurcProduct;
use App\Models\TblPurcProductBarcode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class OrderRecipeUsageController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'branch_id' => ['required', 'integer'],
            'date_from' => ['required', 'date'],
            'date_to'   => ['required', 'date', 'after_or_equal:date_from'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors'  => $validator->errors(),
            ], 422);
        }

        $branchId = (int) $request->input('branch_id');
        if (!TblSoftBranch::where('branch_id', $branchId)->where(Utilities::currentBC())->exists()) {
            return response()->json(['success' => false, 'message' => 'Invalid branch for this business/company.'], 422);
        }
        $dateFrom = Carbon::parse($request->input('date_from'))->startOfDay();
        $dateTo   = Carbon::parse($request->input('date_to'))->endOfDay();

        $unmatched = [
            'no_variation' => 0,
            'no_option_ids' => 0,
            'no_recipe' => 0,
            'no_addon_recipe' => 0,
            'recipe_not_effective' => 0,
            'empty_recipe' => 0,
            'invalid_product' => 0,
            'option_list_ids' => [],
            'recipe_not_effective_ids' => [],
        ];

        $orderDetails = DB::table('order_details as od')
            ->join('orders as o', 'o.id', '=', 'od.order_id')
            ->select([
                'od.id as order_detail_id',
                'od.order_id',
                'od.quantity',
                'od.variation',
                'od.add_ons',
                'od.food_id',
                'o.restaurant_id',
                'o.order_date',
            ])
            ->where('o.restaurant_id', $branchId)
            ->whereBetween('o.order_date', [$dateFrom, $dateTo])
            ->whereRaw("LOWER(TRIM(o.payment_status)) = 'paid'")
            ->where(function ($query) {
                $query->whereNull('o.order_status')
                    ->orWhereRaw("LOWER(TRIM(o.order_status)) NOT IN ('canceled', 'cancelled')");
            })
            ->where(function ($query) {
                $query->whereNull('od.is_deleted')
                    ->orWhereRaw("UPPER(od.is_deleted) <> 'Y'");
            })
            ->get();

        if ($orderDetails->isEmpty()) {
            $deletedStale = $this->deleteUsageForRange($branchId, $dateFrom, $dateTo);

            return response()->json([
                'success' => true,
                'message' => 'No eligible order details found for the supplied filters.',
                'inserted_rows' => 0,
                'stale_rows_removed' => $deletedStale,
                'unmatched' => $unmatched,
                'data' => [],
            ]);
        }

        $optionListIds = [];
        $addOnIds = [];
        $structuredDetails = [];
        $optionMappings = [];

        foreach ($orderDetails as $detail) {
            $variations = $this->decodeVariation($detail->variation);
            $foodId = (int) $detail->food_id;
            if (!isset($optionMappings[$foodId])) {
                $optionMappings[$foodId] = DB::table('variation_options')
                    ->where('food_id', $foodId)->pluck('options_list_id', 'id')->all();
            }
            $variations = $this->resolveVariationOptions($variations, $optionMappings[$foodId]);
            $addons = $this->extractAddOns($variations, $detail->add_ons);
            if (empty($variations) && empty($addons)) {
                $unmatched['no_variation']++;
                continue;
            }

            $optionIds = $this->extractOptionListIdsFromVariations($variations);

            if (empty($optionIds) && empty($addons)) {
                $unmatched['no_option_ids']++;
                continue;
            }

            $structuredDetails[] = [
                'order_detail_id' => (int) $detail->order_detail_id,
                'order_id'        => (int) $detail->order_id,
                'order_quantity'  => (float) $detail->quantity,
                'food_id'         => (int) ($detail->food_id ?? 0),
                'option_list_ids' => $optionIds,
                'addons' => $addons,
                'order_date'      => Carbon::parse($detail->order_date),
            ];

            $optionListIds = array_merge($optionListIds, $optionIds);
            $addOnIds = array_merge($addOnIds, array_column($addons, 'id'));
        }

        $optionListIds = array_values(array_unique(array_filter($optionListIds)));
        $addOnIds = array_values(array_unique(array_filter($addOnIds)));

        if (empty($optionListIds) && empty($addOnIds)) {
            return response()->json([
                'success' => false,
                'message' => 'No option list identifiers resolved from order variations.',
                'inserted_rows' => 0,
                'stale_rows_removed' => 0,
                'existing_usage_preserved' => true,
                'unmatched' => $unmatched,
                'data' => [],
            ], 422);
        }

        $recipeQuery = function ($ids, $type) {
            if (empty($ids)) return collect();
            return FoodRecipe::with(['dtls', 'addonDtls'])
                ->where(Utilities::currentBC())
                ->whereIn('food_id', $ids)
                ->where('recipe_type', $type)
                ->orderBy('recipe_date', 'desc')
                ->orderBy('id', 'desc')
                ->get()->groupBy('food_id');
        };
        $recipesByFood = $recipeQuery($optionListIds, 'option');
        $resolutionErrors = [];

        if ($recipesByFood->isEmpty()) {
            $unmatched['no_recipe'] = count($optionListIds);
            $unmatched['option_list_ids'] = array_slice($optionListIds, 0, 50);

            return response()->json([
                'success' => true,
                'message' => 'No configured recipes matched these orders. Existing usage preserved.',
                'inserted_rows' => 0,
                'stale_rows_removed' => 0,
                'existing_usage_preserved' => true,
                'unmatched' => $unmatched,
                'data' => [],
            ]);
        }

        $rowsToPersist = [];
        $resolvedProductIds = [];
        $skippedDetailIds = [];

        foreach ($structuredDetails as $detail) {
            // Recipes are optional. Leave unconfigured order lines untouched,
            // rather than treating their selected add-ons as broken recipes.
            if (!$this->hasConfiguredRecipe($recipesByFood, $detail['option_list_ids'])) {
                $unmatched['no_recipe']++;
                $skippedDetailIds[] = $detail['order_detail_id'];
                continue;
            }
            $targets = [];
            foreach ($detail['option_list_ids'] as $optionListId) {
                $targets[] = ['id' => $optionListId, 'type' => 'option', 'quantity' => $detail['order_quantity']];
            }
            $selectedRecipes = [];
            foreach ($detail['option_list_ids'] as $optionId) {
                $selectedRecipes[$optionId] = $this->pickRecipeAsOf($recipesByFood, $optionId, $detail['order_date']);
            }
            $notEffectiveIds = $this->notEffectiveRecipeIds($recipesByFood, $selectedRecipes);
            if ($notEffectiveIds) {
                // Do not backdate recipes or rebuild an order with only some of its components.
                $unmatched['recipe_not_effective'] += count($notEffectiveIds);
                $unmatched['recipe_not_effective_ids'] = array_merge(
                    $unmatched['recipe_not_effective_ids'], $notEffectiveIds
                );
                $skippedDetailIds[] = $detail['order_detail_id'];
                continue;
            }
            foreach ($detail['addons'] as $selection) {
                if (!empty($selection['option_ids']) && $selection['option_ids'] !== [-1]
                    && !$this->hasConfiguredRecipe($recipesByFood, $selection['option_ids'])) continue;
                $resolution = $this->resolveAddOnRecipe($selectedRecipes, $selection);
                if ($resolution['status'] === 'skip') {
                    $unmatched['no_addon_recipe']++;
                    continue;
                }
                if ($resolution['status'] === 'error') {
                    $resolutionErrors[] = ['order_detail_id' => $detail['order_detail_id'], 'addon_id' => $selection['id'],
                        'reason' => $resolution['reason']];
                    continue;
                }
                $optionId = $resolution['option_list_id'];
                $targets[] = ['id' => $optionId, 'type' => 'addon', 'addon_id' => $selection['id'],
                    'quantity' => $selection['quantity']];
            }
            foreach ($targets as $targetIndex => $target) {
                $optionListId = $target['id'];
                $recipeGroups = $recipesByFood;
                $recipeGroup = $recipeGroups->get($optionListId);
                $recipe = $this->pickRecipeAsOf($recipeGroups, $optionListId, $detail['order_date']);

                if (!$recipe) {
                    if ($recipeGroup && $recipeGroup->isNotEmpty()) {
                        $unmatched['recipe_not_effective']++;
                        $unmatched['recipe_not_effective_ids'][] = $optionListId;
                    } else {
                        if ($target['type'] === 'addon') {
                            $unmatched['no_addon_recipe']++;
                        } else {
                            $unmatched['no_recipe']++;
                            $unmatched['option_list_ids'][] = $optionListId;
                        }
                    }
                    continue;
                }

                if ($recipe->dtls->isEmpty()) {
                    $unmatched['empty_recipe']++;
                    $unmatched['option_list_ids'][] = $optionListId;
                    continue;
                }

                $components = $target['type'] === 'addon'
                    ? $recipe->addonDtls->where('addon_id', $target['addon_id']) : $recipe->dtls;
                foreach ($components as $component) {
                    $orderQty = (float) $detail['order_quantity'];
                    $productQty = (float) $component->quantity;
                    $packing = $this->packingMultiplier($component->packing_id);
                    $productQtyUsed = round($productQty * $packing * $target['quantity'], 4);
                    $storedProductId = trim((string) $component->product_id);
                    if (!array_key_exists($storedProductId, $resolvedProductIds)) {
                        $resolvedProductIds[$storedProductId] = $this->resolveInventoryProductId($storedProductId);
                    }
                    $productId = $resolvedProductIds[$storedProductId];
                    if (!$productId) {
                        $unmatched['invalid_product']++;
                        continue;
                    }
                    $rowKey = $detail['order_detail_id'] . '-' . $productId;

                    if (!isset($rowsToPersist[$rowKey])) {
                        $rowsToPersist[$rowKey] = [
                            'order_detail_id' => $detail['order_detail_id'],
                            'order_id'        => $detail['order_id'],
                            'restaurant_id'   => $branchId,
                            'option_list_id'  => $target['type'] === 'option' ? $optionListId : null,
                            'food_recipe_id'  => $recipe->id,
                            'food_id'         => $detail['food_id'],
                            'product_id'      => $productId,
                            'order_quantity'  => $orderQty,
                            'product_quantity'=> round($productQty * $packing, 4),
                            'product_quantity_used'=> $productQtyUsed,
                            'usage_date'      => $detail['order_date']->toDateString(),
                            'measure_unit'    => $component->uom_id ?? null,
                            '_sources'       => [],
                        ];
                    } else {
                        $rowsToPersist[$rowKey]['product_quantity_used'] = round(
                            $rowsToPersist[$rowKey]['product_quantity_used'] + $productQtyUsed,
                            4
                        );
                    }
                    $sourceKey = $target['type'] . ':' . $optionListId . ':' . ($target['addon_id'] ?? '') . ':' . $recipe->id . ':' . $targetIndex;
                    if (!isset($rowsToPersist[$rowKey]['_sources'][$sourceKey])) {
                        $rowsToPersist[$rowKey]['_sources'][$sourceKey] = [
                            'type' => $target['type'],
                            'target_id' => (int) ($target['addon_id'] ?? $optionListId),
                            'option_list_id' => (int) $optionListId,
                            'food_recipe_id' => (int) $recipe->id,
                            'target_quantity' => (float) $target['quantity'],
                            'recipe_quantity' => 0,
                            'used_quantity' => 0,
                        ];
                    }
                    $source = &$rowsToPersist[$rowKey]['_sources'][$sourceKey];
                    $source['recipe_quantity'] = round($source['recipe_quantity'] + ($productQty * $packing), 4);
                    $source['used_quantity'] = round($source['used_quantity'] + $productQtyUsed, 4);
                    unset($source);
                }
            }
        }

        // Unconfigured foods are skipped; broken configured recipes still block partial writes.
        if ($resolutionErrors || $unmatched['no_variation'] || $unmatched['no_option_ids']
            || $unmatched['empty_recipe'] || $unmatched['invalid_product']) {
            return response()->json(['success' => false, 'message' => 'Ingredient usage could not be fully resolved. Existing usage preserved.',
                'existing_usage_preserved' => true, 'inserted_rows' => 0, 'stale_rows_removed' => 0,
                'unmatched' => $unmatched, 'resolution_errors' => $resolutionErrors], 422);
        }
        foreach ($rowsToPersist as &$row) {
            $row = $this->finalizeUsageRow($row);
        }
        unset($row);

        $unmatched['option_list_ids'] = array_values(array_unique($unmatched['option_list_ids']));
        $unmatched['option_list_ids'] = array_slice($unmatched['option_list_ids'], 0, 50);
        $unmatched['recipe_not_effective_ids'] = array_values(array_unique($unmatched['recipe_not_effective_ids']));
        $unmatched['recipe_not_effective_ids'] = array_slice($unmatched['recipe_not_effective_ids'], 0, 50);

        if (empty($rowsToPersist)) {
            return response()->json([
                'success' => true,
                'message' => 'No configured recipe usage was generated. Existing usage preserved.',
                'inserted_rows' => 0,
                'stale_rows_removed' => 0,
                'existing_usage_preserved' => true,
                'unmatched' => $unmatched,
                'data' => [],
            ]);
        }

        $summary = [];
        $deletedStale = 0;

        DB::beginTransaction();

        try {
            // Rebuild the selected range so changes to order quantities,
            // variations, or recipes cannot leave stale ingredient rows behind.
            $deletedStale = $this->deleteUsageForRange($branchId, $dateFrom, $dateTo, $skippedDetailIds);

            foreach ($rowsToPersist as $row) {
                OrderRecipeUsage::create($row);

                $summaryKey = $row['product_id'].'-'.$row['usage_date'];

                if (!isset($summary[$summaryKey])) {
                    $summary[$summaryKey] = [
                        'product_id'      => $row['product_id'],
                        'usage_date'      => $row['usage_date'],
                        'total_quantity'  => 0,
                        'order_count'     => 0,
                    ];
                }

                $summary[$summaryKey]['total_quantity'] += $row['product_quantity_used'];
                $summary[$summaryKey]['order_count'] += 1;
            }
            DB::commit();
        } catch (Throwable $exception) {
            DB::rollBack();
            Log::error('Failed to persist order recipe usage rows', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to persist ingredient usage rows.',
                'error'   => $exception->getMessage(),
            ], 500);
        }

        return response()->json([
            'success'       => true,
            'inserted_rows' => count($rowsToPersist),
            'stale_rows_removed' => $deletedStale,
            'unmatched'     => $unmatched,
            'data'          => array_values($summary),
        ]);
    }

    private function deleteUsageForRange($branchId, Carbon $dateFrom, Carbon $dateTo, array $preservedDetailIds = [])
    {
        return OrderRecipeUsage::where('restaurant_id', $branchId)
            ->whereBetween('usage_date', [$dateFrom->toDateString(), $dateTo->toDateString()])
            ->when(!empty($preservedDetailIds), function ($query) use ($preservedDetailIds) {
                foreach (array_chunk($preservedDetailIds, 900) as $ids) {
                    $query->whereNotIn('order_detail_id', $ids);
                }
            })
            ->delete();
    }

    private function hasConfiguredRecipe($recipes, array $ids): bool
    {
        foreach ($ids as $id) {
            if ($recipes->has($id)) return true;
        }
        return false;
    }

    private function notEffectiveRecipeIds($recipes, array $selectedRecipes): array
    {
        $ids = [];
        foreach ($selectedRecipes as $id => $recipe) {
            if (!$recipe && $recipes->has($id)) $ids[] = $id;
        }
        return $ids;
    }

    /** Resolve only selected concrete options, using the containing food's catalogue. */
    private function resolveVariationOptions(array $variations, array $mapping): array
    {
        foreach ($variations as &$variation) {
            if (!is_array($variation)) continue;
            $values = $this->decodeVariation($variation['values'] ?? []);
            foreach ($values as &$value) {
                if (!is_array($value)) continue;
                $concreteId = (int) ($value['option_id'] ?? 0);
                if (empty($value['options_list_id']) && empty($value['option_list_id'])
                    && !empty($mapping[$concreteId])) {
                    $value['options_list_id'] = (int) $mapping[$concreteId];
                }
            }
            unset($value);
            $variation['values'] = $values;
        }
        unset($variation);
        return $variations;
    }

    private function finalizeUsageRow(array $row): array
    {
        $sources = array_values($row['_sources']);
        unset($row['_sources']);
        $row['source_breakdown'] = json_encode($sources);
        if (count($sources) !== 1) {
            $row['option_list_id'] = null;
            $row['food_recipe_id'] = null;
        }
        // Effective base quantity per ordered food item. The authoritative
        // stock movement remains PRODUCT_QUANTITY_USED at four decimals.
        $row['product_quantity'] = $row['order_quantity'] > 0
            ? round($row['product_quantity_used'] / $row['order_quantity'], 4)
            : $row['product_quantity_used'];
        return $row;
    }

    /**
     * Recipe detail rows historically stored the selected barcode in product_id.
     * Keep old recipes usable, but always persist the inventory product's real ID.
     */
    private function resolveInventoryProductId($storedValue): ?int
    {
        $storedValue = trim((string) $storedValue);
        if ($storedValue === '') {
            return null;
        }

        $productId = TblPurcProduct::where('product_id', $storedValue)->value('product_id');
        if ($productId !== null) {
            return (int) $productId;
        }

        $barcodeProductId = TblPurcProductBarcode::where('product_barcode_barcode', $storedValue)
            ->value('product_id');

        if ($barcodeProductId === null && ctype_digit($storedValue)) {
            $barcodeProductId = TblPurcProductBarcode::where('product_barcode_id', $storedValue)
                ->value('product_id');
        }

        return $barcodeProductId === null ? null : (int) $barcodeProductId;
    }

    private function pickRecipeAsOf($recipesByFood, $optionListId, Carbon $orderDate)
    {
        $group = $recipesByFood->get($optionListId);
        if (!$group) {
            return null;
        }

        foreach ($group as $recipe) {
            if ($this->recipeAppliesOnDate($recipe, $orderDate)) {
                return $recipe;
            }
        }

        return null;
    }

    private function recipeAppliesOnDate($recipe, Carbon $orderDate)
    {
        if (empty($recipe->recipe_date)) {
            return true;
        }

        $recipeDate = $recipe->recipe_date instanceof Carbon
            ? $recipe->recipe_date->copy()->startOfDay()
            : Carbon::parse($recipe->recipe_date)->startOfDay();

        return $recipeDate->lte($orderDate->copy()->startOfDay());
    }

    private function packingMultiplier($packing)
    {
        $packing = (float) $packing;
        if ($packing <= 0) {
            return 1;
        }

        return $packing;
    }

    private function decodeVariation($payload)
    {
        if (empty($payload)) {
            return [];
        }

        if (is_array($payload)) {
            return $this->wrapAssociativeVariation($payload);
        }

        if (!is_string($payload)) {
            return [];
        }

        $payload = trim($payload);

        if ($payload === '' || $payload === 'null') {
            return [];
        }

        $decoded = json_decode($payload, true);

        // Some POS clients store the variation payload double-encoded.
        if (json_last_error() === JSON_ERROR_NONE && is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }

        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            return [];
        }

        // Other clients wrap the actual variation list in a `data` key.
        if (isset($decoded['data']) && is_array($decoded['data'])) {
            $decoded = $decoded['data'];
        }

        return $this->wrapAssociativeVariation($decoded);
    }

    private function wrapAssociativeVariation(array $decoded)
    {
        if (empty($decoded)) {
            return [];
        }

        if (array_keys($decoded) !== range(0, count($decoded) - 1)) {
            return [$decoded];
        }

        return $decoded;
    }

    private function extractOptionListIdsFromVariations(array $variations)
    {
        $ids = [];

        foreach ($variations as $variation) {
            $this->collectOptionListIds($variation, $ids);
        }

        return array_values(array_unique(array_filter($ids)));
    }

    /** Preserve each independent selection and its option context. Quantities are line totals. */
    private function extractAddOns(array $variations, $topLevelPayload): array
    {
        $selections = [];
        foreach ($variations as $variation) {
            if (!is_array($variation)) continue;
            $options = [];
            foreach ($this->decodeVariation($variation['values'] ?? []) as $value) {
                if (!is_array($value)) continue;
                $optionId = (int) ($value['options_list_id'] ?? $value['option_list_id'] ?? 0);
                if ($optionId) {
                    $options['option:' . count($options)] = $optionId;
                    if (!empty($value['option_id'])) $options['concrete:' . (int) $value['option_id']] = $optionId;
                }
            }
            foreach ($this->decodeVariation($variation['addons'] ?? []) as $addon) {
                $optionIds = array_values(array_unique($options));
                if (!$optionIds) $optionIds = [-1];
                if (!empty($addon['option_id'])) {
                    // An explicit but unmatched association must never fall back to another option.
                    $optionIds = isset($options['concrete:' . (int) $addon['option_id']])
                        ? [$options['concrete:' . (int) $addon['option_id']]] : [-1];
                }
                $this->appendAddOnSelection($selections, $addon, $optionIds);
            }
        }
        foreach ($this->decodeVariation($topLevelPayload) as $addon) {
            $this->appendAddOnSelection($selections, $addon, []);
        }
        return $selections;
    }

    private function addonRecipeCandidates(array $selectedRecipes, array $selection): array
    {
        $candidates = [];
        foreach ($selectedRecipes as $optionId => $recipe) {
            if (!empty($selection['option_ids']) && !in_array((int) $optionId, $selection['option_ids'], true)) continue;
            if ($recipe && $recipe->addonDtls->contains('addon_id', $selection['id'])) $candidates[$optionId] = $recipe;
        }
        return $candidates;
    }

    private function resolveAddOnRecipe(array $selectedRecipes, array $selection): array
    {
        // Missing recipe configuration is optional; an unknown association is not.
        if ($selection['option_ids'] === [-1]) {
            return ['status' => 'error', 'reason' => 'unresolved_addon_option'];
        }
        $candidates = $this->addonRecipeCandidates($selectedRecipes, $selection);
        if (!$candidates) return ['status' => 'skip'];
        if (count($candidates) > 1) {
            return ['status' => 'error', 'reason' => 'ambiguous_addon_option'];
        }
        return ['status' => 'resolved', 'option_list_id' => array_keys($candidates)[0]];
    }

    private function appendAddOnSelection(array &$selections, $addon, array $optionIds): void
    {
        if (!is_array($addon) || !is_numeric($addon['id'] ?? null) || !is_numeric($addon['quantity'] ?? null)
            || (int) $addon['id'] <= 0 || (float) $addon['quantity'] <= 0) return;
        $selections[] = ['id' => (int) $addon['id'], 'quantity' => (float) $addon['quantity'], 'option_ids' => $optionIds];
    }

    /**
     * POS variation structures differ between clients and versions. Walk the
     * complete payload and collect recipe option identifiers wherever nested.
     */
    private function collectOptionListIds($value, array &$ids): void
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                return;
            }
            $value = $decoded;
        }

        if (!is_array($value)) {
            return;
        }

        foreach ($value as $key => $nestedValue) {
            if (($key === 'option_list_id' || $key === 'options_list_id')
                && is_numeric($nestedValue) && (int) $nestedValue > 0) {
                $ids[] = (int) $nestedValue;
                continue;
            }

            if (is_array($nestedValue) || is_string($nestedValue)) {
                $this->collectOptionListIds($nestedValue, $ids);
            }
        }
    }

}
