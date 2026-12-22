<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\OptionsList;
use App\Models\AddOn;
use App\Models\FoodRecipe;
use App\Models\FoodRecipeDtl;
use App\Models\FoodRecipeAddonDtl;
use App\Models\TblPurcProduct;
use App\Models\TblPurcProductBarcode;
use App\Library\Utilities;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Validation\ValidationException;

class FoodRecipeController extends Controller
{
    public static $page_title = 'Food Recipes';
    public static $menu_dtl_id = '341';
    public static $redirect_url = 'food-recipes';

    public function create(Request $request, $id = null)
    {
        $duplicateFrom = $request->query('duplicate_from');
        $duplicating = !isset($id) && $duplicateFrom !== null;
        if ($duplicating) {
            abort_unless(is_scalar($duplicateFrom) && ctype_digit((string) $duplicateFrom), 404);
            abort_unless(auth()->user()->isAbleTo(self::$menu_dtl_id . '-create'), 403);
            $id = $duplicateFrom;
        }
        $data['page_data'] = [];
        $data['form_type'] = 'food_recipes';
        $data['page_data']['title'] = self::$page_title;
        $data['page_data']['path_index'] = $this->prefixIndexPage . self::$redirect_url;
        ;
        $data['page_data']['create'] = '/' . self::$redirect_url . $this->prefixCreatePage;
        if (isset($id)) {
            if (FoodRecipe::where('id', $id)->where(Utilities::currentBC())->exists()) {
                $data['permission'] = self::$menu_dtl_id . '-edit';
                $data['page_data'] = array_merge($data['page_data'], Utilities::editForm());
                $data['id'] = $id;
                $data['current'] = FoodRecipe::with(['addonDtls.uom', 'dtls.product', 'dtls.uom', 'dtls.packing', 'option', 'addOn'])->where('id', $id)->where(Utilities::currentBC())->first();
                foreach ($data['current']->dtls as $detail) {
                    $storedProductValue = trim((string) $detail->product_id);
                    $barcode = null;

                    if (!TblPurcProduct::where('product_id', $storedProductValue)->exists()) {
                        $barcode = TblPurcProductBarcode::with('product')
                            ->where('product_barcode_barcode', $storedProductValue)
                            ->where('uom_id', $detail->uom_id)
                            ->first();

                        if (!$barcode && ctype_digit($storedProductValue)) {
                            $barcode = TblPurcProductBarcode::with('product')
                                ->where('product_barcode_id', $storedProductValue)
                                ->first();
                        }

                        if ($barcode && $barcode->product) {
                            $detail->legacy_barcode = $barcode->product_barcode_barcode;
                            $detail->product_id = $barcode->product_id;
                            $detail->product_name = $barcode->product->product_name;
                        }
                    } else {
                        $barcode = TblPurcProductBarcode::where('product_id', $storedProductValue)
                            ->where('uom_id', $detail->uom_id)
                            ->where('product_barcode_packing', $detail->packing_id)->first();
                        if (!$barcode) {
                            $barcode = TblPurcProductBarcode::where('product_id', $storedProductValue)
                                ->where('uom_id', $detail->uom_id)->first();
                        }
                        $detail->legacy_barcode = $barcode->product_barcode_barcode ?? '';
                    }
                }
                foreach ($data['current']->addonDtls as $detail) {
                    $barcode = TblPurcProductBarcode::with('product')
                        ->where('product_id', $detail->product_id)
                        ->where('uom_id', $detail->uom_id)
                        ->where('product_barcode_packing', $detail->packing_id)
                        ->first();
                    if (!$barcode) {
                        $barcode = TblPurcProductBarcode::with('product')
                            ->where('product_id', $detail->product_id)
                            ->where('uom_id', $detail->uom_id)->first();
                    }
                    $detail->barcode = $barcode->product_barcode_barcode ?? '';
                    if ($barcode && $barcode->product) $detail->product_name = $barcode->product->product_name;
                }
                // dd($data['current']);
                $data['page_data']['print'] = '/' . self::$redirect_url . '/print/' . $id;
                $data['document_code'] = $data['current']->id;
            } else {
                abort('404');
            }
        } else {
            $data['permission'] = self::$menu_dtl_id . '-create';
            $data['page_data'] = array_merge($data['page_data'], Utilities::newForm());

            $maxId = FoodRecipe::max('id') ?? 0;
            $data['document_code'] = $maxId + 1;
        }

        if ($duplicating) {
            abort_if($data['current']->recipe_type === 'addon', 422, 'Legacy add-on recipes cannot be duplicated.');
            $data['duplicate_from'] = $data['current']->id;
            $data['permission'] = self::$menu_dtl_id . '-create';
            $data['page_data'] = array_merge($data['page_data'], Utilities::newForm());
            unset($data['id'], $data['page_data']['print']);
            $data['document_code'] = (FoodRecipe::max('id') ?? 0) + 1;
        }
        $data['linked_addons'] = isset($data['current']) && $data['current']->recipe_type !== 'addon'
            ? $this->linkedAddons($data['current']->food_id) : collect();
        return view('inventory.food-recipe.form', compact('data'));
    }


