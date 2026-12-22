@extends('layouts.pattern_listing')
@section('title', $data['title'] . ' listing')

@section('pageCSS')
    <style>
        .search-icon-bg {
            background-color: #b3b8bf;
            color: #fff !important;
            /* White icon color */
            border-radius: 4px;
            /* Optional: Rounded corners */
            padding: 5px;
            /* Optional: Add padding for better spacing */
        }

        .search-icon-bg i {
            color: #fff !important;
        }

        .dropdown-menu>li:hover {
            background-color: #EBEDF1;
        }

        .color-white {
            color: #fff !important;
        }

        .color-white:hover {
            border: 1px solid #fff;
            padding: 1px;
            color: #101740 !important;
        }

        th[data-field="stock"]>span,
        td[data-field="stock"]>span {
            text-align: right;
        }

        .backgroud_img {
            background: url(/assets/media/illustrations/2.png);
            background-repeat: no-repeat;
            background-position: 50% 100%;
            background-size: 40%;
        }

        #ajax_data>table {
            overflow: auto;
        }

        thead.kt-datatable__head>tr>th {
            background: #F6FAFF !important;
        }

        thead.kt-datatable__head>tr>th:last-child {
            /* background: #ffb822 !important; */
            position: sticky;
            right: 0;
        }

        thead.kt-datatable__head>tr>th:last-child>span {
            text-align: center !important;
        }

        tbody.kt-datatable__body>tr>td:last-child {
            /* background: #838383 !important; */
            position: sticky;
            right: 0;
        }

        tbody.kt-datatable__body>tr>td:last-child>span {
            text-align: center !important;
        }

        .mlr {
            margin: 0 5px;
        }
    </style>
