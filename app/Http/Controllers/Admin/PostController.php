<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Models\Post;
use App\Models\Revision;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\Trash;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    public function index(Request $request): View
    {
        $search = cms_query('q');
        $status = cms_query('status');

        $posts = Post::query()
            ->with('author:id,name')
            ->when($search !== '', fn ($q) => $q->where('title', 'like', "%{$search}%"))
            ->when(in_array($status, [Post::STATUS_DRAFT, Post::STATUS_PUBLISHED], true), fn ($q) => $q->where('status', $status))
            ->latest('updated_at')
            ->paginate(12)
            ->withQueryString();

        return view('admin.posts.index', [
            'posts' => $posts,
            'search' => $search,
            'status' => $status,
            'blogLabel' => Cms::blogLabel(),
            'blogSlug' => Cms::blogSlug(),
        ]);
    }

    public function updateBlogSettings(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->isSuperAdmin(), 403);

        $validated = $request->validate([
            'blog_label' => ['required', 'string', 'max:50'],
            'blog_slug' => ['required', 'string', 'max:40'],
        ]);

        $cleanSlug = Cms::sanitizeBlogSlug($validated['blog_slug']);
        if ($cleanSlug === null) {
            return back()
                ->withInput()
                ->withErrors(['blog_slug' => __('cms.posts.blog_slug_invalid')]);
        }

        if (Page::query()->where('slug', $cleanSlug)->exists()) {
            return back()
                ->withInput()
                ->withErrors(['blog_slug' => __('cms.posts.blog_slug_conflict')]);
        }

        // Remember earlier addresses so links already shared (Google, WhatsApp) still reach the articles.
        $previous = Cms::blogSlug();
        if ($previous !== $cleanSlug) {
            $history = array_values(array_diff(Cms::previousBlogSlugs(), [$cleanSlug]));
            $history = array_slice(array_values(array_unique([$previous, ...$history])), 0, 10);
            Cms::setSetting('blog_slug_history', json_encode($history), 'technical');
        }

        Cms::setSetting('blog_label', trim($validated['blog_label']), 'general');
        Cms::setSetting('blog_slug', $cleanSlug, 'technical');
        Cms::flushMemoryCache();

        try {
            Artisan::call('route:clear');
        } catch (\Throwable) {
            // Safe fallback on restricted shared hosting
        }

        return redirect()
            ->route('admin.posts.index')
            ->with('success', __('cms.posts.blog_settings_saved'));
    }

    public function create(): View
    {
        return view('admin.posts.form', [
            'post' => new Post([
                'status' => Post::STATUS_DRAFT,
                'published_at' => now(),
            ]),
            'isEdit' => false,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatePost($request);

        $data['body'] = HtmlSanitizer::sanitize($data['body'] ?? '');
        $data['featured_image'] = HtmlSanitizer::sanitizeImageUrl($data['featured_image'] ?? '') ?: null;
        $data['author_id'] = $request->user()->id;

        if ($data['status'] === Post::STATUS_PUBLISHED && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        // The address is chosen and used in one go, so two articles saved at once can't get the same one.
        $post = DB::transaction(fn (): Post => Post::create(['slug' => Post::generateUniqueSlug($data['slug'] ?: $data['title'])] + $data), 3);

        return redirect()
            ->route('admin.posts.edit', $post)
            ->with('success', __('cms.posts.created'));
    }

    public function edit(Post $post): View
    {
        return view('admin.posts.form', [
            'post' => $post,
            'isEdit' => true,
        ]);
    }

    public function update(Request $request, Post $post): RedirectResponse
    {
        if ($post->trashed_at) {
            Trash::refuseSave($request, $post);
        }
        $data = $this->validatePost($request, $post);
        $data['body'] = HtmlSanitizer::sanitize($data['body'] ?? '');
        $data['featured_image'] = HtmlSanitizer::sanitizeImageUrl($data['featured_image'] ?? '') ?: null;

        if ($data['status'] === Post::STATUS_PUBLISHED && empty($data['published_at'])) {
            $data['published_at'] = $post->published_at ?? now();
        }

        $saved = $post->saveUnlessChanged($request, function (Post $current) use ($request, $data): void {
            Revision::record(
                Revision::TYPE_POST,
                (string) $current->id,
                __('cms.revisions.label_article', ['title' => $current->title]),
                $current->revisionPayload(),
                $request->user()?->id,
                (int) config('cms.max_revisions', 20)
            );
            $current->update(['slug' => Post::generateUniqueSlug($data['slug'] ?: $data['title'], $current->id)] + $data);
        });
        if (! $saved) {
            // The form comes back with what was typed and the new version, so saving again goes through.
            return back()->withInput()->withErrors(['edit_version' => __('cms.common.edit_clash')]);
        }

        return redirect()
            ->route('admin.posts.edit', $post)
            ->with('success', __('cms.posts.updated'));
    }

    public function toggleStatus(Post $post): RedirectResponse
    {
        if ($post->isPublished()) {
            $post->update(['status' => Post::STATUS_DRAFT]);
        } else {
            $post->update([
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => $post->published_at ?? now(),
            ]);
        }

        return back()->with('success', __('cms.posts.status_updated'));
    }

    public function destroy(Post $post): RedirectResponse
    {
        if (! Post::trashReady()) {
            return back()->withErrors(['trash' => __('cms.trash.needs_update')]);
        }
        $post->moveToTrash();

        return redirect()
            ->route('admin.posts.index')
            ->with('success', __('cms.trash.moved', ['days' => Post::TRASH_DAYS]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePost(Request $request, ?Post $post = null): array
    {
        $data = $this->validatedPost($request, $post);
        // The owner types the time in the site's time zone; it is stored in UTC like every other time.
        if (! empty($data['published_at'])) {
            $data['published_at'] = Carbon::parse($data['published_at'], Cms::siteTimezone())->utc();
        }

        return $data;
    }

    private function validatedPost(Request $request, ?Post $post = null): array
    {
        $rawSlug = Str::slug((string) $request->input('slug', ''));
        $request->merge(['slug' => $rawSlug]);

        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('posts', 'slug')->ignore($post?->id),
            ],
            'category' => ['nullable', 'string', 'max:80'],
            'excerpt' => ['nullable', 'string', 'max:600'],
            'body' => ['nullable', 'string'],
            'featured_image' => ['nullable', 'string', 'max:500'],
            'status' => ['required', Rule::in([Post::STATUS_DRAFT, Post::STATUS_PUBLISHED])],
            'published_at' => ['nullable', 'date'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string', 'max:500'],
        ]);
    }
}
