<?php

namespace App\Http\Controllers;

use App\Models\BioLink;
use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Support\AddonManager;
use App\Support\Cms;
use App\Support\HtmlSanitizer;
use App\Support\PageBuilder\SectionRenderer;
use App\Support\Payments\PaymentManager;
use App\Support\PrivacyAnalytics;
use App\Support\ThemeManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Schema;

class FrontController extends Controller
{
    public function home(Request $request): Response
    {
        $metaTitle = (string) Cms::setting('default_meta_title', Cms::setting('site_title', 'Website'));
        $metaDescription = (string) Cms::setting('default_meta_description', Cms::setting('site_tagline', ''));

        // A Visual Builder home page (without a ?preview_theme= override) renders its own sections first,
        // so the theme home data below is only loaded when it is actually used.
        if (Schema::hasColumn('pages', 'is_home') && ThemeManager::resolvePreviewTheme() === null) {
            $homePage = Page::query()->where('is_home', true)->first();
            if ($homePage && $homePage->hasSections() && ($homePage->isPublished() || Cms::canInlineEdit())) {
                $homeMetaTitle = (string) ($homePage->meta_title ?: $metaTitle);
                $homeMetaDesc = (string) ($homePage->meta_description ?: $metaDescription);
                PrivacyAnalytics::record($request, $homeMetaTitle);

                $sectionsHtml = SectionRenderer::render($homePage->sections(), false);
                $html = ThemeManager::renderBuiltPage($sectionsHtml, [
                    'meta_title' => $homeMetaTitle,
                    'meta_description' => $homeMetaDesc,
                    'builder_page_id' => $homePage->id,
                    'builder_page_draft' => ! $homePage->isPublished(),
                    'hide_header' => (bool) ($homePage->hide_header ?? false),
                    'hide_footer' => (bool) ($homePage->hide_footer ?? false),
                ]);

                return response($html);
            }
        }

        $categoryFilter = trim((string) $request->query('category', ''));
        $searchQuery = trim((string) $request->query('q', ''));

        // Only load what the enabled modules can show.
        $modules = Cms::enabledModules();

        $latestPosts = ! $modules['blog'] ? [] : Post::query()
            ->published()
            ->with('author:id,name')
            ->latest('published_at')
            ->latest('id')
            ->limit(3)
            ->get()
            ->map(fn (Post $p) => $this->serializePostCard($p))
            ->all();

        $blogQuery = ! $modules['blog'] ? collect() : Post::query()
            ->published()
            ->with('author:id,name')
            ->when($categoryFilter !== '', fn ($q) => $q->where('category', $categoryFilter))
            ->when($searchQuery !== '', fn ($q) => $q->where(function ($sub) use ($searchQuery) {
                $sub->where('title', 'like', "%{$searchQuery}%")
                    ->orWhere('excerpt', 'like', "%{$searchQuery}%");
            }))
            ->latest('published_at')
            ->latest('id')
            ->limit(12)
            ->get();

        $blogPosts = $blogQuery->map(fn (Post $p) => $this->serializePostCard($p))->all();
        $featuredPost = $blogPosts[0] ?? null;
        $otherBlogPosts = array_slice($blogPosts, 1);

        $postCategories = ! $modules['blog'] ? [] : Post::query()
            ->published()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->map(fn (string $cat) => [
                'name' => $cat,
                'url' => route('home', ['category' => $cat]),
                'is_active' => $cat === $categoryFilter,
            ])
            ->all();

        $bioLinks = $modules['bio_links'] && Schema::hasTable('bio_links')
            ? BioLink::query()->active()->get()->map(fn (BioLink $link) => [
                'id' => $link->id,
                'title' => $link->title,
                'subtitle' => (string) ($link->subtitle ?? ''),
                'url' => route('bio.go', $link),
                'raw_url' => Cms::siteHref($link->url),
                'icon' => (string) ($link->icon ?? ''),
                'button_style' => $link->button_style,
                'is_highlight' => $link->button_style === BioLink::STYLE_HIGHLIGHT,
                'is_outline' => $link->button_style === BioLink::STYLE_OUTLINE,
            ])->all()
            : [];

        $galleryItems = $modules['gallery'] && Schema::hasTable('gallery_items')
            ? GalleryItem::query()->published()->get()->map(fn (GalleryItem $item) => [
                'id' => $item->id,
                'title' => $item->title,
                'category' => (string) ($item->category ?? 'General'),
                'image_url' => $item->resolvedImageUrl(),
                'caption' => (string) ($item->caption ?? ''),
            ])->filter(fn (array $item) => $item['image_url'] !== '')->values()->all()
            : [];

        $galleryCategories = collect($galleryItems)
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->map(fn (string $cat) => ['name' => $cat])
            ->all();

        $currency = (string) Cms::setting('shop_currency', 'RM');
        $products = $modules['shop'] && Schema::hasTable('products')
            ? Product::query()->active()->get()->map(fn (Product $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'slug' => $p->slug,
                'category' => (string) ($p->category ?? 'General'),
                'price_sen' => $p->price_sen,
                'price_formatted' => $p->formattedPrice($currency),
                'compare_price_formatted' => $p->formattedComparePrice($currency),
                'image_url' => $p->resolvedImageUrl(),
                'short_description' => (string) ($p->short_description ?? ''),
                'description' => (string) ($p->description ?? ''),
                'stock_status' => $p->stock_status,
                'is_available' => $p->isAvailable(),
                'is_low_stock' => $p->stock_status === Product::STOCK_LOW_STOCK,
                'is_out_of_stock' => $p->stock_status === Product::STOCK_OUT_OF_STOCK,
                'is_featured' => (bool) $p->is_featured,
            ])->all()
            : [];

        $productCategories = collect($products)
            ->pluck('category')
            ->filter()
            ->unique()
            ->values()
            ->map(fn (string $cat) => ['name' => $cat])
            ->all();

        $paymentMethods = array_values(PaymentManager::availableMethods());

        PrivacyAnalytics::record($request, $metaTitle);

        $html = ThemeManager::renderPage('home', [
            'latest_posts' => $latestPosts,
            'blog_posts' => $blogPosts,
            'featured_post' => $featuredPost,
            'other_blog_posts' => $otherBlogPosts,
            'post_categories' => $postCategories,
            'selected_category' => $categoryFilter,
            'search_query' => $searchQuery,
            'bio_links' => $bioLinks,
            'gallery_items' => $galleryItems,
            'gallery_categories' => $galleryCategories,
            'products' => $products,
            'product_categories' => $productCategories,
            // Payment details reach the theme only while the shop is open.
            'shop' => ! $modules['shop'] ? [] : [
                'currency' => $currency,
                'checkout_url' => route('cms.shop.checkout'),
                'csrf_token' => csrf_token(),
                'payment_methods' => $paymentMethods,
                'has_duitnow' => collect($paymentMethods)->contains('key', 'duitnow_qr'),
                // Uploaded as "/uploads/…": needs the site's folder in front on subfolder installs.
                'duitnow_qr' => Cms::resolvePublicUrl((string) Cms::setting('shop_duitnow_qr', '')),
                'bank_name' => (string) Cms::setting('shop_bank_name', ''),
                'bank_account' => (string) Cms::setting('shop_bank_account', ''),
                'bank_holder' => (string) Cms::setting('shop_bank_holder', ''),
            ],
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    public function goBioLink(BioLink $bioLink): RedirectResponse
    {
        if (! $bioLink->is_active || ! Cms::moduleEnabled('bio_links')) {
            abort(404);
        }

        // Re-check stored URLs so older entries such as "//evil.com" cannot act as an open redirect.
        $target = HtmlSanitizer::sanitizeLinkUrl($bioLink->url);
        if ($target === '' || str_starts_with($target, '#')) {
            abort(404);
        }

        $bioLink->increment('click_count');

        return redirect()->away(Cms::siteHref($target));
    }

    public function posts(Request $request): Response
    {
        abort_unless(Cms::moduleEnabled('blog') || Cms::canInlineEdit(), 404);

        $categoryFilter = trim((string) $request->query('category', ''));
        $searchQuery = trim((string) $request->query('q', ''));

        $paginator = Post::query()
            ->published()
            ->with('author:id,name')
            ->when($categoryFilter !== '', fn ($q) => $q->where('category', $categoryFilter))
            ->when($searchQuery !== '', fn ($q) => $q->where(function ($sub) use ($searchQuery) {
                $sub->where('title', 'like', "%{$searchQuery}%")
                    ->orWhere('excerpt', 'like', "%{$searchQuery}%");
            }))
            ->latest('published_at')
            ->latest('id')
            ->paginate(9)
            ->withQueryString();

        $posts = $paginator->getCollection()
            ->map(fn (Post $p) => $this->serializePostCard($p))
            ->all();

        $postCategories = Post::query()
            ->published()
            ->whereNotNull('category')
            ->where('category', '!=', '')
            ->distinct()
            ->orderBy('category')
            ->pluck('category')
            ->map(fn (string $cat) => [
                'name' => $cat,
                'url' => Cms::blogUrl().'?category='.urlencode($cat),
                'is_active' => $cat === $categoryFilter,
            ])
            ->all();

        $metaTitle = Cms::blogLabel().' — '.Cms::setting('site_title', 'Website');
        $metaDescription = (string) Cms::setting('default_meta_description', '');

        PrivacyAnalytics::record($request, $metaTitle);

        $html = ThemeManager::renderPage('posts-index', [
            'posts' => $posts,
            'post_categories' => $postCategories,
            'selected_category' => $categoryFilter,
            'search_query' => $searchQuery,
            'pagination' => $paginator->hasPages() ? (string) $paginator->links() : '',
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
        ]);

        return response($html);
    }

    public function showDynamicPost(Request $request, string $prefix, string $slug): Response|RedirectResponse
    {
        if ($prefix !== Cms::blogSlug()) {
            // The blog moved: send old links to the article's new address for good (301).
            if (in_array($prefix, Cms::previousBlogSlugs(), true) && ! Page::query()->where('slug', $prefix)->exists()) {
                return redirect()->route('news.show', $slug, 301);
            }
            abort(404);
        }

        return $this->showPost($request, $slug);
    }

    public function showPost(Request $request, string $slug): Response
    {
        abort_unless(Cms::moduleEnabled('blog') || Cms::canInlineEdit(), 404);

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
                'category' => (string) ($post->category ?? ''),
                'excerpt' => (string) ($post->excerpt ?? ''),
                'body' => $safeBody,
                'featured_image' => $post->featuredImageUrl() ?: '',
                'is_published' => $post->isPublished(),
                'published_date' => Cms::localTime($post->published_at ?? $post->created_at)->translatedFormat('d M Y'),
                'author_name' => $post->author?->name ?? '',
                'edit_url' => route('admin.posts.edit', $post),
            ],
            'related_posts' => $relatedPosts,
            // The same post is reachable by /<blog-slug>/<slug> and the old fallback route: one canonical address.
            'canonical_url' => $post->publicUrl(),
            'meta_title' => $metaTitle,
            'meta_description' => $metaDescription,
            'share_image' => $post->featuredImageUrl() ?: '',
            'article' => $post->isPublished() ? [
                'headline' => $post->title,
                'published' => ($post->published_at ?? $post->created_at)->toIso8601String(),
                'modified' => $post->updated_at?->toIso8601String(),
                'author' => $post->author?->name ?? '',
            ] : null,
        ]);

        return response($html);
    }

