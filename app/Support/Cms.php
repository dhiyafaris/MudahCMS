<?php

namespace App\Support;

use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Setting;
use App\Support\Security\SecurityService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Throwable;

class Cms
{
    /** @var array<string, mixed>|null */
    private static ?array $settingsCache = null;

    /** @var array<string, ContentBlock>|null */
    private static ?array $blocksCache = null;

    public static function flushMemoryCache(): void
    {
        self::$settingsCache = null;
        self::$blocksCache = null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function allSettings(): array
    {
        if (self::$settingsCache !== null) {
            return self::$settingsCache;
        }

        if (! Schema::hasTable('settings')) {
            return [];
        }

        self::$settingsCache = Setting::query()
            ->pluck('value', 'key')
            ->all();

        return self::$settingsCache;
    }

    public static function setting(string $key, mixed $default = null): mixed
    {
        $settings = self::allSettings();

        if (! array_key_exists($key, $settings) || $settings[$key] === null || $settings[$key] === '') {
            return $default;
        }

        return $settings[$key];
    }

    /** Expired cache entries (mostly old request counts) are never read again, but would fill up the database. */
    public static function clearExpiredCache(): void
    {
        try {
            if (config('cache.default') === 'database' && Cache::add('cms:cache-cleaned', 1, now()->addDay())) {
                foreach (['cache', 'cache_locks'] as $table) {
                    DB::table($table)->where('expiration', '<=', now()->getTimestamp())->delete();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function setSetting(string $key, mixed $value, string $group = 'general'): void
    {
        Setting::updateOrCreate(
            ['key' => $key],
            ['value' => $value, 'group' => $group],
        );

        self::$settingsCache = null;
    }

    /**
     * @return array<string, ContentBlock>
     */
    public static function allBlocks(): array
    {
        if (self::$blocksCache !== null) {
            return self::$blocksCache;
        }

        if (! Schema::hasTable('content_blocks')) {
            return [];
        }

        self::$blocksCache = ContentBlock::query()
            ->get()
            ->keyBy('key')
            ->all();

        return self::$blocksCache;
    }

    public static function text(string $key, string $default = ''): string
    {
        $blocks = self::allBlocks();

        if (isset($blocks[$key]) && $blocks[$key]->content !== null) {
            return $blocks[$key]->content;
        }

        return $default;
    }

    public static function richtext(string $key, string $default = ''): HtmlString
    {
        $blocks = self::allBlocks();

        $raw = (isset($blocks[$key]) && $blocks[$key]->content !== null)
            ? $blocks[$key]->content
            : $default;

        return new HtmlString(HtmlSanitizer::sanitize($raw));
    }

    public static function resolvePublicUrl(string $value): string
    {
        if ($value === '') {
            return '';
        }

        if (Str::startsWith($value, ['http://', 'https://'])) {
            return $value;
        }

        // Transparently rewrite legacy /themes/<slug>/... asset URLs to /theme-assets/<slug>/...
        // so root .htaccess can keep /themes/ 403 Forbidden on shared cPanel hosting.
        if (Str::startsWith($value, '/themes/')) {
            $value = '/theme-assets/'.substr($value, strlen('/themes/'));
        } elseif (Str::startsWith($value, 'themes/')) {
            $value = 'theme-assets/'.substr($value, strlen('themes/'));
        }

        // "//host/..." points to another site: never treat it as one of ours.
        if (Str::startsWith($value, '//') || str_contains($value, '\\')) {
            return '';
        }

        if (Str::startsWith($value, '/')) {
            return self::sitePath().self::withoutSiteBase($value);
        }

        return asset($value);
    }

    /**
     * A site path without the folder the site is installed in. A site in a subfolder answers at
     * both "/web/..." and "/web/public/...", so a path saved while the admin was open at one of
     * them ("/web/uploads/logo.png") must still work when the page is opened at the other.
     */
    /**
     * The folder the site lives in ("" at the root, "/web" in a subfolder), without "/index.php"
     * when a visitor typed it into the address.
     */
    public static function sitePath(): string
    {
        return rtrim((string) request()->getBasePath(), '/');
    }

    public static function withoutSiteBase(string $path): string
    {
        $base = self::sitePath();
        $bases = array_unique([$base.'/public', $base, Str::endsWith($base, '/public') ? substr($base, 0, -7) : $base]);
        usort($bases, fn ($a, $b) => strlen($b) <=> strlen($a));

        foreach ($bases as $candidate) {
            if ($candidate !== '' && preg_match('#^'.preg_quote($candidate, '#').'(?=[/?\#]|$)#', $path) === 1) {
                $rest = substr($path, strlen($candidate));

                return $rest === '' || $rest[0] !== '/' ? '/'.$rest : $rest;
            }
        }

        return $path;
    }

    /**
     * The "uploads/..." path of an image URL from this site's uploads folder, or null. Accepts
     * "/uploads/a.jpg", "uploads/a.jpg" and, on a site in a subfolder, "/sub/uploads/a.jpg".
     */
    public static function uploadPath(string $url): ?string
    {
        $path = ltrim(self::withoutSiteBase((string) parse_url($url, PHP_URL_PATH)), '/');

        return Str::startsWith($path, 'uploads/') && ! str_contains($path, '..') ? $path : null;
    }

    /** True when the address points into this site's uploads folder but the file is no longer there. */
    public static function uploadIsMissing(string $url): bool
    {
        // A full address on another site (content copied from an old domain) is not ours to check.
        $host = parse_url($url, PHP_URL_HOST);
        if (is_string($host) && $host !== '') {
            $own = array_map('strtolower', array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()?->getHost()]));
            if (! in_array(strtolower($host), $own, true)) {
                return false;
            }
        }

        $path = self::uploadPath($url);
        if ($path === null || is_file(public_path($path))) {
            return false;
        }
        // "my%20photo.jpg" in an address is "my photo.jpg" on disk.
        $decoded = rawurldecode($path);

        return str_contains($decoded, '..') || str_contains($decoded, "\0") || ! is_file(public_path($decoded));
    }

    public static function image(string $key, string $default = ''): string
    {
        $blocks = self::allBlocks();

        $value = (isset($blocks[$key]) && $blocks[$key]->content)
            ? $blocks[$key]->content
            : $default;

        return self::resolvePublicUrl((string) $value);
    }

    public static function canInlineEdit(): bool
    {
        $user = Auth::user();

        return $user !== null && (bool) $user->is_active;
    }

    public static function activeTheme(): string
    {
        $configured = (string) self::setting('active_theme', config('cms.default_theme', 'starter'));
        $configured = preg_replace('/[^a-zA-Z0-9_-]/', '', $configured) ?: 'starter';

        $themeDir = rtrim((string) config('cms.themes_path', base_path('themes')), '/').'/'.$configured;

        if (File::isFile($themeDir.'/templates/layout.html') || File::isDirectory($themeDir.'/views')) {
            return $configured;
        }

        return 'starter';
    }

    public static function siteMode(): string
    {
        return SiteMode::current();
    }

    /**
     * Check whether an optional All-in-One website module (shop, gallery, bio_links, blog) is enabled.
     */
    public static function moduleEnabled(string $module): bool
    {
        $valid = ['shop', 'gallery', 'bio_links', 'blog'];
        if (! in_array($module, $valid, true)) {
            return true;
        }

        return self::setting('module_'.$module, '1') !== '0';
    }

    /**
     * @return array{shop: bool, gallery: bool, bio_links: bool, blog: bool}
     */
    public static function enabledModules(): array
    {
        return [
            'shop' => self::moduleEnabled('shop'),
            'gallery' => self::moduleEnabled('gallery'),
            'bio_links' => self::moduleEnabled('bio_links'),
            'blog' => self::moduleEnabled('blog'),
        ];
    }

    /**
     * Custom label for the Posts/Blog/News section (configurable by Super Admin).
     */
    public static function clientBrandName(): string
    {
        $custom = trim((string) self::setting('client_brand_name', ''));

        return $custom !== '' ? $custom : (string) __('cms.app_name');
    }

    public static function blogLabel(): string
    {
        $custom = trim((string) self::setting('blog_label', ''));

        return $custom !== '' ? $custom : (string) __('cms.nav.posts');
    }

    /**
     * Custom public URL slug for the Posts/Blog/News index (default: "news").
     */
    public static function blogSlug(): string
    {
        $raw = (string) self::setting('blog_slug', 'news');

        return self::sanitizeBlogSlug($raw) ?? 'news';
    }

    /**
     * Build the public URL for the blog/news index or a specific post using the active custom slug.
     */
    public static function blogUrl(?string $postSlug = null): string
    {
        $path = '/'.self::blogSlug();
        if ($postSlug !== null && $postSlug !== '') {
            $path .= '/'.ltrim($postSlug, '/');
        }

        return url($path);
    }

    /**
     * Safe slug resolver used at route-registration time (never crashes pre-migration).
     */
    public static function resolveBlogSlugForRoutes(): string
    {
        try {
            if (! Schema::hasTable('settings')) {
                return 'news';
            }

            $stored = (string) (Setting::query()->where('key', 'blog_slug')->value('value') ?? '');

            return self::sanitizeBlogSlug($stored) ?? 'news';
        } catch (Throwable) {
            return 'news';
        }
    }

    public static function sanitizeBlogSlug(string $raw): ?string
    {
        $slug = strtolower(trim($raw, " \t\n\r\0\x0B/"));
        if ($slug === '') {
            return 'news';
        }

        if (! preg_match('/^[a-z0-9][a-z0-9-]{0,38}[a-z0-9]?$/', $slug)) {
            return null;
        }

        $reserved = [
            'admin', 'login', 'logout', '2fa', 'install', 'go', 'api', 'up',
            'cms-forms', 'cms-shop', 'cms-api', 'cms-assets', 'theme-assets',
            'themes', 'addons', 'uploads', 'storage', 'vendor', 'public',
        ];

        $adminPrefix = SecurityService::resolveAdminPrefix();
        $reserved[] = $adminPrefix;

        if (in_array($slug, $reserved, true)) {
            return null;
        }

        return $slug;
    }

    public static function menuShowsBlog(): bool
    {
        return self::moduleEnabled('blog') && self::setting('menu_show_blog', '1') !== '0';
    }

    public static function menuShowsWhatsapp(): bool
    {
        return self::setting('menu_show_whatsapp', '1') !== '0';
    }

    /**
     * Read Gallery / Portfolio display & lightbox customization settings.
     *
     * @return array{
     *     columns: int,
     *     aspect_ratio: string,
     *     gap: string,
     *     card_style: string,
     *     sort: string,
     *     show_filters: bool,
     *     show_title: bool,
     *     show_category: bool,
     *     show_caption: bool,
     *     hover_zoom: bool,
     *     enable_lightbox: bool
     * }
     */
    public static function gallerySettings(): array
    {
        $cols = (int) self::setting('gallery_columns', '3');
        if (! in_array($cols, [2, 3, 4], true)) {
            $cols = 3;
        }

        $ratio = (string) self::setting('gallery_aspect_ratio', '4/3');
        if (! in_array($ratio, ['4/3', '1/1', '16/9', '3/4', 'auto'], true)) {
            $ratio = '4/3';
        }

        $gap = (string) self::setting('gallery_gap', 'normal');
        if (! in_array($gap, ['compact', 'normal', 'spacious'], true)) {
            $gap = 'normal';
        }

        $cardStyle = (string) self::setting('gallery_card_style', 'bordered');
        if (! in_array($cardStyle, ['bordered', 'elevated', 'minimal'], true)) {
            $cardStyle = 'bordered';
        }

        $sort = (string) self::setting('gallery_sort', 'manual');
        if (! in_array($sort, ['manual', 'newest', 'oldest', 'title'], true)) {
            $sort = 'manual';
        }

        return [
            'columns' => $cols,
            'aspect_ratio' => $ratio,
            'gap' => $gap,
            'card_style' => $cardStyle,
            'sort' => $sort,
            'show_filters' => self::setting('gallery_show_filters', '1') !== '0',
            'show_title' => self::setting('gallery_show_title', '1') !== '0',
            'show_category' => self::setting('gallery_show_category', '1') !== '0',
            'show_caption' => self::setting('gallery_show_caption', '1') !== '0',
            'hover_zoom' => self::setting('gallery_hover_zoom', '1') !== '0',
            'enable_lightbox' => self::setting('gallery_enable_lightbox', '1') !== '0',
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function saveGallerySettings(array $input): void
    {
        $cols = (int) ($input['gallery_columns'] ?? 3);
        if (! in_array($cols, [2, 3, 4], true)) {
            $cols = 3;
        }

        $ratio = (string) ($input['gallery_aspect_ratio'] ?? '4/3');
        if (! in_array($ratio, ['4/3', '1/1', '16/9', '3/4', 'auto'], true)) {
            $ratio = '4/3';
        }

        $gap = (string) ($input['gallery_gap'] ?? 'normal');
        if (! in_array($gap, ['compact', 'normal', 'spacious'], true)) {
            $gap = 'normal';
        }

        $cardStyle = (string) ($input['gallery_card_style'] ?? 'bordered');
        if (! in_array($cardStyle, ['bordered', 'elevated', 'minimal'], true)) {
            $cardStyle = 'bordered';
        }

        $sort = (string) ($input['gallery_sort'] ?? 'manual');
        if (! in_array($sort, ['manual', 'newest', 'oldest', 'title'], true)) {
            $sort = 'manual';
        }

        self::setSetting('gallery_columns', (string) $cols, 'gallery');
        self::setSetting('gallery_aspect_ratio', $ratio, 'gallery');
        self::setSetting('gallery_gap', $gap, 'gallery');
        self::setSetting('gallery_card_style', $cardStyle, 'gallery');
        self::setSetting('gallery_sort', $sort, 'gallery');
        self::setSetting('gallery_show_filters', ! empty($input['gallery_show_filters']) ? '1' : '0', 'gallery');
        self::setSetting('gallery_show_title', ! empty($input['gallery_show_title']) ? '1' : '0', 'gallery');
        self::setSetting('gallery_show_category', ! empty($input['gallery_show_category']) ? '1' : '0', 'gallery');
        self::setSetting('gallery_show_caption', ! empty($input['gallery_show_caption']) ? '1' : '0', 'gallery');
        self::setSetting('gallery_hover_zoom', ! empty($input['gallery_hover_zoom']) ? '1' : '0', 'gallery');
        self::setSetting('gallery_enable_lightbox', ! empty($input['gallery_enable_lightbox']) ? '1' : '0', 'gallery');
        self::flushMemoryCache();
    }

    /**
     * Discover all valid theme folders in /themes.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function availableThemes(): array
    {
        $themesPath = (string) config('cms.themes_path', base_path('themes'));
        if (! File::isDirectory($themesPath)) {
            return [];
        }

        $themes = [];
        foreach (File::directories($themesPath) as $dir) {
            $slug = basename($dir);
            if (! File::isFile($dir.'/templates/layout.html') && ! File::isDirectory($dir.'/views')) {
                continue;
            }

            $meta = [
                'slug' => $slug,
                'name' => Str::headline($slug),
                'version' => '1.0.0',
                'author' => 'Custom',
                'description' => '',
            ];

            $manifest = $dir.'/theme.json';
            if (File::isFile($manifest)) {
                $decoded = json_decode((string) File::get($manifest), true);
                if (is_array($decoded)) {
                    $meta = array_merge($meta, $decoded, ['slug' => $slug]);
                }
            }

            $themes[$slug] = $meta;
        }

        ksort($themes);

        return $themes;
    }

    public static function themeAsset(string $path, ?string $slug = null): string
    {
        $theme = $slug ?: self::activeTheme();
        $cleanPath = ltrim($path, '/');
        $rel = 'theme-assets/'.$theme.'/'.$cleanPath;
        $url = asset($rel);
        $full = public_path($rel);

        // A font is loaded by the theme's CSS without "?v=", and a preload must use the very same
        // address, or the browser downloads the font twice.
        if (preg_match('/\.(woff2?|ttf|otf)$/i', $cleanPath)) {
            return $url;
        }

        if (is_file($full)) {
            $mtime = @filemtime($full);
            if ($mtime) {
                return $url.'?v='.$mtime;
            }
        }

        return $url;
    }

    public static function navPages(): Collection
    {
        if (! Schema::hasTable('pages')) {
            return collect();
        }

        return Page::query()->inNav()->get(['id', 'title', 'slug', 'nav_order']);
    }

    public static function whatsappUrl(?string $number = null, ?string $message = null): ?string
    {
        $raw = $number ?? (string) self::setting('whatsapp', '');
        $digits = preg_replace('/[^0-9]/', '', $raw);

        if (! $digits) {
            return null;
        }

        $url = 'https://wa.me/'.$digits;
        if ($message) {
            $url .= '?text='.rawurlencode($message);
        }

        return $url;
    }

    /**
     * Return dynamic social media links (with backwards-compatible fallback to legacy social_* keys).
     *
     * @return list<array{label: string, url: string}>
     */
    public static function socialLinks(): array
    {
        $all = self::allSettings();

        if (array_key_exists('social_links', $all) && is_string($all['social_links']) && trim($all['social_links']) !== '') {
            $decoded = json_decode($all['social_links'], true);
            if (is_array($decoded)) {
                $links = [];
                foreach ($decoded as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $url = trim((string) ($item['url'] ?? ''));
                    if ($url === '' || ! preg_match('#^https?://#i', $url)) {
                        continue;
                    }
                    $label = trim((string) ($item['label'] ?? ''));
                    $links[] = [
                        'label' => $label !== '' ? $label : self::detectSocialPlatform($url),
                        'url' => $url,
                    ];
                }

                return $links;
            }
        }

        $legacy = [];
        foreach ([
            'Facebook' => self::setting('social_facebook'),
            'Instagram' => self::setting('social_instagram'),
            'TikTok' => self::setting('social_tiktok'),
            'YouTube' => self::setting('social_youtube'),
            'LinkedIn' => self::setting('social_linkedin'),
        ] as $label => $url) {
            if (! empty($url)) {
                $legacy[] = ['label' => $label, 'url' => (string) $url];
            }
        }

        return $legacy;
    }

    /**
     * Auto-detect a friendly social media platform name from a URL.
     */
    public static function detectSocialPlatform(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: '';

        $map = [
            'facebook.com' => 'Facebook',
            'fb.com' => 'Facebook',
            'instagram.com' => 'Instagram',
            'tiktok.com' => 'TikTok',
            'youtube.com' => 'YouTube',
            'youtu.be' => 'YouTube',
            'linkedin.com' => 'LinkedIn',
            'x.com' => 'X (Twitter)',
            'twitter.com' => 'X (Twitter)',
            'threads.net' => 'Threads',
            't.me' => 'Telegram',
            'telegram.me' => 'Telegram',
            'wa.me' => 'WhatsApp',
            'whatsapp.com' => 'WhatsApp',
            'shopee.com.my' => 'Shopee',
            'shopee.com' => 'Shopee',
            'lazada.com.my' => 'Lazada',
            'github.com' => 'GitHub',
            'behance.net' => 'Behance',
            'dribbble.com' => 'Dribbble',
            'pinterest.com' => 'Pinterest',
            'discord.gg' => 'Discord',
            'discord.com' => 'Discord',
        ];

        foreach ($map as $domain => $name) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return $name;
            }
        }

        if ($host !== '') {
            $part = explode('.', $host)[0];

            return Str::headline($part);
        }

        return __('cms.front.social_link');
    }

    /**
     * The browser-tab icon: the site's logo when there is one, otherwise the first letter of
     * $name on a dark square. Never the CMS's own "M", so client sites carry their own brand.
     */
    public static function faviconHref(string $name): string
    {
        $logo = self::siteLogoUrl();
        if ($logo !== null) {
            return $logo;
        }
        $letter = preg_match('/[\p{L}\p{N}]/u', $name, $m) ? mb_strtoupper($m[0]) : 'W';
        $svg = "<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='#0f172a'/>"
            ."<text x='50%' y='54%' dominant-baseline='middle' text-anchor='middle' fill='#fff' font-family='system-ui,sans-serif' font-size='18' font-weight='700'>"
            .$letter.'</text></svg>';

        return 'data:image/svg+xml,'.rawurlencode($svg);
    }

    public static function siteLogoUrl(): ?string
    {
        $logo = (string) self::setting('site_logo', '');
        if ($logo === '') {
            return null;
        }

        return self::resolvePublicUrl($logo);
    }

    /**
     * Build a link that leaves the site (an email or Telegram message) from the site address saved
     * at install (APP_URL), not from the request's Host header: a forged Host must not turn a
     * receipt or an alert into a link to another site. Falls back to the request when APP_URL is
     * still a placeholder (password reset links are not sent then: see passwordResetAvailable()).
     *
     * @template T
     *
     * @param  callable(): T  $build
     * @return T
     */
    public static function siteLink(callable $build): mixed
    {
        $root = self::siteAddress();
        if ($root === null) {
            return $build();
        }

        URL::forceRootUrl($root);
        URL::forceScheme((string) parse_url($root, PHP_URL_SCHEME));
        try {
            return $build();
        } finally {
            URL::forceRootUrl(null);
            URL::forceScheme(null);
        }
    }

    /** The site address saved in .env (APP_URL), or null while it is still a placeholder. */
    public static function siteAddress(): ?string
    {
        $root = rtrim((string) config('app.url'), '/');
        $host = strtolower((string) parse_url($root, PHP_URL_HOST));

        return $host === '' || in_array($host, ['localhost', '127.0.0.1', 'yourdomain.com'], true) ? null : $root;
    }

    /** The time zone the owner works in. Dates are stored in UTC and shown/entered in this one. */
    public static function siteTimezone(): string
    {
        $zone = (string) self::setting('site_timezone', 'Asia/Kuala_Lumpur');

        return in_array($zone, timezone_identifiers_list(), true) ? $zone : 'Asia/Kuala_Lumpur';
    }

    /** A stored (UTC) time as the owner reads it. */
    public static function localTime(?\DateTimeInterface $time): ?Carbon
    {
        return $time === null ? null : Carbon::instance($time)->setTimezone(self::siteTimezone());
    }

    /** The current time in the site's time zone, for anything people read: dates in file names, order numbers, labels. */
    public static function localNow(): Carbon
    {
        return now()->setTimezone(self::siteTimezone());
    }

    /** A Unix timestamp (as saved for backups and updates) as a time in the site's time zone. */
    public static function localTimestamp(int $timestamp): Carbon
    {
        return Carbon::createFromTimestamp($timestamp)->setTimezone(self::siteTimezone());
    }

    /** @return list<string> Addresses the blog had before, newest first. */
    public static function previousBlogSlugs(): array
    {
        $history = json_decode((string) self::setting('blog_slug_history', '[]'), true);

        return is_array($history) ? array_values(array_filter($history, 'is_string')) : [];
    }

    /**
     * A link the owner typed, ready for a visitor: "/contact" gains the folder the site lives in
     * (a site in /web links to /web/contact); full URLs, "#…", mailto: and tel: stay as they are.
     */
    public static function siteHref(string $url): string
    {
        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? self::resolvePublicUrl($url) : $url;
    }

    /**
     * Puts the site's folder in front of every root link and image in a finished page, so "/contact"
     * typed in an article, a theme or an add-on still works on a site installed at /web. Addresses
     * that already carry the folder, full addresses and "//host" are left as they are.
     */
    public static function rebaseHtml(string $html): string
    {
        $base = self::sitePath();
        if ($base === '' || (! str_contains($html, '="/') && ! str_contains($html, "='/"))) {
            return $html;
        }
        // Opened at /web/public, a link to /web already carries the folder too.
        $folders = array_unique([$base, preg_replace('#/public$#', '', $base)]);
        $hasBase = '#^(?:'.implode('|', array_map(fn ($f) => preg_quote($f, '#'), $folders)).')(?:[/?\#]|$)#';

        return (string) preg_replace_callback(
            // Only real attributes (after a space), so data-href and the like are left as written.
            '/(?<=\s)(href|src|action|poster)=(["\'])(\/(?![\/\\\\])[^"\']*)\2/i',
            function (array $m) use ($hasBase): string {
                $resolved = preg_match($hasBase, $m[3]) === 1
                    ? ''
                    : self::resolvePublicUrl(html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5));

                return $resolved === '' ? $m[0] : $m[1].'='.$m[2].e($resolved).$m[2];
            },
            $html
        );
    }
}
