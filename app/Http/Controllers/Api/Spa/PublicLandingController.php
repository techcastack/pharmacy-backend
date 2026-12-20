<?php

namespace App\Http\Controllers\Api\Spa;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Currency;
use App\Models\Option;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Landing\App\Models\Blog;
use Modules\Landing\App\Models\Comment;
use Modules\Landing\App\Models\Feature;
use Modules\Landing\App\Models\Message;
use Modules\Landing\App\Models\PosAppInterface;
use Modules\Landing\App\Models\Testimonial;

class PublicLandingController extends Controller
{
    public function siteConfig(): JsonResponse
    {
        $payload = Cache::remember('spa:site-config', 300, function () {
            $options = Option::whereIn('key', ['general', 'manage-pages'])->pluck('value', 'key');
            $general = $options['general'] ?? [];
            $pageData = $options['manage-pages'] ?? [];
            $currency = Currency::where('is_default', 1)->first(['id', 'name', 'code', 'symbol', 'position', 'rate'])
                ?? Currency::where('status', 1)->first(['id', 'name', 'code', 'symbol', 'position', 'rate']);

            return [
                'general' => $general,
                'default_currency' => $currency,
                'headings' => $pageData['headings'] ?? [],
            ];
        });

        return response()->json($payload);
    }

    public function home(): JsonResponse
    {
        $pageData = Option::where('key', 'manage-pages')->first()?->value ?? [];
        $general = Option::where('key', 'general')->first()?->value ?? [];

        return response()->json([
            'page_data' => $pageData,
            'general' => $general,
            'features' => Feature::where('status', 1)->latest()->get(),
            'interfaces' => PosAppInterface::where('status', 1)->latest()->get(),
            'testimonials' => Testimonial::latest()->get(),
            'plans' => Plan::where('status', 1)->orderBy('subscriptionPrice')->get(),
            'blogs' => Blog::with('user:id,name')->where('status', 1)->latest()->take(6)->get(),
            'banners' => Banner::where('status', 1)->latest()->get(['id', 'name', 'imageUrl']),
        ]);
    }

    public function blogs(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $tag = trim((string) $request->input('tag', ''));
        $perPage = min(max((int) $request->input('per_page', 9), 1), 50);

        $blogs = Blog::with('user:id,name')
            ->where('status', 1)
            ->when($tag !== '', fn ($q) => $q->whereJsonContains('tags', $tag))
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('title', 'like', "%{$search}%")
                        ->orWhere('descriptions', 'like', "%{$search}%");
                });
            })
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'data' => $blogs->items(),
            'meta' => [
                'current_page' => $blogs->currentPage(),
                'last_page' => $blogs->lastPage(),
                'per_page' => $blogs->perPage(),
                'total' => $blogs->total(),
            ],
        ]);
    }

    public function blogShow(string $slug): JsonResponse
    {
        $blog = Blog::with('user:id,name')
            ->where('slug', $slug)
            ->where('status', 1)
            ->firstOrFail();

        $comments = Comment::where('blog_id', $blog->id)
            ->where('status', 1)
            ->latest()
            ->get();

        $recent = Blog::with('user:id,name')
            ->where('status', 1)
            ->where('id', '!=', $blog->id)
            ->latest()
            ->take(3)
            ->get(['id', 'title', 'slug', 'image', 'user_id', 'created_at']);

        return response()->json([
            'blog' => $blog,
            'comments' => $comments,
            'recent_blogs' => $recent,
        ]);
    }

    public function storeComment(Request $request, Blog $blog): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'comment' => ['required', 'string', 'max:1000'],
        ]);

        $comment = Comment::create([
            'blog_id' => $blog->id,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'comment' => $validated['comment'],
        ]);

        return response()->json([
            'message' => __('Your comment has been submitted.'),
            'data' => $comment,
        ], 201);
    }

    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:2000'],
        ]);

        Message::create($validated);

        return response()->json([
            'message' => __('Thank you! Your message has been sent.'),
        ], 201);
    }

    public function legal(string $type): JsonResponse
    {
        $key = $type === 'privacy' ? 'privacy-policy' : 'term-condition';
        $option = Option::where('key', $key)->first();

        return response()->json([
            'type' => $type,
            'description' => $option?->value['description'] ?? '',
        ]);
    }
}
