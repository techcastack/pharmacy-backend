<?php

namespace App\Http\Controllers\Api\Spa\Admin;

use App\Helpers\HasUploader;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Option;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Modules\Landing\App\Models\Blog;
use Modules\Landing\App\Models\Comment;
use Modules\Landing\App\Models\Feature;
use Modules\Landing\App\Models\Message;
use Modules\Landing\App\Models\PosAppInterface;
use Modules\Landing\App\Models\Testimonial;

class CmsController extends Controller
{
    use HasUploader;

    // --- Features ---
    public function features(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $features = Feature::query()
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return $this->paginated($features);
    }

    public function storeFeature(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'bg_color' => ['nullable', 'string', 'max:50'],
            'status' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $feature = Feature::create([
            'title' => $validated['title'],
            'bg_color' => $validated['bg_color'] ?? '#0d9488',
            'status' => ($validated['status'] ?? true) ? 1 : 0,
            'image' => $request->hasFile('image') ? $this->upload($request, 'image') : null,
        ]);

        return response()->json(['message' => __('Feature created successfully.'), 'data' => $feature], 201);
    }

    public function updateFeature(Request $request, Feature $feature): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'bg_color' => ['nullable', 'string', 'max:50'],
            'status' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $feature->update([
            'title' => $validated['title'],
            'bg_color' => $validated['bg_color'] ?? $feature->bg_color,
            'status' => ($validated['status'] ?? $feature->status) ? 1 : 0,
            'image' => $request->hasFile('image') ? $this->upload($request, 'image', $feature->image) : $feature->image,
        ]);

