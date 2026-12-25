<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\HmsIpdAdmission;
use App\Models\HmsWard;
use App\Models\HmsWardIndent;
use App\Models\HmsWardIndentItem;
use App\Models\PaymentType;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleDetails;
use App\Models\Stock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;

class HmsIndentController extends Controller
{
    public function meta(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        return response()->json([
            'admissions' => HmsIpdAdmission::with(['patient:id,uhid,name', 'ward:id,name', 'bed:id,bed_no'])
                ->where('business_id', $businessId)
                ->where('status', 'admitted')
                ->latest('admitted_at')
                ->get(['id', 'admission_no', 'patient_id', 'ward_id', 'bed_id']),
            'wards' => HmsWard::where('business_id', $businessId)->where('status', true)->orderBy('name')->get(['id', 'name', 'ward_type']),
            'products' => Product::where('business_id', $businessId)
                ->withSum('stocks', 'productStock')
                ->orderBy('productName')
                ->get(['id', 'productName', 'productCode', 'sales_price', 'rack_location', 'drug_schedule']),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $status = $request->input('status');
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);

        $all = HmsWardIndent::with('items:id,indent_id,issued_qty,returned_qty,unit_price')
            ->where('business_id', $businessId)
            ->get(['id', 'status']);

        $netValue = 0.0;
        $returnedValue = 0.0;
        foreach ($all as $ind) {
            foreach ($ind->items as $it) {
                $issued = (float) $it->issued_qty;
                $ret = (float) $it->returned_qty;
                $price = (float) $it->unit_price;
                $returnedValue += $ret * $price;
                $netValue += max(0, $issued - $ret) * $price;
            }
        }

        $rows = HmsWardIndent::with([
            'admission.patient:id,uhid,name',
            'admission.bed:id,bed_no',
            'ward:id,name,ward_type',
            'items',
            'issuedSale:id,invoiceNumber,totalAmount,dueAmount',
        ])
            ->where('business_id', $businessId)
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('indent_no', 'like', "%{$search}%")
                        ->orWhere('requested_by', 'like', "%{$search}%")
                        ->orWhereHas('admission.patient', fn ($p) => $p->where('name', 'like', "%{$search}%")->orWhere('uhid', 'like', "%{$search}%"));
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'summary' => [
                'pending' => $all->where('status', 'pending')->count(),
                'issued' => $all->whereIn('status', ['issued', 'partially_returned'])->count(),
                'returned' => $all->whereIn('status', ['returned', 'partially_returned'])->count(),
                'returned_value' => round($returnedValue, 2),
                'net_value' => round($netValue, 2),
            ],
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $data = $request->validate([
            'admission_id' => ['nullable', Rule::exists('hms_ipd_admissions', 'id')->where('business_id', $businessId)],
            'ward_id' => ['nullable', Rule::exists('hms_wards', 'id')->where('business_id', $businessId)],
            'priority' => ['nullable', 'in:routine,urgent,stat'],
            'notes' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', Rule::exists('products', 'id')->where('business_id', $businessId)],
            'items.*.qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        $wardId = !empty($data['ward_id']) ? (int) $data['ward_id'] : null;
        if (!empty($data['admission_id'])) {
            $adm = HmsIpdAdmission::where('business_id', $businessId)->findOrFail($data['admission_id']);
            $wardId = $wardId ?? $adm->ward_id;
        }

        $indent = DB::transaction(function () use ($businessId, $data, $wardId, $request) {
            $indent = HmsWardIndent::create([
                'business_id' => $businessId,
                'admission_id' => $data['admission_id'] ?? null,
                'ward_id' => $wardId,
                'requested_by' => $request->user()->name,
                'priority' => $data['priority'] ?? 'routine',
                'status' => 'pending',
                'notes' => !empty($data['notes']) ? trim($data['notes']) : null,
            ]);

            foreach ($data['items'] as $item) {
                $prod = Product::where('business_id', $businessId)->findOrFail($item['product_id']);
                HmsWardIndentItem::create([
                    'indent_id' => $indent->id,
                    'product_id' => $prod->id,
                    'medicine_name' => $prod->productName,
                    'requested_qty' => (float) $item['qty'],
                    'issued_qty' => 0,
                    'returned_qty' => 0,
                ]);
            }

            return $indent;
        });

        return response()->json([
            'message' => __('Ward indent :no raised.', ['no' => $indent->indent_no]),
            'data' => $indent->load(['admission.patient:id,uhid,name', 'ward:id,name', 'items']),
        ], 201);
    }

    public function issue(Request $request, HmsWardIndent $indent): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($indent->business_id !== $businessId, 403);
        if ($indent->status !== 'pending') {
            return response()->json(['message' => __('Only pending indents can be issued.')], 422);
        }

        $indent->load(['items', 'admission']);

        $result = DB::transaction(function () use ($businessId, $indent, $request) {
            $pt = PaymentType::firstOrCreate(['business_id' => $businessId, 'name' => 'Cash'], ['status' => 1]);
            $totalAmount = 0.0;
            $saleLines = [];

            foreach ($indent->items as $item) {
                $needQty = (float) $item->requested_qty;
                // Pick earliest-expiry non-expired FEFO stock with sufficient balance
                $stock = Stock::where('business_id', $businessId)
                    ->where('product_id', $item->product_id)
                    ->where('productStock', '>=', $needQty)
                    ->where(function ($sub) {
                        $sub->whereDate('expire_date', '>=', now()->toDateString())
                            ->orWhereNull('expire_date');
                    })
                    ->orderByRaw('expire_date IS NULL, expire_date ASC, id ASC')
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    abort(422, "Insufficient non-expired stock for {$item->medicine_name} (requested: {$needQty}).");
                }

                $stock->decrement('productStock', $needQty);
                $price = (float) ($stock->sales_price ?? 0);
                $cost = (float) ($stock->purchase_with_tax ?? 0);
                $lineTotal = round($price * $needQty, 2);
                $totalAmount += $lineTotal;

                $item->update([
                    'issued_qty' => $needQty,
                    'stock_id' => $stock->id,
                    'batch_no' => $stock->batch_no,
                    'unit_price' => $price,
                ]);

                $saleLines[] = [
                    'product_id' => $item->product_id,
                    'stock_id' => $stock->id,
                    'batch_no' => $stock->batch_no,
                    'price' => $price,
                    'net_price' => $price,
                    'purchase_price' => $cost,
                    'lossProfit' => ($price - $cost) * $needQty,
                    'quantities' => $needQty,
                    'expire_date' => $stock->expire_date,
                ];
            }

            $sale = Sale::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'patient_id' => $indent->admission?->patient_id,
                'doctor_id' => $indent->admission?->doctor_id,
                'ipd_admission_id' => $indent->admission_id,
                'type' => 'ipd_indent',
                'saleDate' => now(),
                'payment_type_id' => $pt->id,
                'totalAmount' => $totalAmount,
                'actual_total_amount' => $totalAmount,
                'paidAmount' => 0,
                'dueAmount' => $totalAmount,
                'isPaid' => 0,
                'lossProfit' => collect($saleLines)->sum('lossProfit'),
                'meta' => ['indent_no' => $indent->indent_no],
            ]);

            foreach ($saleLines as &$sl) {
                $sl['sale_id'] = $sale->id;
            }
            SaleDetails::insert($saleLines);

            $indent->update([
                'status' => 'issued',
                'issued_sale_id' => $sale->id,
                'issued_at' => now(),
            ]);

            return [$indent->fresh(), $sale];
        });

