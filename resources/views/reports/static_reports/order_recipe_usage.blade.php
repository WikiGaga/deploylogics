@extends('layouts.report')
@section('title', 'Order Recipe Usage by Product')

@section('pageCSS')
    <style>
        @media print {
            thead { display: table-header-group; }
            tfoot { display: table-footer-group; }
        }
    </style>
@endsection

@section('content')
    @php
        $data = Session::get('data', []);
        $product = \Illuminate\Support\Facades\DB::table('TBL_PURC_PRODUCT')
            ->where('PRODUCT_ID', $data['product'] ?? 0)
            ->where('BUSINESS_ID', auth()->user()->business_id)
            ->where('COMPANY_ID', auth()->user()->company_id)
            ->first();
        $usageRows = app(\App\Services\OrderRecipeUsageReport::class)->rows(
            (int) ($data['product'] ?? 0),
            (array) ($data['branch_ids'] ?? []),
            (string) ($data['from_date'] ?? ''),
            (string) ($data['to_date'] ?? '')
        );
        $totalUsed = array_sum(array_column($usageRows, 'quantity_used'));
        $orderCount = count(array_unique(array_column($usageRows, 'order_id')));
        $selectedBranches = \App\Models\TblSoftBranch::whereIn('branch_id', (array) ($data['branch_ids'] ?? []))->get();
    @endphp

    <div class="kt-portlet" id="kt_portlet_table">
        <div class="kt-portlet__head">
            <div class="kt-invoice__brand">
                <h3 class="kt-invoice__title">{{ $data['page_title'] ?? 'Order Recipe Usage by Product' }}</h3>
                <h6 class="kt-invoice__criteria">
                    <span class="text-warning">Product:</span>
                    <span class="text-primary">{{ $product->product_name ?? ('Product #' . ($data['product'] ?? '')) }}</span>
                </h6>
                <h6 class="kt-invoice__criteria">
                    <span class="text-warning">Date:</span>
                    <span class="text-primary">{{ date('d-m-Y', strtotime($data['from_date'] ?? 'now')) }} to {{ date('d-m-Y', strtotime($data['to_date'] ?? 'now')) }}</span>
                </h6>
                <h6 class="kt-invoice__criteria">
                    <span class="text-warning">Branches:</span>
                    @foreach($selectedBranches as $branch)
                        <span class="text-primary">{{ $branch->branch_name }}</span>@if(!$loop->last), @endif
                    @endforeach
                </h6>
            </div>
            @include('reports.template.branding')
        </div>

        <div class="kt-portlet__body">
            <div class="row mb-3">
                <div class="col-md-6"><strong>Orders:</strong> {{ $orderCount }}</div>
                <div class="col-md-6 text-md-right"><strong>Total Quantity Used:</strong> {{ number_format((float) $totalUsed, 4) }}</div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-sm">
                    <thead>
                        <tr class="text-center">
                            <th>Order Date</th>
                            <th>Order Number</th>
                            <th>Branch</th>
                            <th>Recipe Source</th>
                            <th>Source Name</th>
                            <th>Quantity Used</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($usageRows as $row)
                            <tr>
                                <td>{{ $row['order_date'] ? date('d-m-Y', strtotime($row['order_date'])) : '' }}</td>
                                <td>{{ $row['order_number'] ?: $row['order_id'] }}</td>
                                <td>{{ $row['branch_name'] }}</td>
                                <td>{{ $row['source_label'] }}</td>
                                <td>{{ $row['source_name'] }}</td>
                                <td class="text-right">{{ number_format((float) $row['quantity_used'], 4) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center">No recipe usage found for the selected product and filters.</td></tr>
                        @endforelse
                    </tbody>
                    @if(count($usageRows))
                        <tfoot>
                            <tr>
                                <th colspan="5" class="text-right">Total</th>
                                <th class="text-right">{{ number_format((float) $totalUsed, 4) }}</th>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>
    </div>
@endsection