    public function getFoodDetailData(Request $request)
    {
        $optionId = $request->input('food_id');
        $option = OptionsList::find($optionId);

        if (!$option) {
            return response()->json([
                'status' => 'error',
                'message' => 'Option not found'
            ], 404);
        }

        return response()->json([
            'status' => 'success',
            'data' => [
                'option' => $option,
                'addons' => $this->linkedAddons($optionId),
                'grn' => null
            ],
            'message' => 'Option data retrieved successfully'
        ]);
    }

    public function store(Request $request, $id = null)
    {
        $data = [];
        // The entry header posts hidden pd[0] identifiers but is not a saved ingredient row.
        $items = $request->input('pd', []);
        if (is_array($items) && isset($items[0]) && empty($items[0]['pd_barcode']) && empty($items[0]['quantity'])) {
            unset($items[0]);
        }
        $request->merge(['pd' => $items]);
        $validator = Validator::make($request->all(), [
            'formulation_date' => 'required|date_format:d-m-Y',
            'recipe_type' => 'required|in:option',
            'food_id' => 'required|numeric',
            'duplicate_from' => 'nullable|integer|min:1',
            'pd' => 'required|array|min:1',
            'pd.*.product_id' => 'required|numeric|exists:tbl_purc_product,product_id',
            'pd.*.pd_barcode' => 'required|max:100',
            'pd.*.pd_uom' => 'required|numeric|exists:tbl_defi_uom,uom_id',
            'pd.*.pd_packing' => 'required|numeric|gt:0',
            'pd.*.quantity' => 'required|numeric|gt:0',
            'formulation_remarks' => 'nullable|max:100',
            'addon_pd' => 'nullable|array',
            'addon_pd.*.addon_id' => 'required|integer|exists:add_ons,id',
            'addon_pd.*.product_id' => 'required|integer|exists:tbl_purc_product,product_id',
            'addon_pd.*.uom_id' => 'required|integer|exists:tbl_defi_uom,uom_id',
            'addon_pd.*.packing_id' => 'required|numeric|gt:0',
            'addon_pd.*.quantity' => 'required|numeric|not_in:0',
        ]);

        if ($validator->fails()) {
            $data['validator_errors'] = $validator->errors();
            return $this->jsonErrorResponse($data, $validator->errors()->first(), 422);
        }

        if ($request->filled('duplicate_from')) {
            abort_unless(auth()->user()->isAbleTo(self::$menu_dtl_id . '-create'), 403);
            if (isset($id)) {
                return $this->jsonErrorResponse([], 'A duplicate must be saved as a new recipe.', 422);
            }
            $source = FoodRecipe::where(Utilities::currentBC())->findOrFail($request->duplicate_from);
            if ($source->recipe_type === 'addon' || (string) $source->food_id === (string) $request->food_id) {
                return $this->jsonErrorResponse([], 'Select a different food for the duplicated recipe.', 422);
            }
        }

        $targetExists = $request->recipe_type === 'addon'
            ? AddOn::where('id', $request->food_id)->where('restaurant_id', auth()->user()->branch_id)->exists()
            : OptionsList::where('id', $request->food_id)->exists();
        if (!$targetExists) {
            return $this->jsonErrorResponse($data, 'The selected recipe target is invalid for this branch.', 422);
        }

        $existing = isset($id) ? FoodRecipe::where('id', $id)->where(Utilities::currentBC())->firstOrFail() : null;
        if ($existing && $existing->recipe_type === 'addon') {
            return $this->jsonErrorResponse([], 'Legacy add-on recipes are read-only. Configure adjustments on a food recipe.', 422);
        }
        $allowed = $this->linkedAddons($request->food_id)->pluck('id')->map(function ($value) { return (string) $value; })->all();
        if ($existing && (string) $existing->food_id === (string) $request->food_id) {
            $allowed = array_merge($allowed, $existing->addonDtls()->pluck('addon_id')->map(function ($value) { return (string) $value; })->all());
        }
        foreach ($request->input('pd', []) as $row) {
            $barcodeQuery = TblPurcProductBarcode::where('product_id', $row['product_id'])
                ->where('uom_id', $row['pd_uom'])->where('product_barcode_packing', $row['pd_packing']);
            if (trim((string) $row['pd_barcode']) !== '') {
                $barcodeQuery->where(function ($query) use ($row) {
                    $query->where('product_barcode_barcode', $row['pd_barcode']);
                    if (ctype_digit((string) $row['pd_barcode'])) {
                        $query->orWhere('product_barcode_id', $row['pd_barcode']);
                    }
                });
            }
            $barcodeMatches = $barcodeQuery->exists();
            $isExistingRecipeRow = $existing && FoodRecipeDtl::where('food_recipe_id', $existing->id)
                ->where('product_id', $row['product_id'])
                ->where('uom_id', $row['pd_uom'])
                ->where('packing_id', $row['pd_packing'])->exists();
            if (!$barcodeMatches && !$isExistingRecipeRow) {
                return $this->jsonErrorResponse([], 'Invalid base ingredient barcode, UOM or packing.', 422);
            }
        }
        foreach ($request->input('addon_pd', []) as $row) {
            if (!in_array((string) $row['addon_id'], $allowed, true)) {
                return $this->jsonErrorResponse([], 'An add-on is not linked to this food option.', 422);
            }
            $barcodeQuery = TblPurcProductBarcode::where('product_id', $row['product_id'])
                ->where('uom_id', $row['uom_id'])->where('product_barcode_packing', $row['packing_id']);
            if (!$barcodeQuery->exists()) {
                return $this->jsonErrorResponse([], 'Invalid ingredient UOM or packing.', 422);
            }
        }
        DB::beginTransaction();
        try {
            if (isset($id)) {
                $foodRecipe = $existing;
            } else {
                $foodRecipe = new FoodRecipe();
                $foodRecipe->id = FoodRecipe::max('id') + 1;
            }

            $foodRecipe->food_id = $request->food_id;
            $foodRecipe->recipe_type = $request->recipe_type;
            $foodRecipe->food_name = $request->recipe_type === 'addon'
                ? AddOn::where('id', $request->food_id)->value('name')
                : OptionsList::where('id', $request->food_id)->value('name');
            $foodRecipe->recipe_date = date('Y-m-d', strtotime($request->formulation_date));
            $foodRecipe->notes = $request->formulation_remarks;
            $foodRecipe->business_id = auth()->user()->business_id;
            $foodRecipe->company_id = auth()->user()->company_id;
            // Retain the originating branch for audit; recipes are company-wide.
            if (!$existing) $foodRecipe->branch_id = auth()->user()->branch_id;
            $foodRecipe->save();

            // Delete existing details
            if (isset($id)) {
                FoodRecipeDtl::where('food_recipe_id', $id)->delete();
            }

            if (isset($request->pd)) {
                foreach ($request->pd as $pd) {
                    if (!empty($pd['pd_barcode']) && !empty($pd['quantity'])) {
                        $dtl = new FoodRecipeDtl();
                        $dtl->id = FoodRecipeDtl::max('id') + 1;
                        $dtl->food_recipe_id = $foodRecipe->id;
                        $dtl->product_id = $pd['product_id'] ?? null;
                        $dtl->product_name = TblPurcProduct::where('product_id', $pd['product_id'])->value('product_name');
                        $dtl->uom_id = isset($pd['pd_uom']) ? $pd['pd_uom'] : null;
                        $dtl->packing_id = isset($pd['pd_packing']) ? $pd['pd_packing'] : null;
                        $dtl->quantity = $pd['quantity'];
                        $dtl->save();
                    }
                }
            }

            $foodRecipe->addonDtls()->delete();
            foreach ($request->input('addon_pd', []) as $row) {
                FoodRecipeAddonDtl::create([
                    'food_recipe_id' => $foodRecipe->id,
                    'addon_id' => $row['addon_id'],
                    'product_id' => $row['product_id'],
                    'product_name' => TblPurcProduct::where('product_id', $row['product_id'])->value('product_name'),
                    'uom_id' => $row['uom_id'], 'packing_id' => $row['packing_id'],
                    'quantity' => $row['quantity'],
                ]);
            }
            DB::commit();

            if (isset($id)) {
                $data = array_merge($data, Utilities::returnJsonEditForm());
                $data['redirect'] = $this->prefixIndexPage . self::$redirect_url;
                return $this->jsonSuccessResponse($data, 'Food Recipe updated successfully', 200);
            } else {
                $data = array_merge($data, Utilities::returnJsonNewForm());
                $data['redirect'] = '/' . self::$redirect_url . $this->prefixCreatePage . '/' . $foodRecipe->id;
                return $this->jsonSuccessResponse($data, 'Food Recipe created successfully', 200);
            }

        } catch (QueryException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        }
    }

