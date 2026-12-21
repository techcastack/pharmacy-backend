@forelse ($products as $product)
    @php
        $firstStock = ($product->all_stocks ?? $product->stocks ?? collect())->first();
        $purchaseWithTax = $firstStock->purchase_with_tax ?? 0;
        $purchaseWithoutTax = $firstStock->purchase_without_tax ?? 0;
        $profitPercent = $firstStock->profit_percent ?? 0;
        $salesPrice = $firstStock->sales_price ?? 0;
        $wholesalePrice = $firstStock->wholesale_price ?? 0;
        $dealerPrice = $firstStock->dealer_price ?? 0;
        $batchNo = $firstStock->batch_no ?? null;
        $expireDate = $firstStock->expire_date ?? null;
    @endphp
    <div id="single-product" class="single-product {{ $product->id }}"
         data-product_id="{{ $product->id }}"
         data-product_name="{{ $product->productName }}"
         data-default_price="{{ $purchaseWithTax }}"
         data-purchase_exclusive_price="{{ $purchaseWithoutTax }}"
         data-purchase_inclusive_price="{{ $purchaseWithTax }}"
         data-profit_percent="{{ $profitPercent }}"
         data-sales_price="{{ $salesPrice }}"
         data-wholesale_price="{{ $wholesalePrice }}"
         data-dealer_price="{{ $dealerPrice }}"
         data-batch_no="{{ $batchNo }}"
         data-product_unit_name="{{ $product->unit->unitName ?? null }}"
         data-product_image="{{ $product->images[0] ?? '' }}"
         data-stock="{{ $product->stocks_sum_product_stock ?? 0 }}"
         data-expire_date="{{ $expireDate }}"
         data-tax_rate="{{ $product->tax->rate ?? 0 }}"
         data-tax_type="{{ $product->tax_type ?? 'exclusive' }}"
         data-route="{{ route('business.carts.store') }}">

        <div class="pro-img">
            <img class='w-100 rounded' src="{{ asset($product->images[0] ?? 'assets/images/products/box.svg') }}" alt="">
        </div>
        <div class="product-con">
            <h6 class="pur-title product_name">{{ Str::words($product->productName, 2, '.') }}</h6>
            <p class="batch">{{ $batchNo ? __('Batch') . ': ' . $batchNo : __('Code') . ': ' . $product->productCode }}</p>
            <div class="price">
                <h6 class="pro-price product_price">{{ currency_format($purchaseWithTax, 'icon', 2, business_currency()) }}</h6>
            </div>
        </div>
    </div>
@empty
    <div class="alert alert-danger not-found mt-1" role="alert">
        {{ __('No product found') }}
    </div>
@endforelse
