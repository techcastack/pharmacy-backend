<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\BusinessCategory;
use App\Models\Plan;
use App\Models\PlanSubscribe;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $year = (int) $request->input('year', date('Y'));

        $kpis = [
            'total_businesses' => Business::count(),
            'active_businesses' => Business::whereDate('will_expire', '>=', now())->count(),
            'expired_businesses' => Business::whereDate('will_expire', '<', now())->count(),
            'plan_subscribes' => PlanSubscribe::count(),
            'business_categories' => BusinessCategory::count(),
            'total_plans' => Plan::count(),
            'total_staffs' => User::whereNotIn('role', ['superadmin', 'staff', 'shop-owner'])->count(),
            'total_revenue' => (float) PlanSubscribe::where('payment_status', 'paid')->sum('price'),
        ];

        $recentBusinesses = Business::with([
            'enrolled_plan:id,plan_id',
            'enrolled_plan.plan:id,subscriptionName',
            'category:id,name',
        ])
            ->latest()
            ->take(6)
            ->get();

        $monthlyRows = PlanSubscribe::whereYear('created_at', $year)
            ->selectRaw('MONTH(created_at) as month_num, SUM(price) as total_amount, COUNT(*) as total_count')
            ->groupBy('month_num')
            ->orderBy('month_num')
            ->get()
            ->keyBy('month_num');

        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        $yearlySubscriptions = [];
        foreach ($months as $index => $label) {
            $row = $monthlyRows->get($index + 1);
            $yearlySubscriptions[] = [
                'month' => $label,
                'total_amount' => $row ? (float) $row->total_amount : 0,
                'total_count' => $row ? (int) $row->total_count : 0,
            ];
        }

        $plansOverview = PlanSubscribe::with('plan:id,subscriptionName')
            ->select('plan_id', DB::raw('COUNT(*) as plan_count'), DB::raw('SUM(price) as total_amount'))
            ->whereYear('created_at', $year)
            ->groupBy('plan_id')
            ->orderByDesc('plan_count')
            ->limit(5)
            ->get()
            ->map(fn ($item) => [
                'plan_id' => $item->plan_id,
                'name' => $item->plan->subscriptionName ?? 'Unknown',
                'plan_count' => (int) $item->plan_count,
                'total_amount' => (float) $item->total_amount,
            ]);

        return response()->json([
            'year' => $year,
            'kpis' => $kpis,
            'recent_businesses' => $recentBusinesses,
            'yearly_subscriptions' => $yearlySubscriptions,
            'plans_overview' => $plansOverview,
        ]);
    }
}
