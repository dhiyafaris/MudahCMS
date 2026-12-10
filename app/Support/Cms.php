<?php

namespace App\Support;

use App\Models\ContentBlock;
use App\Models\Page;
use App\Models\Setting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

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

        if (Str::startsWith($value, '/')) {
            $base = rtrim((string) request()->getBaseUrl(), '/');
            if ($base !== '' && ! Str::startsWith($value, $base.'/')) {
                return $base.$value;
            }

            return $value;
        }

        return asset($value);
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

    public static function attr(string $key, string $type = 'text', ?string $label = null, ?string $pageGroup = null): HtmlString
    {
        if (! self::canInlineEdit()) {
            return new HtmlString('');
        }

        $safeKey = e($key);
        $safeType = e($type);
        $group = $pageGroup ?: Str::before($key, '.');
        $readableLabel = $label ?: Str::headline(Str::after($key, '.'));

        return new HtmlString(
            sprintf(
                'data-cms="%s" data-cms-type="%s" data-cms-label="%s" data-cms-group="%s"',
                $safeKey,
                $safeType,
                e($readableLabel),
                e($group ?: 'general')
            )
        );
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

    public static function themeAsset(string $path): string
    {
        return asset('theme-assets/'.self::activeTheme().'/'.ltrim($path, '/'));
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

        return 'Social Link';
    }

    public static function siteLogoUrl(): ?string
    {
        $logo = (string) self::setting('site_logo', '');
        if ($logo === '') {
            return null;
        }

        return self::resolvePublicUrl($logo);
    }
}
