<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\PrivacyAnalytics;
use App\Support\ThemeManager;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FrontController extends Controller
{
    public function home(Request $request): Response
    {
        $latestPosts = Post::query()
            ->published()
            ->latest('published_at')
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(fn (Post $p) => $this->serializePostCard($p))
            ->all();

        $metaTitle = (string) Cms::setting('default_meta_title', Cms::setting('site_title', 'Website'));
        $metaDescription = (string) Cms::setting('default_meta_description', Cms::setting('site_tagline', ''));

        PrivacyAnalytics::record($request, $metaTitle);

        $html = ThemeManager::renderPage('home', [
            'latest_posts' => $latestPosts,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    public function posts(Request $request): Response
    {
        $paginator = Post::query()
            ->published()
            ->with('author:id,name')
            ->latest('published_at')
            ->latest('id')
            ->paginate(9);

        $posts = $paginator->getCollection()
            ->map(fn (Post $p) => $this->serializePostCard($p))
            ->all();

        $metaTitle = __('cms.front.news').' — '.Cms::setting('site_title', 'Website');
        $metaDescription = (string) Cms::setting('default_meta_description', '');

        PrivacyAnalytics::record($request, $metaTitle);

        $html = ThemeManager::renderPage('posts-index', [
            'posts' => $posts,
            'pagination' => $paginator->hasPages() ? (string) $paginator->links() : '',
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    public function showPost(Request $request, string $slug): Response
    {
        $query = Post::query()->with('author:id,name')->where('slug', $slug);

        if (! Cms::canInlineEdit()) {
            $query->published();
        }

        $post = $query->firstOrFail();

        $relatedPosts = Post::query()
            ->published()
            ->where('id', '!=', $post->id)
            ->latest('published_at')
            ->limit(3)
            ->get()
            ->map(fn (Post $p) => $this->serializePostCard($p))
            ->all();

        $metaTitle = (string) ($post->meta_title ?: ($post->title.' — '.Cms::setting('site_title', 'Website')));
        $metaDescription = (string) ($post->meta_description ?: ($post->excerpt ?: Cms::setting('default_meta_description', '')));

        if ($post->isPublished()) {
            PrivacyAnalytics::record($request, $post->title);
        }

        $safeBody = AddonManager::expandShortcodes(HtmlSanitizer::sanitize($post->body));

        $html = ThemeManager::renderPage('post-show', [
            'post' => [
                'id' => $post->id,
                'title' => $post->title,
                'slug' => $post->slug,
                'excerpt' => (string) ($post->excerpt ?? ''),
                'body' => $safeBody,
                'featured_image' => $post->featuredImageUrl() ?: '',
                'is_published' => $post->isPublished(),
                'published_date' => ($post->published_at ?? $post->created_at)->format('d M Y'),
                'author_name' => $post->author?->name ?? '',
                'edit_url' => route('admin.posts.edit', $post),
            ],
            'related_posts' => $relatedPosts,
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    public function showPage(Request $request, string $slug): Response
    {
        $query = Page::query()->where('slug', $slug);

        if (! Cms::canInlineEdit()) {
            $query->published();
        }

        $page = $query->firstOrFail();

        $metaTitle = (string) ($page->meta_title ?: ($page->title.' — '.Cms::setting('site_title', 'Website')));
        $metaDescription = (string) ($page->meta_description ?: Cms::setting('default_meta_description', ''));

        if ($page->isPublished()) {
            PrivacyAnalytics::record($request, $page->title);
        }

        $safeBody = AddonManager::expandShortcodes(HtmlSanitizer::sanitize($page->body));

        $html = ThemeManager::renderPage('page-show', [
            'page' => [
                'id' => $page->id,
                'title' => $page->title,
                'slug' => $page->slug,
                'body' => $safeBody,
                'featured_image' => $page->featuredImageUrl() ?: '',
                'is_published' => $page->isPublished(),
                'edit_url' => route('admin.pages.edit', $page),
            ],
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePostCard(Post $post): array
    {
        return [
            'id' => $post->id,
            'title' => $post->title,
            'initial' => strtoupper(substr($post->title, 0, 1)),
            'slug' => $post->slug,
            'url' => $post->publicUrl(),
            'excerpt' => (string) ($post->excerpt ?? ''),
            'featured_image' => $post->featuredImageUrl() ?: '',
            'published_date' => ($post->published_at ?? $post->created_at)->format('d M Y'),
        ];
    }
}