        return response()->json([
            'message' => __('Indent :no issued from FEFO stock & posted to IPD bill (:inv).', [
                'no' => $indent->indent_no,
                'inv' => $result[1]->invoiceNumber,
            ]),
            'data' => $result[0]->load(['items', 'issuedSale:id,invoiceNumber,totalAmount,dueAmount']),
        ]);
    }

    public function returnItems(Request $request, HmsWardIndent $indent): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($indent->business_id !== $businessId, 403);
        if (!in_array($indent->status, ['issued', 'partially_returned'], true)) {
            return response()->json(['message' => __('Only issued indents can accept discharge returns.')], 422);
        }

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.indent_item_id' => ['required', 'exists:hms_ward_indent_items,id'],
            'items.*.return_qty' => ['required', 'numeric', 'min:0.01'],
        ]);

        $indent->load('items');

        $creditAmount = DB::transaction(function () use ($businessId, $indent, $data) {
            $credit = 0.0;

            foreach ($data['items'] as $row) {
                $item = $indent->items->firstWhere('id', (int) $row['indent_item_id']);
                if (!$item) {
                    abort(422, 'Indent item not found.');
                }
                $maxReturnable = (float) $item->issued_qty - (float) $item->returned_qty;
                $retQty = (float) $row['return_qty'];
                if ($retQty > $maxReturnable) {
                    abort(422, "Cannot return {$retQty} of {$item->medicine_name}. Max returnable: {$maxReturnable}.");
                }

                if ($item->stock_id) {
                    $stock = Stock::where('business_id', $businessId)->where('id', $item->stock_id)->first();
                    if ($stock) {
                        $stock->increment('productStock', $retQty);
                    }
                }

                $item->update(['returned_qty' => round((float) $item->returned_qty + $retQty, 2)]);
                $credit += round($retQty * (float) $item->unit_price, 2);
            }

            if ($indent->issued_sale_id && $credit > 0) {
                $sale = Sale::where('business_id', $businessId)->find($indent->issued_sale_id);
                if ($sale) {
                    $sale->update([
                        'totalAmount' => max(0, round((float) $sale->totalAmount - $credit, 2)),
                        'dueAmount' => max(0, round((float) $sale->dueAmount - $credit, 2)),
                    ]);
                }
            }

            $freshItems = $indent->items()->get();
            $allReturned = $freshItems->every(fn ($i) => (float) $i->returned_qty >= (float) $i->issued_qty);
            $indent->update(['status' => $allReturned ? 'returned' : 'partially_returned']);

            return $credit;
        });

        return response()->json([
            'message' => __('Discharge medicine return restocked (Credit: :amt).', ['amt' => number_format($creditAmount, 2)]),
            'credit_amount' => round($creditAmount, 2),
            'data' => $indent->fresh()->load(['items', 'issuedSale:id,invoiceNumber,totalAmount,dueAmount']),
        ]);
    }

    public function cancel(Request $request, HmsWardIndent $indent): JsonResponse
    {
        abort_if($indent->business_id !== $request->user()->business_id, 403);
        if ($indent->status !== 'pending') {
            return response()->json(['message' => __('Only pending indents can be cancelled.')], 422);
        }
        $indent->update(['status' => 'cancelled']);
        return response()->json(['message' => __('Indent cancelled.'), 'data' => $indent->fresh()]);
    }
}
