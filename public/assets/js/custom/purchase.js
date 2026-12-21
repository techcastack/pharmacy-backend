$(document).ready(function () {
    // 1. Initial Calculation on load
    calculatePurchaseCartTotals();

    // 2. Click on product card opens product modal to configure purchase details
    $(document).on('click', '.single-product', function (e) {
        e.preventDefault();
        let $card = $(this);
        let productId = $card.data('product_id');
        let name = $card.data('product_name');
        let purchaseExclusive = parseFloat($card.data('purchase_exclusive_price')) || 0;
        let purchaseInclusive = parseFloat($card.data('purchase_inclusive_price')) || 0;
        let profitPercent = parseFloat($card.data('profit_percent')) || 0;
        let salesPrice = parseFloat($card.data('sales_price')) || 0;
        let wholesalePrice = parseFloat($card.data('wholesale_price')) || 0;
        let dealerPrice = parseFloat($card.data('dealer_price')) || 0;
        let batchNo = $card.data('batch_no') || '';
        let unitName = $card.data('product_unit_name');
        let image = $card.data('product_image');
        let stock = parseFloat($card.data('stock')) || 0;
        let expireDate = $card.data('expire_date') || '';
        let taxRate = parseFloat($card.data('tax_rate')) || 0;
        let taxType = $card.data('tax_type') || 'exclusive';
        let storeRoute = $card.data('route');

        // Populate modal fields
        let $modal = $('#product-modal');
        $modal.find('#product_name').text(name);
        $modal.find('#stock').text(stock);
        $modal.find('#product_qty').val('');
        $modal.find('#purchase_exclusive_price').val(purchaseExclusive.toFixed(2));
        $modal.find('#purchase_inclusive_price').val(purchaseInclusive.toFixed(2));
        $modal.find('#profit_percent').val(profitPercent.toFixed(2));
        $modal.find('#sales_price').val(salesPrice.toFixed(2));
        $modal.find('#wholesale_price').val(wholesalePrice.toFixed(2));
        $modal.find('#dealer_price').val(dealerPrice.toFixed(2));
        $modal.find('#batch_no').val(batchNo);
        $modal.find('#expire_date').val(expireDate);

        // Store metadata on form
        let $form = $modal.find('#purchase_modal');
        $form.data('product_id', productId);
        $form.data('product_name', name);
        $form.data('product_image', image);
        $form.data('unit_name', unitName);
        $form.data('tax_rate', taxRate);
        $form.data('tax_type', taxType);
        $form.data('route', storeRoute);

        $modal.modal('show');
    });

    // 3. Pricing calculations inside product modal
    function getModalTaxRate() {
        let $form = $('#purchase_modal');
        return parseFloat($form.data('tax_rate')) || 0;
    }

    function calcFromExclusive() {
        let taxRate = getModalTaxRate();
        let excPrice = parseFloat($('#purchase_exclusive_price').val()) || 0;
        let profit = parseFloat($('#profit_percent').val()) || 0;

        let incPrice = excPrice * (1 + taxRate / 100);
        $('#purchase_inclusive_price').val(incPrice.toFixed(2));

        let salePrice = excPrice * (1 + profit / 100);
        $('#sales_price').val(salePrice.toFixed(2));
    }

    function calcFromInclusive() {
        let taxRate = getModalTaxRate();
        let incPrice = parseFloat($('#purchase_inclusive_price').val()) || 0;
        let profit = parseFloat($('#profit_percent').val()) || 0;

        let excPrice = incPrice / (1 + taxRate / 100);
        $('#purchase_exclusive_price').val(excPrice.toFixed(2));

        let salePrice = excPrice * (1 + profit / 100);
        $('#sales_price').val(salePrice.toFixed(2));
    }

    function calcProfitFromSale() {
        let excPrice = parseFloat($('#purchase_exclusive_price').val()) || 0;
        let salePrice = parseFloat($('#sales_price').val()) || 0;

        if (excPrice > 0) {
            let profit = ((salePrice - excPrice) / excPrice) * 100;
            $('#profit_percent').val(profit.toFixed(2));
        } else {
            $('#profit_percent').val(0);
        }
    }

    $(document).on('input', '#purchase_exclusive_price', function () {
        calcFromExclusive();
    });

    $(document).on('input', '#purchase_inclusive_price', function () {
        calcFromInclusive();
    });

    $(document).on('input', '#profit_percent', function () {
        calcFromExclusive();
    });

    $(document).on('input', '#sales_price', function () {
        calcProfitFromSale();
    });

    // 4. Modal Form Submit: Add Purchase Item to Cart
    $(document).on('submit', '#purchase_modal', function (e) {
        e.preventDefault();
        let $form = $(this);
        let productId = $form.data('product_id');
        let name = $form.data('product_name');
        let image = $form.data('product_image');
        let unitName = $form.data('unit_name');
        let route = $form.data('route');

        let qty = parseFloat($('#product_qty').val()) || 1;
        let excPrice = parseFloat($('#purchase_exclusive_price').val()) || 0;
        let incPrice = parseFloat($('#purchase_inclusive_price').val()) || 0;
        let profit = parseFloat($('#profit_percent').val()) || 0;
        let salesPrice = parseFloat($('#sales_price').val()) || 0;
        let wholesalePrice = parseFloat($('#wholesale_price').val()) || 0;
        let dealerPrice = parseFloat($('#dealer_price').val()) || 0;
        let batchNo = $('#batch_no').val();
        let expireDate = $('#expire_date').val();

        $.ajax({
            url: route,
            method: 'POST',
            data: {
                id: productId,
                name: name,
                quantity: qty,
                price: incPrice, // Purchase price (inclusive of tax) is the unit cost in the cart
                purchase_exclusive_price: excPrice,
                purchase_inclusive_price: incPrice,
                sales_price: salesPrice,
                profit_percent: profit,
                wholesale_price: wholesalePrice,
                dealer_price: dealerPrice,
                batch_no: batchNo,
                expire_date: expireDate,
                product_image: image,
                product_unit_name: unitName,
                type: 'purchase'
            },
            success: function (response) {
                if (response.success) {
                    toastr.success(response.message || 'Product added to purchase cart!');
                    $('#product-modal').modal('hide');
                    refreshPurchaseCart();
                } else {
                    toastr.error(response.message || 'Failed to add product to cart.');
                }
            },
            error: function (xhr) {
                let msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Something went wrong!';
                toastr.error(msg);
            }
        });
    });

    // 5. Helper Function: Refresh Purchase Cart HTML
    function refreshPurchaseCart() {
        let getCartUrl = $('#purchase-cart').val();
        $.ajax({
            url: getCartUrl,
            method: 'GET',
            success: function (html) {
                $('#purchase_cart_list').html(html);
                calculatePurchaseCartTotals();
            },
            error: function (xhr) {
                toastr.error('Failed to update cart rendering');
            }
        });
    }

    // 6. Plus Button Click
    $(document).on('click', '.plus-btn', function (e) {
        e.preventDefault();
        let $row = $(this).closest('tr');
        let $input = $row.find('.cart-qty');
        let currentQty = parseFloat($input.val()) || 0;
        let newQty = currentQty + 1;
        $input.val(newQty);
        updatePurchaseCartRow($row);
    });

    // 7. Minus Button Click
    $(document).on('click', '.minus-btn', function (e) {
        e.preventDefault();
        let $row = $(this).closest('tr');
        let $input = $row.find('.cart-qty');
        let currentQty = parseFloat($input.val()) || 0;
        if (currentQty > 1) {
            let newQty = currentQty - 1;
            $input.val(newQty);
            updatePurchaseCartRow($row);
        }
    });

    // 8. Direct Cart Input Changes
    $(document).on('change', '.cart-qty', function () {
        let $row = $(this).closest('tr');
        let qty = parseFloat($(this).val()) || 0;
        if (qty < 1) {
            $(this).val(1);
        }
        updatePurchaseCartRow($row);
    });

    // 9. Update Purchase Cart Row AJAX
    function updatePurchaseCartRow($row) {
        let updateRoute = $row.data('update_route');
        let qty = parseFloat($row.find('.cart-qty').val()) || 1;

        $.ajax({
            url: updateRoute,
            method: 'PUT',
            data: {
                qty: qty
            },
            success: function (response) {
                if (response.success) {
                    calculatePurchaseCartTotals();
                } else {
                    toastr.error(response.message || 'Failed to update row');
                }
            },
            error: function (xhr) {
                let msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Something went wrong!';
                toastr.error(msg);
            }
        });
    }

    // 10. Remove Single Cart Row
    $(document).on('click', '.remove-btn', function (e) {
        e.preventDefault();
        let $row = $(this).closest('tr');
        let destroyRoute = $row.data('destroy_route');

        $.ajax({
            url: destroyRoute,
            method: 'DELETE',
            success: function (response) {
                if (response.success) {
                    toastr.success(response.message || 'Item removed from cart!');
                    refreshPurchaseCart();
                } else {
                    toastr.error(response.message || 'Failed to remove item');
                }
            },
            error: function (xhr) {
                toastr.error('Something went wrong!');
            }
        });
    });

    // 11. Clear Cart (Reset Button)
    $(document).on('click', '.cancel-sale-btn', function (e) {
        e.preventDefault();
        let route = $(this).data('route');
        $.ajax({
            url: route,
            method: 'POST',
            success: function (response) {
                if (response.success) {
                    toastr.success(response.message || 'Cart reset successfully!');
                    refreshPurchaseCart();
                } else {
                    toastr.error(response.message || 'Failed to clear cart');
                }
            },
            error: function (xhr) {
                toastr.error('Something went wrong!');
            }
        });
    });

    // 12. Stock List Modal Load
    $(document).on('click', '.stock-get', function () {
        let stockListUrl = $('#stock-data-get').val();

        $.ajax({
            url: stockListUrl,
            method: 'GET',
            success: function (response) {
                let $tbody = $('.stock-table');
                if ($tbody.length) {
                    $tbody.empty();
                    let stocks = response.stocks || [];
                    let index = 1;
                    stocks.forEach(product => {
                        product.stocks.forEach(stock => {
                            let name = product.productName;
                            let row = `
                                <tr>
                                    <td>${index++}</td>
                                    <td class="text-start">${name}</td>
                                    <td>${stock.batch_no || 'N/A'}</td>
                                    <td>${stock.productStock}</td>
                                    <td>${stock.sales_price}</td>
                                </tr>
                            `;
                            $tbody.append(row);
                        });
                    });
                }
            }
        });
    });

    // 13. Search inside Modal Tables
    $(document).on('input', '.stock-search', function () {
        let value = $(this).val().toLowerCase();
        let $modal = $(this).closest('.modal');
        $modal.find('tbody tr').filter(function () {
            $(this).toggle($(this).text().toLowerCase().indexOf(value) > -1);
        });
    });

    // 14. Product Filtering & Search
    function filterPurchaseProducts() {
        let $form = $('.product-filter');
        if (!$form.length) return;
        let action = $form.attr('action');
        let target = $form.attr('table') || '#products-list';
        let formData = new FormData($form[0]);

        $.ajax({
            url: action,
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            success: function (response) {
                if (response.data !== undefined) {
                    $(target).html(response.data);
                } else {
                    $(target).html(response);
                }

                // Autocomplete/barcode match auto-add
                if (response.product_id) {
                    setTimeout(() => {
                        let $singleProd = $(`.single-product[data-product_id="${response.product_id}"]`);
                        if ($singleProd.length) {
                            $singleProd.click();
                            $('#purchase_product_search').val('');
                        }
                    }, 100);
                }
            }
        });
    }

    $(document).on('change', '#category_id', function () {
        filterPurchaseProducts();
    });

    $(document).on('input', '#purchase_product_search', function () {
        filterPurchaseProducts();
    });

    $(document).on('input', '#tax_amount', function () {
        if ($(this).val() !== '') {
            $('.tax_select').val('');
        }
    });

    $(document).on('input', '#discount_amount', function () {
        if ($(this).val() !== '' && !$('.discount_type').val()) {
            $('.discount_type').val('flat');
        }
    });

    // 15. Listen to calculations input changes
    $(document).on('input change', '#receive_amount, .tax_select, #tax_amount, .discount_type, #discount_amount, #shipping_charge', function () {
        calculatePurchaseCartTotals();
    });

    // 16. Core Calculations Engine
    function calculatePurchaseCartTotals() {
        let subtotal = 0;

        $('#purchase_cart_list tr.product-cart-tr').each(function () {
            let $row = $(this);
            let price = parseFloat($row.data('price')) || 0;
            let qty = parseFloat($row.find('.cart-qty').val()) || 0;
            let rowSubtotal = price * qty;
            subtotal += rowSubtotal;

            let symbol = $('#currency_symbol').val();
            let position = $('#currency_position').val();
            let formatted = formatCurrencyValue(rowSubtotal, symbol, position);
            $row.find('.cart-subtotal').text(formatted);
        });

        let taxAmount = 0;
        let taxSelectVal = $('.tax_select').val();
        if (taxSelectVal) {
            let taxRate = parseFloat($('.tax_select option:selected').data('rate')) || 0;
            taxAmount = (subtotal * taxRate) / 100;
            $('#tax_amount').val(taxAmount.toFixed(2));
        } else {
            taxAmount = parseFloat($('#tax_amount').val()) || 0;
        }

        let subtotalWithTax = subtotal + taxAmount;

        let discountType = $('.discount_type').val();
        let discountValue = parseFloat($('#discount_amount').val()) || 0;
        let discountAmount = 0;

        if (discountType === 'percent') {
            discountAmount = (subtotalWithTax * discountValue) / 100;
        } else if (discountType === 'flat') {
            discountAmount = discountValue;
        }

        let shippingCharge = parseFloat($('#shipping_charge').val()) || 0;

        let total = subtotalWithTax - discountAmount + shippingCharge;

        let symbol = $('#currency_symbol').val();
        let position = $('#currency_position').val();
        $('#total_amount').text(formatCurrencyValue(total, symbol, position));

        let receiveAmount = parseFloat($('#receive_amount').val()) || 0;
        let changeAmount = 0;
        let dueAmount = 0;

        if (receiveAmount > total) {
            changeAmount = receiveAmount - total;
        } else {
            dueAmount = total - receiveAmount;
        }

        $('#change_amount').val(changeAmount.toFixed(2));
        $('#due_amount').val(dueAmount.toFixed(2));
    }

    function formatCurrencyValue(amount, symbol, position) {
        let formattedAmount = amount.toFixed(2);
        if (position === 'suffix') {
            return formattedAmount + symbol;
        } else {
            return symbol + formattedAmount;
        }
    }
});
