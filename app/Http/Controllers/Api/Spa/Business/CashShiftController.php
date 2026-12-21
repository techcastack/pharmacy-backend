<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashShiftController extends Controller
{
    private function computeShiftTotals(CashShift $shift): array
    {
        $sales = Sale::with('payment_type:id,name')
            ->where('business_id', $shift->business_id)
            ->where(function ($q) use ($shift) {
                $q->where('cash_shift_id', $shift->id)
                    ->orWhere(function ($sub) use ($shift) {
                        $sub->whereNull('cash_shift_id')
                            ->where('created_at', '>=', $shift->opened_at)
                            ->when($shift->closed_at, fn ($c) => $c->where('created_at', '<=', $shift->closed_at));
                    });
            })
            ->get(['id', 'paidAmount', 'totalAmount', 'payment_type_id', 'paymentType']);

        $cash = 0.0;
        $upi = 0.0;
        $card = 0.0;
        $other = 0.0;

        foreach ($sales as $s) {
            $amt = min((float) ($s->paidAmount ?? 0), (float) ($s->totalAmount ?? 0));
            $mode = strtolower(trim((string) ($s->payment_type?->name ?? $s->paymentType ?? 'cash')));
            if (str_contains($mode, 'cash')) {
                $cash += $amt;
            } elseif (str_contains($mode, 'upi') || str_contains($mode, 'gpay') || str_contains($mode, 'phonepe') || str_contains($mode, 'paytm') || str_contains($mode, 'qr')) {
                $upi += $amt;
            } elseif (str_contains($mode, 'card') || str_contains($mode, 'debit') || str_contains($mode, 'credit')) {
                $card += $amt;
            } else {
                $other += $amt;
            }
        }

        $cashReturns = (float) DB::table('sale_return_details as srd')
            ->join('sale_returns as sr', 'sr.id', '=', 'srd.sale_return_id')
            ->where('sr.business_id', $shift->business_id)
            ->where('sr.created_at', '>=', $shift->opened_at)
            ->when($shift->closed_at, fn ($c) => $c->where('sr.created_at', '<=', $shift->closed_at))
            ->sum('srd.return_amount');

        $expectedCash = round((float) $shift->opening_cash + $cash - $cashReturns, 2);

        return [
            'cash_sales' => round($cash, 2),
            'upi_sales' => round($upi, 2),
            'card_sales' => round($card, 2),
            'other_sales' => round($other, 2),
            'cash_returns' => round($cashReturns, 2),
            'expected_cash' => $expectedCash,
            'bill_count' => $sales->count(),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $openShift = CashShift::with('user:id,name')
            ->where('business_id', $businessId)
            ->where('status', 'open')
            ->latest('opened_at')
            ->first();

        $current = null;
        if ($openShift) {
            $live = $this->computeShiftTotals($openShift);
            $current = array_merge($openShift->toArray(), $live);
        }

        $history = CashShift::with('user:id,name')
            ->where('business_id', $businessId)
            ->where('status', 'closed')
            ->latest('closed_at')
            ->paginate($perPage);

        $totalVariance = (float) CashShift::where('business_id', $businessId)
            ->where('status', 'closed')
            ->sum('variance');

        return response()->json([
            'current_shift' => $current,
            'summary' => [
                'closed_shifts' => CashShift::where('business_id', $businessId)->where('status', 'closed')->count(),
                'net_variance' => round($totalVariance, 2),
            ],
            'data' => $history->items(),
            'meta' => [
                'current_page' => $history->currentPage(),
                'last_page' => $history->lastPage(),
                'per_page' => $history->perPage(),
                'total' => $history->total(),
            ],
        ]);
    }

    public function open(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $existing = CashShift::where('business_id', $businessId)->where('status', 'open')->first();
        if ($existing) {
            return response()->json(['message' => __('A shift is already open. Close it before opening a new one.')], 422);
        }

        $validated = $request->validate([
            'opening_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $shift = CashShift::create([
            'business_id' => $businessId,
            'user_id' => $request->user()->id,
            'opened_at' => now(),
            'opening_cash' => (float) $validated['opening_cash'],
            'expected_cash' => (float) $validated['opening_cash'],
            'status' => 'open',
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : null,
        ]);

        return response()->json([
            'message' => __('Cash shift opened successfully.'),
            'data' => array_merge($shift->load('user:id,name')->toArray(), $this->computeShiftTotals($shift)),
        ], 201);
    }

    public function close(Request $request, CashShift $cashShift): JsonResponse
    {
        abort_if($cashShift->business_id !== $request->user()->business_id, 403);
        if ($cashShift->status === 'closed') {
            return response()->json(['message' => __('Shift is already closed.')], 422);
        }

        $validated = $request->validate([
            'counted_cash' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $cashShift->closed_at = now();
        $totals = $this->computeShiftTotals($cashShift);
        $counted = round((float) $validated['counted_cash'], 2);
        $variance = round($counted - $totals['expected_cash'], 2);

        $cashShift->update([
            'closed_at' => $cashShift->closed_at,
            'cash_sales' => $totals['cash_sales'],
            'upi_sales' => $totals['upi_sales'],
            'card_sales' => $totals['card_sales'],
            'other_sales' => $totals['other_sales'],
            'cash_returns' => $totals['cash_returns'],
            'expected_cash' => $totals['expected_cash'],
            'counted_cash' => $counted,
            'variance' => $variance,
            'status' => 'closed',
            'notes' => !empty($validated['notes']) ? trim($validated['notes']) : $cashShift->notes,
        ]);

        return response()->json([
            'message' => __('Cash shift closed & handover saved.'),
            'data' => $cashShift->fresh()->load('user:id,name'),
        ]);
    }
}
