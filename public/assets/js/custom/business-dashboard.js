$(document).ready(function() {
    function formatCurrency(amount) {
        let symbol = $('#currency_symbol').val() || '';
        let position = $('#currency_position').val() || 'prefix';
        let code = $('#currency_code').val() || '';
        
        amount = parseFloat(amount).toFixed(2);
        
        // As per screenshot, currency symbol is appended after amount (e.g. 107.89KFC)
        return amount + symbol;
    }

    // 1. Dashboard Stats (Top Cards)
    let dashboardUrl = $('#get-dashboard').val();
    if (dashboardUrl) {
        $.ajax({
            url: dashboardUrl,
            type: 'GET',
            success: function(res) {
                $('#total_customer').text(res.total_customer);
                $('#today_customer').text(res.today_customer);
                $('#customer_percentage').text(res.customer_percentage);
                $('#customer_arrow').html(res.customer_arrow);
                // Arrow SVG uses #10b981 (green) for up, #ef4444 (red) for down
                if (res.customer_arrow && res.customer_arrow.includes('#10b981')) {
                    $('#customer_percentage').addClass('text-success').removeClass('text-danger');
                } else if (res.customer_arrow && res.customer_arrow.includes('#ef4444')) {
                    $('#customer_percentage').addClass('text-danger').removeClass('text-success');
                }

                $('#total_supplier').text(res.total_supplier);
                $('#today_supplier').text(res.today_supplier);
                $('#supplier_percentage').text(res.supplier_percentage);
                $('#supplier_arrow').html(res.supplier_arrow);

                $('#total_stock').text(res.total_stock);
                $('#today_stock').text(res.today_stock);
                $('#stock_percentage').text(res.stock_percentage);
                $('#stock_arrow').html(res.stock_arrow);

                $('#total_expire').text(res.total_expire);
                $('#today_expire').text(res.today_expire);
                $('#expire_percentage').text(res.expire_percentage);
                $('#expire_arrow').html(res.expire_arrow);
            },
            error: function(xhr) {
                console.error('Dashboard data error:', xhr.responseText);
            }
        });
    }

    // 2. Overall Report (Right side)
    let overallChart = null;
    function fetchOverallReport(year) {
        let url = $('#get-overall-report').val();
        if(!url) return;
        $.ajax({
            url: url,
            type: 'GET',
            data: { year: year },
            success: function(res) {
                $('#overall_sale').text(formatCurrency(res.overall_sale));
                $('#overall_purchase').text(formatCurrency(res.overall_purchase));
                $('#overall_income').text(formatCurrency(res.overall_income));
                $('#overall_expense').text(formatCurrency(res.overall_expense));
                $('#today_loss_profit').text(formatCurrency(res.today_loss_profit));

                // Donut Chart
                if (overallChart) {
                    overallChart.destroy();
                }
                const ctx = document.getElementById('todayReportChart');
                if (ctx) {
                    overallChart = new Chart(ctx, {
                        type: 'doughnut',
                        data: {
                            labels: ['Sales', 'Purchase', 'Income', 'Expense'],
                            datasets: [{
                                data: [res.overall_sale, res.overall_purchase, res.overall_income, res.overall_expense],
                                backgroundColor: ['#8b5cf6', '#38bdf8', '#fbbf24', '#f87171'],
                                borderWidth: 2,
                                borderColor: '#ffffff',
                                borderRadius: 8,
                                spacing: 3,
                                hoverOffset: 8
                            }]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: true,
                            cutout: '75%',
                            plugins: {
                                legend: {
                                    display: false
                                },
                                tooltip: {
                                    enabled: true,
                                    backgroundColor: 'rgba(30, 41, 59, 0.8)',
                                    titleColor: '#ffffff',
                                    bodyColor: '#ffffff',
                                    borderColor: '#e2e8f0',
                                    borderWidth: 1,
                                    padding: 10,
                                    displayColors: true,
                                    callbacks: {
                                        label: function(context) {
                                            return formatCurrency(context.parsed);
                                        }
                                    }
                                }
                            }
                        }
                    });
                }
            }
        });
    }

    $('.overall-year').on('change', function() {
        fetchOverallReport($(this).val());
    });
    fetchOverallReport($('.overall-year').val() || new Date().getFullYear());

    // 3. Profit / Loss Chart
    let profitLossChart = null;
    function fetchLossProfit(year) {
        let url = $('#loss-profit-data').val();
        if(!url) return;
        $.ajax({
            url: url,
            type: 'GET',
            data: { year: year },
            success: function(res) {
                let months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                let profitData = new Array(12).fill(0);
                let lossData = new Array(12).fill(0);
                let totalProfit = 0;
                let totalLoss = 0;

                if (res.profit) {
                    res.profit.forEach(item => {
                        let idx = months.indexOf(item.month.substring(0,3));
                        if(idx > -1) profitData[idx] = item.total;
                        totalProfit += parseFloat(item.total);
                    });
                }
                if (res.loss) {
                    res.loss.forEach(item => {
                        let idx = months.indexOf(item.month.substring(0,3));
                        if(idx > -1) lossData[idx] = item.total;
                        totalLoss += parseFloat(item.total);
                    });
                }

                $('.profit-value').text(formatCurrency(totalProfit));
                $('.loss-value').text(formatCurrency(totalLoss));

                if (profitLossChart) profitLossChart.destroy();
                const ctx = document.getElementById('profitLossChart');
                if (ctx) {
                    profitLossChart = new Chart(ctx, {
                        type: 'bar',
                        data: {
                            labels: months,
                            datasets: [
                                {
                                    label: 'Profit',
                                    data: profitData,
                                    backgroundColor: '#06b6d4',
                                    borderRadius: 4,
                                    barPercentage: 0.5
                                },
                                {
                                    label: 'Loss',
                                    data: lossData,
                                    backgroundColor: '#f59e0b',
                                    borderRadius: 4,
                                    barPercentage: 0.5
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, grid: { borderDash: [5, 5] }, ticks: { callback: function(value) { return '$' + (value/1000) + 'k'; } } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        });
    }

    $('.loss-profit-year').on('change', function() {
        fetchLossProfit($(this).val());
    });
    fetchLossProfit($('.loss-profit-year').val() || new Date().getFullYear());

    // 4. Sales & Purchase Chart
    let salesChart = null;
    function fetchSalePurchase(year) {
        let url = $('#sale-purchase-data').val();
        if(!url) return;
        $.ajax({
            url: url,
            type: 'GET',
            data: { year: year },
            success: function(res) {
                let months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
                let salesData = new Array(12).fill(0);
                let purchaseData = new Array(12).fill(0);
                let totalSale = 0;
                let totalPurchase = 0;

                if (res.sale) {
                    res.sale.forEach(item => {
                        let idx = months.indexOf(item.month.substring(0,3));
                        if(idx > -1) salesData[idx] = item.total;
                        totalSale += parseFloat(item.total);
                    });
                }
                if (res.purchase) {
                    res.purchase.forEach(item => {
                        let idx = months.indexOf(item.month.substring(0,3));
                        if(idx > -1) purchaseData[idx] = item.total;
                        totalPurchase += parseFloat(item.total);
                    });
                }

                $('.sale-value').text(formatCurrency(totalSale));
                $('.purchase-value').text(formatCurrency(totalPurchase));

                if (salesChart) salesChart.destroy();
                const ctx = document.getElementById('salesChart');
                if (ctx) {
                    let salesGradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 400);
                    salesGradient.addColorStop(0, 'rgba(245, 158, 11, 0.4)');
                    salesGradient.addColorStop(1, 'rgba(245, 158, 11, 0)');

                    let purchaseGradient = ctx.getContext('2d').createLinearGradient(0, 0, 0, 400);
                    purchaseGradient.addColorStop(0, 'rgba(6, 182, 212, 0.4)');
                    purchaseGradient.addColorStop(1, 'rgba(6, 182, 212, 0)');

                    salesChart = new Chart(ctx, {
                        type: 'line',
                        data: {
                            labels: months,
                            datasets: [
                                {
                                    label: 'Purchase',
                                    data: purchaseData,
                                    borderColor: '#06b6d4',
                                    backgroundColor: purchaseGradient,
                                    borderWidth: 2,
                                    pointRadius: 0,
                                    fill: true,
                                    tension: 0.4
                                },
                                {
                                    label: 'Sales',
                                    data: salesData,
                                    borderColor: '#f59e0b',
                                    backgroundColor: salesGradient,
                                    borderWidth: 2,
                                    pointRadius: 0,
                                    fill: true,
                                    tension: 0.4
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: { legend: { display: false } },
                            scales: {
                                y: { beginAtZero: true, grid: { borderDash: [5, 5] }, ticks: { callback: function(value) { return '$' + (value/1000) + 'k'; } } },
                                x: { grid: { display: false } }
                            }
                        }
                    });
                }
            }
        });
    }

    $('.sale-purchase-year').on('change', function() {
        fetchSalePurchase($(this).val());
    });
    fetchSalePurchase($('.sale-purchase-year').val() || new Date().getFullYear());
});
