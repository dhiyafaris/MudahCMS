<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Manages Zero-PHP Sandboxed Themes, Design Tokens, Asset Syncing, and Crash-Proof Auto-Fallback.
 */
class ThemeManager
{
    public const EDITABLE_EXTENSIONS = ['html', 'css', 'json', 'js'];

    public static function themesPath(): string
    {
        return rtrim((string) config('cms.themes_path', base_path('themes')), '/');
    }

    /**
     * List all installed themes with health/security validation status and design token schema.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $root = self::themesPath();
        if (! File::isDirectory($root)) {
            return [];
        }

        $active = Cms::activeTheme();
        $themes = [];

        foreach (File::directories($root) as $dir) {
            $slug = basename($dir);
            $scan = ExtensionSecurityScanner::validateThemeDirectory($dir);
            $manifest = $scan['manifest'] ?? [
                'name' => Str::headline($slug),
                'version' => '1.0.0',
                'author' => 'Custom',
                'description' => '',
                'tokens' => [],
            ];

            $themes[$slug] = [
                'slug' => $slug,
                'path' => $dir,
                'name' => (string) ($manifest['name'] ?? Str::headline($slug)),
                'version' => (string) ($manifest['version'] ?? '1.0.0'),
                'author' => (string) ($manifest['author'] ?? 'Custom'),
                'description' => (string) ($manifest['description'] ?? ''),
                'tokens_schema' => is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [],
                'presets' => is_array($manifest['presets'] ?? null) ? $manifest['presets'] : [],
                'is_active' => $slug === $active,
                'is_valid' => $scan['valid'],
                'errors' => $scan['errors'],
                'manifest' => $manifest,
            ];
        }

        ksort($themes);

        return $themes;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        $all = self::all();

        return $all[$slug] ?? null;
    }

    /**
     * Activate a theme only after it passes the Zero-PHP Security & Syntax Scanner.
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function activate(string $slug): array
    {
        $dir = self::themesPath().'/'.$slug;
        $scan = ExtensionSecurityScanner::validateThemeDirectory($dir);

        if (! $scan['valid']) {
            return ['ok' => false, 'errors' => $scan['errors']];
        }

        self::syncAssetsToPublic($slug);
        Cms::setSetting('active_theme', $slug, 'technical');

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Get merged Design Tokens (theme.json defaults + saved overrides) for a theme.
     *
     * @return array<string, string>
     */
    public static function getTokens(string $slug): array
    {
        $theme = self::find($slug);
        if (! $theme) {
            return [];
        }

        $defaults = [];
        foreach ($theme['tokens_schema'] as $key => $def) {
            $defaults[$key] = (string) ($def['default'] ?? '');
        }

        $savedRaw = Cms::setting('theme_tokens_'.$slug, '');
        $saved = is_string($savedRaw) && $savedRaw !== '' ? json_decode($savedRaw, true) : [];

        return array_merge($defaults, is_array($saved) ? $saved : []);
    }

    /**
     * Validate and save Design Token overrides for a theme.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string>
     */
    public static function saveTokens(string $slug, array $values): array
    {
        $theme = self::find($slug);
        if (! $theme) {
            return [];
        }

        $clean = [];
        foreach ($theme['tokens_schema'] as $key => $def) {
            $type = $def['type'] ?? 'text';
            $default = (string) ($def['default'] ?? '');
            $raw = trim((string) ($values[$key] ?? $default));

            $clean[$key] = match ($type) {
                'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', $raw) ? $raw : $default,
                'select' => array_key_exists($raw, (array) ($def['options'] ?? [])) ? $raw : $default,
                'px' => preg_match('/^\d{1,3}px$/', $raw) ? $raw : $default,
                default => preg_replace('/[;{}<>]/', '', $raw) ?: $default,
            };
        }

        Cms::setSetting('theme_tokens_'.$slug, json_encode($clean), 'design');