@endsection
@section('content')
    @php
        $view = $data['menu_dtl_id'] . '-view';
        $create = $data['menu_dtl_id'] . '-create';
        $edit = $data['menu_dtl_id'] . '-edit';
        $del = $data['menu_dtl_id'] . '-delete';
        $print = $data['menu_dtl_id'] . '-print';
        $changePass = $data['menu_dtl_id'] . '-change_password';
        $complete_module = $data['menu_dtl_id'] . '-complete_module';
        $close_module = $data['menu_dtl_id'] . '-close_module';
        $un_post_module = $data['menu_dtl_id'] . '-un_post_module';
        $post_module = $data['menu_dtl_id'] . '-post';
        $cancel_module = $data['menu_dtl_id'] . '-cancel';

        //  dd($data['has_staging']);

        // dd($changePass);
    @endphp
    <script>
        var dataFields = {
            @foreach ($data['table_columns'] as $key => $obj)
                "{{ $key }}": {
                    'title': "{{ $obj['title'] }}",
                    'type': "{{ $obj['type'] }}",
                },
            @endforeach
        };
    </script>
    <script>
        var btnEditView = false;
        var btnDuplicateRecipeView = false;
        var btnDelView = false;
        var btnPrintView = false;
        var btnCompleteAuditView = false;
        var btnCloseAuditView = false;
        var btnunpostAuditView = false;
        var btnpostView = false;
        var btnUnpostView = false;
        var btnCancelView = false;
        var pathAction = '{{ $data['form-action'] }}'
        var table_id = '{{ $data['table_id'] }}'
        var casetype = '{{ $data['case'] }}'
        var casetype = '{{ $data['case'] }}'
        var has_staging = '{{ $data['has_staging'] }}'
    </script>
    @permission($edit)
        <script>
            var btnEditView = true;
        </script>
    @endpermission
    @permission('341-create')
        <script>var btnDuplicateRecipeView = true;</script>
    @endpermission
    @permission($del)
        <script>
            var btnDelView = true;
        </script>
    @endpermission
    @permission($print)
        <script>
            var btnPrintView = true;
        </script>
    @endpermission

    @permission($complete_module)
        <script>
            var btnCompleteAuditView = true;
        </script>
    @endpermission

    @permission($close_module)
        <script>
            var btnCloseAuditView = true;
        </script>
    @endpermission

    @permission($un_post_module)
        <script>
            var btnunpostAuditView = true;
        </script>
    @endpermission

    @permission($post_module)
        <script>
            var btnpostView = true;
        </script>
    @endpermission
    @permission($un_post_module)
        <script>
            var btnUnpostView = true;
        </script>
    @endpermission
    @permission($cancel_module)
        <script>
            var btnCancelView = true;
        </script>
    @endpermission
    @permission($view)
        <!-- begin:: Content -->
        <div class="kt-container  kt-container--fluid  kt-grid__item kt-grid__item--fluid backgroud_img">
            <div class="kt-portlet kt-portlet--mobile" style="margin-bottom: 0px;">
                <div class="kt-portlet__body">
                    <!--begin: Search Form -->
                    <div class="row">
                        <div class="col-md-3">
                            <h5 class="kt-portlet__head-title">
                                {{ $data['title'] }}
                            </h5>
                        </div>
                        <div class="col-md-3">
                            <div class="kt-input-icon kt-input-icon--left">
                                <input type="text" class="form-control form-control-sm" placeholder="Search..."
                                    id="generalSearch" autofocus autocomplete="off">
                                <span class="kt-input-icon__icon kt-input-icon__icon--left search-icon-bg">
                                    <span><i class="la la-search"></i></span>
                                </span>
                            </div>
                        </div>
                        <div class="col-md-6 text-right">
                            @permission($create)
                                <a href="{{ $data['create-form'] }}" id="btn-create"
                                    class="btn-create btn btn-success btn-elevate btn-sm btn-icon-sm mr-4">
                                    <i class="la la-plus"></i>
                                </a>
                            @endpermission
                            @if(strcasecmp($data['case'], 'Employee-Attendance') === 0)
                                @permission('85-edit')
                                <button type="button" class="btn btn-bold btn-label-brand btn-sm" id="attendance_settings_button" title="Attendance settings" aria-label="Attendance settings">
                                    <i class="fa fa-cog"></i>
                                </button>
                                @endpermission
                            @endif
                            <button type="button"
                                data-url="{{ action('Common\ListingController@openListingUserFilterModal', $data['case']) }}"
                                class="btn btn-bold btn-label-brand btn-sm" data-toggle="modal" id="listing_user_filter"
                                data-target="#kt_modal_1">
                                <i class="fa fa-filter"></i>
                            </button>
                            <form method="get" name="getRecordsByDateFilter" class="form-group d-inline-block">
                                @if(strcasecmp($data['case'], 'Employee-Attendance-DTL') === 0 && isset($data['branches']))
                                    <div class="form-group d-inline-block mr-2" style="margin-bottom: 0;">
                                        <select class="form-control form-control-sm" name="filter_branch_id" id="filter_branch_id" style="width: 170px; display: inline-block; vertical-align: middle;">
                                            @foreach($data['branches'] as $br)
                                                <option value="{{ $br->branch_id }}" {{ (auth()->user()->branch_id == $br->branch_id) ? 'selected' : '' }}>
                                                    {{ $br->branch_name }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <div class="form-group d-inline-block">
                                    <select class="form-select btn btn-md btn-default" name="radioDate" id="date_filter_select"
                                        style="padding: 0.545rem 0.75rem;">
                                        <option value="all">All</option>
                                        <option value="today" selected>Today</option>
                                        <option value="yesterday">Yesterday</option>
                                        <option value="last_7_days">Last 7 Days</option>
                                        <option value="last_30_days">Last 30 Days</option>
                                        <option value="custom_date">Custom Date</option>
                                    </select>
                                </div>
                                <input type="hidden" class="form-control erp-form-control-sm kt_datepicker_bcs" format="dd-mm-yyyy" value="{{isset($from_date)?$from_date:""}}" id="from_date" name="from" autocomplete="off">
                                <input type="hidden" class="form-control erp-form-control-sm kt_datepicker_bcs" value="{{isset($to_date)?$to_date:""}}" id="to_date" name="to" autocomplete="off">
                                <div class="btn-group btn-group-md" role="group"
                                    aria-label="Button group with nested dropdown">
                                    <button type="submit" class="btn btn-md btn-default" id="getRecordsByDateFilter">
                                        <i class="la la-th-list"></i>Filter</button>
                                    {{-- <button type="button" class="btn btn-sm btn-primary" onclick="window.location.href=window.location.href">Reset Filter</button> --}}
                                </div>
                            </form>
                            <div class="dropdown dropdown-inline">
                                <button type="button" class="btn btn-default btn-md " data-toggle="dropdown"
                                    aria-haspopup="true" aria-expanded="false">
                                    <i class="la la-download"></i> Export
                                </button>
                                <ul class="dropdown-menu dropdown-menu-right checkbox-menu allow-focus listing_dropdown"
                                    aria-labelledby="dropdownMenu1">
                                    <li>
                                        <a href="javascript:void(0);" id="export_csv" class="export-option">
                                            <img src="{{ asset('assets/images/excel.svg') }}" alt="CSV"
                                                style="width: 16px; height: 16px;" class="mr-2"> CSV
                                        </a>
                                    </li>
                                    <li>
                                        <a href="javascript:void(0);" id="export_pdf" class="export-option">
                                            <img src="{{ asset('assets/images/pdf.svg') }}" alt="CSV"
                                                style="width: 16px; height: 16px;" class="mr-2"> PDF
                                        </a>
                                    </li>
                                    <li>
                                        <button type="button"
                                            data-url="{{ action('Common\ListingController@openListingDownloads', $data['case']) }}"
                                            class="btn btn-default btn-sm" data-toggle="modal" id="listing_user_downloads"
                                            data-target="#kt_modal_1">
                                            View Downloads
                                        </button>
                                    </li>
                                </ul>
                            </div>

                            <div class="dropdown dropdown-inline">
                                <div class="col-lg-8" id="custom_date_div">
                                    <div class="erp-selectDateRange">
                                        <div class="input-daterange input-group kt_datepicker_5">
                                              <div class="input-group-append">
                                                <span class="input-group-text erp-form-control-sm">From</span>
                                            </div>
                                            <input type="text" class="form-control erp-form-control-sm kt_datepicker_bcs" format="dd-mm-yyyy" value="{{isset($from_date)?$from_date:""}}" id="from_d" name="from_d" autocomplete="off">
                                            <div class="input-group-append">
                                                <span class="input-group-text erp-form-control-sm">To</span>
                                            </div>
                                            <input type="text" class="form-control erp-form-control-sm kt_datepicker_bcs" value="{{isset($to_date)?$to_date:""}}" id="to_d" name="to_d" autocomplete="off">
                                        </div>
                                    </div>
                                </div>
                                <button type="button" class="btn btn-default btn-md" data-toggle="dropdown"
                                    aria-haspopup="true" aria-expanded="false">
                                    <i class="la la-table"></i> Columns
                                </button>
                                <ul class="dropdown-menu dropdown-menu-right checkbox-menu allow-focus listing_dropdown"
                                    aria-labelledby="dropdownMenu1">
                                    @foreach ($data['table_columns'] as $key => $heading)
                                        <li>
                                            <label>
                                                <input value="{{ $key }}" type="checkbox" checked>
                                                {{ $heading['title'] }}
                                            </label>
                                        </li>
                                    @endforeach
                                    {{-- <li >
                                    <label>
                                        <input value="actions" type="checkbox" checked> Actions
                                    </label>
                                </li> --}}
                                </ul>
                            </div>
                        </div>
                    </div>
                    <!--end: Search Form -->
                </div>
            </div>

            {{-- @include('partial_script.date_filter_listing') --}}

            @if (
                $data['case'] == 'pv' ||
                    $data['case'] == 'cpv' ||
                    $data['case'] == 'crv' ||
                    $data['case'] == 'pve' ||
                    $data['case'] == 'lv' ||
                    $data['case'] == 'jv' ||
                    $data['case'] == 'brpv' ||
                    $data['case'] == 'brrv' ||
                    $data['case'] == 'ipv' ||
                    $data['case'] == 'irv' ||
                    $data['case'] == 'rv' ||
                    $data['case'] == 'obv' ||
                    $data['case'] == 'product-discount-setup')
                {{-- @include('partial_script.custom_filter_listing') --}}
            @endif

            <div class="kt-portlet__body kt-portlet__body--fit">
                <!--begin: Datatable -->
                <style>
                    .kt-datatable>.kt-datatable__table {
                        /* max-height: 500px !important; */
                    }

                    /* .portlet__body--fit {
                            height: 100vh;
                            display: flex;
                            flex-direction: column;
                        }

                        .kt-datatable {
                            flex-grow: 1;
                            overflow: auto;
                        } */
                    .ps>.ps__rail-x {
                        height: 10px !important;
                    }

                    .ps>.ps__rail-x:hover,
                    .ps>.ps__rail-x:focus {
                        height: 10px !important;
                    }

                    .kt-datatable .ps>.ps__rail-y>.ps__thumb-y:hover,
                    .kt-datatable .ps>.ps__rail-y>.ps__thumb-y:focus,
                    .kt-datatable .ps>.ps__rail-x>.ps__thumb-x:hover,
                    .kt-datatable .ps>.ps__rail-x>.ps__thumb-x:focus {
                        background: #737272 !important;
                    }

                    .kt-datatable .ps>.ps__rail-y>.ps__thumb-y,
                    .kt-datatable .ps>.ps__rail-x>.ps__thumb-x {
                        background: #737272 !important;
                    }

                    .ps>.ps__rail-x>.ps__thumb-x:hover,
                    .ps>.ps__rail-x>.ps__thumb-x:focus {
                        background: #737272 !important;
                        ;
                        height: 10px !important;
                    }

                    .ps>.ps__rail-x>.ps__thumb-x {
                        height: 10px !important;
                    }

                    .ps>.ps__rail-y {
                        width: 10px !important;
                    }

                    .ps>.ps__rail-y:hover,
                    .ps>.ps__rail-y:focus {
                        width: 10px !important;
                    }

                    .ps>.ps__rail-y>.ps__thumb-y:hover,
                    .ps>.ps__rail-y>.ps__thumb-y:focus {
                        width: 10px !important;
                    }

                    .ps>.ps__rail-y>.ps__thumb-y {
                        width: 10px !important;
                    }

                    .kt-datatable.kt-datatable--default>.kt-datatable__pager {
                        padding: 10px 25px !important;
                    }

                    .kt-datatable__head body {
                        line-height: 1.2;
                    }
                </style>
                <div class="kt-datatable ajax_data_table listing_data_table" style="height:100%"
                    data-url="{{ $data['data_url'] }}" id="dynamic_ajax_data"></div>
                <!--end: Datatable -->

                @if (in_array($data['case'], ['purchase-order', 'grn', 'purchase-return', 'pv']))
                    <div style="background: #50cd89;padding: 0 10px;color: #fff;font-weight: 400;font-size: 18px;"> Total
                        Amount: <span class="grn_total_amount">0</span></div>
                @endif
            </div>

        </div>
        <!-- end:: Content -->
    @endpermission {{-- end view permission --}}
@endsection
@section('pageJS')

@endsection

@section('customJS')
    <script src="https://js.pusher.com/7.2/pusher.min.js"></script>
    <script src="{{ asset('js/pages/listing/data-listing.js?v=').time() }}" type="text/javascript"></script>
    <script src="{{ asset('js/pages/js/data-delete.js') }}" type="text/javascript"></script>
    <div class="modal fade" id="kt_modal_1" tabindex="-1" role="dialog" aria-labelledby="exampleModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-md" role="document">
            <div class="modal-content">
                <div class="kt-spinner kt-spinner--lg kt-spinner--success kt-spinner-center"> <span>loading..</span></div>
            </div>
        </div>
    </div>
    @if(strcasecmp($data['case'], 'Employee-Attendance') === 0)
        <div class="modal fade" id="attendance_settings_modal" tabindex="-1" role="dialog" aria-labelledby="attendanceSettingsTitle" aria-hidden="true">
            <div class="modal-dialog modal-md" role="document"><div class="modal-content"></div></div>
        </div>
    @endif
    @if(strcasecmp($data['case'], 'Employee-Attendance-DTL') === 0)
        <div class="modal fade" id="edit_attendance_dtl_modal" tabindex="-1" role="dialog" aria-labelledby="editAttendanceDtlTitle" aria-hidden="true">
            <div class="modal-dialog modal-md" role="document">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editAttendanceDtlTitle">Edit Attendance Record</h5>
                        <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <form id="form_edit_attendance_dtl">
                        @csrf
                        <div class="modal-body">
                            <input type="hidden" name="dtl_id" id="edit_dtl_id">
                            <div class="form-group row">
                                <label class="col-form-label col-lg-4 col-sm-12">Employee</label>
                                <div class="col-lg-8 col-sm-12">
                                    <input type="text" id="edit_dtl_employee_name" class="form-control erp-form-control-sm" readonly>
                                </div>
                            </div>
                            <div class="form-group row">
                                <label class="col-form-label col-lg-4 col-sm-12">Type <span class="text-danger">*</span></label>
                                <div class="col-lg-8 col-sm-12">
                                    <select class="form-control erp-form-control-sm" name="type" id="edit_dtl_type" required>
                                        <option value="app">app</option>
                                        <option value="web">web</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group row">
                                <label class="col-form-label col-lg-4 col-sm-12">Punch Type</label>
                                <div class="col-lg-8 col-sm-12">
                                    <select class="form-control erp-form-control-sm" name="attendance_type" id="edit_dtl_attendance_type">
                                        <option value="check_in">check_in</option>
                                        <option value="check_out">check_out</option>
                                    </select>
                                </div>
                            </div>
                            <div class="form-group row">
                                <label class="col-form-label col-lg-4 col-sm-12">Date & Time <span class="text-danger">*</span></label>
                                <div class="col-lg-8 col-sm-12">
                                    <input type="text" name="attendance_time" id="edit_dtl_time" class="form-control erp-form-control-sm" placeholder="YYYY-MM-DD HH:MM:SS" required autocomplete="off">
                                    <span class="form-text text-muted">Format: YYYY-MM-DD HH:MM:SS (e.g. 2026-11-30 09:04:09)</span>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-success btn-sm" id="btn_save_attendance_dtl">Update Record</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
    <script>
        // alert('cccccccccccccc');

        // Pusher.logToConsole = true;
        // var pusher = new Pusher('cd64b71c5c904100352c', {
        // cluster: 'mt1',
        // // forceTLS: true,
        // //   enabledTransports: ['ws', 'wss', 'xhr_streaming', 'xhr_polling']
        // enabledTransports: ['ws', 'wss']
        // });

        // var channel = pusher.subscribe('my-channel');
        // channel.bind('my-event', function(data) {
        //     // if(data.message =='unpaid'){
        //         window.location.reload();
        //             alert('Event received!');
        //     // }
        //     console.log('vvvvvvvvvvvvvvvv',data,data.message);

        // });





        var userId = @json(Auth::user()->id);


        $('#from_d').on('change', function() {
            var selectedDate = $(this).val();
            $('#from_date').val(selectedDate);
        });

         $('#to_d').on('change', function() {
            var selectedDate = $(this).val();
            $('#to_date').val(selectedDate);
        });

        var arrows;
        if (KTUtil.isRTL()) {
            arrows = {
                leftArrow: '<i class="la la-angle-right"></i>',
                rightArrow: '<i class="la la-angle-left"></i>'
            }
        } else {
            arrows = {
                leftArrow: '<i class="la la-angle-left"></i>',
                rightArrow: '<i class="la la-angle-right"></i>'
            }
        }
        $('.kt_datepicker_bcs').datepicker({
            rtl: KTUtil.isRTL(),
            todayBtn: "linked",
            autoclose: true,
            format: "dd-mm-yyyy",
            todayHighlight: true,
            templates: arrows
        });

        function toggleCustomDateDiv() {
            var val = $('#date_filter_select').val();

            if (val == 'custom_date') {
                $('#custom_date_div').show();
            } else {
                $('#custom_date_div').hide();
            }
        }

        // 1. Run the logic when the document is ready (on page load)
        $(document).ready(function() {
            toggleCustomDateDiv();
        });

        // 2. Run the logic on change (as you already have)
        $(document).on('change', '#date_filter_select', toggleCustomDateDiv);

        $(document).on('change', '#date_filter_select', function() {
            $('#custom_date_div').hide();
            val = $(this).val();

            // console.log(val)
            if(val == 'custom_date'){
                $('#custom_date_div').show();

            }else{
                 $('#custom_date_div').hide();

            }
        });

        $('#listing_user_filter').on('click', function(e) {
            var data_url = $(this).attr('data-url');
            $('#kt_modal_1').modal('show').find('.modal-content').load(data_url);
        });
        $('#attendance_settings_button').on('click', function () {
            var $modal = $('#attendance_settings_modal');
            $modal.modal('show').find('.modal-content').html('<div class="modal-body text-center">Loading attendance settings...</div>')
                .load('/Employee-Attendance/settings');
        });
        $(document).on('submit', '#attendance_settings_form', function (e) {
            e.preventDefault();
            var $form = $(this);
            $.ajax({
                url: '/Employee-Attendance/settings', type: 'POST', data: $form.serialize(),
                headers: {'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')},
                success: function (response) {
                    toastr.success(response.message || 'Attendance settings saved.');
                    $('#attendance_settings_modal').modal('hide');
                },
                error: function (xhr) {
                    toastr.error(xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Unable to save attendance settings.');
                }
            });
        });
        $('#listing_user_downloads').on('click', function(e) {
            var data_url = $(this).attr('data-url');
            $('#kt_modal_1').modal('show').find('.modal-content').load(data_url);
        });

        $(document).on('click', '.generateTags', function() {

            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            // console.log(formData);
            var url = '/grn/grn-price-tag';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        var url = '/barcode-labels/multi-barcode-labels/form';
                        var win = window.open(url, "generateBarcodeTags");
                    }
                },
                error: function(response, status) {}
            });
        });
        $(document).on('click', '.Adjustment', function() {

            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/stock-audit/adjustment/adjustment';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        var url = '/stock-audit/stock-audit-adjustment/form/' + data_id;
                        var win = window.open(url);
                    }
                },
                error: function(response, status) {}
            });
        });
        $(document).on('click', '.AuditClose', function() {

            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/stock-audit/AuditClose/AuditClose';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Audit Successfully Close");
                    }
                },
                error: function(response, status) {}
            });
        });

        $(document).on('click', '.AuditSuspend', function() {

            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/stock-audit/AuditSuspend/AuditSuspend';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Audit Successfully Suspended");
                    }
                },
                error: function(response, status) {}
            });
        });

        $(document).on('click', '.AuditComplete', function() {

            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/stock-audit/AuditComplete/AuditComplete';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Audit Successfully Completed");
                    }
                },
                error: function(response, status) {}
            });
        });

        $(document).on('click', '.UnPost', function() {
            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/stock-audit/UnPost/UnPost';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Audit Successfully Un-Posted.");
                    }
                },
                error: function(response, status) {}
            });
        });

        $(document).on('click', '.UnPosted', function() {
            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/accounts/pve/UnPosted';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Successfully Un-Posted.");
                    }
                },
                error: function(response, status) {}
            });
        });

        $(document).on('click', '.Posted', function() {
            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            var url = '/accounts/pve/Posted';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        alert("Successfully Posted.");
                    }
                },
                error: function(response, status) {}
            });
        });
    </script>

    <script>
        $(document).on('click', '.generatePrice', function() {
            var formData = {};
            formData.data = [];
            var data_id = $(this).attr('data-id');
            formData.data.push(data_id);
            // console.log(formData);
            var url = '/grn/update-product-price';
            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                type: "POST",
                url: url,
                dataType: 'json',
                data: formData,
                success: function(response, data) {
                    if (response) {
                        var url = '/change-rate/form';
                        var win = window.open(url, "updatePrice");
                    }
                },
                error: function(response, status) {}
            });
        })
    </script>

    @if(strcasecmp($data['case'], 'Employee-Attendance-DTL') === 0)
    <script>
        $(document).on('click', '.btn-edit-attendance-dtl', function(e) {
            e.preventDefault();
            var id = $(this).attr('data-id');
            var $modal = $('#edit_attendance_dtl_modal');

            $.ajax({
                url: '/Employee-Attendance-DTL/edit-modal/' + id,
                type: 'GET',
                dataType: 'json',
                beforeSend: function() {
                    $('#btn_save_attendance_dtl').prop('disabled', true);
                },
                success: function(response) {
                    $('#btn_save_attendance_dtl').prop('disabled', false);
                    if (response.status === 'success' && response.data) {
                        var d = response.data;
                        $('#edit_dtl_id').val(d.id);
                        $('#edit_dtl_employee_name').val((d.employee_name ? d.employee_name + ' (' + d.emp_id + ')' : d.emp_id));
                        $('#edit_dtl_type').val(d.type || 'app');
                        if (d.attendance_type) {
                            var normType = String(d.attendance_type).toLowerCase().replace('-', '_');
                            $('#edit_dtl_attendance_type').val(normType);
                        }
                        $('#edit_dtl_time').val(d.attendance_time || '');
                        $modal.modal('show');
                    } else {
                        toastr.error(response.message || 'Error loading record.');
                    }
                },
                error: function(xhr) {
                    $('#btn_save_attendance_dtl').prop('disabled', false);
                    var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Unable to load record.';
                    toastr.error(msg);
                }
            });
        });

        $('#form_edit_attendance_dtl').on('submit', function(e) {
            e.preventDefault();
            var id = $('#edit_dtl_id').val();
            if (!id) {
                toastr.error('Record ID missing.');
                return;
            }

            var formData = $(this).serialize();
            var $submitBtn = $('#btn_save_attendance_dtl');
            $submitBtn.prop('disabled', true).text('Updating...');

            $.ajax({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                },
                url: '/Employee-Attendance-DTL/update/' + id,
                type: 'POST',
                data: formData,
                dataType: 'json',
                success: function(response) {
                    $submitBtn.prop('disabled', false).text('Update Record');
                    if (response.status === 'success' || response.success === true) {
                        toastr.success(response.message || 'Record updated successfully.');
                        $('#edit_attendance_dtl_modal').modal('hide');
                        // Reload listing table via KTDatatable or trigger date filter submit
                        var $datatable = $('.kt-datatable');
                        if ($datatable.length && typeof $datatable.KTDatatable === 'function') {
                            $datatable.KTDatatable().reload();
                        } else {
                            $('form[name="getRecordsByDateFilter"]').trigger('submit');
                        }
                    } else {
                        toastr.error(response.message || 'Update failed.');
                    }
                },
                error: function(xhr) {
                    $submitBtn.prop('disabled', false).text('Update Record');
                    var msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Error updating record.';
                    toastr.error(msg);
                }
            });
        });
    </script>
    @endif
@endsection
