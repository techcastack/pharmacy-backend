<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\DueCollect;
use App\Models\Party;
use App\Models\PaymentType;
use App\Models\Purchase;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class PartyDueController extends Controller
{
    public function parties(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $type = $request->input('type', 'all'); // all | Customer | Supplier
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $parties = Party::query()
            ->where('business_id', $businessId)
            ->when($type === 'Customer', fn ($q) => $q->whereIn('type', ['Retailer', 'Dealer', 'Wholesaler']))
            ->when($type === 'Supplier', fn ($q) => $q->where('type', 'Supplier'))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('type', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $parties->items(),
            'meta' => [
                'current_page' => $parties->currentPage(),
                'last_page' => $parties->lastPage(),
                'per_page' => $parties->perPage(),
                'total' => $parties->total(),
            ],
        ]);
    }

    public function storeParty(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $isSupplier = $request->input('type') === 'Supplier';
        $phoneUnique = Rule::unique('parties')->where(function ($q) use ($businessId, $isSupplier) {
            $q->where('business_id', $businessId);
            if ($isSupplier) {
                $q->where('type', 'Supplier');
            } else {
                $q->where('type', '!=', 'Supplier');
            }
        });

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Retailer,Dealer,Wholesaler,Supplier'],
            'phone' => ['nullable', 'string', 'max:20', $phoneUnique],
            'email' => ['required_if:type,Supplier', 'nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'due' => ['nullable', 'numeric', 'min:0'],
        ], [
            'email.required_if' => __('Email address is mandatory for vendors/suppliers.'),
        ]);

        $due = (float) ($validated['due'] ?? 0);
        $party = Party::create([
            'business_id' => $businessId,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'phone' => $validated['phone'] ?? null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'] ?? null,
            'due' => $due,
            'opening_balance' => $due,
        ]);

        return response()->json(['message' => __('Party created successfully.'), 'data' => $party], 201);
    }

    public function updateParty(Request $request, Party $party): JsonResponse
    {
        $businessId = $request->user()->business_id;
        abort_if($party->business_id !== $businessId, 403);

        $isSupplier = $request->input('type') === 'Supplier';
        $phoneUnique = Rule::unique('parties')->where(function ($q) use ($businessId, $isSupplier) {
            $q->where('business_id', $businessId);
            if ($isSupplier) {
                $q->where('type', 'Supplier');
            } else {
                $q->where('type', '!=', 'Supplier');
            }
        })->ignore($party->id);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Retailer,Dealer,Wholesaler,Supplier'],
            'phone' => ['nullable', 'string', 'max:20', $phoneUnique],
            'email' => ['required_if:type,Supplier', 'nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
        ], [
            'email.required_if' => __('Email address is mandatory for vendors/suppliers.'),
        ]);

        $party->update($validated);
        return response()->json(['message' => __('Party updated successfully.'), 'data' => $party->fresh()]);
    }

    public function destroyParty(Request $request, Party $party): JsonResponse
    {
        abort_if($party->business_id !== $request->user()->business_id, 403);
        $party->delete();
        return response()->json(['message' => __('Party deleted successfully.')]);
    }

    public function dues(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));

        $partyDues = Party::with(['sales_dues:id,party_id,invoiceNumber,dueAmount', 'purchases_dues:id,party_id,invoiceNumber,dueAmount'])
            ->where('business_id', $businessId)
            ->where('due', '>', 0)
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
            ->latest()
            ->get();

        $walkInDues = Sale::where('business_id', $businessId)
            ->whereNull('party_id')
            ->where('dueAmount', '>', 0)
            ->latest()
            ->get(['id', 'invoiceNumber', 'totalAmount', 'paidAmount', 'dueAmount', 'saleDate']);

        $paymentTypes = PaymentType::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']);

        return response()->json([
            'total_supplier_due' => (float) Party::where('business_id', $businessId)->where('type', 'Supplier')->sum('due'),
            'total_customer_due' => (float) Party::where('business_id', $businessId)->where('type', '!=', 'Supplier')->sum('due')
                + (float) $walkInDues->sum('dueAmount'),
            'party_dues' => $partyDues,
            'walk_in_dues' => $walkInDues,
            'payment_types' => $paymentTypes,
        ]);
    }

    public function collectDue(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;

        $validated = $request->validate([
            'party_id' => ['nullable', Rule::exists('parties', 'id')->where('business_id', $businessId)],
            'invoiceNumber' => ['nullable', 'string'],
            'payment_type_id' => ['required', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'payDueAmount' => ['required', 'numeric', 'min:0.01'],
            'paymentDate' => ['nullable', 'date'],
        ]);

        $party = !empty($validated['party_id'])
            ? Party::where('business_id', $businessId)->findOrFail($validated['party_id'])
            : null;

        $invoice = null;
        if (!empty($validated['invoiceNumber'])) {
            if ($party && $party->type === 'Supplier') {
                $invoice = Purchase::where('business_id', $businessId)
                    ->where('party_id', $party->id)
                    ->where('invoiceNumber', $validated['invoiceNumber'])
                    ->first();
            } elseif ($party) {
                $invoice = Sale::where('business_id', $businessId)
                    ->where('party_id', $party->id)
                    ->where('invoiceNumber', $validated['invoiceNumber'])
                    ->first();
            } else {
                $invoice = Sale::where('business_id', $businessId)
                    ->whereNull('party_id')
                    ->where('invoiceNumber', $validated['invoiceNumber'])
                    ->first();
            }

            if (!$invoice) {
                return response()->json(['message' => __('Invoice not found.')], 404);
            }
            if ((float) $validated['payDueAmount'] > (float) $invoice->dueAmount) {
                return response()->json(['message' => __('Cannot pay more than invoice due amount.')], 422);
            }
        } elseif (!$party) {
            return response()->json(['message' => __('Select a party or walk-in invoice.')], 422);
        } elseif ((float) $validated['payDueAmount'] > (float) $party->due) {
            return response()->json(['message' => __('Cannot pay more than party total due.')], 422);
        }

        return DB::transaction(function () use ($businessId, $validated, $party, $invoice, $request) {
            $payAmount = (float) $validated['payDueAmount'];
            $totalDue = $invoice ? (float) $invoice->dueAmount : (float) $party->due;

            $record = DueCollect::create([
                'user_id' => $request->user()->id,
                'business_id' => $businessId,
                'party_id' => $party?->id,
                'sale_id' => $invoice instanceof Sale ? $invoice->id : null,
                'purchase_id' => $invoice instanceof Purchase ? $invoice->id : null,
                'invoiceNumber' => $validated['invoiceNumber'] ?? null,
                'totalDue' => $totalDue,
                'dueAmountAfterPay' => max(0, $totalDue - $payAmount),
                'payDueAmount' => $payAmount,
                'payment_type_id' => $validated['payment_type_id'],
                'paymentDate' => !empty($validated['paymentDate']) ? Carbon::parse($validated['paymentDate']) : now(),
            ]);

            if ($invoice) {
                $invoice->update(['dueAmount' => max(0, $invoice->dueAmount - $payAmount)]);
            }

            $business = Business::findOrFail($businessId);
            if ($party) {
                $business->update([
                    'remainingShopBalance' => $party->type === 'Supplier'
                        ? $business->remainingShopBalance - $payAmount
                        : $business->remainingShopBalance + $payAmount,
                ]);
                $party->update([
                    'due' => max(0, $party->due - $payAmount),
                    'opening_balance' => $invoice ? $party->opening_balance : max(0, $party->opening_balance - $payAmount),
                ]);
            } else {
                $business->update(['remainingShopBalance' => $business->remainingShopBalance + $payAmount]);
            }

            return response()->json(['message' => __('Due payment recorded successfully.'), 'data' => $record], 201);
        });
    }
}
