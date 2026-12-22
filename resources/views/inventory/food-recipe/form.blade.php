@extends('layouts.layout')
@section('title', 'Food Recipe')

@section('pageCSS')
    <style>
        div#f_product_barcode_id-error {
            position: absolute;
            top: 28px;
        }
        .food-recipe-product-menu.ui-autocomplete,
        .recipe-addon-search-menu.ui-autocomplete {
            max-height: 420px;
            overflow-y: auto;
            background: #fff !important;
            color: #212529;
            border: 1px solid #b8c7e8;
            box-shadow: 0 4px 14px rgba(0, 0, 0, .2);
            opacity: 1;
            z-index: 2000 !important;
        }
        .food-recipe-product-menu.ui-autocomplete {
            min-height: min(240px, 40vh);
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .food-recipe-product-result { display: grid; grid-template-columns: 1.3fr 1.2fr 1.2fr .6fr .5fr 1.2fr; gap: 6px; min-width: 640px; }
        .food-recipe-product-result span { overflow-wrap: anywhere; }
        .food-recipe-product-header { position: sticky; top: 0; z-index: 1; background: #527de5; color: #fff; font-weight: 600; }
        .food-recipe-product-header .food-recipe-product-result { padding: 6px; }
        .food-recipe-product-menu .ui-menu-item-wrapper { background: #fff; color: #212529; }
        .food-recipe-product-menu .ui-menu-item-wrapper.ui-state-active { background: #e8efff; color: #212529; border-color: #c7d6fb; }
    </style>
@endsection

@section('content')
    <!--begin::Form-->
    @php
        $case = isset($data['page_data']['type']) ? $data['page_data']['type'] : '';
        if ($case == 'new') {
            $code = $data['document_code'];
            $date = now()->startOfYear()->format('d-m-Y');
        }
        if ($case == 'edit' || isset($data['duplicate_from'])) {
            if ($case == 'edit') {
                $id = $data['current']->id;
                $code = $data['current']->id;
                $date = date('d-m-Y', strtotime(trim(str_replace('/', '-', $data['current']->recipe_date))));
            }
            $option_id = $data['current']->food_id;
            $recipe_type = $data['current']->recipe_type === 'addon' ? 'addon' : 'option';
            $option_name = $recipe_type === 'addon'
                ? optional($data['current']->addOn)->name
                : optional($data['current']->option)->name;
            $remarks = $data['current']->notes;
            $dtls = isset($data['current']->dtls) ? $data['current']->dtls : [];
        }
        $form_type = $data['form_type'];
    @endphp
    @permission($data['permission'])
        <form id="food-recipe_form" class="kt-form" method="post"
            action="{{ action('Inventory\FoodRecipeController@store', isset($id) ? $id : '') }}">
            <input type="hidden" value='{{ $data['form_type'] }}' id="form_type">
            @csrf
            @if(isset($data['duplicate_from']))
                <input type="hidden" name="duplicate_from" value="{{$data['duplicate_from']}}">
                <div class="alert alert-info">Copy of recipe #{{$data['duplicate_from']}}. Select a different food before saving. The original recipe will remain unchanged.</div>
            @endif
            <div class="kt-container  kt-container--fluid  kt-grid__item kt-grid__item--fluid">
                <div class="kt-portlet kt-portlet--mobile">
                    <div class="kt-portlet__head kt-portlet__head--lg erp-header-sticky">
                        @include('elements.page_header', ['page_data' => $data['page_data']])
                    </div>
                    <div class="kt-portlet__body">
                        <div class="row form-group-block">
                            <div class="col-lg-4">
                                <div class="row">
                                    <label class="col-lg-6 erp-col-form-label">Recipe Type:<span class="required">*</span></label>
                                    <div class="col-lg-6">
                                        <input type="hidden" id="recipe_type" name="recipe_type" value="{{ $recipe_type ?? 'option' }}">
                                        <span class="form-control-plaintext">{{ ($recipe_type ?? 'option') === 'addon' ? 'Legacy Add-on (read-only)' : 'Food / Variation' }}</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row form-group-block">
                            <div class="col-lg-4">
                                <div class="row">
                                    <div class="col-lg-6">
                                        <div class="erp-page--title">
                                            {{ isset($code) ? $code : '' }}
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row form-group-block">
                            <div class="col-lg-4">
                                <div class="row">
                                    <label class="col-lg-6 erp-col-form-label" title="This recipe applies to orders on or after this date.">Effective Date:</label>
                                    <div class="col-lg-6">
                                        <div class="input-group date">
                                            <input type="text" name="formulation_date"
                                                class="form-control erp-form-control-sm c-date-p" readonly
                                                value="{{ isset($date) ? $date : '' }}" id="kt_datepicker_3" />
                                            <div class="input-group-append">
                                                <span class="input-group-text">
                                                    <i class="la la-calendar"></i>
                                                </span>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="row">
                                    <label class="col-lg-6 erp-col-form-label text-center" id="recipe_target_label">Recipe for Food:<span
                                            class="required">*</span></label>
                                    <div class="col-lg-6">
                                        <div class="erp_form___block">
                                            <div class="input-group open-modal-group">
                                                <div class="input-group-prepend">
                                                    <span class="input-group-text btn-minus-selected-data" title="Clear Selection"
                                                        id="btn-minus-selected-data">
                                                        <i class="la la-minus-circle"></i>
                                                    </span>
                                                </div>
                                                <input type="text" id="food_id" name="food_id"
                                                    value="{{ isset($option_id) ? $option_id : '' }}"
                                                    data-url="{{ action('Common\DataTableController@inlineHelpOpen', 'FoodRecipeHelp') }}"
                                                    class="open_inline__help on_click_event form-control erp-form-control-sm"
                                                    placeholder="Enter Here"
                                                    >
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div class="col-lg-4">
                                <div class="erp_form___block">
                                    <div class="input-group open-modal-group">
                                        <input id="food_name" name="food_name" value="{{ isset($option_name) ? $option_name : '' }}"
                                            type="text" class="form-control erp-form-control-sm" readonly>
                                        {{-- @if ($case == 'new')
                                            <div class="input-group-append">
                                                <span class="input-group-text group-input-btn" id="getFoodDetailData">
                                                    GO
                                                </span>
                                            </div>
                                        @endif --}}
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-lg-12 text-right">
                                <div class="data_entry_header">
                                    <div class="hiddenFiledsCount" style="display: inline-block;"><span>0</span> fields hide
                                    </div>
                                    <div class="dropdown dropdown-inline">
                                        <button type="button" class="btn btn-default btn-icon btn-sm btn-icon-md"
                                            data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"
                                            style="width: 15px; border: 0;">
                                            <i class="flaticon-more" style="color: #666666;"></i>
                                        </button>
                                        @php
                                            $headings = ['Sr No', 'Barcode', 'Product Name', 'UOM', 'Packing', 'Qty'];
                                        @endphp
                                        <ul class="dropdown-menu dropdown-menu-right checkbox-menu allow-focus listing_dropdown"
                                            style="max-height: 200px;overflow: auto;" aria-labelledby="dropdownMenu1">
                                            @foreach ($headings as $key => $heading)
                                                <li>
                                                    <label>
                                                        <input value="{{ $key }}" type="checkbox" checked>
                                                        {{ $heading }}
                                                    </label>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                    @include('layouts.pageSettingBtn')
                                </div>
                            </div>
                        </div>
                        <div class="form-group-block">
                            <div class="erp_form___block">
                                <div class="table-scroll form_input__block">
                                    <table class="table erp_form__grid erp_form__grid_th_resize table-resizable dtr-inline">
                                        <thead class="erp_form__grid_header">
                                            <tr>
                                                <th scope="col" width="35px">
                                                    <div class="erp_form__grid_th_title">Sr.</div>
                                                    <div class="erp_form__grid_th_input">
                                                        <input id="sr_no" readonly type="text"
                                                            class="sr_no form-control erp-form-control-sm">
                                                        <input id="product_id" readonly type="hidden"
                                                            name="pd[0][product_id]" class="product_id form-control erp-form-control-sm">
                                                        <input id="uom_id" readonly type="hidden"
                                                            name="pd[0][uom_id]" class="uom_id form-control erp-form-control-sm">
                                                        <input id="packing_id" readonly type="hidden"
                                                            name="pd[0][packing_id]" class="packing_id form-control erp-form-control-sm">
                                                    </div>
                                                </th>
                                                <th scope="col">
                                                    <div class="erp_form__grid_th_title">
                                                        Barcode
                                                        <button type="button" id="foodRecipeBarcodeHelp"
                                                            class="btn btn-primary btn-sm">
                                                            <i class="la la-barcode"></i>
                                                        </button>
                                                    </div>
                                                    <div class="erp_form__grid_th_input" style="position:relative;display:inline-block;width:100%;">
                                                        <input id="pd_barcode" type="text"
                                                            class="pd_barcode tb_moveIndex form-control erp-form-control-sm"
                                                            autocomplete="off">
                                                     @include('layouts.selectview')
                                                        </div>
                                                </th>
                                                <th scope="col">
                                                    <div class="erp_form__grid_th_title">Product Name</div>
                                                    <div class="erp_form__grid_th_input">
                                                        <input id="product_name" readonly type="text"
                                                            class="product_name form-control erp-form-control-sm">
                                                    </div>
                                                </th>
                                                <th scope="col">
                                                    <div class="erp_form__grid_th_title">UOM</div>
                                                    <div class="erp_form__grid_th_input">
                                                        <select id="pd_uom"
                                                            class="pd_uom tb_moveIndex form-control erp-form-control-sm">
                                                            <option value="">Select</option>
                                                        </select>
                                                    </div>
                                                </th>
                                                <th scope="col">
                                                    <div class="erp_form__grid_th_title">Packing</div>
                                                    <div class="erp_form__grid_th_input">
                                                        <input id="pd_packing" readonly type="text"
                                                            class="pd_packing form-control erp-form-control-sm">
                                                    </div>
                                                </th>
                                                <th scope="col">
                                                    <div class="erp_form__grid_th_title">Qty</div>
                                                    <div class="erp_form__grid_th_input">
                                                        <input id="quantity" type="text"
                                                            class="tblGridCal_qty validNumber validOnlyNumber tb_moveIndex form-control erp-form-control-sm">
                                                    </div>
                                                </th>
                                                <th scope="col" width="48">
                                                    <div class="erp_form__grid_th_title">Action</div>
                                                    <div class="erp_form__grid_th_btn">
                                                        <button type="button" id="addData"
                                                            class="tb_moveIndex tb_moveIndexBtn erp_form__grid_newBtn btn btn-primary btn-sm">
                                                            <i class="la la-plus"></i>
                                                        </button>
                                                    </div>
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody class="erp_form__grid_body">
                                            @if (isset($dtls))
                                                @foreach ($dtls as $dtl)
                                                    <tr>
                                                        <td class="handle"><i class="fa fa-arrows-alt-v handle"></i>
                                                            <input type="text" value="{{ $loop->iteration }}"
                                                                name="pd[{{ $loop->iteration }}][sr_no]"
                                                                class="form-control erp-form-control-sm handle" readonly>
                                                            <input type="hidden"
                                                                name="pd[{{ $loop->iteration }}][product_id]"
                                                                data-id="product_id"
                                                                value="{{ $dtl->product_id }}"
                                                                class="product_id form-control erp-form-control-sm handle"
                                                                readonly>
                                                            <input type="hidden" name="pd[{{ $loop->iteration }}][uom_id]"
                                                                data-id="uom_id"
                                                                value="{{ $dtl->uom_id }}"
                                                                class="uom_id form-control erp-form-control-sm handle"
                                                                readonly>
                                                            <input type="hidden"
                                                                name="pd[{{ $loop->iteration }}][packing_id]"
                                                                data-id="packing_id"
                                                                value="{{ $dtl->packing_id }}"
                                                                class="packing_id form-control erp-form-control-sm handle"
                                                                readonly>
                                                        </td>
                                                        <td><input type="text" data-id="pd_barcode"
                                                                name="pd[{{ $loop->iteration }}][pd_barcode]"
                                                                value="{{ $dtl->legacy_barcode ?? '' }}"
                                                                data-url="{{ action('Common\DataTableController@inlineHelpOpen', 'productHelp') }}"
                                                                class="pd_barcode tb_moveIndex form-control erp-form-control-sm"
                                                                readonly></td>
                                                        <td><input type="text" data-id="product_name"
                                                                name="pd[{{ $loop->iteration }}][product_name]"
                                                                value="{{ $dtl->product_name }}"
                                                                class="product_name form-control erp-form-control-sm" readonly>
                                                        </td>
                                                        <td>
                                                            <select
                                                                class="pd_uom field_readonly tb_moveIndex form-control erp-form-control-sm"
                                                                data-id="pd_uom" name="pd[{{ $loop->iteration }}][pd_uom]">
                                                                <option
                                                                    value="{{ $dtl->uom_id }}">
                                                                    {{ isset($dtl->uom->uom_name) ? $dtl->uom->uom_name : '' }}
                                                                </option>
                                                            </select>
                                                        </td>
                                                        <td><input type="text" data-id="pd_packing"
                                                                name="pd[{{ $loop->iteration }}][pd_packing]"
                                                                value="{{ $dtl->packing_id }}"
                                                                class="pd_packing form-control erp-form-control-sm" readonly>
                                                        </td>
                                                        <td><input type="text" data-id="quantity"
                                                                name="pd[{{ $loop->iteration }}][quantity]"
                                                                value="{{ $dtl->quantity }}"
                                                                class="tblGridCal_qty tb_moveIndex form-control erp-form-control-sm validNumber validOnlyFloatNumber">
                                                        </td>
                                                        <td class="text-center">
                                                            <div class="btn-group btn-group btn-group-sm" role="group">
                                                                <button type="button"
                                                                    class="btn btn-danger gridBtn delData"><i
                                                                        class="la la-trash"></i></button>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            @endif
                                        </tbody>
                                        <tbody class="erp_form__grid_body_total">
                                            <tr>
                                                <td></td>
                                                <td></td>
                                                <td></td>
                                                <td></td>
                                                <td></td>
                                                <td class="total_grid_qty">
                                                    <input value="0.000" readonly type="text" id="total_qty"
                                                        class="form-control erp-form-control-sm validNumber validOnlyFloatNumber">
                                                </td>
                                            </tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                        @include('inventory.food-recipe.addon-grid')
                        <div class="row form-group-block">
                            <label class="col-lg-2 erp-col-form-label">Notes:</label>
                            <div class="col-lg-10">
                                <textarea type="text" rows="2" maxlength="100" name="formulation_remarks"
                                    class="moveIndex form-control erp-form-control-sm">{{ isset($remarks) ? $remarks : '' }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </form>
        <!--end::Form-->
    @endpermission
@endsection
@section('pageJS')
    <script src="/assets/js/pages/crud/forms/widgets/bootstrap-datepicker.js" type="text/javascript"></script>
@endsection

@section('customJS')

    <script src="{{ asset('js/pages/js/table-calculations-new.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/food-recipe.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/table-calculations.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/table-calculations-new.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/open-modal.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/jquery-ui.js') }}"></script>

    <script>
        function updateFoodIdReadonly() {
            $('#food_id').prop('readonly', false);
        }

        $(document).ready(function() {
            updateFoodIdReadonly();
            updateRecipeTarget();
        });

        function updateRecipeTarget() {
            var isAddon = $('#recipe_type').val() === 'addon';
            $('#recipe_target_label').html((isAddon ? 'Recipe for Add-on:' : 'Recipe for Food:') + '<span class="required">*</span>');
            $('#food_id').attr('data-url', isAddon
                ? "{{ action('Common\\DataTableController@inlineHelpOpen', 'AddOnRecipeHelp') }}"
                : "{{ action('Common\\DataTableController@inlineHelpOpen', 'FoodRecipeHelp') }}");
            updateFoodIdReadonly();
        }

        $(document).on('change', '#recipe_type', function() {
            $('#food_id, #food_name').val('');
            $('#food_id').prop('readonly', false);
            updateRecipeTarget();
        });

        $(document).on('click', '#btn-minus-selected-data', function(e) {
            e.preventDefault();
            $('#food_id').val('').prop('readonly', false);
            $('#food_name').val('');
            $('#food_id').focus();
        });

        $(document).on('input', '#food_id', function() {
            $('#food_name').val('');
        });

        $(document).on('click', '#getFoodDetailData', function(e) {
            validate = true
            var food_id = $('#food_id').val();
            if (valueEmpty(food_id)) {
                toastr.error('Please Select Food First');
                validate = false;
                return false;
            }
            if (validate) {
                var disabledElement = $('table.erp_form__grid');
                var url = '/food-recipes/get-food-detail';
                var formData = {
                    food_id: food_id,
                };
                $.ajax({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    },
                    type: 'POST',
                    url: url,
                    data: formData,
                    beforeSend: function() {
                        disabledElement.addClass('pointerEventsNone');
                    },
                    success: function(response) {
                        if (response.status == 'success') {
                            if (!$('input[name="duplicate_from"]').length) {
                                $('tbody.erp_form__grid_body').html('');
                            }
                            toastr.success(response.message);
                        } else {
                            toastr.error(response.message);
                        }
                        disabledElement.removeClass('pointerEventsNone');
                    },
                    error: function(xhr, response) {
                        disabledElement.removeClass('pointerEventsNone');
                        toastr.error('Something went wrong!');
                    }
                });
            }
        });

        function funcAfterAddRow() {

        }
        var formcase = '{{ $case }}';

        $(document).on('click', '#addData', function(e) {
            var quantity = $('#quantity').val();
            var quantityTrimmed = quantity ? quantity.trim() : '';
            var productId = $('#product_id').val();
            var productName = $('#product_name').val();
            var pdBarcode = $('#pd_barcode').val();

            if ((!quantityTrimmed || quantityTrimmed === '') &&
                (!productId || productId === '') &&
                (!productName || productName.trim() === '') &&
                (!pdBarcode || pdBarcode.trim() === '')) {
                return true;
            }

            if (!productId || !productName || productName.trim() === '') {
                toastr.error('Please select a product first');
                $('#pd_barcode').focus();
                e.stopImmediatePropagation();
                e.preventDefault();
                return false;
            }

            if (!quantityTrimmed || quantityTrimmed === '') {
                toastr.error('Please enter quantity for the item');
                $('#quantity').focus();
                e.stopImmediatePropagation();
                e.preventDefault();
                return false;
            }

            var quantityNum = parseFloat(quantityTrimmed);
            if (isNaN(quantityNum) || quantityNum <= 0) {
                toastr.error('Quantity must be greater than 0');
                $('#quantity').focus();
                $('#quantity').select();
                e.stopImmediatePropagation();
                e.preventDefault();
                return false;
            }
        });
    </script>

    <script>
        window.foodRecipeIngredientSearchUrl = "{{ url('/food-recipes/ingredient-search') }}";
        var productHelpUrl = "{{ url('/common/inline-help/productHelp') }}";
        var arr_text_Field = [
            {
                'id': 'pd_barcode',
                'fieldClass': 'pd_barcode tb_moveIndex',
                'require': true,
                'readonly': true
            },
            {
                'id': 'product_name',
                'fieldClass': 'product_name',
                'message': 'Enter Product Detail',
                'require': true,
                'readonly': true
            },
            {
                'id': 'pd_uom',
                'fieldClass': 'pd_uom field_readonly',
                'type': 'select'
            },
            {
                'id': 'pd_packing',
                'fieldClass': 'pd_packing',
                'readonly': true
            },
            {
                'id': 'quantity',
                'fieldClass': 'tblGridCal_qty validNumber validOnlyNumber tb_moveIndex',
                'require': true,
                'message': 'Please enter quantity for the item'
            },
        ];
        var arr_hidden_field = ['product_id', 'uom_id', 'packing_id'];
    </script>
    <script src="{{ asset('js/pages/js/add-row-repeated_new.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/purchase/barcode-get-detail.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/open-inline-help.js') }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/food-recipe-addons.js') }}?v={{ filemtime(public_path('js/pages/js/food-recipe-addons.js')) }}"></script>
    <script src="{{ asset('js/pages/js/food-recipe-main-search.js') }}?v={{ filemtime(public_path('js/pages/js/food-recipe-main-search.js')) }}"></script>
@endsection
