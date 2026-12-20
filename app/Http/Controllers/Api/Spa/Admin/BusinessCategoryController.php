<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessCategory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BusinessCategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $categories = BusinessCategory::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $categories->items(),
            'meta' => [
                'current_page' => $categories->currentPage(),
                'last_page' => $categories->lastPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:business_categories,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ]);

        $category = BusinessCategory::create([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json([
            'message' => __('Category created successfully.'),
            'data' => $category,
        ], 201);
    }

    public function update(Request $request, BusinessCategory $businessCategory): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:business_categories,name,' . $businessCategory->id],
            'description' => ['nullable', 'string', 'max:255'],
            'status' => ['boolean'],
        ]);

        $businessCategory->update([
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json([
            'message' => __('Category updated successfully.'),
            'data' => $businessCategory->fresh(),
        ]);
    }

    public function toggleStatus(Request $request, BusinessCategory $businessCategory): JsonResponse
    {
        $status = $request->has('status') ? (int) (bool) $request->input('status') : ($businessCategory->status ? 0 : 1);
        $businessCategory->update(['status' => $status]);

        return response()->json([
            'message' => __('Category status updated.'),
            'data' => $businessCategory->fresh(),
        ]);
    }

    public function destroy(BusinessCategory $businessCategory): JsonResponse
    {
        $businessCategory->delete();

        return response()->json([
            'message' => __('Category deleted successfully.'),
        ]);
    }
}
