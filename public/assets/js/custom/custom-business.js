// custom-business.js - Interactive Functionality for Business Module

$(document).ready(function() {
    const $bell = $('#toggleNotification');
    const $container = $('#notificationContainer');
    const $wrapper = $('#notificationWrapper');
    const $profileBtn = $('.profile-info > a');
    const $profileWrapper = $('.profile-info');

    // 1. Notification Dropdown Toggle
    if ($bell.length && $container.length) {
        $bell.on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            // Close profile dropdown if open
            if ($profileWrapper.length) {
                $profileWrapper.find('.dropdown-menu').removeClass('show');
            }
            $container.toggleClass('active');
        });
    }

    // 2. Profile Dropdown Toggle
    if ($profileBtn.length) {
        $profileBtn.on('click', function(e) {
            e.preventDefault();
            e.stopPropagation();
            // Close notification dropdown if open
            if ($container.length) {
                $container.removeClass('active');
            }
            const $dropdown = $(this).parent().find('.dropdown-menu');
            if ($dropdown.length) {
                $dropdown.toggleClass('show');
            }
        });
    }

    // 3. Unified Click Outside Closer
    $(document).on('click', function(e) {
        // Handle Notification Dropdown
        if ($wrapper.length && !$wrapper.is(e.target) && $wrapper.has(e.target).length === 0) {
            $container.removeClass('active');
        }
        // Handle Profile Dropdown
        if ($profileWrapper.length && !$profileWrapper.is(e.target) && $profileWrapper.has(e.target).length === 0) {
            $profileWrapper.find('.dropdown-menu').removeClass('show');
        }
    });

    // 4. Demo Alert Close Button
    const $demoAlert = $('#demoAlert');
    if ($demoAlert.length) {
        $demoAlert.find('.btn-close').on('click', function() {
            $demoAlert.fadeOut(300, function() {
                $(this).remove();
            });
        });
    }

    // 5. Payment Types Edit Modal
    $(document).on('click', '.payment-types-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('payment-types-name');
        let status = $(this).data('payment-types-status');

        $('.paymentTypeUpdateForm').attr('action', url);
        $('#PaymentTypeName').val(name);
        $('#PaymentTypeStatus').val(status).change();
    });

    // 6. Units Edit Modal
    $(document).on('click', '.units-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('units-name');
        let status = $(this).data('units-status');

        $('.unitUpdateForm').attr('action', url);
        $('#unit_view_name').val(name);
        $('#unit_status').val(status).change();
    });

    // 7. Taxes Edit Modal
    $(document).on('click', '.tax-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('tax-name');
        let rate = $(this).data('new-tax-rate');
        let status = $(this).data('tax-status');

        $('.updateTaxForm').attr('action', url);
        $('#tax_name').val(name);
        $('#new_tax_rate').val(rate);
        $('#tax_status').val(status).change();
    });

    // 8. Categories Edit Modal
    $(document).on('click', '.category-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('category-name');
        let description = $(this).data('category-description');

        $('.categoryEditForm').attr('action', url);
        $('#category_name').val(name);
        $('#category_description').val(description);
    });

    // 9. Box Sizes Edit Modal
    $(document).on('click', '.box-size-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('name');

        $('#boxSizeUpdateForm').attr('action', url);
        $('#boxSizeUpdateForm #name').val(name);
    });

    // 10. Medicine Types Edit Modal
    $(document).on('click', '.medicine-types-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('medicine-types-name');

        $('#medicineTypeUpdateForm').attr('action', url);
        $('#medicineTypeName').val(name);
    });

    // 11. Manufacturers Edit Modal
    $(document).on('click', '.manufacturer-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('name');
        let description = $(this).data('description');

        $('#manufacturerUpdateForm').attr('action', url);
        $('#manufacturerUpdateForm #name').val(name);
        $('#manufacturerUpdateForm #description').val(description);
    });

    // 12. Incomes Edit Modal
    $(document).on('click', '.incomes-edit-btn', function () {
        let url = $(this).data('url');
        let categoryId = $(this).data('income-category-id');
        let amount = $(this).data('income-amount');
        let incomeFor = $(this).data('income-for');
        let paymentTypeId = $(this).data('income-payment-type-id');
        let referenceNo = $(this).data('income-reference-no');
        let date = $(this).data('income-date-update');
        let note = $(this).data('income-note');

        $('.incomeUpdateForm').attr('action', url);
        $('#inc_price').val(amount);
        $('#income_categoryId').val(categoryId).change();
        $('#inc_for').val(incomeFor);
        $('#inc_paymentType').val(paymentTypeId).change();
        $('#incomeReferenceNo').val(referenceNo);
        $('#inc_date_update').val(date);
        $('#inc_note').val(note);
    });

    // 13. Income Categories Edit Modal
    $(document).on('click', '.income-categories-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('income-categories-name');
        let description = $(this).data('income-categories-description');

        $('.incomeCategoryUpdateForm').attr('action', url);
        $('#income_categories_view_name').val(name);
        $('#income_categories_view_description').val(description);
    });

    // 14. Expenses Edit Modal
    $(document).on('click', '.expense-edit-btn', function () {
        let url = $(this).data('url');
        let categoryId = $(this).data('expense-category-id');
        let amount = $(this).data('expense-amount');
        let expenseFor = $(this).data('expense-for');
        let paymentTypeId = $(this).data('expense-payment-type-id');
        let referenceNo = $(this).data('expense-reference-no');
        let date = $(this).data('expense-date');
        let note = $(this).data('expense-note');

        $('.expenseUpdateForm').attr('action', url);
        $('#expense_amount').val(amount);
        $('#expenseCategoryId').val(categoryId).change();
        $('#expe_for').val(expenseFor);
        $('#expensePaymentType').val(paymentTypeId).change();
        $('#refeNo').val(referenceNo);
        $('#edit_date_expe').val(date);
        $('#expenote').val(note);
    });

    // 15. Expense Categories Edit Modal
    $(document).on('click', '.expense-categories-edit-btn', function () {
        let url = $(this).data('url');
        let name = $(this).data('expense-categories-name');
        let description = $(this).data('expense-categories-description');

        $('.expenseCategoryUpdateForm').attr('action', url);
        $('#expense_categories_view_name').val(name);
        $('#expense_categories_view_description').val(description);
    });
});