        return $clean;
    }

    /**
     * Apply a named Design Token preset declared in theme.json.
     *
     * @return array<string, string>|null
     */
    public static function applyPreset(string $slug, string $presetKey): ?array
    {
        $theme = self::find($slug);
        if (! $theme || ! isset($theme['presets'][$presetKey]['tokens']) || ! is_array($theme['presets'][$presetKey]['tokens'])) {
            return null;
        }

        $merged = array_merge(self::getTokens($slug), $theme['presets'][$presetKey]['tokens']);

        return self::saveTokens($slug, $merged);
    }

    /**
     * Generate safe inline CSS variables (<style>) for the active theme's Design Tokens.
     */
    public static function renderTokenStyles(string $slug): string
    {
        $theme = self::find($slug);
        if (! $theme || empty($theme['tokens_schema'])) {
            return '';
        }

        $tokens = self::getTokens($slug);
        $rules = [];

        foreach ($theme['tokens_schema'] as $key => $def) {
            $cssVar = (string) ($def['css_var'] ?? '');
            if (! preg_match('/^--[a-zA-Z0-9_-]+$/', $cssVar)) {
                continue;
            }
            $val = trim((string) ($tokens[$key] ?? ($def['default'] ?? '')));
            if ($val !== '') {
                $safeVal = preg_replace('/[;{}<>]/', '', $val);
                $rules[] = "    {$cssVar}: {$safeVal};";
            }
        }

        if ($rules === []) {
            return '';
        }

        return "<style data-cms-tokens=\"".e($slug)."\">\n:root {\n".implode("\n", $rules)."\n}\n</style>";
    }

    /**
     * Render a page template using the active Zero-PHP Theme, with automatic fallback to 'starter'.
     *
     * @param  array<string, mixed>  $pageContext
     */
    public static function renderPage(string $templateName, array $pageContext): string
    {
        $active = Cms::activeTheme();

        try {
            return self::renderWithTheme($active, $templateName, $pageContext);
        } catch (Throwable $e) {
            Log::error("Theme [{$active}] failed rendering [{$templateName}]: ".$e->getMessage());

            if ($active !== 'starter') {
                return self::renderWithTheme('starter', $templateName, $pageContext);
            }

            throw $e;
        }
    }

    /**
     * Sync safe static assets from themes/<slug>/assets/ to public/themes/<slug>/.
     */
    public static function syncAssetsToPublic(string $slug): void
    {
        $source = self::themesPath().'/'.$slug.'/assets';
        if (! File::isDirectory($source)) {
            return;
        }

        $target = public_path('themes/'.$slug);
        File::ensureDirectoryExists($target);
        File::copyDirectory($source, $target);
    }

    /**
     * Duplicate an existing theme (default: 'starter') into a brand-new isolated client theme.
     *
     * @return array{ok: bool, slug: string, error?: string}
     */
    public static function duplicate(string $sourceSlug, string $newSlug, string $newName): array
    {
        $newSlug = Str::slug($newSlug);
        if ($newSlug === '' || in_array($newSlug, ['core', 'admin'], true)) {
            return ['ok' => false, 'slug' => '', 'error' => 'Invalid theme slug.'];
        }

        $sourceDir = self::themesPath().'/'.$sourceSlug;
        $targetDir = self::themesPath().'/'.$newSlug;

        if (! File::isDirectory($sourceDir)) {
            return ['ok' => false, 'slug' => $newSlug, 'error' => "Source theme '{$sourceSlug}' not found."];
        }
        if (File::exists($targetDir)) {
            return ['ok' => false, 'slug' => $newSlug, 'error' => "Theme '{$newSlug}' already exists."];
        }

        File::copyDirectory($sourceDir, $targetDir);

        $manifestPath = $targetDir.'/theme.json';
        if (File::isFile($manifestPath)) {
            $manifest = json_decode((string) File::get($manifestPath), true);
            if (is_array($manifest)) {
                $manifest['name'] = $newName ?: Str::headline($newSlug);
                $manifest['version'] = '1.0.0';
                $manifest['description'] = 'Custom client theme scaffolded from '.$sourceSlug.'.';
                File::put($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
            }
        }

        self::syncAssetsToPublic($newSlug);

        return ['ok' => true, 'slug' => $newSlug];
    }

    /**
     * List editable text files inside a theme for the in-browser Theme Studio editor.
     *
     * @return list<string>
     */
    public static function listEditableFiles(string $slug): array
    {
        $dir = self::themesPath().'/'.$slug;
        if (! File::isDirectory($dir)) {
            return [];
        }

        $files = [];
        foreach (File::allFiles($dir) as $file) {
            $ext = strtolower($file->getExtension());
            if (! in_array($ext, self::EDITABLE_EXTENSIONS, true)) {
                continue;
            }
            $files[] = ltrim(str_replace('\\', '/', $file->getRelativePathname()), '/');
        }

        sort($files);

        return $files;
    }

    /**
     * @param  array<string, mixed>  $pageContext
     */
    private static function renderWithTheme(string $slug, string $templateName, array $pageContext): string
    {
        $dir = self::themesPath().'/'.$slug;
        $layoutPath = $dir.'/templates/layout.html';
        $viewPath = $dir.'/templates/'.$templateName.'.html';

        if (! File::isFile($layoutPath) || ! File::isFile($viewPath)) {
            throw new \RuntimeException("Missing Zero-PHP HTML templates for theme [{$slug}].");
        }

        // Ensure public assets exist for this theme
        if (! File::isDirectory(public_path('themes/'.$slug)) && File::isDirectory($dir.'/assets')) {
            self::syncAssetsToPublic($slug);
        }

        $engine = new SafeTemplateEngine(
            addonRenderer: fn (string $addonSlug): string => AddonManager::renderAddon($addonSlug),
            themeAssetResolver: fn (string $path): string => asset('themes/'.$slug.'/'.ltrim($path, '/')),
        );

        $siteContext = self::buildSiteContext($slug);
        $mergedContext = array_merge($siteContext, $pageContext);

        // 1. Render inner page template
        $contentHtml = $engine->render((string) File::get($viewPath), $mergedContext);

        // 2. Build slots (Design Tokens + Add-on CSS + Add-on Slots + Core Inline Toolbar)
        $inlineToolbar = Cms::canInlineEdit()
            ? view('cms.inline-toolbar')->render()
            : '';

        $headSlot = implode("\n", array_filter([
            self::renderTokenStyles($slug),
            AddonManager::renderEnabledStyles(),
            AddonManager::renderSlot('head_end'),
        ]));

        $bodyStartSlot = AddonManager::renderSlot('body_start');
        $footerTopSlot = AddonManager::renderSlot('footer_top');
        $bodyEndSlot = implode("\n", array_filter([
            AddonManager::renderSlot('body_end'),
            $inlineToolbar,
        ]));

        $layoutContext = array_merge($mergedContext, [
            'slot' => [
                'head' => $headSlot,
                'body_start' => $bodyStartSlot,
                'content' => $contentHtml,
                'footer_top' => $footerTopSlot,
                'body_end' => $bodyEndSlot,
            ],
        ]);

        return $engine->render((string) File::get($layoutPath), $layoutContext);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildSiteContext(string $themeSlug): array
    {
        $siteTitle = (string) Cms::setting('site_title', 'Website');
        $phone = (string) Cms::setting('phone', '');
        $whatsapp = (string) Cms::setting('whatsapp', '');

        $socials = [];
        foreach ([
            'Facebook' => Cms::setting('social_facebook'),
            'Instagram' => Cms::setting('social_instagram'),
            'TikTok' => Cms::setting('social_tiktok'),
            'YouTube' => Cms::setting('social_youtube'),
            'LinkedIn' => Cms::setting('social_linkedin'),
        ] as $label => $url) {
            if (! empty($url)) {
                $socials[] = ['label' => $label, 'url' => (string) $url];
            }
        }

        $navPages = Cms::navPages()->map(fn ($p) => [
            'title' => $p->title,
            'slug' => $p->slug,
            'url' => route('pages.show', $p->slug),
            'is_active' => request()->is($p->slug),
        ])->all();

        return [
            'locale' => app()->getLocale(),
            'year' => date('Y'),
            'can_edit' => Cms::canInlineEdit(),
            'active_theme' => $themeSlug,
            'site_mode' => Cms::siteMode(),
            'is_home' => request()->routeIs('home'),
            'is_news' => request()->routeIs('news.*'),
            'site' => [
                'title' => $siteTitle,
                'initial' => strtoupper(substr($siteTitle, 0, 1)),
                'tagline' => (string) Cms::setting('site_tagline', ''),
                'logo' => Cms::siteLogoUrl() ?: '',
                'footer_text' => (string) Cms::setting('footer_text', $siteTitle),
                'phone' => $phone,
                'phone_href' => $phone !== '' ? 'tel:'.preg_replace('/[^0-9+]/', '', $phone) : '',
                'whatsapp' => $whatsapp,
                'whatsapp_url' => Cms::whatsappUrl() ?: '',
                'email' => (string) Cms::setting('email', ''),
                'address' => (string) Cms::setting('address', ''),
                'socials' => $socials,
            ],
            'nav_pages' => $navPages,
            'routes' => [
                'home' => route('home'),
                'news' => route('news.index'),
                'admin' => route('admin.dashboard'),
            ],
        ];
    }
}
