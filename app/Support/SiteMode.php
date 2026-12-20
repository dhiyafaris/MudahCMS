<?php

namespace App\Support;

use App\Models\BioLink;
use App\Models\GalleryItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Support\PageBuilder\SectionCatalog;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Manages Mudah CMS Website Concepts (Site Modes), First-Run Setup State,
 * Theme Mapping, and Non-Destructive Sample Data Seeding.
 */
class SiteMode
{
    public const MODE_BUSINESS = 'business';

    public const MODE_LANDING = 'landing';

    public const MODE_LINK_IN_BIO = 'link-in-bio';

    public const MODE_GALLERY = 'gallery';

    public const MODE_ECOMMERCE = 'ecommerce';

    public const MODE_BLOG = 'blog';

    /**
     * Starter Layouts for First-Run Setup (/install) & 1-Click Visual Builder Blueprints.
     * Every layout uses the single Universal Theme (starter) + modular Visual Builder sections.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            self::MODE_BUSINESS => [
                'slug' => self::MODE_BUSINESS,
                'theme' => 'starter',
                'icon' => 'building',
                'label_key' => 'cms.modes.business_label',
                'desc_key' => 'cms.modes.business_desc',
                'modules' => ['posts', 'pages', 'media', 'submissions'],
                'active_modules' => ['shop' => false, 'gallery' => false, 'bio_links' => false, 'blog' => true],
            ],
            self::MODE_LANDING => [
                'slug' => self::MODE_LANDING,
                'theme' => 'starter',
                'icon' => 'rocket',
                'label_key' => 'cms.modes.landing_label',
                'desc_key' => 'cms.modes.landing_desc',
                'modules' => ['pages', 'media', 'submissions'],
                'active_modules' => ['shop' => false, 'gallery' => false, 'bio_links' => false, 'blog' => false],
            ],
            self::MODE_LINK_IN_BIO => [
                'slug' => self::MODE_LINK_IN_BIO,
                'theme' => 'starter',
                'icon' => 'link',
                'label_key' => 'cms.modes.link_in_bio_label',
                'desc_key' => 'cms.modes.link_in_bio_desc',
                'modules' => ['bio_links', 'media'],
                'active_modules' => ['shop' => false, 'gallery' => false, 'bio_links' => true, 'blog' => false],
            ],
            self::MODE_GALLERY => [
                'slug' => self::MODE_GALLERY,
                'theme' => 'starter',
                'icon' => 'image',
                'label_key' => 'cms.modes.gallery_label',
                'desc_key' => 'cms.modes.gallery_desc',
                'modules' => ['gallery', 'media', 'pages'],
                'active_modules' => ['shop' => false, 'gallery' => true, 'bio_links' => false, 'blog' => false],
            ],
            self::MODE_ECOMMERCE => [
                'slug' => self::MODE_ECOMMERCE,
                'theme' => 'starter',
                'icon' => 'bag',
                'label_key' => 'cms.modes.ecommerce_label',
                'desc_key' => 'cms.modes.ecommerce_desc',
                'modules' => ['products', 'orders', 'media', 'pages'],
                'active_modules' => ['shop' => true, 'gallery' => false, 'bio_links' => false, 'blog' => false],
            ],
            self::MODE_BLOG => [
                'slug' => self::MODE_BLOG,
                'theme' => 'starter',
                'icon' => 'pen',
                'label_key' => 'cms.modes.blog_label',
                'desc_key' => 'cms.modes.blog_desc',
                'modules' => ['posts', 'pages', 'media'],
                'active_modules' => ['shop' => false, 'gallery' => false, 'bio_links' => false, 'blog' => true],
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::all());
    }

    public static function exists(string $mode): bool
    {
        return array_key_exists($mode, self::all());
    }

    /**
     * @return array<string, mixed>
     */
    public static function find(string $mode): array
    {
        $all = self::all();

        return $all[$mode] ?? $all[self::MODE_BUSINESS];
    }

    /**
     * @deprecated Legacy theme-to-mode lookup kept for API compatibility.
     */
    public static function modeForTheme(string $themeSlug): ?string
    {
        return null;
    }

    public static function current(): string
    {
        $mode = (string) Cms::setting('site_mode', self::MODE_BUSINESS);

        return self::exists($mode) ? $mode : self::MODE_BUSINESS;
    }

    /**
     * Determine whether first-run setup has been completed.
     */
    public static function isSetupCompleted(): bool
    {
        // The lock file keeps the installer closed even if the database is missing or locked.
        if (Installer::isLocked()) {
            return true;
        }

        try {
            if (! Schema::hasTable('settings') || ! Schema::hasTable('users')) {
                return false;
            }

            $flag = Setting::query()->where('key', 'setup_completed')->value('value');
            $completed = $flag === '1' || ($flag !== '0' && User::query()->exists());
        } catch (Throwable) {
            return false;
        }

        if ($completed) {
            // Sites installed before the lock file existed get one on their next request.
            Installer::markInstalled();
        }

        return $completed;
    }

