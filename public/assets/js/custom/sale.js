$(document).ready(function () {
    // 1. Initial Calculation on load
    calculateCartTotals();

    // 2. Add product to cart when clicking a product card
    $(document).on('click', '.single-product', function (e) {
        e.preventDefault();
        let $card = $(this);
        let productId = $card.data('product_id');
        let name = $card.data('product_name');
        let defaultPrice = parseFloat($card.data('default_price')) || 0;
        let image = $card.data('product_image');
        let batchCount = parseInt($card.data('batch_count')) || 0;
        let stocks = $card.data('stocks') || [];
        let storeRoute = $card.data('route');
        let unitName = $card.data('product_unit_name');

        if (batchCount === 0) {
            toastr.warning('Product is out of stock!');
            return;
        }

        if (batchCount === 1) {
            let firstStock = stocks[0];
            addToCart(storeRoute, {
                id: productId,
                name: name,
                quantity: 1,
                price: defaultPrice,
                product_image: image,
                type: 'sale',
                stock_id: firstStock.id,
                batch_no: firstStock.batch_no,
                expire_date: firstStock.expire_date,
                product_unit_name: unitName
            });
        } else {
            // Multiple stocks: show modal for batch selection
            let $modal = $('#product-list-modal');
            let $tbody = $modal.find('.table-stock');
            $tbody.empty();

            stocks.forEach((stock, index) => {
                if (stock.productStock > 0) {
                    let row = `
                        <tr class="select-batch-row" 
                            data-stock_id="${stock.id}" 
                            data-batch_no="${stock.batch_no || ''}" 
                            data-price="${stock.sales_price}" 
                            data-expire_date="${stock.expire_date || ''}"
                            data-qty="${stock.productStock}">
                            <td>${index + 1}</td>
                            <td class="text-start">${name} ${stock.batch_no ? '(' + stock.batch_no + ')' : ''}</td>
                            <td>${stock.purchase_without_tax || 0}</td>
                            <td>${stock.productStock}</td>
                            <td>${stock.sales_price}</td>
                            <td>${(stock.purchase_without_tax * stock.productStock).toFixed(2)}</td>
                        </tr>
                    `;
                    $tbody.append(row);
                }
            });

            // Store product details on table
            $tbody.data('product-id', productId);
            $tbody.data('product-name', name);
            $tbody.data('product-image', image);
            $tbody.data('store-route', storeRoute);
            $tbody.data('unit-name', unitName);

            $modal.modal('show');
        }
    });

    // 3. Batch Selection Row Click
    $(document).on('click', '.select-batch-row', function (e) {
        let $row = $(this);
        let $tbody = $row.closest('.table-stock');
        let stockId = $row.data('stock_id');
        let batchNo = $row.data('batch_no');
        let price = parseFloat($row.data('price')) || 0;
        let expireDate = $row.data('expire_date');

        let productId = $tbody.data('product-id');
        let name = $tbody.data('product-name');
        let image = $tbody.data('product-image');
        let storeRoute = $tbody.data('store-route');
        let unitName = $tbody.data('unit-name');

        if (!productId) {
            // General stock list selection (no metadata on table-stock)
            let $firstProd = $('.single-product').first();
            productId = productId || $row.closest('tr').find('td:nth-child(2)').text().split('(')[0].trim();
            image = image || '';
            storeRoute = storeRoute || $('#get-cart').val().replace('carts', 'carts'); // Route mapping fallback
        }

        addToCart(storeRoute, {
            id: productId,
            name: name,
            quantity: 1,
            price: price,
            product_image: image,
            type: 'sale',
            stock_id: stockId,
            batch_no: batchNo,
            expire_date: expireDate,
            product_unit_name: unitName
        });

        $('#product-list-modal').modal('hide');
    });

    // 4. Helper Function: Add to Cart AJAX
    function addToCart(route, data) {
        $.ajax({
            url: route,
            method: 'POST',
            data: data,
            success: function (response) {
                if (response.success) {
                    toastr.success(response.message || 'Item added to cart!');
                    refreshCart();
                } else {
                    toastr.error(response.message || 'Failed to add item');
                }
            },
            error: function (xhr) {
                let msg = xhr.responseJSON && xhr.responseJSON.message ? xhr.responseJSON.message : 'Something went wrong!';
                toastr.error(msg);
            }
        });
    }

    // 5. Helper Function: Refresh Cart HTML
    function refreshCart() {
        let getCartUrl = $('#get-cart').val();
        $.ajax({
            url: getCartUrl,
            method: 'GET',
            success: function (html) {
                $('#cart-list').html(html);
                calculateCartTotals();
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
        updateCartRow($row);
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
            updateCartRow($row);
        }
    });

    // 8. Direct Cart Input Changes
    $(document).on('change', '.cart-qty', function () {
        let $row = $(this).closest('tr');
        let qty = parseFloat($(this).val()) || 0;
        if (qty < 1) {
            $(this).val(1);
        }
        updateCartRow($row);
    });

    $(document).on('change', '.cart-price', function () {
        let $row = $(this).closest('tr');
        let price = parseFloat($(this).val()) || 0;
        if (price < 0) {
            $(this).val(0);
        }
        updateCartRow($row);
    });

    // 9. Update Cart Row AJAX
    function updateCartRow($row) {
        let updateRoute = $row.data('update_route');
        let qty = parseFloat($row.find('.cart-qty').val()) || 1;
        let price = parseFloat($row.find('.cart-price').val()) || 0;
        let stockId = $row.data('stock_id');
        let batchNo = $row.data('batch_no');

        $.ajax({
            url: updateRoute,
            method: 'PUT',
            data: {
                qty: qty,
                price: price,
                stock_id: stockId,
                batch_no: batchNo
            },
            success: function (response) {
                if (response.success) {
                    calculateCartTotals();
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
                    refreshCart();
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
                    refreshCart();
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
        let customerSelect = $('#party_id');
        let customerType = customerSelect.length ? (customerSelect.find('option:selected').data('type') || 'Retailer') : 'Retailer';

        $.ajax({
            url: stockListUrl,
            method: 'GET',
            success: function (response) {
                let $tbody = $('.table-stock');
                if ($tbody.length) {
                    $tbody.empty();
                    let stocks = response.stocks || [];
                    let index = 1;
                    stocks.forEach(product => {
                        product.stocks.forEach(stock => {
                            let price = stock.sales_price;
                            if (customerType === 'Dealer') {
                                price = stock.dealer_price;
                            } else if (customerType === 'Wholesaler') {
                                price = stock.wholesale_price;
                            }

                            let name = product.productName;
                            let row = `
                                <tr class="select-batch-row" 
                                    data-stock_id="${stock.id}" 
                                    data-batch_no="${stock.batch_no || ''}" 
                                    data-price="${price}" 
                                    data-expire_date="${stock.expire_date || ''}"
                                    data-qty="${stock.productStock}">
                                    <td>${index++}</td>
                                    <td class="text-start">${name} ${stock.batch_no ? '(' + stock.batch_no + ')' : ''}</td>
                                    <td>${stock.purchase_without_tax || 0}</td>
                                    <td>${stock.productStock}</td>
                                    <td>${price}</td>
                                    <td>${(stock.purchase_without_tax * stock.productStock).toFixed(2)}</td>
                                </tr>
                            `;
                            $tbody.append(row);
                        });
                    });
                    $tbody.data('product-id', '');
                    $tbody.data('product-name', '');
                    $tbody.data('product-image', '');
                    $tbody.data('store-route', $('.single-product').first().data('route'));
                    $tbody.data('unit-name', '');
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

    // 14. Customer-type Pricing Update
    $(document).on('change', '#party_id', function () {
        let customerType = $(this).find('option:selected').data('type') || 'Retailer';
        let getStockPricesUrl = $('#get_stock_prices').val();

        let cartStocks = [];
        $('#cart-list tr').each(function () {
            let stockId = $(this).data('stock_id');
            if (stockId) {
                cartStocks.push({ stock_id: stockId });
            }
        });

        $.ajax({
            url: getStockPricesUrl,
            method: 'GET',
            data: {
                type: customerType,
                stocks: cartStocks
            },
            success: function (response) {
                if (response.products) {
                    Object.keys(response.products).forEach(productId => {
                        let price = response.products[productId];
                        let $card = $(`.single-product[data-product_id="${productId}"]`);
                        if ($card.length) {
                            $card.data('default_price', price);
                            let symbol = $('#currency_symbol').val();
                            let position = $('#currency_position').val();
                            $card.find('.product_price').text(formatCurrencyValue(parseFloat(price), symbol, position));
                        }
                    });
                }

                if (response.stocks) {
                    $('#cart-list tr').each(function () {
                        let $row = $(this);
                        let stockId = $row.data('stock_id');
                        if (stockId && response.stocks[stockId]) {
                            let pricesObj = response.stocks[stockId];
                            let batchNo = $row.data('batch_no') || 'default';
                            let price = pricesObj[batchNo] || pricesObj['default'] || Object.values(pricesObj)[0];
                            if (price !== undefined) {
                                $row.find('.cart-price').val(parseFloat(price).toFixed(2));
                                updateCartRow($row);
                            }
                        }
                    });
                }
            }
        });
    });

    // 15. Product Filtering & Search
    function filterProducts() {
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
                            $('#sale_product_search').val('');
                        }
                    }, 100);
                }
            }
        });
    }

    $(document).on('change', '#category_id, #manufacturer_id', function () {
        filterProducts();
    });

    $(document).on('input', '#sale_product_search', function () {
        filterProducts();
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

    // 16. Listen to calculations input changes
    $(document).on('input change', '#receive_amount, .tax_select, #tax_amount, .discount_type, #discount_amount, #shipping_charge', function () {
        calculateCartTotals();
    });

    // 17. Core Calculations Engine
    function calculateCartTotals() {
        let subtotal = 0;

        $('#cart-list tr').each(function () {
            let $row = $(this);
            if ($row.find('.cart-price').length) {
                let price = parseFloat($row.find('.cart-price').val()) || 0;
                let qty = parseFloat($row.find('.cart-qty').val()) || 0;
                let rowSubtotal = price * qty;
                subtotal += rowSubtotal;

                let symbol = $('#currency_symbol').val();
                let position = $('#currency_position').val();
                let formatted = formatCurrencyValue(rowSubtotal, symbol, position);
                $row.find('.cart-subtotal').text(formatted);
            }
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

        let actualTotal = subtotalWithTax - discountAmount + shippingCharge;

        let roundingOption = $('#rounding_amount_option').val() || 'none';
        let roundedTotal = applyRounding(actualTotal, roundingOption);

        let symbol = $('#currency_symbol').val();
        let position = $('#currency_position').val();
        $('#total_amount').text(formatCurrencyValue(roundedTotal, symbol, position));

        let receiveAmount = parseFloat($('#receive_amount').val()) || 0;
        let changeAmount = 0;
        let dueAmount = 0;

        if (receiveAmount > roundedTotal) {
            changeAmount = receiveAmount - roundedTotal;
        } else {
            dueAmount = roundedTotal - receiveAmount;
        }

        $('#change_amount').val(changeAmount.toFixed(2));
        $('#due_amount').val(dueAmount.toFixed(2));
    }

    function applyRounding(amount, option) {
        switch (option) {
            case 'round_up':
                return Math.ceil(amount);
            case 'nearest_whole_number':
                return Math.round(amount);
            case 'nearest_0.05':
                return Math.round(amount / 0.05) * 0.05;
            case 'nearest_0.1':
                return Math.round(amount / 0.1) * 0.1;
            case 'nearest_0.5':
                return Math.round(amount / 0.5) * 0.5;
            case 'none':
            default:
                return amount;
        }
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
