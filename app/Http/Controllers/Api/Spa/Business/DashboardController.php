<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Party;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\Stock;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $year = (int) $request->input('year', date('Y'));

        $payload = Cache::remember("spa:dashboard:{$businessId}:{$year}", 15, function () use ($businessId, $year) {
            $business = Business::with('enrolled_plan.plan:id,subscriptionName')->find($businessId);

            $saleStats = DB::table('sales')
                ->where('business_id', $businessId)
                ->selectRaw('COALESCE(SUM(totalAmount), 0) as total_sales, COALESCE(SUM(CASE WHEN party_id IS NULL THEN dueAmount ELSE 0 END), 0) as walkin_due')
                ->first();

            $partyStats = DB::table('parties')
                ->where('business_id', $businessId)
                ->selectRaw("
                    SUM(CASE WHEN type != 'Supplier' THEN 1 ELSE 0 END) as total_customer,
                    SUM(CASE WHEN type = 'Supplier' THEN 1 ELSE 0 END) as total_supplier,
                    COALESCE(SUM(CASE WHEN type != 'Supplier' THEN due ELSE 0 END), 0) as customer_due,
                    COALESCE(SUM(CASE WHEN type = 'Supplier' THEN due ELSE 0 END), 0) as supplier_due
                ")
                ->first();

            $today = Carbon::today()->toDateString();
            $stockStats = DB::table('stocks')
                ->where('business_id', $businessId)
                ->selectRaw('COALESCE(SUM(productStock), 0) as total_stock, SUM(CASE WHEN expire_date IS NOT NULL AND expire_date < ? AND productStock > 0 THEN 1 ELSE 0 END) as expired_count', [$today])
                ->first();

            $kpis = [
                'total_sales' => (float) ($saleStats->total_sales ?? 0),
                'total_purchase' => (float) Purchase::where('business_id', $businessId)->sum('totalAmount'),
                'total_income' => (float) Income::where('business_id', $businessId)->sum('amount'),
                'total_expense' => (float) Expense::where('business_id', $businessId)->sum('amount'),
                'total_customer' => (int) ($partyStats->total_customer ?? 0),
                'total_supplier' => (int) ($partyStats->total_supplier ?? 0),
                'total_stock' => (float) ($stockStats->total_stock ?? 0),
                'expired_count' => (int) ($stockStats->expired_count ?? 0),
                'customer_due' => (float) ($partyStats->customer_due ?? 0) + (float) ($saleStats->walkin_due ?? 0),
                'supplier_due' => (float) ($partyStats->supplier_due ?? 0),
                'remaining_balance' => (float) ($business->remainingShopBalance ?? 0),
            ];

            $lowStocks = Stock::where('business_id', $businessId)
                ->whereHas('product', fn ($q) => $q->whereColumn('productStock', '<=', 'alert_qty'))
                ->with('product:id,productName,alert_qty')
                ->latest()
                ->take(5)
                ->get();

            $expiredStocks = Stock::with('product:id,productName')
                ->where('business_id', $businessId)
                ->whereNotNull('expire_date')
                ->where('expire_date', '<', $today)
                ->where('productStock', '>', 0)
                ->latest()
                ->take(5)
                ->get();

            $topProducts = DB::table('sale_details')
                ->join('sales', 'sales.id', '=', 'sale_details.sale_id')
                ->join('products', 'products.id', '=', 'sale_details.product_id')
                ->where('sales.business_id', $businessId)
                ->select(
                    'products.id',
                    'products.productName',
                    'sale_details.batch_no',
                    'sale_details.price',
                    DB::raw('SUM(sale_details.quantities) as total_quantity')
                )
                ->groupBy('products.id', 'products.productName', 'sale_details.batch_no', 'sale_details.price')
                ->orderByDesc('total_quantity')
                ->limit(5)
                ->get();

            $salesByMonth = Sale::where('business_id', $businessId)
                ->whereYear('saleDate', $year)
                ->selectRaw('MONTH(saleDate) as m, SUM(totalAmount) as total')
                ->groupBy('m')
                ->pluck('total', 'm');

            $purchasesByMonth = Purchase::where('business_id', $businessId)
                ->whereYear('purchaseDate', $year)
                ->selectRaw('MONTH(purchaseDate) as m, SUM(totalAmount) as total')
                ->groupBy('m')
                ->pluck('total', 'm');

            $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            $chart = [];
            foreach ($months as $idx => $label) {
                $m = $idx + 1;
                $chart[] = [
                    'month' => $label,
                    'sales' => (float) ($salesByMonth[$m] ?? 0),
                    'purchases' => (float) ($purchasesByMonth[$m] ?? 0),
                ];
            }

            return [
                'year' => $year,
                'business' => $business,
                'kpis' => $kpis,
                'low_stocks' => $lowStocks,
                'expired_stocks' => $expiredStocks,
                'top_products' => $topProducts,
                'chart' => $chart,
            ];
        });

        return response()->json($payload);
    }
}
