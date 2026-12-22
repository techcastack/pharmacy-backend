<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\PaymentType;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BranchController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $activeBizId = (int) $user->business_id;

        $branches = $user->businesses()
            ->orderBy('businesses.companyName')
            ->get([
                'businesses.id',
                'businesses.companyName',
                'businesses.app_mode',
                'businesses.address',
                'businesses.phoneNumber',
                'businesses.tax_no',
                'businesses.dl_number',
                'businesses.pictureUrl',
            ])
            ->map(fn (Business $b) => [
                'id' => $b->id,
                'companyName' => $b->companyName,
                'app_mode' => $b->app_mode ?? 'pharmacy',
                'address' => $b->address,
                'phoneNumber' => $b->phoneNumber,
                'tax_no' => $b->tax_no,
                'dl_number' => $b->dl_number,
                'pictureUrl' => $b->pictureUrl,
                'role' => $b->pivot->role ?? 'staff',
                'is_default' => (bool) ($b->pivot->is_default ?? false),
                'is_active' => $b->id === $activeBizId,
            ])
            ->values();

        return response()->json([
            'active_business_id' => $activeBizId,
            'data' => $branches,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        // Only an owner in the active branch can create new branches under their account
        $isOwner = $user->role === 'shop-owner';
        if (!$isOwner) {
            return response()->json([
                'message' => __('Only the owner can add a new hospital or pharmacy branch.'),
            ], 403);
        }

        $validated = $request->validate([
            'companyName' => ['required', 'string', 'max:255'],
            'app_mode' => ['required', 'in:pharmacy,hospital'],
            'phoneNumber' => ['nullable', 'string', 'max:60'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_name' => ['nullable', 'string', 'max:100'],
            'tax_no' => ['nullable', 'string', 'max:100'],
            'dl_number' => ['nullable', 'string', 'max:100'],
            'business_category_id' => ['nullable', 'integer', 'exists:business_categories,id'],
        ]);

        $currentBiz = Business::find($user->business_id);

        $branch = DB::transaction(function () use ($user, $currentBiz, $validated) {
            $branch = Business::create([
                'companyName' => trim($validated['companyName']),
                'app_mode' => $validated['app_mode'],
                'phoneNumber' => !empty($validated['phoneNumber']) ? trim($validated['phoneNumber']) : null,
                'address' => !empty($validated['address']) ? trim($validated['address']) : null,
                'tax_name' => !empty($validated['tax_name']) ? trim($validated['tax_name']) : null,
                'tax_no' => !empty($validated['tax_no']) ? trim($validated['tax_no']) : null,
                'dl_number' => !empty($validated['dl_number']) ? trim($validated['dl_number']) : null,
                'business_category_id' => $validated['business_category_id'] ?? ($currentBiz?->business_category_id ?? 1),
                'plan_subscribe_id' => $currentBiz?->plan_subscribe_id,
                'subscriptionDate' => $currentBiz?->subscriptionDate ?? now(),
                'will_expire' => $currentBiz?->will_expire,
                'shopOpeningBalance' => 0,
                'remainingShopBalance' => 0,
            ]);

            DB::table('business_user')->insert([
                'user_id' => $user->id,
                'business_id' => $branch->id,
                'role' => 'shop-owner',
                'is_default' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            PaymentType::create([
                'business_id' => $branch->id,
                'name' => 'Cash',
                'status' => 1,
            ]);

            return $branch;
        });

        return response()->json([
            'message' => __('New branch created successfully.'),
            'data' => [
                'id' => $branch->id,
                'companyName' => $branch->companyName,
                'app_mode' => $branch->app_mode,
                'address' => $branch->address,
                'phoneNumber' => $branch->phoneNumber,
                'tax_no' => $branch->tax_no,
                'dl_number' => $branch->dl_number,
                'role' => 'shop-owner',
                'is_default' => false,
                'is_active' => false,
            ],
        ], 201);
    }

    public function overview(Request $request): JsonResponse
    {
        $user = $request->user();
        $activeBizId = (int) $user->business_id;
        $today = Carbon::today()->toDateString();
        $monthStart = Carbon::now()->startOfMonth()->toDateString();

        $branches = $user->businesses()
            ->orderBy('businesses.companyName')
            ->get([
                'businesses.id',
                'businesses.companyName',
                'businesses.app_mode',
                'businesses.address',
                'businesses.phoneNumber',
                'businesses.tax_no',
                'businesses.dl_number',
            ]);

        $hasHmsAppts = Schema::hasTable('hms_appointments');
        $hasHmsIpd = Schema::hasTable('hms_ipd_admissions');
        $hasHmsBeds = Schema::hasTable('hms_beds');

        $bizIds = $branches->pluck('id')->all();

        $salesTodayMap = DB::table('sales')
            ->whereIn('business_id', $bizIds)
            ->whereDate('saleDate', $today)
            ->groupBy('business_id')
            ->selectRaw('business_id, COALESCE(SUM(totalAmount), 0) as total')
            ->pluck('total', 'business_id');

        $salesMonthMap = DB::table('sales')
            ->whereIn('business_id', $bizIds)
            ->whereDate('saleDate', '>=', $monthStart)
            ->groupBy('business_id')
            ->selectRaw('business_id, COALESCE(SUM(totalAmount), 0) as total')
            ->pluck('total', 'business_id');

        $stockQtyMap = DB::table('stocks')
            ->whereIn('business_id', $bizIds)
            ->groupBy('business_id')
            ->selectRaw('business_id, COALESCE(SUM(productStock), 0) as total')
            ->pluck('total', 'business_id');

        $opdTodayMap = $hasHmsAppts
            ? DB::table('hms_appointments')
                ->whereIn('business_id', $bizIds)
                ->whereDate('appointment_date', $today)
                ->groupBy('business_id')
                ->selectRaw('business_id, COUNT(*) as cnt')
                ->pluck('cnt', 'business_id')
            : collect();

        $activeIpdMap = $hasHmsIpd
            ? DB::table('hms_ipd_admissions')
                ->whereIn('business_id', $bizIds)
                ->where('status', 'admitted')
                ->groupBy('business_id')
                ->selectRaw('business_id, COUNT(*) as cnt')
                ->pluck('cnt', 'business_id')
            : collect();

        $bedsMap = $hasHmsBeds
            ? DB::table('hms_beds')
                ->whereIn('business_id', $bizIds)
                ->groupBy('business_id')
                ->selectRaw("business_id, COUNT(*) as total, SUM(CASE WHEN status = 'occupied' THEN 1 ELSE 0 END) as occupied")
                ->get()
                ->keyBy('business_id')
            : collect();

        $rows = [];
        $totals = [
            'total_branches' => $branches->count(),
            'hospital_count' => 0,
            'store_count' => 0,
            'sales_today' => 0.0,
            'sales_month' => 0.0,
            'stock_qty' => 0.0,
            'opd_today' => 0,
            'active_ipd' => 0,
            'total_beds' => 0,
            'occupied_beds' => 0,
        ];

        foreach ($branches as $b) {
            $mode = $b->app_mode ?? 'pharmacy';
            $isHosp = $mode === 'hospital';
            $salesToday = round((float) ($salesTodayMap[$b->id] ?? 0), 2);
            $salesMonth = round((float) ($salesMonthMap[$b->id] ?? 0), 2);
            $stockQty = round((float) ($stockQtyMap[$b->id] ?? 0), 2);
            $opdToday = $isHosp ? (int) ($opdTodayMap[$b->id] ?? 0) : 0;
            $activeIpd = $isHosp ? (int) ($activeIpdMap[$b->id] ?? 0) : 0;
            $bedInfo = $bedsMap->get($b->id);
            $totalBeds = $isHosp ? (int) ($bedInfo->total ?? 0) : 0;
            $occBeds = $isHosp ? (int) ($bedInfo->occupied ?? 0) : 0;

            $totals[$isHosp ? 'hospital_count' : 'store_count']++;
            $totals['sales_today'] += $salesToday;
            $totals['sales_month'] += $salesMonth;
            $totals['stock_qty'] += $stockQty;
            $totals['opd_today'] += $opdToday;
            $totals['active_ipd'] += $activeIpd;
            $totals['total_beds'] += $totalBeds;
            $totals['occupied_beds'] += $occBeds;

            $rows[] = [
                'id' => $b->id,
                'companyName' => $b->companyName,
                'app_mode' => $mode,
                'is_active' => $b->id === $activeBizId,
                'sales_today' => $salesToday,
                'sales_month' => $salesMonth,
                'stock_qty' => $stockQty,
                'opd_today' => $opdToday,
                'active_ipd' => $activeIpd,
                'total_beds' => $totalBeds,
                'occupied_beds' => $occBeds,
                'occupancy_pct' => $totalBeds > 0 ? round(($occBeds / $totalBeds) * 100) : 0,
            ];
        }

        $totals['sales_today'] = round($totals['sales_today'], 2);
        $totals['sales_month'] = round($totals['sales_month'], 2);
        $totals['stock_qty'] = round($totals['stock_qty'], 2);

        return response()->json([
            'totals' => $totals,
            'branches' => $rows,
        ]);
    }

    public function switch(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'business_id' => ['required', 'integer'],
        ]);

        $targetId = (int) $data['business_id'];
        $pivot = DB::table('business_user')
            ->where('user_id', $user->id)
            ->where('business_id', $targetId)
            ->first();

        if (!$pivot) {
            return response()->json([
                'message' => __('You do not have access to this branch/store.'),
                'code' => 'BRANCH_ACCESS_DENIED',
            ], 403);
        }

        $branch = Business::findOrFail($targetId);

        // Persist as user's active branch so full page reloads stay on it
        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'business_id' => $branch->id,
                'role' => $pivot->role ?: $user->role,
                'hms_doctor_id' => $pivot->hms_doctor_id,
                'staff_preset' => $pivot->staff_preset,
                'visibility' => $pivot->visibility,
                'updated_at' => now(),
            ]);

        return response()->json([
            'message' => __('Switched to :name.', ['name' => $branch->companyName]),
            'active_business_id' => $branch->id,
            'business' => [
                'id' => $branch->id,
                'companyName' => $branch->companyName,
                'app_mode' => $branch->app_mode ?? 'pharmacy',
                'dl_number' => $branch->dl_number ?? null,
            ],
        ]);
    }
}