        return response()->json(['message' => __('Feature updated successfully.'), 'data' => $feature->fresh()]);
    }

    public function toggleFeatureStatus(Feature $feature): JsonResponse
    {
        $feature->update(['status' => $feature->status ? 0 : 1]);
        return response()->json(['message' => __('Feature status updated.'), 'data' => $feature->fresh()]);
    }

    public function destroyFeature(Feature $feature): JsonResponse
    {
        $feature->delete();
        return response()->json(['message' => __('Feature deleted successfully.')]);
    }

    // --- Blogs & Comments ---
    public function blogs(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $blogs = Blog::with('user:id,name')
            ->withCount('comments')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return $this->paginated($blogs);
    }

    public function storeBlog(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255', 'unique:blogs,title'],
            'descriptions' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:60'],
            'meta' => ['nullable', 'array'],
            'status' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
            'image_path' => ['nullable', 'string', 'max:500'],
        ]);

        $imagePath = $request->hasFile('image')
            ? $this->upload($request, 'image')
            : ($validated['image_path'] ?? 'uploads/default-blog.png');

        $blog = Blog::create([
            'user_id' => $request->user()->id,
            'title' => $validated['title'],
            'descriptions' => $validated['descriptions'] ?? null,
            'tags' => $validated['tags'] ?? [],
            'meta' => $validated['meta'] ?? [],
            'status' => ($validated['status'] ?? true) ? 1 : 0,
            'image' => $imagePath,
        ]);

        return response()->json(['message' => __('Blog post created successfully.'), 'data' => $blog], 201);
    }

    public function updateBlog(Request $request, Blog $blog): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255', 'unique:blogs,title,' . $blog->id],
            'descriptions' => ['nullable', 'string'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:60'],
            'meta' => ['nullable', 'array'],
            'status' => ['boolean'],
            'image' => ['nullable', 'image', 'max:4096'],
        ]);

        $blog->update([
            'title' => $validated['title'],
            'descriptions' => $validated['descriptions'] ?? $blog->descriptions,
            'tags' => $validated['tags'] ?? $blog->tags,
            'meta' => $validated['meta'] ?? $blog->meta,
            'status' => ($validated['status'] ?? $blog->status) ? 1 : 0,
            'image' => $request->hasFile('image') ? $this->upload($request, 'image', $blog->image) : $blog->image,
        ]);

        return response()->json(['message' => __('Blog post updated successfully.'), 'data' => $blog->fresh()]);
    }

    public function toggleBlogStatus(Blog $blog): JsonResponse
    {
        $blog->update(['status' => $blog->status ? 0 : 1]);
        return response()->json(['message' => __('Blog status updated.'), 'data' => $blog->fresh()]);
    }

    public function destroyBlog(Blog $blog): JsonResponse
    {
        $blog->delete();
        return response()->json(['message' => __('Blog post deleted successfully.')]);
    }

    public function blogComments(Blog $blog): JsonResponse
    {
        $comments = Comment::where('blog_id', $blog->id)->latest()->get();
        return response()->json(['data' => $comments]);
    }

    public function toggleCommentStatus(Comment $comment): JsonResponse
    {
        $comment->update(['status' => $comment->status ? 0 : 1]);
        return response()->json(['message' => __('Comment status updated.'), 'data' => $comment->fresh()]);
    }

    public function destroyComment(Comment $comment): JsonResponse
    {
        $comment->delete();
        return response()->json(['message' => __('Comment deleted successfully.')]);
    }

    // --- Testimonials ---
    public function testimonials(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $testimonials = Testimonial::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where('client_name', 'like', "%{$search}%")
                    ->orWhere('work_at', 'like', "%{$search}%")
                    ->orWhere('text', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate($perPage);

        return $this->paginated($testimonials);
    }

    public function storeTestimonial(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'client_name' => ['required', 'string', 'max:255'],
            'work_at' => ['required', 'string', 'max:255'],
            'star' => ['required', 'integer', 'min:1', 'max:5'],
            'text' => ['nullable', 'string'],
            'client_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $item = Testimonial::create([
            'client_name' => $validated['client_name'],
            'work_at' => $validated['work_at'],
            'star' => $validated['star'],
            'text' => $validated['text'] ?? null,
            'client_image' => $request->hasFile('client_image') ? $this->upload($request, 'client_image') : null,
        ]);

        return response()->json(['message' => __('Testimonial created successfully.'), 'data' => $item], 201);
    }

    public function updateTestimonial(Request $request, Testimonial $testimonial): JsonResponse
    {
        $validated = $request->validate([
            'client_name' => ['required', 'string', 'max:255'],
            'work_at' => ['required', 'string', 'max:255'],
            'star' => ['required', 'integer', 'min:1', 'max:5'],
            'text' => ['nullable', 'string'],
            'client_image' => ['nullable', 'image', 'max:4096'],
        ]);

        $testimonial->update([
            'client_name' => $validated['client_name'],
            'work_at' => $validated['work_at'],
            'star' => $validated['star'],
            'text' => $validated['text'] ?? $testimonial->text,
            'client_image' => $request->hasFile('client_image')
                ? $this->upload($request, 'client_image', $testimonial->client_image)
                : $testimonial->client_image,
        ]);

        return response()->json(['message' => __('Testimonial updated successfully.'), 'data' => $testimonial->fresh()]);
    }

    public function destroyTestimonial(Testimonial $testimonial): JsonResponse
    {
        $testimonial->delete();
        return response()->json(['message' => __('Testimonial deleted successfully.')]);
    }

    // --- App Interfaces ---
    public function interfaces(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 12), 1), 100);
        return $this->paginated(PosAppInterface::latest()->paginate($perPage));
    }

    public function storeInterface(Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'image', 'max:4096'],
            'status' => ['boolean'],
        ]);

        $item = PosAppInterface::create([
            'image' => $this->upload($request, 'image'),
            'status' => ($request->boolean('status', true)) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Interface screenshot uploaded.'), 'data' => $item], 201);
    }

    public function toggleInterfaceStatus(PosAppInterface $interface): JsonResponse
    {
        $interface->update(['status' => $interface->status ? 0 : 1]);
        return response()->json(['message' => __('Interface status updated.'), 'data' => $interface->fresh()]);
    }

    public function destroyInterface(PosAppInterface $interface): JsonResponse
    {
        $interface->delete();
        return response()->json(['message' => __('Interface deleted successfully.')]);
    }

    // --- Contact Messages ---
    public function messages(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $messages = Message::query()
            ->when($search !== '', function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            })
            ->latest()
            ->paginate($perPage);

        return $this->paginated($messages);
    }

    public function destroyMessage(Message $message): JsonResponse
    {
        $message->delete();
        return response()->json(['message' => __('Message deleted successfully.')]);
    }

    // --- Legal Pages & Website Headings ---
    public function legalPages(): JsonResponse
    {
        $terms = Option::where('key', 'term-condition')->first()?->value['description'] ?? '';
        $privacy = Option::where('key', 'privacy-policy')->first()?->value['description'] ?? '';

        return response()->json([
            'term_condition' => $terms,
            'privacy_policy' => $privacy,
        ]);
    }

    public function updateLegalPage(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:term-condition,privacy-policy'],
            'description' => ['required', 'string'],
        ]);

        Option::updateOrCreate(
            ['key' => $validated['type']],
            ['value' => ['description' => $validated['description']], 'status' => 1]
        );
        Cache::forget($validated['type']);

        return response()->json(['message' => __('Legal page updated successfully.')]);
    }

    public function websiteSettings(): JsonResponse
    {
        $option = Option::where('key', 'manage-pages')->first()?->value ?? [];
        return response()->json(['data' => $option]);
    }

    public function updateWebsiteSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'headings' => ['required', 'array'],
        ]);

        $option = Option::where('key', 'manage-pages')->first();
        $existing = is_array($option?->value) ? $option->value : [];
        $mergedHeadings = array_merge($existing['headings'] ?? [], $validated['headings']);

        Option::updateOrCreate(
            ['key' => 'manage-pages'],
            ['value' => array_merge($existing, ['headings' => $mergedHeadings]), 'status' => 1]
        );
        Cache::forget('manage-pages');

        return response()->json(['message' => __('Website headings updated successfully.')]);
    }

    // --- Banners ---
    public function banners(Request $request): JsonResponse
    {
        $search = trim((string) $request->input('search', ''));
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);

        $banners = Banner::query()
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate($perPage);

        return $this->paginated($banners);
    }

    public function storeBanner(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'status' => ['boolean'],
            'imageUrl' => ['required', 'image', 'max:4096'],
        ]);

        $banner = Banner::create([
            'name' => $validated['name'],
            'imageUrl' => $this->upload($request, 'imageUrl'),
            'status' => ($validated['status'] ?? true) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Banner created successfully.'), 'data' => $banner], 201);
    }

    public function updateBanner(Request $request, Banner $banner): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:250'],
            'status' => ['boolean'],
            'imageUrl' => ['nullable', 'image', 'max:4096'],
        ]);

        $banner->update([
            'name' => $validated['name'],
            'imageUrl' => $request->hasFile('imageUrl') ? $this->upload($request, 'imageUrl', $banner->imageUrl) : $banner->imageUrl,
            'status' => ($validated['status'] ?? $banner->status) ? 1 : 0,
        ]);

        return response()->json(['message' => __('Banner updated successfully.'), 'data' => $banner->fresh()]);
    }

    public function toggleBannerStatus(Banner $banner): JsonResponse
    {
        $banner->update(['status' => $banner->status ? 0 : 1]);
        return response()->json(['message' => __('Banner status updated.'), 'data' => $banner->fresh()]);
    }

    public function destroyBanner(Banner $banner): JsonResponse
    {
        $banner->delete();
        return response()->json(['message' => __('Banner deleted successfully.')]);
    }

    private function paginated($paginator): JsonResponse
    {
        return response()->json([
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
