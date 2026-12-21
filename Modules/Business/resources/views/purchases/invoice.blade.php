@extends('business::layouts.blank')

@section('title')
    {{ __('Invoice') }}
@endsection

@section('main_content')
<style>
    body { background-color: #f9f9f9; }
    .pos-invoice {
        width: 380px;
        margin: 20px auto;
        background: #fff;
        padding: 20px;
        font-family: 'Inter', sans-serif;
        color: #000;
        font-size: 13px;
        box-shadow: 0 0 10px rgba(0,0,0,0.1);
    }
    .pos-invoice p { margin: 0; line-height: 1.6; font-size: 12px; }
    .pos-invoice .title { text-align: center; font-weight: bold; font-size: 18px; margin-bottom: 20px; text-transform: uppercase; text-decoration: underline; letter-spacing: 1px; }
    .pos-header { display: flex; justify-content: space-between; margin-bottom: 15px; }
    .pos-header > div { width: 50%; }
    .pos-header .right { text-align: right; }
    .pos-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    .pos-table th, .pos-table td { padding: 5px 0; text-align: right; font-size: 11px; }
    .pos-table th:first-child, .pos-table td:first-child { text-align: left; width: 10%; }
    .pos-table th:nth-child(2), .pos-table td:nth-child(2) { text-align: left; width: 30%; }
    .pos-table th { border-top: 1px dashed #000; border-bottom: 1px dashed #000; font-weight: bold; }
    .pos-table td { border-bottom: none; }
    .pos-table tbody tr.border-bottom td { border-bottom: 1px dashed #000; padding-bottom: 8px; }
    .pos-totals { display: flex; justify-content: space-between; margin-bottom: 3px; font-size: 11px; }
    .pos-totals .label { text-align: left; width: 60%; }
    .pos-totals .value { text-align: right; width: 40%; }
    .pos-footer { margin-top: 25px; text-align: center; font-size: 11px; }
    .payment-type { display: inline-block; position: absolute; left: 0; font-size: 11px;}
    
    @media print {
        body { background-color: #fff; margin: 0; padding: 0; }
        .pos-invoice { width: 100%; margin: 0; padding: 0; box-shadow: none; border: none; max-width: 100%; }
    }
</style>

<div class="pos-invoice">
    @if(get_business_option('business-settings')['invoice_logo'] ?? '')
        <div style="text-align: center; margin-bottom: 15px;">
            <img src="{{ asset(get_business_option('business-settings')['invoice_logo']) }}" alt="Logo" style="max-height: 60px; max-width: 150px; object-fit: contain;">
        </div>
    @endif
    <div class="title">{{ __('INVOICE') }}</div>

    <div class="pos-header">
        <div class="left">
            <p>{{ __('Invoice') }} : {{ $purchase->invoiceNumber ?? '' }}</p>
            <p>{{ __('Name') }}: {{ $purchase->party->name ?? 'Supplier' }}</p>
            <p>{{ __('Mobile') }}: {{ $purchase->party->phone ?? '' }}</p>
        </div>
        <div class="right">
            <p>{{ __('Date') }} : {{ formatted_date($purchase->purchaseDate ?? '') }}</p>
            <p>{{ __('Time') }}: {{ formatted_time($purchase->purchaseDate ?? '') }}</p>
            <p>{{ __('Purchase By') }}: {{ $purchase->user->role != 'staff' ? 'Admin' : $purchase->user->name ?? '' }}</p>
        </div>
    </div>

    @if (!$purchase_returns->isEmpty())
        <table class="pos-table">
            <thead>
            <tr>
                <th>{{ __('SL') }}</th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('QTY') }}</th>
                <th>{{ __('U.Price') }}</th>
                <th>{{ __('Discount') }}</th>
                <th>{{ __('Amount') }}</th>
            </tr>
            </thead>
            <tbody>
            @php
                $subtotal = 0;
            @endphp
            @foreach ($purchase->details as $detail)
                @php
                    $productTotal = ($detail->purchase_with_tax ?? 0) * ($detail->quantities ?? 0);
                    $subtotal += $productTotal;
                @endphp
                <tr @if($loop->last) class="border-bottom" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $detail->product->productName ?? '' }}</td>
                    <td style="text-align: center;">{{ $detail->quantities ?? '' }}</td>
                    <td>{{ currency_format($detail->purchase_with_tax ?? 0, 'icon', 2, business_currency()) }}</td>
                    <td>{{ currency_format(0, 'icon', 2, business_currency()) }}</td>
                    <td>{{ currency_format($productTotal, 'icon', 2, business_currency()) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        
        <table class="pos-table" style="margin-top: 15px;">
            <thead>
            <tr>
                <th>{{ __('Date') }}</th>
                <th colspan="2">{{ __('Return Product') }}</th>
                <th>{{ __('QTY') }}</th>
                <th colspan="2">{{ __('Amount') }}</th>
            </tr>
            </thead>
            <tbody>
            @php $total_return_amount = 0; @endphp
            @foreach ($purchase_returns as $key => $return)
                @foreach ($return->details as $detail)
                    @php
                        $total_return_amount += $detail->return_amount ?? 0;
                    @endphp
                <tr @if($loop->parent->last && $loop->last) class="border-bottom" @endif>
                    <td>{{ formatted_date($return->return_date) }}</td>
                    <td colspan="2">{{ $detail->purchaseDetail->product->productName ?? '' }}</td>
                    <td style="text-align: center;">{{ $detail->return_qty ?? 0 }}</td>
                    <td colspan="2">{{ currency_format($detail->return_amount ?? 0, 'icon', 2, business_currency()) }}</td>
                </tr>
                @endforeach
            @endforeach
            </tbody>
        </table>

        <div style="position: relative; margin-top: 10px;">
            <div class="payment-type">
                {{ __('Payment Type') }}: 
                @if($purchase->paymentTypes && $purchase->paymentTypes->isNotEmpty())
                    {{ $purchase->paymentTypes->pluck('name')->implode(', ') }}
                @else
                    {{ $purchase->payment_type_id != null ? $purchase->payment_type->name ?? '' : $purchase->paymentType }}
                @endif
                <br>
                {{ $purchase->meta['notes'] ?? $purchase->meta['note'] ?? '' }}
            </div>
            <div style="float: right; width: 65%;">
                <div class="pos-totals">
                    <div class="label">{{ __('Sub-Total') }}:</div>
                    <div class="value">{{ currency_format($subtotal, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Vat') }}:</div>
                    <div class="value">{{ currency_format($purchase->tax_amount, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Delivery charge') }}:</div>
                    <div class="value">{{ currency_format($purchase->shipping_charge, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Discount') }}
                        @if ($purchase->discount_type == 'percent')
                            ({{ $purchase->discount_percent }}%)
                        @endif:</div>
                    <div class="value">{{ currency_format($purchase->discountAmount + $total_discount, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals" style="border-bottom: 1px dashed #000; padding-bottom: 5px; margin-bottom: 5px;">
                    <div class="label">{{ __('Total Return') }}:</div>
                    <div class="value">{{ currency_format($total_return_amount, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label"><strong>{{ __('Net Payable') }}:</strong></div>
                    <div class="value"><strong>{{ currency_format($subtotal + $purchase->tax_amount - ($purchase->discountAmount + $total_discount) + $purchase->shipping_charge, 'icon', 2, business_currency()) }}</strong></div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Paid') }}:</div>
                    <div class="value">{{ currency_format($purchase->paidAmount, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Due') }}:</div>
                    <div class="value">{{ currency_format($purchase->dueAmount, 'icon', 2, business_currency()) }}</div>
                </div>
            </div>
            <div style="clear: both;"></div>
        </div>
    @else
        <table class="pos-table">
            <thead>
            <tr>
                <th>{{ __('SL') }}</th>
                <th>{{ __('Product') }}</th>
                <th>{{ __('QTY') }}</th>
                <th>{{ __('U.Price') }}</th>
                <th>{{ __('Discount') }}</th>
                <th>{{ __('Amount') }}</th>
            </tr>
            </thead>
            <tbody>
            @php
                $subtotal = 0;
            @endphp
            @foreach ($purchase->details as $detail)
                @php
                    $productTotal = ($detail->purchase_with_tax ?? 0) * ($detail->quantities ?? 0);
                    $subtotal += $productTotal;
                @endphp
                <tr @if($loop->last) class="border-bottom" @endif>
                    <td>{{ $loop->iteration }}</td>
                    <td>{{ $detail->product->productName ?? '' }}</td>
                    <td style="text-align: center;">{{ $detail->quantities ?? '' }}</td>
                    <td>{{ currency_format($detail->purchase_with_tax ?? 0, 'icon', 2, business_currency()) }}</td>
                    <td>{{ currency_format(0, 'icon', 2, business_currency()) }}</td>
                    <td>{{ currency_format($productTotal, 'icon', 2, business_currency()) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>

        <div style="position: relative; margin-top: 10px;">
            <div class="payment-type">
                {{ __('Payment Type') }}: 
                @if($purchase->paymentTypes && $purchase->paymentTypes->isNotEmpty())
                    {{ $purchase->paymentTypes->pluck('name')->implode(', ') }}
                @else
                    {{ $purchase->payment_type_id != null ? $purchase->payment_type->name ?? '' : $purchase->paymentType }}
                @endif
            </div>
            <div style="float: right; width: 65%;">
                <div class="pos-totals">
                    <div class="label">{{ __('Sub-Total') }}:</div>
                    <div class="value">{{ currency_format($subtotal, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Vat') }}:</div>
                    <div class="value">{{ currency_format($purchase->tax_amount, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Delivery charge') }}:</div>
                    <div class="value">{{ currency_format($purchase->shipping_charge, 'icon', 2, business_currency()) }}</div>
                </div>
                <div class="pos-totals" style="border-bottom: 1px dashed #000; padding-bottom: 5px; margin-bottom: 5px;">
                    <div class="label">{{ __('Discount') }}
                        @if ($purchase->discount_type == 'percent')
                            ({{ $purchase->discount_percent }}%)
                        @endif:</div>
                    <div class="value">{{ currency_format($purchase->discountAmount, 'icon', 2, business_currency()) }}</div>
                </div>
                
                <div class="pos-totals">
                    <div class="label"><strong>{{ __('Net Payable') }}:</strong></div>
                    <div class="value"><strong>{{ currency_format($purchase->totalAmount, 'icon', 2, business_currency()) }}</strong></div>
                </div>
                <div class="pos-totals">
                    <div class="label">{{ __('Paid') }}:</div>
                    <div class="value">{{ currency_format($purchase->paidAmount, 'icon', 2, business_currency()) }}</div>
                </div>
                @if($purchase->change_amount > 0)
                <div class="pos-totals">
                    <div class="label">{{ __('Change Amount') }}:</div>
                    <div class="value">{{ currency_format($purchase->change_amount, 'icon', 2, business_currency()) }}</div>
                </div>
                @else
                <div class="pos-totals">
                    <div class="label">{{ __('Due') }}:</div>
                    <div class="value">{{ currency_format($purchase->dueAmount, 'icon', 2, business_currency()) }}</div>
                </div>
                @endif
            </div>
            <div style="clear: both;"></div>
        </div>
    @endif

    <div class="pos-footer">
        <p>{{ get_business_option('business-settings')['invoice_note'] ?? ''}}</p>
        <p>{{ get_option('general')['admin_footer_text'] ?? ''}} {{ get_option('general')['admin_footer_link_text'] ?? ''}}</p>
    </div>
</div>
@endsection

@push('js')
    <script src="{{ asset('assets/js/custom/onloadPrint.js') }}"></script>
@endpush