    public function showPage(Request $request, string $slug): Response|RedirectResponse
    {
        if ($slug === Cms::blogSlug()) {
            return $this->posts($request);
        }

        $query = Page::query()->where('slug', $slug);

        if (! Cms::canInlineEdit()) {
            $query->published();
        }

        $page = $query->first();
        if (! $page && in_array($slug, Cms::previousBlogSlugs(), true)) {
            return redirect()->route('news.index', status: 301);
        }
        abort_if(! $page, 404);

        $metaTitle = (string) ($page->meta_title ?: ($page->title.' — '.Cms::setting('site_title', 'Website')));
        $metaDescription = (string) ($page->meta_description ?: Cms::setting('default_meta_description', ''));

        if ($page->isPublished()) {
            PrivacyAnalytics::record($request, $page->title);
        }

        // Render via All-in-One Section Builder if this page uses visual sections
        if ($page->hasSections()) {
            $sectionsHtml = SectionRenderer::render($page->sections(), false);
            $html = ThemeManager::renderBuiltPage($sectionsHtml, [
                'meta_title' => $metaTitle,
                'meta_description' => $metaDescription,
                'builder_page_id' => $page->id,
                'builder_page_draft' => ! $page->isPublished(),
                'hide_header' => (bool) ($page->hide_header ?? false),
                'hide_footer' => (bool) ($page->hide_footer ?? false),
            ]);

            return response($html);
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
            'builder_page_id' => $page->id,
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
            'category' => (string) ($post->category ?? ''),
            'url' => $post->publicUrl(),
            'excerpt' => (string) ($post->excerpt ?? ''),
            'featured_image' => $post->featuredImageUrl() ?: '',
            'published_date' => Cms::localTime($post->published_at ?? $post->created_at)->translatedFormat('d M Y'),
            'author_name' => $post->author?->name ?? '',
        ];
    }
}
