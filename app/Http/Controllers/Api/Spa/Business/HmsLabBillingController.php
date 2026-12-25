<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsDischargeBill;
use App\Models\HmsDoctor;
use App\Models\HmsInsuranceProvider;
use App\Models\HmsIpdAdmission;
use App\Models\HmsLabOrder;
use App\Models\HmsLabTest;
use App\Models\HmsPatient;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class HmsLabBillingController extends Controller
{
    public function meta(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        return response()->json([
            'tests' => HmsLabTest::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(),
            'patients' => HmsPatient::where('business_id', $businessId)->latest()->limit(200)->get(['id', 'uhid', 'name', 'insurance_provider', 'insurance_policy_no']),
            'doctors' => HmsDoctor::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'consultation_fee']),
            'admissions' => HmsIpdAdmission::with(['patient:id,uhid,name,insurance_provider,insurance_policy_no', 'ward:id,name,daily_rate', 'bed:id,bed_no', 'doctor:id,name,consultation_fee'])
                ->where('business_id', $businessId)
                ->latest('admitted_at')
                ->limit(100)
                ->get(),
            'insurance_providers' => HmsInsuranceProvider::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(),
        ]);
    }

    // ------------------------------------------------------------------
    // Lab Test Catalog
    // ------------------------------------------------------------------
    public function tests(Request $request): JsonResponse
    {
        $rows = HmsLabTest::where('business_id', $request->user()->business_id)->orderBy('category')->orderBy('name')->get();
        return response()->json(['data' => $rows]);
    }

    public function storeTest(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => ['nullable', 'string', 'max:30'],
            'category' => ['required', 'string', 'max:60'],
            'sample_type' => ['nullable', 'string', 'max:60'],
            'price' => ['required', 'numeric', 'min:0'],
            'normal_range' => ['nullable', 'string', 'max:120'],
            'unit' => ['nullable', 'string', 'max:30'],
        ]);

        $test = HmsLabTest::create(array_merge($data, [
            'business_id' => $request->user()->business_id,
            'code' => !empty($data['code']) ? strtoupper(trim($data['code'])) : null,
            'status' => true,
        ]));

        return response()->json(['message' => __('Lab test added to catalog.'), 'data' => $test], 201);
    }

    public function destroyTest(Request $request, HmsLabTest $test): JsonResponse
    {
        abort_if($test->business_id !== $request->user()->business_id, 403);
        $test->delete();
        return response()->json(['message' => __('Lab test deleted.')]);
    }

    // ------------------------------------------------------------------
    // Lab Orders & Results
    // ------------------------------------------------------------------
    public function orders(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $all = HmsLabOrder::where('business_id', $businessId)->get(['status', 'is_abnormal', 'price']);
        $summary = [
            'ordered' => $all->where('status', 'ordered')->count(),
            'sample_collected' => $all->where('status', 'sample_collected')->count(),
            'completed' => $all->where('status', 'completed')->count(),
            'abnormal' => $all->where('is_abnormal', true)->count(),
            'revenue' => round((float) $all->where('status', '!=', 'cancelled')->sum('price'), 2),
        ];

        $rows = HmsLabOrder::with([
            'patient:id,uhid,name,gender,age',
            'doctor:id,name',
            'admission:id,admission_no',
            'test:id,name,code,category,sample_type,normal_range,unit',
        ])
            ->where('business_id', $businessId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('order_no', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"))
                        ->orWhereHas('test', fn ($t) => $t->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'summary' => $summary,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function storeOrder(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'patient_id' => ['required', Rule::exists('hms_patients', 'id')->where('business_id', $businessId)],
            'doctor_id' => ['nullable', Rule::exists('hms_doctors', 'id')->where('business_id', $businessId)],
            'admission_id' => ['nullable', Rule::exists('hms_ipd_admissions', 'id')->where('business_id', $businessId)],
            'test_id' => ['required', Rule::exists('hms_lab_tests', 'id')->where('business_id', $businessId)],
        ]);

        HmsPatient::where('business_id', $businessId)->findOrFail($data['patient_id']);
        $test = HmsLabTest::where('business_id', $businessId)->findOrFail($data['test_id']);

        $order = HmsLabOrder::create([
            'business_id' => $businessId,
            'patient_id' => $data['patient_id'],
            'doctor_id' => $data['doctor_id'] ?? null,
            'admission_id' => $data['admission_id'] ?? null,
            'test_id' => $test->id,
            'price' => (float) $test->price,
            'status' => 'ordered',
            'ordered_at' => now(),
        ]);

        return response()->json([
            'message' => __('Lab order :no created.', ['no' => $order->order_no]),
            'data' => $order->load(['patient:id,uhid,name', 'test:id,name,category']),
        ], 201);
    }

    public function updateOrderResult(Request $request, HmsLabOrder $order): JsonResponse
    {
        abort_if($order->business_id !== $request->user()->business_id, 403);
        $data = $request->validate([
            'status' => ['required', 'in:ordered,sample_collected,completed,cancelled'],
            'result_value' => ['nullable', 'string', 'max:191'],
            'result_notes' => ['nullable', 'string', 'max:2000'],
            'is_abnormal' => ['nullable', 'boolean'],
        ]);

        $order->update([
            'status' => $data['status'],
            'result_value' => array_key_exists('result_value', $data) ? $data['result_value'] : $order->result_value,
            'result_notes' => array_key_exists('result_notes', $data) ? $data['result_notes'] : $order->result_notes,
            'is_abnormal' => (bool) ($data['is_abnormal'] ?? $order->is_abnormal),
            'completed_at' => $data['status'] === 'completed' ? now() : $order->completed_at,
        ]);

        return response()->json(['message' => __('Lab order updated.'), 'data' => $order->fresh()]);
    }

    // ------------------------------------------------------------------
    // Insurance / TPA Directory
    // ------------------------------------------------------------------
    public function insurance(Request $request): JsonResponse
    {
        $rows = HmsInsuranceProvider::where('business_id', $request->user()->business_id)->orderBy('name')->get();
        return response()->json(['data' => $rows]);
    }

    public function storeInsurance(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'tpa_code' => ['nullable', 'string', 'max:40'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
        ]);

        $tpa = HmsInsuranceProvider::create(array_merge($data, [
            'business_id' => $request->user()->business_id,
            'status' => true,
        ]));

        return response()->json(['message' => __('Insurance / TPA provider saved.'), 'data' => $tpa], 201);
    }

    public function destroyInsurance(Request $request, HmsInsuranceProvider $provider): JsonResponse
    {
        abort_if($provider->business_id !== $request->user()->business_id, 403);
        $provider->delete();
        return response()->json(['message' => __('TPA provider deleted.')]);
    }

    // ------------------------------------------------------------------
    // Consolidated IPD Discharge Billing
    // ------------------------------------------------------------------
    public function billingPreview(Request $request, HmsIpdAdmission $admission): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($admission->business_id !== $businessId, 403);

        $admission->load(['patient:id,uhid,name,gender,age,insurance_provider,insurance_policy_no', 'doctor:id,name,consultation_fee', 'ward:id,name,ward_type,daily_rate', 'bed:id,bed_no']);

        $start = Carbon::parse($admission->admitted_at);
        $end = $admission->discharged_at ? Carbon::parse($admission->discharged_at) : now();
        $roomDays = max(1, (int) ceil(max(1, $start->diffInHours($end)) / 24));
        $dailyRate = (float) ($admission->ward?->daily_rate ?? 0);
        $roomCharges = round($roomDays * $dailyRate, 2);

        $pharmacyCharges = round((float) Sale::where('business_id', $businessId)
            ->where('ipd_admission_id', $admission->id)
            ->sum('totalAmount'), 2);

        $labCharges = round((float) HmsLabOrder::where('business_id', $businessId)
            ->where('admission_id', $admission->id)
            ->where('status', '!=', 'cancelled')
            ->sum('price'), 2);

        $doctorFees = round((float) ($admission->doctor?->consultation_fee ?? 0), 2);
        $advancePaid = round((float) ($admission->advance_amount ?? 0), 2);
        $subtotal = round($roomCharges + $pharmacyCharges + $labCharges + $doctorFees, 2);

        return response()->json([
            'admission' => $admission,
            'room_days' => $roomDays,
            'daily_rate' => $dailyRate,
            'room_charges' => $roomCharges,
            'pharmacy_charges' => $pharmacyCharges,
            'lab_charges' => $labCharges,
            'doctor_fees' => $doctorFees,
            'advance_paid' => $advancePaid,
            'subtotal' => $subtotal,
            'net_payable' => max(0, round($subtotal - $advancePaid, 2)),
        ]);
    }

    public function bills(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $all = HmsDischargeBill::where('business_id', $businessId)->get(['subtotal', 'tpa_approved_amount', 'paid_amount', 'balance_due']);
        $summary = [
            'total_billed' => round((float) $all->sum('subtotal'), 2),
            'tpa_approved' => round((float) $all->sum('tpa_approved_amount'), 2),
            'collected' => round((float) $all->sum('paid_amount'), 2),
            'pending_balance' => round((float) $all->sum('balance_due'), 2),
        ];

        $rows = HmsDischargeBill::with([
            'patient:id,uhid,name,gender,age,phone',
            'admission:id,admission_no,admitted_at,discharged_at',
        ])
            ->where('business_id', $businessId)
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('bill_no', 'like', "%{$search}%")
                        ->orWhere('tpa_claim_no', 'like', "%{$search}%")
                        ->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"));
                });
            })
            ->latest('billed_at')
            ->paginate($perPage);

        return response()->json([
            'summary' => $summary,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function storeBill(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'admission_id' => ['required', Rule::exists('hms_ipd_admissions', 'id')->where('business_id', $businessId)],
            'room_days' => ['required', 'integer', 'min:1'],
            'room_charges' => ['required', 'numeric', 'min:0'],
            'pharmacy_charges' => ['required', 'numeric', 'min:0'],
            'lab_charges' => ['required', 'numeric', 'min:0'],
            'doctor_fees' => ['nullable', 'numeric', 'min:0'],
            'other_charges' => ['nullable', 'numeric', 'min:0'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tpa_provider' => ['nullable', 'string', 'max:150'],
            'tpa_claim_no' => ['nullable', 'string', 'max:80'],
            'tpa_approved_amount' => ['nullable', 'numeric', 'min:0'],
            'advance_paid' => ['nullable', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $admission = HmsIpdAdmission::where('business_id', $businessId)->findOrFail($data['admission_id']);

        $bill = DB::transaction(function () use ($businessId, $admission, $data) {
            $subtotal = round(
                (float) $data['room_charges']
                + (float) $data['pharmacy_charges']
                + (float) $data['lab_charges']
                + (float) ($data['doctor_fees'] ?? 0)
                + (float) ($data['other_charges'] ?? 0),
                2
            );
            $disc = (float) ($data['discount_amount'] ?? 0);
            $tpaAmt = (float) ($data['tpa_approved_amount'] ?? 0);
            $adv = (float) ($data['advance_paid'] ?? $admission->advance_amount ?? 0);
            $netPayable = max(0, round($subtotal - $disc - $tpaAmt - $adv, 2));
            $paid = (float) ($data['paid_amount'] ?? 0);
            $balance = max(0, round($netPayable - $paid, 2));
            $status = $balance <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'pending');

            $bill = HmsDischargeBill::create([
                'business_id' => $businessId,
                'admission_id' => $admission->id,
                'patient_id' => $admission->patient_id,
                'room_days' => (int) $data['room_days'],
                'room_charges' => (float) $data['room_charges'],
                'pharmacy_charges' => (float) $data['pharmacy_charges'],
                'lab_charges' => (float) $data['lab_charges'],
                'doctor_fees' => (float) ($data['doctor_fees'] ?? 0),
                'other_charges' => (float) ($data['other_charges'] ?? 0),
                'subtotal' => $subtotal,
                'discount_amount' => $disc,
                'tpa_provider' => !empty($data['tpa_provider']) ? trim($data['tpa_provider']) : null,
                'tpa_claim_no' => !empty($data['tpa_claim_no']) ? trim($data['tpa_claim_no']) : null,
                'tpa_approved_amount' => $tpaAmt,
                'advance_paid' => $adv,
                'net_payable' => $netPayable,
                'paid_amount' => $paid,
                'balance_due' => $balance,
                'payment_status' => $status,
                'notes' => !empty($data['notes']) ? trim($data['notes']) : null,
                'billed_at' => now(),
            ]);

            if ($status === 'paid') {
                Sale::where('business_id', $businessId)
                    ->where('ipd_admission_id', $admission->id)
                    ->update(['isPaid' => 1, 'dueAmount' => 0, 'paidAmount' => DB::raw('totalAmount')]);
            }

            return $bill;
        });

        return response()->json([
            'message' => __('Consolidated bill :no generated.', ['no' => $bill->bill_no]),
            'data' => $bill->load(['patient:id,uhid,name,gender,age,phone', 'admission:id,admission_no,admitted_at,discharged_at']),
        ], 201);
    }
}