    public function destroy($id)
    {
        $data = [];
        DB::beginTransaction();
        try {
            $foodRecipe = FoodRecipe::where('id', $id)->where(Utilities::currentBC())->first();

            if (!$foodRecipe) {
                DB::rollBack();
                return $this->jsonErrorResponse($data, 'Food Recipe not found', 404);
            }

            if ($foodRecipe->recipe_type === 'addon') {
                DB::rollBack();
                return $this->jsonErrorResponse([], 'Legacy add-on recipes are read-only.', 422);
            }
            $foodRecipe->addonDtls()->delete();
            $foodRecipe->dtls()->delete();
            $foodRecipe->delete();

        } catch (QueryException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (ModelNotFoundException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (ValidationException $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        } catch (Exception $e) {
            DB::rollback();
            return $this->jsonErrorResponse($data, $e->getMessage(), 200);
        }
        DB::commit();
        return $this->jsonSuccessResponse($data, trans('message.delete'), 200);
    }

    public function ingredientSearch(Request $request)
    {
        $term = trim((string) $request->input('term', ''));
        $rows = DB::table('tbl_purc_product_barcode as b')
            ->join('tbl_purc_product as p', 'p.product_id', '=', 'b.product_id')
            ->join('tbl_defi_uom as u', 'u.uom_id', '=', 'b.uom_id')
            ->where('b.business_id', auth()->user()->business_id)
            ->where(function ($query) use ($term) {
                $query->where('b.product_barcode_barcode', 'like', '%' . $term . '%')
                    ->orWhereRaw('LOWER(p.product_name) LIKE ?', ['%' . strtolower($term) . '%'])
                    ->orWhere('p.product_arabic_name', 'like', '%' . $term . '%')
                    ->orWhereExists(function ($barcodeQuery) use ($term) {
                        $barcodeQuery->select(DB::raw(1))
                            ->from('tbl_purc_product_barcode as matched')
                            ->whereColumn('matched.product_id', 'b.product_id')
                            ->where('matched.business_id', auth()->user()->business_id)
                            ->where('matched.product_barcode_barcode', 'like', '%' . $term . '%');
                    });
            })
            // Food Recipe uses a form-local picker: prefer packing 1 when it
            // exists, otherwise the smallest packing, then the lowest barcode id.
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('tbl_purc_product_barcode as preferred')
                    ->whereColumn('preferred.product_id', 'b.product_id')
                    ->where('preferred.business_id', auth()->user()->business_id)
                    ->whereRaw(
                        '((CASE WHEN preferred.product_barcode_packing = 1 THEN 0 ELSE 1 END)'
                        .' < (CASE WHEN b.product_barcode_packing = 1 THEN 0 ELSE 1 END)'
                        .' OR ((CASE WHEN preferred.product_barcode_packing = 1 THEN 0 ELSE 1 END)'
                        .' = (CASE WHEN b.product_barcode_packing = 1 THEN 0 ELSE 1 END) AND ('
                        .'preferred.product_barcode_packing < b.product_barcode_packing'
                        .' OR (preferred.product_barcode_packing = b.product_barcode_packing'
                        .' AND preferred.product_barcode_id < b.product_barcode_id))))'
                    );
            })
            ->select('b.product_id', 'b.product_barcode_barcode as barcode', 'p.product_name',
                'p.product_arabic_name', 'b.product_barcode_variant as variant',
                'b.uom_id', 'u.uom_name', 'b.product_barcode_packing as packing_id')
            ->orderBy('p.product_name')->get();
        return response()->json($rows);
    }

    private function linkedAddons($optionId)
    {
        return DB::table('food_option_addons as p')->join('add_ons as a', 'a.id', '=', 'p.addon_id')
            ->where('p.option_list_id', $optionId)->select('a.id', 'a.name')->orderBy('a.name')->get();
    }

}
