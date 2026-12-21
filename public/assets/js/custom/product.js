// product.js - Product creation and editing interactive behavior

$(document).ready(function () {
    // 1. Toggling between Single and Batch/Variant layout
    function toggleProductType() {
        const productType = $('input[name="product_type"]:checked').val();
        if (productType === 'single') {
            $('.single-container').show();
            $('.variant-container').hide();
        } else if (productType === 'variant') {
            $('.single-container').hide();
            $('.variant-container').show();
        }
    }

    $('input[name="product_type"]').on('change', toggleProductType);
    toggleProductType(); // Run once on load

    // 2. Calculations helper
    function getVatRate() {
        // Find vat rate in active container or global select
        const $vatSelect = $('select[name="tax_id"]:visible').first();
        if ($vatSelect.length) {
            const selectedOption = $vatSelect.find('option:selected');
            const rate = parseFloat(selectedOption.data('vat_rate'));
            return isNaN(rate) ? 0 : rate;
        }
        return 0;
    }

    function calculatePricesFromExclusive($row) {
        const vatRate = getVatRate();
        const excPrice = parseFloat($row.find('.exclusive_price').val()) || 0;
        const profit = parseFloat($row.find('.profit_percent').val()) || 0;

        // Calculate inclusive price
        const incPrice = excPrice * (1 + vatRate / 100);
        $row.find('.inclusive_price').val(incPrice.toFixed(2));

        // Calculate sale price based on profit percent
        const salePrice = excPrice * (1 + profit / 100);
        $row.find('.productSalePrice').val(salePrice.toFixed(2));
    }

    function calculatePricesFromInclusive($row) {
        const vatRate = getVatRate();
        const incPrice = parseFloat($row.find('.inclusive_price').val()) || 0;
        const profit = parseFloat($row.find('.profit_percent').val()) || 0;

        // Calculate exclusive price
        const excPrice = incPrice / (1 + vatRate / 100);
        $row.find('.exclusive_price').val(excPrice.toFixed(2));

        // Calculate sale price based on profit percent
        const salePrice = excPrice * (1 + profit / 100);
        $row.find('.productSalePrice').val(salePrice.toFixed(2));
    }

    function calculateProfitFromSalePrice($row) {
        const excPrice = parseFloat($row.find('.exclusive_price').val()) || 0;
        const salePrice = parseFloat($row.find('.productSalePrice').val()) || 0;

        if (excPrice > 0) {
            const profit = ((salePrice - excPrice) / excPrice) * 100;
            $row.find('.profit_percent').val(profit.toFixed(2));
        } else {
            $row.find('.profit_percent').val(0);
        }
    }

    // 3. Listeners for pricing fields
    $(document).on('input', '.exclusive_price', function () {
        const $context = $(this).closest('tr').length ? $(this).closest('tr') : $(this).closest('.row');
        calculatePricesFromExclusive($context);
    });

    $(document).on('input', '.inclusive_price', function () {
        const $context = $(this).closest('tr').length ? $(this).closest('tr') : $(this).closest('.row');
        calculatePricesFromInclusive($context);
    });

    $(document).on('input', '.profit_percent', function () {
        const $context = $(this).closest('tr').length ? $(this).closest('tr') : $(this).closest('.row');
        calculatePricesFromExclusive($context);
    });

    $(document).on('input', '.productSalePrice', function () {
        const $context = $(this).closest('tr').length ? $(this).closest('tr') : $(this).closest('.row');
        calculateProfitFromSalePrice($context);
    });

    $(document).on('change', 'select[name="tax_id"]', function () {
        // Recalculate all visible pricing rows
        $('tr:has(.exclusive_price)').each(function () {
            calculatePricesFromExclusive($(this));
        });
        $('.row:has(.exclusive_price)').each(function () {
            calculatePricesFromExclusive($(this));
        });
    });

    // 4. Variant Table management
    $(document).on('click', '.add-variant-btn', function (e) {
        e.preventDefault();
        const $tbody = $('#product-data');
        const $firstRow = $tbody.find('tr').first();

        if ($firstRow.length) {
            const $newRow = $firstRow.clone();
            const index = $tbody.find('tr').length;

            // Update input names with new index
            $newRow.find('input, select').each(function () {
                const name = $(this).attr('name');
                if (name) {
                    const newName = name.replace(/\[\d+\]/, '[' + index + ']');
                    $(this).attr('name', newName);
                }
                // Clear the value
                if ($(this).attr('type') !== 'hidden') {
                    $(this).val('');
                }
            });

            $tbody.append($newRow);
        }
    });

    $(document).on('click', '.remove-row', function (e) {
        e.preventDefault();
        if ($('#product-data tr').length > 1) {
            $(this).closest('tr').remove();
            // Re-index row input names
            $('#product-data tr').each(function (index) {
                $(this).find('input, select').each(function () {
                    const name = $(this).attr('name');
                    if (name) {
                        const newName = name.replace(/\[\d+\]/, '[' + index + ']');
                        $(this).attr('name', newName);
                    }
                });
            });
        }
    });

    // 5. Image Deletion
    $(document).on('click', '.delete-button', function (e) {
        e.preventDefault();
        const $item = $(this).closest('.image-item');
        const imgUrl = $item.find('img').attr('src');
        if (imgUrl) {
            $('<input>').attr({
                type: 'hidden',
                name: 'deleted_images[]',
                value: imgUrl
            }).appendTo('form');
        }
        $item.remove();
    });

    // Multiple file upload preview
    $(document).on('change', '.multiple-file-input', function () {
        const previewContainer = $(this).closest('.multiple-image-upload').find('.multiple-preview-container');
        previewContainer.empty();
        if (this.files) {
            Array.from(this.files).forEach(file => {
                const reader = new FileReader();
                reader.onload = function (e) {
                    const html = `
                        <div class="image-item">
                            <img src="${e.target.result}" alt="img">
                            <button type="button" class="delete-button">X</button>
                        </div>
                    `;
                    previewContainer.append(html);
                };
                reader.readAsDataURL(file);
            });
        }
    });
});
