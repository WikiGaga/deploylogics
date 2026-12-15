<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class OrderRecipeUsageReport
{
    public function rows(int $productId, array $branchIds, string $fromDate, string $toDate): array
    {
        $branchIds = array_values(array_unique(array_filter(array_map('intval', $branchIds), function ($id) {
            return $id > 0;
        })));
        if ($productId < 1 || empty($branchIds)) {
            return [];
        }

        $usages = DB::table('ORDER_RECIPE_USAGES as usage')
            ->join('ORDERS as orders', 'orders.ID', '=', 'usage.ORDER_ID')
            ->join('ORDER_DETAILS as details', function ($join) {
                $join->on('details.ID', '=', 'usage.ORDER_DETAIL_ID')
                    ->on('details.ORDER_ID', '=', 'usage.ORDER_ID');
            })
            ->join('TBL_SOFT_BRANCH as branch', 'branch.BRANCH_ID', '=', 'usage.RESTAURANT_ID')
            ->where('branch.BUSINESS_ID', auth()->user()->business_id)
            ->where('branch.COMPANY_ID', auth()->user()->company_id)
            ->where('usage.PRODUCT_ID', $productId)
            ->whereIn('usage.RESTAURANT_ID', $branchIds)
            ->whereRaw("orders.ORDER_DATE >= TO_DATE(?, 'YYYY-MM-DD')", [$fromDate])
            ->whereRaw("orders.ORDER_DATE < TO_DATE(?, 'YYYY-MM-DD') + 1", [$toDate])
            ->select([
                'usage.ID as usage_id',
                'usage.ORDER_ID as order_id',
                'usage.ORDER_DETAIL_ID as order_detail_id',
                'usage.ORDER_QUANTITY as order_quantity',
                'usage.PRODUCT_QUANTITY_USED as product_quantity_used',
                'usage.SOURCE_BREAKDOWN as source_breakdown',
                'orders.ORDER_DATE as order_date',
                'orders.ORDER_SERIAL as order_number',
                'branch.BRANCH_NAME as branch_name',
            ])
            ->orderBy('orders.ORDER_DATE')
            ->orderBy('orders.ORDER_SERIAL')
            ->orderBy('usage.ORDER_DETAIL_ID')
            ->get();

        $decoded = [];
        $optionIds = [];
        $addonIds = [];
        foreach ($usages as $usage) {
            $sources = json_decode($this->lobToString($usage->source_breakdown), true);
            $sources = is_array($sources) ? $sources : [];
            $decoded[(string) $usage->usage_id] = $sources;
            foreach ($sources as $source) {
                $targetId = (int) ($source['target_id'] ?? 0);
                if ($targetId < 1) continue;
                if (($source['type'] ?? '') === 'option') $optionIds[] = $targetId;
                if (($source['type'] ?? '') === 'addon') $addonIds[] = $targetId;
            }
        }

        // Avoid Query Builder::pluck('NAME', 'ID') here. Oracle/PDO may expose
        // unquoted result-column names with different casing, while pluck
        // accesses the requested property case-sensitively.
        $optionNames = empty($optionIds) ? [] : $this->lookupNames(
            DB::table('OPTIONS_LIST')->whereIn('ID', array_values(array_unique($optionIds)))->get(['ID', 'NAME'])
        );
        $addonNames = empty($addonIds) ? [] : $this->lookupNames(
            DB::table('ADD_ONS')->whereIn('ID', array_values(array_unique($addonIds)))->get(['ID', 'NAME'])
        );

        return $this->buildRows($usages, $decoded, $optionNames, $addonNames);
    }

    /**
     * Expand and reconcile usage source JSON into report rows. Repeated entries
     * for the same source in one order detail are combined without merging
     * Main Recipe and Add-on quantities together.
     */
    public function buildRows(iterable $usages, array $decodedSources, array $optionNames = [], array $addonNames = []): array
    {
        $rows = [];
        foreach ($usages as $usage) {
            $usageId = (string) data_get($usage, 'usage_id');
            $sources = $decodedSources[$usageId] ?? [];
            if (empty($sources)) {
                $sources = [[
                    'type' => 'unresolved',
                    'target_id' => null,
                    'used_quantity' => (float) data_get($usage, 'product_quantity_used', 0),
                ]];
            }

            foreach ($sources as $source) {
                $type = strtolower((string) ($source['type'] ?? 'unresolved'));
                $targetId = (int) ($source['target_id'] ?? 0);
                $quantity = is_numeric($source['used_quantity'] ?? null)
                    ? (float) $source['used_quantity']
                    : (float) data_get($usage, 'product_quantity_used', 0);
                $orderDetailId = (string) data_get($usage, 'order_detail_id');
                $key = implode('|', [$orderDetailId, $type, $targetId]);

                if (!isset($rows[$key])) {
                    $sourceName = 'Source not recorded';
                    if ($type === 'option') {
                        $sourceName = $optionNames[$targetId] ?? ('Option #' . $targetId);
                    } elseif ($type === 'addon') {
                        $sourceName = $addonNames[$targetId] ?? ('Add-on #' . $targetId);
                    }

                    $rows[$key] = [
                        'order_date' => data_get($usage, 'order_date'),
                        'order_number' => data_get($usage, 'order_number'),
                        'order_id' => data_get($usage, 'order_id'),
                        'order_detail_id' => data_get($usage, 'order_detail_id'),
                        'branch_name' => data_get($usage, 'branch_name'),
                        'source_type' => $type,
                        'source_label' => $type === 'option' ? 'Main Recipe' : ($type === 'addon' ? 'Add-on' : 'Unresolved'),
                        'source_name' => $sourceName,
                        'quantity_used' => 0.0,
                    ];
                }
                $rows[$key]['quantity_used'] += $quantity;
            }
        }

        return array_values($rows);
    }

    private function lobToString($value): string
    {
        if (is_string($value) || is_numeric($value)) return (string) $value;
        if (is_resource($value)) return (string) stream_get_contents($value);
        if (is_object($value) && method_exists($value, 'load')) return (string) $value->load();
        return '';
    }

    public function lookupNames(iterable $records): array
    {
        $names = [];
        foreach ($records as $record) {
            $values = is_array($record) ? $record : get_object_vars($record);
            $normalized = [];
            foreach ($values as $key => $value) {
                $normalized[strtoupper((string) $key)] = $value;
            }
            if (isset($normalized['ID'])) {
                $names[(int) $normalized['ID']] = (string) ($normalized['NAME'] ?? '');
            }
        }
        return $names;
    }
}