    /**
     * Apply a Starter Layout: activates Universal Theme (starter), sets active modules,
     * seeds sample records ONLY if empty, and builds the Visual Page Builder Home page.
     *
     * @return array{ok: bool, mode: string, theme: string, errors: list<string>}
     */
    public static function apply(string $mode, bool $switchTheme = true, bool $seedDemoIfEmpty = true): array
    {
        if (! self::exists($mode)) {
            $mode = self::MODE_BUSINESS;
        }

        $def = self::find($mode);
        Cms::setSetting('site_mode', $mode, 'technical');

        // Keep all All-in-One modules accessible by default so users can freely add Products, Gallery, Bio Links, or Blog anytime
        // (Super Admin can still hide any unused module cleanly in Site Settings -> Active Website Modules).
        foreach (['shop', 'gallery', 'bio_links', 'blog'] as $mod) {
            if (Cms::setting('module_'.$mod, null) === null) {
                Cms::setSetting('module_'.$mod, '1', 'modules');
            }
        }
        // Always ensure the module required by the selected starter layout is enabled
        if ($mode === self::MODE_ECOMMERCE) {
            Cms::setSetting('module_shop', '1', 'modules');
        } elseif ($mode === self::MODE_GALLERY) {
            Cms::setSetting('module_gallery', '1', 'modules');
        } elseif ($mode === self::MODE_LINK_IN_BIO) {
            Cms::setSetting('module_bio_links', '1', 'modules');
        } elseif (in_array($mode, [self::MODE_BLOG, self::MODE_BUSINESS], true)) {
            Cms::setSetting('module_blog', '1', 'modules');
        }

        $errors = [];
        $activeTheme = Cms::activeTheme();

        if ($switchTheme) {
            $res = ThemeManager::activate('starter', syncMode: false);
            if ($res['ok']) {
                $activeTheme = 'starter';
            } else {
                $errors = $res['errors'];
            }
        }

        if ($seedDemoIfEmpty) {
            self::seedSampleDataForMode($mode);
        }

        // Bootstrap or update the Visual Page Builder Home page with the chosen Starter Blueprint
        if (Schema::hasTable('pages') && Schema::hasColumn('pages', 'is_home') && Schema::hasColumn('pages', 'sections_json')) {
            $sections = SectionCatalog::blueprint($mode);
            $hideChrome = $mode === self::MODE_LINK_IN_BIO;
            $hasChromeCols = Schema::hasColumn('pages', 'hide_header') && Schema::hasColumn('pages', 'hide_footer');
            $homePage = Page::query()->where('is_home', true)->first();
            if ($homePage) {
                $attrs = [
                    'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'status' => Page::STATUS_PUBLISHED,
                ];
                if ($hasChromeCols) {
                    $attrs['hide_header'] = $hideChrome;
                    $attrs['hide_footer'] = $hideChrome;
                }
                $homePage->update($attrs);
            } else {
                $attrs = [
                    'title' => 'Home',
                    'slug' => 'home',
                    'body' => '',
                    'sections_json' => json_encode($sections, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                    'status' => Page::STATUS_PUBLISHED,
                    'show_in_nav' => false,
                    'is_home' => true,
                    'nav_order' => 0,
                    'author_id' => User::query()->value('id'),
                ];
                if ($hasChromeCols) {
                    $attrs['hide_header'] = $hideChrome;
                    $attrs['hide_footer'] = $hideChrome;
                }
                Page::create($attrs);
            }
        }

        Cms::flushMemoryCache();

        return [
            'ok' => $errors === [],
            'mode' => $mode,
            'theme' => $activeTheme,
            'errors' => $errors,
        ];
    }

    /**
     * Seed lightweight, non-destructive starter items for a concept if its table is empty.
     */
    public static function seedSampleDataForMode(string $mode): void
    {
        if ($mode === self::MODE_LINK_IN_BIO && Schema::hasTable('bio_links') && BioLink::query()->count() === 0) {
            $whatsappUrl = Cms::whatsappUrl() ?: 'https://wa.me/60123456789';
            $links = [
                [
                    'title' => 'Chat on WhatsApp',
                    'subtitle' => 'Fast reply for orders & enquiries',
                    'url' => $whatsappUrl,
                    'icon' => 'message',
                    'button_style' => BioLink::STYLE_HIGHLIGHT,
                    'sort_order' => 1,
                    'is_active' => true,
                ],
                [
                    'title' => 'View Latest Updates & Articles',
                    'subtitle' => 'Read our announcements and guides',
                    'url' => '/'.Cms::blogSlug(),
                    'icon' => 'news',
                    'button_style' => BioLink::STYLE_DEFAULT,
                    'sort_order' => 2,
                    'is_active' => true,
                ],
                [
                    'title' => 'Contact Us',
                    'subtitle' => 'Send us a message',
                    'url' => '/contact',
                    'icon' => 'sparkles',
                    'button_style' => BioLink::STYLE_DEFAULT,
                    'sort_order' => 3,
                    'is_active' => true,
                ],
                [
                    'title' => 'About Us',
                    'subtitle' => 'Get to know our story & location',
                    'url' => '/about-us',
                    'icon' => 'mappin',
                    'button_style' => BioLink::STYLE_OUTLINE,
                    'sort_order' => 4,
                    'is_active' => true,
                ],
            ];

            foreach ($links as $row) {
                // A sample link to a page this site does not have would lead to "Not Found".
                $path = ltrim((string) $row['url'], '/');
                if (str_starts_with((string) $row['url'], '/') && $path !== Cms::blogSlug()
                    && ! (Schema::hasTable('pages') && Page::query()->where('slug', $path)->exists())) {
                    continue;
                }
                BioLink::create($row);
            }
        }

        if ($mode === self::MODE_GALLERY && Schema::hasTable('gallery_items') && GalleryItem::query()->count() === 0) {
            $items = [
                [
                    'title' => 'Modern Brand Showcase',
                    'category' => 'Branding',
                    'image_url' => '/theme-assets/starter/images/hero-placeholder.svg',
                    'caption' => 'Clean visual identity crafted for modern local businesses.',
                    'sort_order' => 1,
                    'is_published' => true,
                ],
                [
                    'title' => 'Studio Workspace Setup',
                    'category' => 'Editorial',
                    'image_url' => '/theme-assets/starter/images/about-placeholder.svg',
                    'caption' => 'Behind the scenes of our creative production studio.',
                    'sort_order' => 2,
                    'is_published' => true,
                ],
                [
                    'title' => 'Digital Launch Campaign',
                    'category' => 'Web Design',
                    'image_url' => '/theme-assets/starter/images/sample-news-1.svg',
                    'caption' => 'High-conversion launch visuals tailored for mobile audiences.',
                    'sort_order' => 3,
                    'is_published' => true,
                ],
                [
                    'title' => 'Product Lookbook Feature',
                    'category' => 'Branding',
                    'image_url' => '/theme-assets/starter/images/sample-news-2.svg',
                    'caption' => 'Seasonal lookbook highlight with warm minimal tones.',
                    'sort_order' => 4,
                    'is_published' => true,
                ],
                [
                    'title' => 'Client Project Highlight',
                    'category' => 'Web Design',
                    'image_url' => '/theme-assets/starter/images/sample-page.svg',
                    'caption' => 'Fast-loading showcase site built on Mudah CMS.',
                    'sort_order' => 5,
                    'is_published' => true,
                ],
            ];

            foreach ($items as $item) {
                GalleryItem::create($item);
            }
        }

        if ($mode === self::MODE_ECOMMERCE && Schema::hasTable('products') && Product::query()->count() === 0) {
            $products = [
                [
                    'name' => 'Signature Starter Bundle',
                    'slug' => 'signature-starter-bundle',
                    'category' => 'Bestseller',
                    'price_sen' => 8900,
                    'compare_price_sen' => 11900,
                    'image_url' => '/theme-assets/starter/images/hero-placeholder.svg',
                    'short_description' => 'Our most popular everyday starter set, ready to ship nationwide.',
                    'description' => 'Crafted with care and packed securely for delivery across Malaysia.',
                    'stock_status' => Product::STOCK_IN_STOCK,
                    'stock_qty' => 25,
                    'is_featured' => true,
                    'is_active' => true,
                    'sort_order' => 1,
                ],
                [
                    'name' => 'Artisan Gift Box',
                    'slug' => 'artisan-gift-box',
                    'category' => 'Gift Sets',
                    'price_sen' => 12900,
                    'compare_price_sen' => 14900,
                    'image_url' => '/theme-assets/starter/images/about-placeholder.svg',
                    'short_description' => 'Thoughtfully curated box complete with custom greeting card.',
                    'description' => 'Ideal for corporate gifting, festive seasons, and special occasions.',
                    'stock_status' => Product::STOCK_IN_STOCK,
                    'stock_qty' => 14,
                    'is_featured' => true,
                    'is_active' => true,
                    'sort_order' => 2,
                ],
                [
                    'name' => 'Limited Edition Pack',
                    'slug' => 'limited-edition-pack',
                    'category' => 'Limited',
                    'price_sen' => 5500,
                    'compare_price_sen' => null,
                    'image_url' => '/theme-assets/starter/images/sample-news-1.svg',
                    'short_description' => 'Small-batch seasonal release — limited units remaining.',
                    'description' => 'Available while stocks last. Order quickly via WhatsApp or DuitNow QR.',
                    'stock_status' => Product::STOCK_LOW_STOCK,
                    'stock_qty' => 4,
                    'is_featured' => false,
                    'is_active' => true,
                    'sort_order' => 3,
                ],
                [
                    'name' => 'Essential Refill Pack',
                    'slug' => 'essential-refill-pack',
                    'category' => 'Essentials',
                    'price_sen' => 3900,
                    'compare_price_sen' => null,
                    'image_url' => '/theme-assets/starter/images/sample-news-2.svg',
                    'short_description' => 'Convenient value refill designed for returning customers.',
                    'description' => 'Eco-friendly refill pouch with the same trusted quality.',
                    'stock_status' => Product::STOCK_IN_STOCK,
                    'stock_qty' => 40,
                    'is_featured' => false,
                    'is_active' => true,
                    'sort_order' => 4,
                ],
            ];

            foreach ($products as $prod) {
                Product::create($prod);
            }
        }

        // Seed starter articles for Business & Blog if posts table is empty (e.g. fresh /install)
        if (in_array($mode, [self::MODE_BUSINESS, self::MODE_BLOG], true)
            && Schema::hasTable('posts')
            && Post::query()->count() === 0
        ) {
            $authorId = User::query()->value('id');
            $starterPosts = [
                [
                    'slug' => 'welcome-to-our-new-website',
                    'title' => 'Welcome to Our New Website',
                    'category' => 'Updates',
                    'excerpt' => 'We launched a fast, clean, mobile-friendly website so visitors can explore our services and reach us effortlessly.',
                    'body' => '<p>Welcome! Every section on this site can be updated directly from the Admin Panel or using <strong>Edit Website Live</strong>.</p><p>Feel free to replace or delete this sample article anytime.</p>',
                    'featured_image' => '/theme-assets/starter/images/sample-news-1.svg',
                    'status' => Post::STATUS_PUBLISHED,
                    'published_at' => now()->subDays(2),
                    'author_id' => $authorId,
                ],
                [
                    'slug' => 'tips-for-managing-your-website',
                    'title' => 'Simple Tips for Keeping Your Website Fresh',
                    'category' => 'Guides',
                    'excerpt' => 'Keep your headlines sharp, update your photos regularly, and make it easy for customers to message you.',
                    'body' => '<p>A great website stays simple, fast, and up to date. Use <strong>Design &amp; Colors</strong> to adjust your brand palette and Google Fonts in seconds.</p>',
                    'featured_image' => '/theme-assets/starter/images/sample-news-2.svg',
                    'status' => Post::STATUS_PUBLISHED,
                    'published_at' => now()->subDay(),
                    'author_id' => $authorId,
                ],
            ];

            foreach ($starterPosts as $row) {
                Post::create($row);
            }
        }

        if ($mode === self::MODE_BLOG && Schema::hasTable('posts')) {
            // Backfill sample categories on uncategorized seeded posts so Blog category filters shine immediately
            $uncategorized = Post::query()->whereNull('category')->orderBy('id')->get();
            $sampleCategories = ['Guides', 'Updates', 'Tips'];
            foreach ($uncategorized as $idx => $post) {
                $post->update(['category' => $sampleCategories[$idx % count($sampleCategories)]]);
            }
        }

        // Ensure core demo pages exist if empty (for business/landing/blog)
        if (in_array($mode, [self::MODE_BUSINESS, self::MODE_LANDING, self::MODE_BLOG], true)
            && Schema::hasTable('pages')
            && Page::query()->count() === 0
        ) {
            Page::create([
                'slug' => 'about-us',
                'title' => 'About Us',
                'body' => '<p>Welcome to our website. You can edit this page anytime from the Admin Panel.</p>',
                'status' => Page::STATUS_PUBLISHED,
                'show_in_nav' => true,
                'nav_order' => 1,
            ]);
            Page::create([
                'slug' => 'contact',
                'title' => 'Contact',
                'body' => '<p>Have a question or project in mind? Send us a message below.</p><p>[addon:contact-form]</p>',
                'status' => Page::STATUS_PUBLISHED,
                'show_in_nav' => true,
                'nav_order' => 2,
            ]);
        }
    }
}
