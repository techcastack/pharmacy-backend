<?php

namespace App\Http\Controllers\Api\Spa\Business;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Income;
use App\Models\IncomeCategory;
use App\Models\PaymentType;
use App\Models\Sale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AccountingController extends Controller
{
    public function categories(Request $request, string $kind): JsonResponse
    {
        $model = $kind === 'expense' ? ExpenseCategory::class : IncomeCategory::class;
        $businessId = $request->user()->business_id;

        return response()->json([
            'data' => $model::where('business_id', $businessId)->latest()->get(),
        ]);
    }

    public function storeCategory(Request $request, string $kind): JsonResponse
    {
        $model = $kind === 'expense' ? ExpenseCategory::class : IncomeCategory::class;
        $validated = $request->validate([
            'categoryName' => ['required', 'string', 'max:255'],
            'categoryDescription' => ['nullable', 'string', 'max:500'],
            'status' => ['boolean'],
        ]);

        $item = $model::create([
            'business_id' => $request->user()->business_id,
            'categoryName' => $validated['categoryName'],
            'categoryDescription' => $validated['categoryDescription'] ?? null,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Category created successfully.'), 'data' => $item], 201);
    }

    public function destroyCategory(Request $request, string $kind, int $id): JsonResponse
    {
        $model = $kind === 'expense' ? ExpenseCategory::class : IncomeCategory::class;
        $item = $model::where('business_id', $request->user()->business_id)->findOrFail($id);
        $item->delete();
        return response()->json(['message' => __('Category deleted successfully.')]);
    }

    public function incomes(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $rows = Income::with(['category:id,categoryName', 'payment_type:id,name'])
            ->where('business_id', $businessId)
            ->when($search !== '', fn ($q) => $q->where('incomeFor', 'like', "%{$search}%")->orWhere('referenceNo', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'total_amount' => (float) Income::where('business_id', $businessId)->sum('amount'),
            'categories' => IncomeCategory::where('business_id', $businessId)->where('status', 1)->get(['id', 'categoryName']),
            'payment_types' => PaymentType::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']),
        ]);
    }

    public function storeIncome(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'income_category_id' => ['required', Rule::exists('income_categories', 'id')->where('business_id', $businessId)],
            'payment_type_id' => ['nullable', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'incomeFor' => ['required', 'string', 'max:255'],
            'referenceNo' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'incomeDate' => ['nullable', 'date'],
        ]);

        $income = DB::transaction(function () use ($businessId, $validated, $request) {
            $income = Income::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'income_category_id' => $validated['income_category_id'],
                'payment_type_id' => $validated['payment_type_id'] ?? null,
                'amount' => $validated['amount'],
                'incomeFor' => $validated['incomeFor'],
                'referenceNo' => $validated['referenceNo'] ?? null,
                'note' => $validated['note'] ?? null,
                'incomeDate' => $validated['incomeDate'] ?? now(),
            ]);

            $business = Business::findOrFail($businessId);
            $business->increment('remainingShopBalance', (float) $validated['amount']);
            return $income;
        });

        return response()->json(['message' => __('Income recorded successfully.'), 'data' => $income], 201);
    }

    public function destroyIncome(Request $request, Income $income): JsonResponse
    {
        abort_if($income->business_id !== $request->user()->business_id, 403);
        $income->delete();
        return response()->json(['message' => __('Income deleted successfully.')]);
    }

    public function expenses(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $rows = Expense::with(['category:id,categoryName', 'payment_type:id,name'])
            ->where('business_id', $businessId)
            ->when($search !== '', fn ($q) => $q->where('expanseFor', 'like', "%{$search}%")->orWhere('referenceNo', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
            'total_amount' => (float) Expense::where('business_id', $businessId)->sum('amount'),
            'categories' => ExpenseCategory::where('business_id', $businessId)->where('status', 1)->get(['id', 'categoryName']),
            'payment_types' => PaymentType::where('business_id', $businessId)->where('status', 1)->get(['id', 'name']),
        ]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $validated = $request->validate([
            'expense_category_id' => ['required', Rule::exists('expense_categories', 'id')->where('business_id', $businessId)],
            'payment_type_id' => ['nullable', Rule::exists('payment_types', 'id')->where('business_id', $businessId)],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'expanseFor' => ['required', 'string', 'max:255'],
            'referenceNo' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
            'expenseDate' => ['nullable', 'date'],
        ]);

        $expense = DB::transaction(function () use ($businessId, $validated, $request) {
            $expense = Expense::create([
                'business_id' => $businessId,
                'user_id' => $request->user()->id,
                'expense_category_id' => $validated['expense_category_id'],
                'payment_type_id' => $validated['payment_type_id'] ?? null,
                'amount' => $validated['amount'],
                'expanseFor' => $validated['expanseFor'],
                'referenceNo' => $validated['referenceNo'] ?? null,
                'note' => $validated['note'] ?? null,
                'expenseDate' => $validated['expenseDate'] ?? now(),
            ]);

            $business = Business::findOrFail($businessId);
            $business->decrement('remainingShopBalance', (float) $validated['amount']);
            return $expense;
        });

        return response()->json(['message' => __('Expense recorded successfully.'), 'data' => $expense], 201);
    }

    public function destroyExpense(Request $request, Expense $expense): JsonResponse
    {
        abort_if($expense->business_id !== $request->user()->business_id, 403);
        $expense->delete();
        return response()->json(['message' => __('Expense deleted successfully.')]);
    }

    public function lossProfit(Request $request): JsonResponse
    {
        $businessId = $request->user()->business_id;
        $from = $request->input('from_date');
        $to = $request->input('to_date');

        $base = Sale::with('party:id,name')
            ->where('business_id', $businessId)
            ->when($from, fn ($q) => $q->whereDate('created_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('created_at', '<=', $to));

        $totalProfit = (float) (clone $base)->where('lossProfit', '>', 0)->sum('lossProfit');
        $totalLoss = (float) (clone $base)->where('lossProfit', '<=', 0)->selectRaw('COALESCE(SUM(ABS(lossProfit)), 0) as agg')->value('agg');

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $rows = $base->latest()->paginate($perPage);

        return response()->json([
            'total_profit' => $totalProfit,
            'total_loss' => $totalLoss,
            'net' => $totalProfit - $totalLoss,
            'data' => $rows->items(),
            'meta' => [
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(),
                'total' => $rows->total(),
            ],
        ]);
    }
}
