<?php

namespace App\Support;

use App\Models\Revision;
use App\Models\Setting;
use App\Support\Security\Csp;
use App\Support\Security\SecurityService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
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

    /**
     * Themes that ship with Mudah CMS. Every update replaces their files, so they are read-only:
     * no file edits, no deleting, and AI, uploads and restores never write into them.
     * Owners still change colours, fonts and the footer (kept in settings), or duplicate one to edit its files.
     */
    public const BUILT_IN = ['starter', 'editorial', 'storefront', 'showcase'];

    /** Sits in a theme's public folder while its files are being copied there. */
    private const COPYING = '/.copying';

    public static function isBuiltIn(string $slug): bool
    {
        return in_array($slug, self::BUILT_IN, true);
    }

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
            $themes[basename($dir)] = self::describe($dir, $active);
        }

        ksort($themes);

        return $themes;
    }

    /**
     * One theme, as all() lists it. Scans only that theme's folder: every public page looks up the
     * active theme, and scanning every installed theme for that is slow on shared hosting.
     *
     * @return array<string, mixed>|null
     */
    public static function find(string $slug): ?array
    {
        $root = self::themesPath();
        $dir = ExtensionSlug::directory($root, $slug);
        if ($dir === null && ! ExtensionSlug::isValid($slug) && File::isDirectory($root)) {
            // Put there by FTP under a name our own forms would not give it, such as "ClientTheme".
            $dir = collect(File::directories($root))->first(fn (string $path) => basename($path) === $slug);
        }
        if ($dir === null || ! File::isDirectory($dir)) {
            return null;
        }

        return self::describe($dir, Cms::activeTheme());
    }

    /**
     * @return array<string, mixed>
     */
    private static function describe(string $dir, string $active): array
    {
        $slug = basename($dir);
        $scan = ExtensionSecurityScanner::validateThemeDirectory($dir);
        $manifest = $scan['manifest'] ?? [
            'name' => Str::headline($slug),
            'version' => '1.0.0',
            'author' => 'Custom',
            'description' => '',
            'tokens' => [],
        ];

        $rawTokens = is_array($manifest['tokens'] ?? null) ? $manifest['tokens'] : [];
        $normalizedTokens = self::normalizeTokensSchema($rawTokens);
        $rawPresets = is_array($manifest['presets'] ?? null) ? $manifest['presets'] : [];
        $normalizedPresets = self::normalizePresets($rawPresets, $normalizedTokens);

        return [
            'slug' => $slug,
            'path' => $dir,
            'name' => (string) ($manifest['name'] ?? Str::headline($slug)),
            'version' => (string) ($manifest['version'] ?? '1.0.0'),
            'author' => (string) ($manifest['author'] ?? 'Custom'),
            'description' => (string) ($manifest['description'] ?? ''),
            'tokens_schema' => $normalizedTokens,
            'presets' => $normalizedPresets,
            'is_active' => $slug === $active,
            'is_valid' => $scan['valid'],
            'errors' => $scan['errors'],
            'manifest' => $manifest,
        ];
    }

    /**
     * Activate a theme only after it passes the Zero-PHP Security & Syntax Scanner.
     * If activating a built-in concept theme, also syncs site_mode & seeds empty demo items.
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function activate(string $slug, bool $syncMode = true): array
    {
        $dir = ExtensionSlug::directory(self::themesPath(), $slug);
        if ($dir === null) {
            return ['ok' => false, 'errors' => ['Invalid theme slug.']];
        }
        $scan = ExtensionSecurityScanner::validateThemeDirectory($dir);

        if (! $scan['valid']) {
            return ['ok' => false, 'errors' => $scan['errors']];
        }

        self::syncAssetsToPublic($slug);
        Cms::setSetting('active_theme', $slug, 'technical');

        if ($syncMode) {
            $matchedMode = SiteMode::modeForTheme($slug);
            if ($matchedMode !== null) {
                Cms::setSetting('site_mode', $matchedMode, 'technical');
                SiteMode::seedSampleDataForMode($matchedMode);
            }
        }

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Curated font library (System + popular Google Fonts) for Heading & Body typography.
     *
     * @return array<string, array{label: string, stack: string, google: ?string}>
     */
    public static function fontLibrary(): array
    {
        return [
            'default' => ['label' => 'Theme Default', 'stack' => '', 'google' => null],
            'system-sans' => ['label' => 'System Sans (Fastest)', 'stack' => "system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif", 'google' => null],
            'Inter' => ['label' => 'Inter (Clean Modern Sans)', 'stack' => "'Inter', system-ui, sans-serif", 'google' => 'Inter'],
            'Plus Jakarta Sans' => ['label' => 'Plus Jakarta Sans (Agency Modern)', 'stack' => "'Plus Jakarta Sans', system-ui, sans-serif", 'google' => 'Plus Jakarta Sans'],
            'Poppins' => ['label' => 'Poppins (Friendly Geometric)', 'stack' => "'Poppins', system-ui, sans-serif", 'google' => 'Poppins'],
            'Outfit' => ['label' => 'Outfit (Bold Startup)', 'stack' => "'Outfit', system-ui, sans-serif", 'google' => 'Outfit'],
            'DM Sans' => ['label' => 'DM Sans (Crisp Minimal)', 'stack' => "'DM Sans', system-ui, sans-serif", 'google' => 'DM Sans'],
            'Montserrat' => ['label' => 'Montserrat (Corporate Display)', 'stack' => "'Montserrat', system-ui, sans-serif", 'google' => 'Montserrat'],
            'Nunito' => ['label' => 'Nunito (Warm Rounded)', 'stack' => "'Nunito', system-ui, sans-serif", 'google' => 'Nunito'],
            'Rubik' => ['label' => 'Rubik (Playful Modern)', 'stack' => "'Rubik', system-ui, sans-serif", 'google' => 'Rubik'],
            'Space Grotesk' => ['label' => 'Space Grotesk (Tech Editorial)', 'stack' => "'Space Grotesk', system-ui, sans-serif", 'google' => 'Space Grotesk'],
            'Playfair Display' => ['label' => 'Playfair Display (Luxury Serif)', 'stack' => "'Playfair Display', Georgia, serif", 'google' => 'Playfair Display'],
            'Lora' => ['label' => 'Lora (Editorial Serif)', 'stack' => "'Lora', Georgia, serif", 'google' => 'Lora'],
            'Merriweather' => ['label' => 'Merriweather (Classic Reading Serif)', 'stack' => "'Merriweather', Georgia, serif", 'google' => 'Merriweather'],
            'georgia' => ['label' => 'Georgia (System Serif)', 'stack' => "Georgia, 'Times New Roman', serif", 'google' => null],
        ];
    }

    /**
     * Sanitize a custom Google Font family name (or extract family name from a Google Fonts URL).
     */
    public static function sanitizeGoogleFontName(?string $raw): string
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return '';
        }

        // If user pasted a Google Fonts URL (e.g. https://fonts.googleapis.com/css2?family=Lato:wght@400;700), extract "Lato"
        if (str_contains($raw, 'fonts.googleapis.com') && preg_match('/family=([^&:]+)/i', $raw, $m)) {
            $raw = urldecode(str_replace('+', ' ', $m[1]));
        }

        // Reject inputs containing HTML/CSS/script injection characters outright
        if (preg_match('/[<>"\';(){}\\\\]/', $raw)) {
            return '';
        }

        $clean = trim(preg_replace('/[^A-Za-z0-9 -]+/', '', $raw) ?? '');
        $clean = preg_replace('/\s+/', ' ', $clean) ?? '';

        return strlen($clean) >= 2 ? substr($clean, 0, 50) : '';
    }

    /**
     * @return array{heading_font: string, heading_font_custom: string, body_font: string, body_font_custom: string, page_align: string, container_width: string, header_style: string, card_style: string, button_style: string}
     */
    public static function getTypographyAndLayout(?string $slug = null): array
    {
        $fonts = self::fontSettingsApply($slug ?? Cms::activeTheme());

        return [
            'heading_font' => $fonts ? (string) Cms::setting('design_heading_font', 'default') : 'default',
            'heading_font_custom' => $fonts ? (string) Cms::setting('design_heading_font_custom', '') : '',
            'body_font' => $fonts ? (string) Cms::setting('design_body_font', 'default') : 'default',
            'body_font_custom' => $fonts ? (string) Cms::setting('design_body_font_custom', '') : '',
            'page_align' => (string) Cms::setting('design_page_align', 'left'),
            'container_width' => (string) Cms::setting('design_container_width', '1140px'),
            'header_style' => (string) Cms::setting('design_header_style', 'classic'),
            'card_style' => (string) Cms::setting('design_card_style', 'bordered'),
            'button_style' => (string) Cms::setting('design_button_style', 'rounded'),
        ];
    }

    /**
     * A theme that brings its own fonts ("own_fonts" in its theme.json) keeps them until fonts are
     * chosen while it is the active theme: fonts picked under another theme do not carry over.
     */
    private static function fontSettingsApply(string $slug): bool
    {
        $theme = self::find($slug);
        if (empty($theme['manifest']['own_fonts'])) {
            return true;
        }

        return Cms::setting('design_fonts_theme') === $slug;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function saveTypographyAndLayout(array $input): void
    {
        $library = self::fontLibrary();

        $headingFont = (string) ($input['heading_font'] ?? 'default');
        if (! array_key_exists($headingFont, $library)) {
            $headingFont = 'default';
        }
        $headingCustom = self::sanitizeGoogleFontName($input['heading_font_custom'] ?? '');

        $bodyFont = (string) ($input['body_font'] ?? 'default');
        if (! array_key_exists($bodyFont, $library)) {
            $bodyFont = 'default';
        }
        $bodyCustom = self::sanitizeGoogleFontName($input['body_font_custom'] ?? '');

        $align = (string) ($input['page_align'] ?? 'left');
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            $align = 'left';
        }

        $width = (string) ($input['container_width'] ?? '1140px');
        if (! in_array($width, ['960px', '1140px', '1320px'], true)) {
            $width = '1140px';
        }

        $headerStyle = (string) ($input['header_style'] ?? 'classic');
        if (! in_array($headerStyle, ['classic', 'centered'], true)) {
            $headerStyle = 'classic';
        }

        $cardStyle = (string) ($input['card_style'] ?? 'bordered');
        if (! in_array($cardStyle, ['bordered', 'elevated', 'flat'], true)) {
            $cardStyle = 'bordered';
        }

        $buttonStyle = (string) ($input['button_style'] ?? 'rounded');
        if (! in_array($buttonStyle, ['sharp', 'soft', 'rounded', 'pill'], true)) {
            $buttonStyle = 'rounded';
        }

        // Under a theme with its own fonts the form shows "default" for fonts chosen under another
        // theme. Saving it untouched keeps those for when the owner switches back.
        $noFontChosen = $headingFont === 'default' && $bodyFont === 'default' && $headingCustom === '' && $bodyCustom === '';
        if (! $noFontChosen || self::fontSettingsApply(Cms::activeTheme())) {
            Cms::setSetting('design_heading_font', $headingFont, 'design');
            Cms::setSetting('design_heading_font_custom', $headingCustom, 'design');
            Cms::setSetting('design_body_font', $bodyFont, 'design');
            Cms::setSetting('design_body_font_custom', $bodyCustom, 'design');
            Cms::setSetting('design_fonts_theme', Cms::activeTheme(), 'design');
        }
        Cms::setSetting('design_page_align', $align, 'design');
        Cms::setSetting('design_container_width', $width, 'design');
        Cms::setSetting('design_header_style', $headerStyle, 'design');
        Cms::setSetting('design_card_style', $cardStyle, 'design');
        Cms::setSetting('design_button_style', $buttonStyle, 'design');
    }

    /**
     * Read Complete Footer Customizer settings (mini logo, description, links, colors, size, alignment, social icons).
     *
     * @return array{
     *     logo_mode: string,
     *     logo_url: string,
     *     logo_height: int,
     *     description: string,
     *     copyright: string,
     *     links: list<array{label: string, url: string, new_tab: bool}>,
     *     show_auto_nav: bool,
     *     show_contact: bool,
     *     show_socials: bool,
     *     bg_color: string,
     *     text_color: string,
     *     size: string,
     *     align: string
     * }
     */
    public static function getFooterConfig(): array
    {
        $siteTitle = (string) Cms::setting('site_title', 'Website');
        $logoMode = (string) Cms::setting('footer_logo_mode', 'none');
        if (! in_array($logoMode, ['none', 'site', 'custom'], true)) {
            $logoMode = 'none';
        }

        $logoHeight = (int) Cms::setting('footer_logo_height', '32');
        $logoHeight = max(20, min(80, $logoHeight ?: 32));

        $rawLinks = (string) Cms::setting('footer_links', '[]');
        $decoded = json_decode($rawLinks, true);
        $links = [];
        if (is_array($decoded)) {
            foreach ($decoded as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $label = trim((string) ($row['label'] ?? ''));
                // Re-check on read so links saved before the allowlist existed cannot run script.
                $url = HtmlSanitizer::sanitizeLinkUrl((string) ($row['url'] ?? ''));
                if ($label === '' || $url === '') {
                    continue;
                }
                $links[] = [
                    'label' => $label,
                    'url' => $url,
                    'new_tab' => ! empty($row['new_tab']),
                ];
            }
        }

        $bgColor = (string) Cms::setting('footer_bg_color', '#0f172a');
        if (! preg_match('/^#[0-9a-fA-F]{3,8}$/', $bgColor)) {
            $bgColor = '#0f172a';
        }

        $textColor = (string) Cms::setting('footer_text_color', '#cbd5e1');
        if (! preg_match('/^#[0-9a-fA-F]{3,8}$/', $textColor)) {
            $textColor = '#cbd5e1';
        }

        $size = (string) Cms::setting('footer_size', 'normal');
        if (! in_array($size, ['compact', 'normal', 'spacious'], true)) {
            $size = 'normal';
        }

        $align = (string) Cms::setting('footer_align', 'left');
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            $align = 'left';
        }

        return [
            'logo_mode' => $logoMode,
            'logo_url' => HtmlSanitizer::sanitizeImageUrl((string) Cms::setting('footer_logo_url', '')),
            'logo_height' => $logoHeight,
            'description' => (string) Cms::setting('footer_description', ''),
            'copyright' => (string) Cms::setting('footer_text', $siteTitle),
            'links' => $links,
            'show_auto_nav' => Cms::setting('footer_show_auto_nav', '1') !== '0',
            'show_contact' => Cms::setting('footer_show_contact', '1') !== '0',
            'show_socials' => Cms::setting('footer_show_socials', '1') !== '0',
            'bg_color' => $bgColor,
            'text_color' => $textColor,
            'size' => $size,
            'align' => $align,
        ];
    }

    /**
     * Validate and save Complete Footer Customizer settings.
     *
     * @param  array<string, mixed>  $input
     */
    public static function saveFooterConfig(array $input): void
    {
        $logoMode = (string) ($input['logo_mode'] ?? 'none');
        if (! in_array($logoMode, ['none', 'site', 'custom'], true)) {
            $logoMode = 'none';
        }

        $logoUrl = HtmlSanitizer::sanitizeImageUrl((string) ($input['logo_url'] ?? ''));

        $logoHeight = max(20, min(80, (int) ($input['logo_height'] ?? 32)));
        $description = trim(strip_tags((string) ($input['description'] ?? '')));
        $copyright = trim(strip_tags((string) ($input['copyright'] ?? '')));

        $bgColor = trim((string) ($input['bg_color'] ?? '#0f172a'));
        if (! preg_match('/^#[0-9a-fA-F]{3,8}$/', $bgColor)) {
            $bgColor = '#0f172a';
        }

        $textColor = trim((string) ($input['text_color'] ?? '#cbd5e1'));
        if (! preg_match('/^#[0-9a-fA-F]{3,8}$/', $textColor)) {
            $textColor = '#cbd5e1';
        }

        $size = (string) ($input['size'] ?? 'normal');
        if (! in_array($size, ['compact', 'normal', 'spacious'], true)) {
            $size = 'normal';
        }

        $align = (string) ($input['align'] ?? 'left');
        if (! in_array($align, ['left', 'center', 'right'], true)) {
            $align = 'left';
        }

        $cleanLinks = [];
        $rawLabels = is_array($input['link_labels'] ?? null) ? $input['link_labels'] : [];
        $rawUrls = is_array($input['link_urls'] ?? null) ? $input['link_urls'] : [];
        $rawNewTabs = is_array($input['link_new_tabs'] ?? null) ? $input['link_new_tabs'] : [];

        if (is_array($input['links'] ?? null)) {
            foreach ($input['links'] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $label = trim(strip_tags((string) ($row['label'] ?? '')));
                $url = HtmlSanitizer::sanitizeLinkUrl((string) ($row['url'] ?? ''));
                if ($label === '' || $url === '') {
                    continue;
                }
                $cleanLinks[] = [
                    'label' => mb_substr($label, 0, 80),
                    'url' => mb_substr($url, 0, 500),
                    'new_tab' => ! empty($row['new_tab']),
                ];
            }
        } else {
            // The numbers have gaps once a row was deleted in the browser.
            foreach (array_keys($rawLabels + $rawUrls) as $i) {
                $label = trim(strip_tags((string) ($rawLabels[$i] ?? '')));
                $url = HtmlSanitizer::sanitizeLinkUrl((string) ($rawUrls[$i] ?? ''));
                if ($label === '' || $url === '') {
                    continue;
                }
                $cleanLinks[] = [
                    'label' => mb_substr($label, 0, 80),
                    'url' => mb_substr($url, 0, 500),
                    'new_tab' => ! empty($rawNewTabs[$i]),
                ];
                if (count($cleanLinks) >= 20) {
                    break;
                }
            }
        }

        Cms::setSetting('footer_logo_mode', $logoMode, 'design');
        Cms::setSetting('footer_logo_url', $logoUrl, 'design');
        Cms::setSetting('footer_logo_height', (string) $logoHeight, 'design');
        Cms::setSetting('footer_description', mb_substr($description, 0, 400), 'design');
        if ($copyright !== '') {
            Cms::setSetting('footer_text', mb_substr($copyright, 0, 255), 'general');
        }
        Cms::setSetting('footer_links', json_encode($cleanLinks, JSON_UNESCAPED_SLASHES), 'design');
        Cms::setSetting('footer_show_auto_nav', ! empty($input['show_auto_nav']) ? '1' : '0', 'design');
        Cms::setSetting('footer_show_contact', ! empty($input['show_contact']) ? '1' : '0', 'design');
        Cms::setSetting('footer_show_socials', ! empty($input['show_socials']) ? '1' : '0', 'design');
        Cms::setSetting('footer_bg_color', $bgColor, 'design');
        Cms::setSetting('footer_text_color', $textColor, 'design');
        Cms::setSetting('footer_size', $size, 'design');
        Cms::setSetting('footer_align', $align, 'design');
    }

    /** Settings the Design page writes besides colour tokens: fonts, layout and the footer. */
    public const DESIGN_SETTING_KEYS = [
        'design_heading_font', 'design_heading_font_custom', 'design_body_font', 'design_body_font_custom', 'design_fonts_theme',
        'design_page_align', 'design_container_width', 'design_header_style', 'design_card_style', 'design_button_style',
        'footer_logo_mode', 'footer_logo_url', 'footer_logo_height', 'footer_description', 'footer_text',
        'footer_links', 'footer_show_auto_nav', 'footer_show_contact', 'footer_show_socials',
        'footer_bg_color', 'footer_text_color', 'footer_size', 'footer_align',
    ];

    /**
     * The whole design of a theme as one saved version: colours, fonts, layout and footer.
     *
     * @return array{slug: string, tokens: array<string, string>, settings: array<string, string|null>}
     */
    public static function designSnapshot(string $slug): array
    {
        $settings = [];
        foreach (self::DESIGN_SETTING_KEYS as $key) {
            $value = Setting::query()->where('key', $key)->value('value');
            $settings[$key] = $value === null ? null : (string) $value;
        }

        return ['slug' => $slug, 'tokens' => self::getTokens($slug), 'settings' => $settings];
    }

    /** Puts a saved design back. Older versions hold colour tokens only; then only those change. */
    public static function restoreDesignSnapshot(array $payload, string $fallbackSlug): void
    {
        $slug = (string) ($payload['slug'] ?? $fallbackSlug);
        self::saveTokens($slug, is_array($payload['tokens'] ?? null) ? $payload['tokens'] : []);

        // Fonts, layout and footer belong to the site, not to one theme: a version saved under
        // another theme only brings back its colours, so the active theme's look is left alone.
        $settings = is_array($payload['settings'] ?? null) && $slug === Cms::activeTheme() ? $payload['settings'] : [];
        foreach (self::DESIGN_SETTING_KEYS as $key) {
            if (! array_key_exists($key, $settings)) {
                continue;
            }
            if ($settings[$key] === null) {
                Setting::query()->where('key', $key)->delete();
            } else {
                Cms::setSetting($key, (string) $settings[$key], $key === 'footer_text' ? 'general' : 'design');
            }
        }
        Cms::flushMemoryCache();
    }

    public static function resetFooterConfig(): void
    {
        // Every footer setting of the Design page except the copyright line (also a Site Setting).
        $keys = array_filter(self::DESIGN_SETTING_KEYS, fn ($k) => str_starts_with($k, 'footer_') && $k !== 'footer_text');
        Setting::query()->whereIn('key', $keys)->delete();
        Cms::flushMemoryCache();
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
        $saved = self::saveTokens($slug, $merged);

        // Apply optional mood typography & layout settings bundled in the preset
        if (isset($theme['presets'][$presetKey]['design']) && is_array($theme['presets'][$presetKey]['design'])) {
            $currentLayout = self::getTypographyAndLayout();
            $nextLayout = array_merge($currentLayout, $theme['presets'][$presetKey]['design'], [
                'heading_font_custom' => '',
                'body_font_custom' => '',
            ]);
            self::saveTypographyAndLayout($nextLayout);
        }

        return $saved;
    }

    /**
     * Generate safe Google Fonts <link> tags + inline CSS variables (<style>) for Design Tokens,
     * Dual Typography (Heading + Body), Header/Card/Button Styles, and Page Alignment.
     */
    public static function renderTokenStyles(string $slug): string
    {
        $theme = self::find($slug);
        $rules = [];
        $extraCss = [];
        $googleFonts = [];

        if ($theme && ! empty($theme['tokens_schema'])) {
            $tokens = self::getTokens($slug);
            foreach ($theme['tokens_schema'] as $key => $def) {
                $cssVar = (string) ($def['css_var'] ?? '');
                if (! preg_match('/^--[a-zA-Z0-9_-]+$/', $cssVar)) {
                    continue;
                }
                $val = trim((string) ($tokens[$key] ?? ($def['default'] ?? '')));
                if ($val !== '') {
                    $safeVal = preg_replace('/[;{}<>]/', '', $val);
                    $rules[$cssVar] = "    {$cssVar}: {$safeVal};";
                }
            }
        }

        // Apply Dual Typography (Heading Font + Body Font + Custom Google Font auto-import)
        $typo = self::getTypographyAndLayout($slug);
        $library = self::fontLibrary();

        $bodyStack = '';
        if ($typo['body_font_custom'] !== '') {
            $gf = self::sanitizeGoogleFontName($typo['body_font_custom']);
            if ($gf !== '') {
                $googleFonts[$gf] = $gf;
                $bodyStack = "'{$gf}', system-ui, -apple-system, sans-serif";
            }
        } elseif (isset($library[$typo['body_font']]) && $library[$typo['body_font']]['stack'] !== '') {
            $bodyStack = $library[$typo['body_font']]['stack'];
            if (! empty($library[$typo['body_font']]['google'])) {
                $googleFonts[$library[$typo['body_font']]['google']] = $library[$typo['body_font']]['google'];
            }
        }

        $headingStack = '';
        if ($typo['heading_font_custom'] !== '') {
            $gf = self::sanitizeGoogleFontName($typo['heading_font_custom']);
            if ($gf !== '') {
                $googleFonts[$gf] = $gf;
                $headingStack = "'{$gf}', system-ui, -apple-system, sans-serif";
            }
        } elseif (isset($library[$typo['heading_font']]) && $library[$typo['heading_font']]['stack'] !== '') {
            $headingStack = $library[$typo['heading_font']]['stack'];
            if (! empty($library[$typo['heading_font']]['google'])) {
                $googleFonts[$library[$typo['heading_font']]['google']] = $library[$typo['heading_font']]['google'];
            }
        }

        if ($bodyStack !== '') {
            $rules['--theme-font'] = "    --theme-font: {$bodyStack};";
            $extraCss[] = 'body { font-family: var(--theme-font); }';
        }
        if ($headingStack !== '') {
            $rules['--theme-heading-font'] = "    --theme-heading-font: {$headingStack};";
            $extraCss[] = 'h1, h2, h3, h4, .hero-title, .section-title, .lp-hero-title, .lp-section-title, .gal-title, .shop-title, .blog-featured-title, .blog-article-title, .bio-name, .mc-hero-title, .mc-title, .mc-cta-title, .brand-name { font-family: var(--theme-heading-font); }';
        }

        // Page Alignment, Container Width, Header Style, Card Style & Button Shape
        $align = in_array($typo['page_align'], ['left', 'center', 'right'], true) ? $typo['page_align'] : 'left';
        $width = in_array($typo['container_width'], ['960px', '1140px', '1320px'], true) ? $typo['container_width'] : '1140px';
        $headerStyle = in_array($typo['header_style'], ['classic', 'centered'], true) ? $typo['header_style'] : 'classic';
        $cardStyle = in_array($typo['card_style'], ['bordered', 'elevated', 'flat'], true) ? $typo['card_style'] : 'bordered';
        $buttonStyle = in_array($typo['button_style'], ['sharp', 'soft', 'rounded', 'pill'], true) ? $typo['button_style'] : 'rounded';

        $btnRadius = match ($buttonStyle) {
            'sharp' => '2px',
            'soft' => '6px',
            'pill' => '999px',
            default => '10px',
        };
        $cardBorder = $cardStyle === 'flat' ? '1px solid transparent' : '1px solid rgba(148, 163, 184, 0.28)';
        $cardShadow = match ($cardStyle) {
            'elevated' => '0 10px 28px rgba(15, 23, 42, 0.08)',
            'flat' => 'none',
            default => '0 1px 4px rgba(15, 23, 42, 0.04)',
        };

        $rules['--theme-text-align'] = "    --theme-text-align: {$align};";
        $rules['--theme-container-max'] = "    --theme-container-max: {$width};";
        $rules['--theme-btn-radius'] = "    --theme-btn-radius: {$btnRadius};";
        $rules['--theme-card-border'] = "    --theme-card-border: {$cardBorder};";
        $rules['--theme-card-shadow'] = "    --theme-card-shadow: {$cardShadow};";

        $extraCss[] = '.btn-theme, .lp-btn, .mc-btn { border-radius: var(--theme-btn-radius); }';

        // Set only when changed from the standard, so a theme can keep its own width and header:
        // max-width: var(--theme-content-width, 64rem).
        if ($width !== '1140px') {
            $rules['--theme-content-width'] = "    --theme-content-width: {$width};";
            $extraCss[] = ".container, .lp-container, .gal-container, .shop-container, .blog-container, .mc-container { max-width: {$width}; }";
        }
        if ($align !== 'left') {
            $flexAlign = $align === 'center' ? 'center' : 'flex-end';
            $extraCss[] = "main .hero, main .section, main .lp-hero, main .lp-section, main .gal-hero, main .shop-hero { text-align: {$align}; }";
            $extraCss[] = "main .hero-actions, main .lp-cta-row, main .lp-trust-row { justify-content: {$flexAlign}; }";
        }
        if ($headerStyle === 'centered') {
            $rules['--theme-header-direction'] = '    --theme-header-direction: column;';
            $rules['--theme-header-align'] = '    --theme-header-align: center;';
            $rules['--theme-header-nav-margin'] = '    --theme-header-nav-margin: 0;';
            $extraCss[] = '@media (min-width: 769px) { .site-header .header-inner { flex-direction: column; padding: 20px 20px 14px; gap: 12px; } .site-header .brand-name { font-size: 1.7rem; letter-spacing: -0.02em; } .site-header .site-nav { justify-content: center; flex-wrap: wrap; } }';
        }

        // Complete Footer Customizer CSS variables (colors, logo size, spacing, alignment)
        $footer = self::getFooterConfig();
        $footerPadTop = match ($footer['size']) {
            'compact' => '28px',
            'spacious' => '84px',
            default => '56px',
        };
        $footerPadBottom = match ($footer['size']) {
            'compact' => '22px',
            'spacious' => '64px',
            default => '44px',
        };
        $footerBottomPad = match ($footer['size']) {
            'compact' => '12px',
            'spacious' => '24px',
            default => '18px',
        };
        $rules['--footer-bg'] = "    --footer-bg: {$footer['bg_color']};";
        $rules['--footer-text'] = "    --footer-text: {$footer['text_color']};";
        $rules['--footer-logo-h'] = "    --footer-logo-h: {$footer['logo_height']}px;";
        $rules['--footer-pad-top'] = "    --footer-pad-top: {$footerPadTop};";
        $rules['--footer-pad-bottom'] = "    --footer-pad-bottom: {$footerPadBottom};";
        $rules['--footer-bottom-pad'] = "    --footer-bottom-pad: {$footerBottomPad};";

        $extraCss[] = '.site-footer { background: var(--footer-bg); color: var(--footer-text); padding-top: var(--footer-pad-top); }';
        $extraCss[] = '.site-footer .footer-brand-row { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; }';
        $extraCss[] = '.site-footer .footer-mini-logo { height: var(--footer-logo-h, 32px) !important; max-height: var(--footer-logo-h, 32px) !important; width: auto !important; max-width: 180px; object-fit: contain; border-radius: 6px; display: block; flex-shrink: 0; }';
        $extraCss[] = '.site-footer .footer-brand, .site-footer .footer-heading { color: var(--footer-text); }';
        $extraCss[] = '.site-footer .footer-desc, .site-footer .footer-bottom, .site-footer .footer-links a, .site-footer .footer-contact, .site-footer .footer-contact a { color: color-mix(in srgb, var(--footer-text) 82%, transparent); }';
        $extraCss[] = '.site-footer .footer-links a:hover, .site-footer .footer-contact a:hover { color: var(--footer-text); }';
        $extraCss[] = '.site-footer .footer-bottom { border-top-color: color-mix(in srgb, var(--footer-text) 16%, transparent); padding: var(--footer-bottom-pad) 0; }';
        $extraCss[] = '.site-footer .footer-grid { padding-bottom: var(--footer-pad-bottom); }';
        $extraCss[] = '.site-footer .footer-grid.is-cols-2 { grid-template-columns: 1.35fr 1fr; }';
        $extraCss[] = '.site-footer .footer-grid.is-cols-1 { grid-template-columns: 1fr; }';
        $extraCss[] = '@media (max-width: 900px) { .site-footer .footer-grid.is-cols-2 { grid-template-columns: 1fr; } }';
        $extraCss[] = '.site-footer .social-links a { display: inline-flex; align-items: center; gap: 6px; background: color-mix(in srgb, var(--footer-text) 12%, transparent); color: var(--footer-text); }';
        $extraCss[] = '.site-footer.footer-align-center { text-align: center; } .site-footer.footer-align-center .footer-brand-row, .site-footer.footer-align-center .social-links, .site-footer.footer-align-center .footer-bottom-inner { justify-content: center; }';
        $extraCss[] = '.site-footer.footer-align-right { text-align: right; } .site-footer.footer-align-right .footer-brand-row, .site-footer.footer-align-right .social-links, .site-footer.footer-align-right .footer-bottom-inner { justify-content: flex-end; }';

        $out = [];
        if ($googleFonts !== []) {
            $families = [];
            foreach ($googleFonts as $fontName) {
                $families[] = 'family='.str_replace(' ', '+', $fontName).':wght@400;600;700;800';
            }
            $href = 'https://fonts.googleapis.com/css2?'.implode('&', $families).'&display=swap';
            $out[] = '<link rel="preconnect" href="https://fonts.googleapis.com">';
            $out[] = '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
            $out[] = '<link rel="stylesheet" href="'.e($href).'" data-cms-google-fonts="1">';
        }

        if ($rules !== [] || $extraCss !== []) {
            $css = ":root {\n".implode("\n", array_values($rules))."\n}";
            if ($extraCss !== []) {
                $css .= "\n".implode("\n", $extraCss);
            }
            $out[] = '<style data-cms-tokens="'.e($slug)."\">\n{$css}\n</style>";
        }

        return implode("\n", $out);
    }

    /**
     * Resolve optional Super-Admin-only draft live preview theme (?preview_theme=slug).
     */
    public static function resolvePreviewTheme(): ?string
    {
        $user = Auth::user();
        if (! $user || ! $user->is_active || ! $user->isSuperAdmin()) {
            return null;
        }

        $requested = cms_query('preview_theme');
        if (! ExtensionSlug::isValid($requested)) {
            return null;
        }

        $dir = self::themesPath().'/'.$requested;
        $scan = ExtensionSecurityScanner::validateThemeDirectory($dir);

        return $scan['valid'] ? $requested : null;
    }

    /**
     * Validate and install/update a Zero-PHP theme from a declarative file bundle
     * (used by BYOK AI Designer, External AI REST/MCP API, and Copy-Paste JSON Import).
     *
     * @param  array<string, string>  $files  Map of relative paths (e.g. 'theme.json', 'templates/home.html', 'assets/css/style.css') to contents
     * @return array{ok: bool, slug: string, published: bool, errors: list<string>, preview_url: string}
     */
    public static function applyBundle(string $slug, array $files, ?int $userId = null, bool $publish = false): array
    {
        $slug = ExtensionSlug::normalize($slug);
        if ($slug === '' || in_array($slug, ['core', 'admin'], true) || self::isBuiltIn($slug)) {
            return [
                'ok' => false,
                'slug' => $slug,
                'published' => false,
                'errors' => ['Theme slug is invalid or reserved (built-in themes '.implode(', ', self::BUILT_IN).' cannot be overwritten).'],
                'preview_url' => '',
            ];
        }

        if ($files === []) {
            return [
                'ok' => false,
                'slug' => $slug,
                'published' => false,
                'errors' => ['Theme bundle contains no files.'],
                'preview_url' => '',
            ];
        }

        // AI / API bundles never carry JavaScript (no assets/js, no <script> or on* handlers in templates).
        // Uploaded theme ZIPs are the trusted route for theme JS.
        // Each folder takes one kind of file: an .html page under assets/ would be served as-is.
        $allowedPrefixes = ['templates/' => 'html', 'assets/css/' => 'css'];
        $allowedExts = ['json', 'html', 'css'];
        $cleanFiles = [];
        $errors = ExtensionSecurityScanner::bundleSizeErrors($files);
        if ($errors !== []) {
            return ['ok' => false, 'slug' => $slug, 'published' => false, 'errors' => $errors, 'preview_url' => ''];
        }

        foreach ($files as $rawPath => $content) {
            if (! is_string($rawPath) || ! is_string($content)) {
                $errors[] = 'Every bundle entry must map a file path string to text content.';

                continue;
            }

            $relPath = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
            if (! ExtensionSlug::isSafeRelativePath($relPath)) {
                $errors[] = "Unsafe file path rejected: {$rawPath}";

                continue;
            }

            $ext = strtolower(pathinfo($relPath, PATHINFO_EXTENSION));
            if (! in_array($ext, $allowedExts, true)) {
                $errors[] = "Disallowed file extension in bundle: {$relPath}";

                continue;
            }

            $isAllowedPath = $relPath === 'theme.json';
            foreach ($allowedPrefixes as $prefix => $prefixExt) {
                if (str_starts_with($relPath, $prefix) && $ext === $prefixExt) {
                    $isAllowedPath = true;
                    break;
                }
            }

            if (! $isAllowedPath) {
                $errors[] = "File not allowed here (theme.json, templates/*.html, assets/css/*.css only): {$relPath}";

                continue;
            }

            if ($ext === 'html') {
                array_push($errors, ...ExtensionSecurityScanner::zeroJsErrors($relPath, $content));
            }

            $cleanFiles[$relPath] = $content;
        }

        if ($errors !== []) {
            return [
                'ok' => false,
                'slug' => $slug,
                'published' => false,
                'errors' => $errors,
                'preview_url' => '',
            ];
        }

        $targetDir = self::themesPath().'/'.$slug;
        $lock = ExtensionReplacer::lock('theme', $slug);
        $stagingDir = storage_path('app/private/staging-ai-theme-'.Str::random(10));
        File::ensureDirectoryExists($stagingDir);

        try {
            // If updating an existing custom theme, start from its existing files so partial edits work
            $staged = ! File::isDirectory($targetDir) || File::copyDirectory($targetDir, $stagingDir);

            foreach ($cleanFiles as $relPath => $content) {
                $dest = $stagingDir.'/'.$relPath;
                File::ensureDirectoryExists(dirname($dest));
                $staged = File::put($dest, $content) === strlen($content) && $staged;
            }

            // Auto-scaffold optional fallback templates from starter if omitted on brand-new AI themes
            $starterDir = self::themesPath().'/starter';
            foreach (['templates/home.html', 'templates/posts-index.html', 'templates/post-show.html', 'templates/page-show.html'] as $secondary) {
                if (! File::isFile($stagingDir.'/'.$secondary) && File::isFile($starterDir.'/'.$secondary)) {
                    File::ensureDirectoryExists(dirname($stagingDir.'/'.$secondary));
                    File::copy($starterDir.'/'.$secondary, $stagingDir.'/'.$secondary);
                }
            }

            // Full Zero-PHP Security & Syntax Scan BEFORE touching themes/<slug>
            $scan = ExtensionSecurityScanner::validateThemeDirectory($stagingDir);
            if (! $scan['valid']) {
                return [
                    'ok' => false,
                    'slug' => $slug,
                    'published' => false,
                    'errors' => $scan['errors'],
                    'preview_url' => '',
                ];
            }

            // Parts that would come out empty (in English: AI Studio and AI connectors send them
            // to the AI). A change to the live theme is refused if it adds a part that would come out
            // empty; problems the owner already accepted when activating it don't block other edits.
            $warnings = ThemeTemplateCheck::forBundle($slug, $cleanFiles, 'en');
            if ($slug === Cms::activeTheme() && array_diff($warnings, ThemeTemplateCheck::forTheme($slug, 'en')) !== []) {
                return [
                    'ok' => false,
                    'slug' => $slug,
                    'published' => false,
                    'errors' => ['This theme is live, so it was not changed: these parts would come out empty for visitors.', ...$warnings],
                    'preview_url' => '',
                ];
            }

            // Record automatic Revision snapshots for every existing file being overwritten (1-Click Rollback!)
            if (File::isDirectory($targetDir)) {
                foreach ($cleanFiles as $relPath => $_) {
                    $existingFile = $targetDir.'/'.$relPath;
                    if (File::isFile($existingFile)) {
                        Revision::record(
                            Revision::TYPE_THEME_FILE,
                            $slug.':'.$relPath,
                            __('cms.revisions.label_ai_snapshot', ['path' => $slug.'/'.$relPath]),
                            [
                                'slug' => $slug,
                                'file' => $relPath,
                                'content' => (string) File::get($existingFile),
                            ],
                            $userId,
                            (int) config('cms.max_revisions', 20)
                        );
                    }
                }
            }

            if (! $staged || ! ExtensionReplacer::copyOver($stagingDir, $targetDir)) {
                return ['ok' => false, 'slug' => $slug, 'published' => false, 'errors' => [__('cms.studio.install_failed')], 'preview_url' => ''];
            }
            self::syncAssetsToPublic($slug);

            // Changes to the active theme are live as soon as they are written. Another theme with
            // empty parts is never made live from a bundle: the owner confirms it in Themes.
            $alreadyLive = $slug === Cms::activeTheme();
            $published = $alreadyLive;
            if (! $alreadyLive && $publish && $warnings === []) {
                $act = self::activate($slug);
                $published = $act['ok'];
            }

            return [
                'ok' => true,
                'slug' => $slug,
                'published' => $published,
                'held_back' => ! $alreadyLive && $publish && $warnings !== [],
                'errors' => [],
                'warnings' => $warnings,
                'preview_url' => route('home', ['preview_theme' => $slug]),
            ];
        } finally {
            File::deleteDirectory($stagingDir);
        }
    }

    /**
     * Search and share tags for the page head:
     * - <link rel="canonical">: the page's own address without tracking or filter queries (page 2+
     *   keeps ?page=), or the canonical_url a controller passes (posts reached by more than one address).
     * - Open Graph and Twitter card tags from meta_title / meta_description, with share_image
     *   (a post's featured image) or the site logo.
     * - Article JSON-LD when the controller passes an "article" (published posts).
     *
     * @param  array<string, mixed>  $pageContext
     */
    private static function seoHeadTags(array $pageContext): string
    {
        $url = (string) ($pageContext['canonical_url'] ?? '');
        if ($url === '') {
            $request = request();
            $url = $request->url();
            $page = (int) $request->query('page', 1);
            if ($page > 1) {
                $url .= '?page='.$page;
            }
        }

        $siteTitle = (string) Cms::setting('site_title', 'Website');
        $title = (string) ($pageContext['meta_title'] ?? $siteTitle);
        $description = Str::limit(trim((string) ($pageContext['meta_description'] ?? '')), 300, '');
        $image = self::absoluteUrl((string) (($pageContext['share_image'] ?? '') ?: Cms::setting('site_logo', '')));
        $article = is_array($pageContext['article'] ?? null) ? $pageContext['article'] : null;

        $meta = [
            'og:type' => $article ? 'article' : 'website',
            'og:site_name' => $siteTitle,
            'og:title' => $title,
            'og:description' => $description,
            'og:url' => $url,
            'og:image' => $image,
        ];
        $tags = ['<link rel="canonical" href="'.e($url).'">'];
        foreach ($meta as $property => $content) {
            if ($content !== '') {
                $tags[] = '<meta property="'.$property.'" content="'.e($content).'">';
            }
        }
        $tags[] = '<meta name="twitter:card" content="'.($image !== '' ? 'summary_large_image' : 'summary').'">';

        if ($article) {
            $data = array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Article',
                'headline' => Str::limit((string) ($article['headline'] ?? ''), 110, ''),
                'description' => $description,
                'image' => $image !== '' ? [$image] : null,
                'datePublished' => $article['published'] ?? null,
                'dateModified' => $article['modified'] ?? null,
                'author' => ($article['author'] ?? '') !== '' ? ['@type' => 'Person', 'name' => $article['author']] : null,
                'publisher' => ['@type' => 'Organization', 'name' => $siteTitle],
                'mainEntityOfPage' => $url,
            ], fn ($v) => $v !== null && $v !== '');
            $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
            $tags[] = '<script type="application/ld+json" nonce="'.e(Csp::nonce()).'">'.$json.'</script>';
        }

        return implode("\n", $tags);
    }

    /** Share images must be full addresses; site-relative paths get the site URL. */
    private static function absoluteUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '' || preg_match('#^https?://#i', $url) === 1) {
            return $url;
        }

        if (! str_starts_with($url, '/')) {
            return '';
        }
        // resolvePublicUrl() gives the site's own path (folder included, /themes/ mapped); add scheme and host.
        $path = Cms::resolvePublicUrl($url);

        return $path === '' ? '' : request()->getSchemeAndHttpHost().$path;
    }

    /**
     * Render a page template using the active Zero-PHP Theme (or Super Admin preview theme),
     * with automatic fallback to 'starter'.
     *
     * @param  array<string, mixed>  $pageContext
     */
    public static function renderPage(string $templateName, array $pageContext): string
    {
        $preview = self::resolvePreviewTheme();
        $active = $preview ?? Cms::activeTheme();
        $isPreview = $preview !== null;

        try {
            $html = Cms::rebaseHtml(self::renderWithTheme($active, $templateName, $pageContext, $isPreview));

            return $isPreview ? self::keepPreviewOnLinks($html, $active) : $html;
        } catch (Throwable $e) {
            Log::error("Theme [{$active}] failed rendering [{$templateName}]: ".$e->getMessage());

            if ($active !== 'starter') {
                return Cms::rebaseHtml(self::renderWithTheme('starter', $templateName, $pageContext, false));
            }

            throw $e;
        }
    }

    /**
     * Render pre-built All-in-One Visual Builder section HTML inside the active theme's layout.html,
     * with automatic fallback to 'starter'.
     *
     * @param  array<string, mixed>  $pageContext
     */
    public static function renderBuiltPage(string $sectionsHtml, array $pageContext, bool $builderPreview = false): string
    {
        $preview = $builderPreview ? null : self::resolvePreviewTheme();
        $active = $preview ?? Cms::activeTheme();
        $isPreview = $preview !== null;

        try {
            $html = Cms::rebaseHtml(self::renderBuiltWithTheme($active, $sectionsHtml, $pageContext, $builderPreview, $isPreview));

            return $isPreview ? self::keepPreviewOnLinks($html, $active) : $html;
        } catch (Throwable $e) {
            Log::error("Theme [{$active}] failed rendering built page: ".$e->getMessage());

            if ($active !== 'starter') {
                return Cms::rebaseHtml(self::renderBuiltWithTheme('starter', $sectionsHtml, $pageContext, $builderPreview, false));
            }

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $pageContext
     */
    private static function renderBuiltWithTheme(string $slug, string $sectionsHtml, array $pageContext, bool $builderPreview = false, bool $isPreview = false): string
    {
        $dir = self::themesPath().'/'.$slug;
        $layoutPath = $dir.'/templates/layout.html';

        if (! File::isFile($layoutPath)) {
            throw new \RuntimeException("Missing layout.html for theme [{$slug}].");
        }

        self::ensureFreshPublicAssets($slug);

        $engine = new SafeTemplateEngine(
            addonRenderer: fn (string $addonSlug): string => AddonManager::renderAddon($addonSlug),
            themeAssetResolver: fn (string $path): string => Cms::themeAsset($path, $slug),
        );

        $hideHeader = ! empty($pageContext['hide_header']);
        $hideFooter = ! empty($pageContext['hide_footer']);

        $siteContext = self::buildSiteContext($slug);
        $mergedContext = array_merge($siteContext, $pageContext, [
            'show_header' => ! $hideHeader,
            'show_footer' => ! $hideFooter,
        ]);

        $sectionsCssLink = '<link rel="stylesheet" href="'.e(cms_asset('cms-assets/sections.css')).'">';
        $sectionsJsTag = '<script src="'.e(cms_asset('cms-assets/sections.js')).'" defer></script>';

        $chromeHideCss = '';
        if ($hideHeader || $hideFooter) {
            $rules = [];
            if ($hideHeader) {
                $rules[] = 'header.site-header { display: none !important; }';
            }
            if ($hideFooter) {
                $rules[] = 'footer.site-footer { display: none !important; }';
            }
            $chromeHideCss = '<style>'.implode(' ', $rules).'</style>';
        }

        $headSlot = implode("\n", array_filter([
            $builderPreview || $isPreview ? '' : self::seoHeadTags($pageContext),
            $sectionsCssLink,
            self::photoStyles($sectionsHtml),
            self::renderTokenStyles($slug),
            $chromeHideCss,
            AddonManager::renderEnabledStyles(),
            $builderPreview ? '' : AddonManager::renderSlot('head_end'),
        ]));

        $previewBanner = $isPreview ? self::buildPreviewBanner($slug) : '';
        $bodyStartSlot = implode("\n", array_filter([
            $previewBanner,
            ($builderPreview || $hideHeader) ? '' : AddonManager::renderSlot('body_start'),
        ]));
        $footerTopSlot = ($builderPreview || $hideFooter) ? '' : AddonManager::renderSlot('footer_top');

        $extraBodyEnd = '';
        if ($builderPreview) {
            $extraBodyEnd = Csp::withNonce(<<<'HTML'
<script>
(function(){
    document.addEventListener('click', function(e){
        var sec = e.target.closest('[data-builder-section]');
        if (sec) {
            e.preventDefault();
            e.stopPropagation();
            document.querySelectorAll('[data-builder-section]').forEach(function(el){ el.classList.remove('is-builder-selected'); });
            sec.classList.add('is-builder-selected');
            if (window.parent && window.parent !== window) {
                window.parent.postMessage({ type: 'mc-select-section', id: sec.getAttribute('data-builder-section') }, '*');
            }
            return;
        }
        var link = e.target.closest('a');
        if (link) { e.preventDefault(); }
    }, true);
    window.addEventListener('message', function(e){
        if (e.source !== window.parent) return;
        if (!e.data || e.data.type !== 'mc-highlight-section') return;
        document.querySelectorAll('[data-builder-section]').forEach(function(el){
            var match = el.getAttribute('data-builder-section') === e.data.id;
            el.classList.toggle('is-builder-selected', match);
            if (match && e.data.scroll) {
                el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        });
    });
})();
</script>
HTML);
        } elseif (Cms::canInlineEdit() && ! empty($pageContext['builder_page_id'])) {
            $editBuilderUrl = e(route('admin.builder.edit', $pageContext['builder_page_id']));
            $adminUrl = e(route('admin.dashboard'));
            $editLabel = e(__('cms.builder.open_builder_btn'));
            $adminLabel = e(__('cms.inline.admin_panel'));
            $editSvg = Icons::svg('edit', 14);
            $draftNote = empty($pageContext['builder_page_draft']) ? '' : '<span role="status" style="display:inline-flex;align-items:center;background:#fef3c7;color:#78350f;border:1px solid #f59e0b;padding:10px 14px;border-radius:999px;font-weight:700;font-size:13px;">'.e(__('cms.builder.draft_bar_note')).'</span>';
            $extraBodyEnd = <<<HTML
<div data-cms-builder-bar style="position:fixed;left:18px;bottom:18px;z-index:9990;display:flex;gap:8px;flex-wrap:wrap;font-family:system-ui,-apple-system,sans-serif;">
    {$draftNote}
    <a href="{$editBuilderUrl}" style="display:inline-flex;align-items:center;gap:6px;background:#0f172a;color:#fff;padding:10px 16px;border-radius:999px;font-weight:700;font-size:13px;text-decoration:none;box-shadow:0 10px 25px rgba(15,23,42,0.3);">{$editSvg} {$editLabel}</a>
    <a href="{$adminUrl}" style="display:inline-flex;align-items:center;background:#fff;color:#0f172a;border:1px solid #cbd5e1;padding:10px 14px;border-radius:999px;font-weight:700;font-size:13px;text-decoration:none;box-shadow:0 6px 18px rgba(15,23,42,0.12);">{$adminLabel}</a>
</div>
HTML;
        }

        $bodyEndSlot = implode("\n", array_filter([
            $builderPreview ? '' : AddonManager::renderSlot('body_end'),
            $sectionsJsTag,
            $extraBodyEnd,
        ]));

        $layoutContext = array_merge($mergedContext, [
            'slot' => [
                'head' => $headSlot,
                'body_start' => $bodyStartSlot,
                'content' => $sectionsHtml,
                'footer_top' => $footerTopSlot,
                'body_end' => $bodyEndSlot,
            ],
        ]);

        return $engine->render(Csp::withNonce((string) File::get($layoutPath)), $layoutContext);
    }

    /**
     * Sync safe static assets from themes/<slug>/assets/ to public/theme-assets/<slug>/.
     */
    public static function syncAssetsToPublic(string $slug): void
    {
        if (ExtensionSlug::directory(self::themesPath(), $slug) === null) {
            return;
        }

        $source = self::themesPath().'/'.$slug.'/assets';
        if (! File::isDirectory($source)) {
            return;
        }

        self::copyPublicAssets($source, public_path('theme-assets/'.$slug));
    }

    /**
     * Copies a theme's assets folder to its public copy. Static assets only: a page (.html, .xml)
     * served from the site's own address would run outside the Content Security Policy, so such
     * files are never published. The marker file stays behind when the copying stops part-way, so the
     * next page view does it again.
     */
    public static function copyPublicAssets(string $source, string $target): void
    {
        File::ensureDirectoryExists($target);
        File::put($target.self::COPYING, '');
        $isPage = fn (string $path): bool => (bool) preg_match('/\.(x?html?|xht|xml|shtml)$/i', $path);
        foreach (File::allFiles($source) as $file) {
            if ($isPage($file->getFilename())) {
                continue;
            }
            $dest = $target.'/'.str_replace('\\', '/', $file->getRelativePathname());
            File::ensureDirectoryExists(dirname($dest));
            ExtensionReplacer::putFile($dest, File::get($file->getPathname()));
        }
        foreach (File::allFiles($target) as $file) {
            if ($isPage($file->getFilename())) {
                File::delete($file->getPathname());
            }
        }
        File::delete($target.self::COPYING);
    }

    /**
     * Ensure public/theme-assets/<slug> exists and stays up-to-date when themes/<slug>/assets changes.
     * Visitors get the page with the old files when they can't be replaced (a full or read-only disk).
     */
    private static function ensureFreshPublicAssets(string $slug): void
    {
        $source = self::themesPath().'/'.$slug.'/assets';
        if (! File::isDirectory($source)) {
            return;
        }

        $target = public_path('theme-assets/'.$slug);
        $srcCss = $source.'/css/style.css';
        $dstCss = $target.'/css/style.css';

        $isFresh = File::isDirectory($target)
            && ! is_file($target.self::COPYING)
            && (! is_file($srcCss) || (is_file($dstCss) && @filemtime($srcCss) <= @filemtime($dstCss)));
        $failedKey = 'theme-assets-failed:'.$slug;
        if ($isFresh || rescue(fn () => Cache::has($failedKey), false, false)) {
            return;
        }

        try {
            self::syncAssetsToPublic($slug);
        } catch (Throwable $e) {
            // One try a minute, so a full disk doesn't also make every page slow.
            rescue(fn () => Cache::put($failedKey, true, 60), null, false);
            rescue(fn () => Log::warning("Could not copy the files of theme [{$slug}] to public/theme-assets: ".$e->getMessage()), null, false);
        }
    }

    /**
     * Duplicate an existing theme (default: 'starter') into a brand-new isolated client theme.
     *
     * @return array{ok: bool, slug: string, error?: string}
     */
    public static function duplicate(string $sourceSlug, string $newSlug, string $newName): array
    {
        $newSlug = ExtensionSlug::normalize($newSlug);
        if ($newSlug === '' || in_array($newSlug, ['core', 'admin'], true) || self::isBuiltIn($newSlug)) {
            return ['ok' => false, 'slug' => '', 'error' => 'Invalid theme slug.'];
        }

        $sourceDir = ExtensionSlug::directory(self::themesPath(), $sourceSlug);
        $targetDir = self::themesPath().'/'.$newSlug;

        if ($sourceDir === null || ! File::isDirectory($sourceDir)) {
            return ['ok' => false, 'slug' => $newSlug, 'error' => 'Source theme not found.'];
        }

        // Never copy a theme that would fail the Zero-PHP scan (it would also reach public/theme-assets).
        $scan = ExtensionSecurityScanner::validateThemeDirectory($sourceDir);
        if (! $scan['valid']) {
            return ['ok' => false, 'slug' => $newSlug, 'error' => implode(' ', $scan['errors'])];
        }
        $lock = ExtensionReplacer::lock('theme', $newSlug);
        if (File::exists($targetDir)) {
            return ['ok' => false, 'slug' => $newSlug, 'error' => "Theme '{$newSlug}' already exists."];
        }

        if (! File::copyDirectory($sourceDir, $targetDir)) {
            File::deleteDirectory($targetDir);

            return ['ok' => false, 'slug' => $newSlug, 'error' => __('cms.studio.install_failed')];
        }

        $manifestPath = $targetDir.'/theme.json';
        if (File::isFile($manifestPath)) {
            $manifest = json_decode((string) File::get($manifestPath), true);
            if (is_array($manifest)) {
                $manifest['name'] = $newName ?: Str::headline($newSlug);
                $manifest['version'] = '1.0.0';
                $manifest['description'] = 'Custom client theme scaffolded from '.$sourceSlug.'.';
                unset($manifest['renamed_from']); // belongs to the theme an update renamed, not its copies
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
        $dir = ExtensionSlug::directory(self::themesPath(), $slug);
        if ($dir === null || ! File::isDirectory($dir)) {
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

    /** Whether the active theme's own homepage goes through the products. */
    public static function homeListsProducts(): bool
    {
        $file = self::themesPath().'/'.Cms::activeTheme().'/templates/home.html';

        return File::isFile($file) && preg_match('/{{\s*#each\s+products\s*}}/', (string) File::get($file)) === 1;
    }

    /** The sizes and positions of photos in text, only for pages that have such a photo. */
    private static function photoStyles(string $html): string
    {
        return str_contains($html, 'cms-photo-') ? '<link rel="stylesheet" href="'.e(cms_asset('cms-assets/photos.css')).'">' : '';
    }

    /**
     * @param  array<string, mixed>  $pageContext
     */
    private static function renderWithTheme(string $slug, string $templateName, array $pageContext, bool $isPreview = false): string
    {
        $dir = self::themesPath().'/'.$slug;
        $layoutPath = $dir.'/templates/layout.html';
        $viewPath = $dir.'/templates/'.$templateName.'.html';

        if (! File::isFile($layoutPath) || ! File::isFile($viewPath)) {
            throw new \RuntimeException("Missing Zero-PHP HTML templates for theme [{$slug}].");
        }

        self::ensureFreshPublicAssets($slug);

        $engine = new SafeTemplateEngine(
            addonRenderer: fn (string $addonSlug): string => AddonManager::renderAddon($addonSlug),
            themeAssetResolver: fn (string $path): string => Cms::themeAsset($path, $slug),
        );

        $siteContext = self::buildSiteContext($slug);
        $mergedContext = array_merge($siteContext, $pageContext);

        // 1. Render inner page template
        $contentHtml = $engine->render(Csp::withNonce((string) File::get($viewPath)), $mergedContext);

        // 2. Build slots (Design Tokens + Add-on CSS + Add-on Slots + Floating Visual Page Builder Bar)
        $inlineToolbar = Cms::canInlineEdit()
            ? view('cms.inline-toolbar', ['builderPageId' => $pageContext['builder_page_id'] ?? null])->render()
            : '';

        $headSlot = implode("\n", array_filter([
            $isPreview ? '' : self::seoHeadTags($pageContext),
            self::photoStyles($contentHtml),
            self::renderTokenStyles($slug),
            AddonManager::renderEnabledStyles(),
            AddonManager::renderSlot('head_end'),
        ]));

        $previewBanner = $isPreview ? self::buildPreviewBanner($slug) : '';

        $bodyStartSlot = implode("\n", array_filter([
            $previewBanner,
            AddonManager::renderSlot('body_start'),
        ]));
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

        return $engine->render(Csp::withNonce((string) File::get($layoutPath)), $layoutContext);
    }

    /**
     * @return array<string, mixed>
     */
    private static function buildSiteContext(string $themeSlug): array
    {
        $siteTitle = (string) Cms::setting('site_title', 'Website');
        $phone = (string) Cms::setting('phone', '');
        $whatsapp = (string) Cms::setting('whatsapp', '');
        $whatsappUrl = Cms::whatsappUrl() ?: '';
        $siteLogoUrl = Cms::siteLogoUrl() ?: '';

        $socials = array_map(static function (array $item): array {
            $item['icon_svg'] = Icons::socialSvg(($item['url'] ?? '').' '.($item['label'] ?? ''), 16);

            return $item;
        }, Cms::socialLinks());

        $navPages = Cms::navPages()->map(fn ($p) => [
            'title' => $p->title,
            'slug' => $p->slug,
            'url' => route('pages.show', $p->slug),
            'is_active' => request()->is($p->slug),
        ])->all();

        $footer = self::getFooterConfig();
        // Saved as typed ("/privacy"); shown with the site's folder in front on subfolder installs.
        $footer['links'] = array_map(fn (array $l) => ['url' => Cms::siteHref($l['url'])] + $l, $footer['links']);
        $footerLogoUrl = '';
        if ($footer['logo_mode'] === 'site') {
            $footerLogoUrl = $siteLogoUrl;
        } elseif ($footer['logo_mode'] === 'custom' && $footer['logo_url'] !== '') {
            $footerLogoUrl = Cms::resolvePublicUrl($footer['logo_url']);
        }

        $hasCustomLinks = count($footer['links']) > 0;
        $hasNavCol = $footer['show_auto_nav'] || $hasCustomLinks;
        $hasContactInfo = $phone !== '' || $whatsappUrl !== '' || (string) Cms::setting('email', '') !== '' || (string) Cms::setting('address', '') !== '';
        $showContactCol = $footer['show_contact'] && $hasContactInfo;
        $colCount = 1 + ($hasNavCol ? 1 : 0) + ($showContactCol ? 1 : 0);

        $blogSlug = Cms::blogSlug();

        return [
            'locale' => app()->getLocale(),
            'year' => Cms::localNow()->format('Y'),
            'can_edit' => Cms::canInlineEdit(),
            'active_theme' => $themeSlug,
            'site_mode' => Cms::siteMode(),
            'is_home' => request()->routeIs('home'),
            'is_news' => request()->routeIs('news.*') || request()->is($blogSlug) || request()->is($blogSlug.'/*'),
            'show_header' => true,
            'show_footer' => true,
            'show_blog_in_nav' => Cms::menuShowsBlog(),
            'show_whatsapp_in_nav' => Cms::menuShowsWhatsapp() && $whatsappUrl !== '',
            'site' => [
                'title' => $siteTitle,
                'initial' => mb_strtoupper(mb_substr($siteTitle, 0, 1)),
                'favicon' => Cms::faviconHref($siteTitle),
                'tagline' => (string) Cms::setting('site_tagline', ''),
                'logo' => $siteLogoUrl,
                'footer_text' => (string) Cms::setting('footer_text', $siteTitle),
                'blog_label' => Cms::blogLabel(),
                'blog_slug' => $blogSlug,
                'phone' => $phone,
                'phone_href' => $phone !== '' ? 'tel:'.preg_replace('/[^0-9+]/', '', $phone) : '',
                'whatsapp' => $whatsapp,
                'whatsapp_url' => $whatsappUrl,
                'email' => (string) Cms::setting('email', ''),
                'address' => (string) Cms::setting('address', ''),
                'socials' => $socials,
            ],
            'footer' => [
                'logo_url' => $footerLogoUrl,
                'logo_height' => $footer['logo_height'],
                'description' => $footer['description'],
                'has_custom_description' => $footer['description'] !== '',
                'copyright' => $footer['copyright'],
                'custom_links' => $footer['links'],
                'has_custom_links' => $hasCustomLinks,
                'show_auto_nav' => $footer['show_auto_nav'],
                'has_nav_col' => $hasNavCol,
                'show_contact' => $showContactCol,
                'show_socials' => $footer['show_socials'] && count($socials) > 0,
                'size' => $footer['size'],
                'align' => $footer['align'],
                'grid_class' => $colCount === 1 ? 'footer-grid is-cols-1' : ($colCount === 2 ? 'footer-grid is-cols-2' : 'footer-grid'),
            ],
            'nav_pages' => $navPages,
            'routes' => [
                'home' => route('home'),
                'news' => Cms::moduleEnabled('blog') ? Cms::blogUrl() : '',
                'admin' => route('admin.dashboard'),
            ],
        ];
    }

    /**
     * Carry ?preview_theme= along on links to the site's own pages, so a preview lasts past the first click.
     * Other sites, the admin, files and the preview bar's exit link stay as they are.
     */
    private static function keepPreviewOnLinks(string $html, string $slug): string
    {
        $skip = [SecurityService::resolveAdminPrefix(), 'admin', 'login', 'logout', 'go', 'uploads', 'storage', 'theme-assets', 'cms-assets', 'cms-forms', 'cms-shop'];

        // A page too big for the search gives null: show it with its links as they were.
        return preg_replace_callback(
            '/(<a\s(?:[^>]*?\s)?href=)(["\'])([^"\']+)\2(?![^>]*data-cms-exit-preview)/i',
            function (array $m) use ($slug, $skip): string {
                $url = html_entity_decode($m[3], ENT_QUOTES | ENT_HTML5);
                $parts = parse_url($url);
                if ($parts === false || str_starts_with($url, '#')
                    || ! in_array($parts['scheme'] ?? 'http', ['http', 'https'], true)
                    || (isset($parts['host']) && strcasecmp($parts['host'], request()->getHost()) !== 0)
                    || (isset($parts['port']) && $parts['port'] !== request()->getPort())
                    || str_contains($parts['query'] ?? '', 'preview_theme=')) {
                    return $m[0];
                }

                $path = $parts['path'] ?? '/';
                $base = Cms::sitePath();
                if ($base !== '' && $path !== $base && ! str_starts_with($path, $base.'/')) {
                    return $m[0];
                }

                $path = ltrim(substr($path, strlen($base)), '/');
                if (in_array(Str::before($path, '/'), $skip, true) || pathinfo($path, PATHINFO_EXTENSION) !== '') {
                    return $m[0];
                }

                [$address, $fragment] = array_pad(explode('#', $url, 2), 2, null);
                $address .= (str_contains($address, '?') ? '&' : '?').'preview_theme='.$slug;

                return $m[1].$m[2].e($address.($fragment === null ? '' : '#'.$fragment)).$m[2];
            },
            $html
        ) ?? $html;
    }

    private static function buildPreviewBanner(string $slug): string
    {
        $csrf = csrf_token();
        $activateUrl = route('admin.themes.activate', $slug);
        $exitUrl = route('home');
        $studioUrl = route('admin.ai-themes.index');
        $safeSlug = e($slug);
        $eyeSvg = Icons::svg('eye', 15);
        $notice = str_replace(':theme', '<strong>'.$safeSlug.'</strong>', e(__('cms.studio.preview_bar_notice')));
        $publishLabel = e(__('cms.studio.preview_bar_publish'));
        $studioLabel = e(__('cms.nav.ai_studio'));
        $exitLabel = e(__('cms.studio.preview_bar_exit'));

        return <<<HTML
<div data-cms-preview-banner="{$safeSlug}" style="position:sticky;top:0;z-index:99999;background:#0f172a;color:#f8fafc;padding:10px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;font:600 13px/1.4 system-ui,-apple-system,sans-serif;border-bottom:2px solid #38bdf8;">
    <span style="display:inline-flex;align-items:center;gap:6px;">{$eyeSvg} <span>{$notice}</span></span>
    <span style="display:inline-flex;align-items:center;gap:8px;">
        <form method="POST" action="{$activateUrl}" style="margin:0;">
            <input type="hidden" name="_token" value="{$csrf}">
            <button type="submit" style="border:0;background:#10b981;color:#fff;padding:6px 12px;border-radius:999px;font:700 12px system-ui,sans-serif;cursor:pointer;">{$publishLabel}</button>
        </form>
        <a href="{$studioUrl}" style="color:#93c5fd;text-decoration:none;padding:6px 10px;">{$studioLabel}</a>
        <a href="{$exitUrl}" data-cms-exit-preview style="color:#fca5a5;text-decoration:none;padding:6px 10px;">{$exitLabel} &times;</a>
    </span>
</div>
HTML;
    }

    /**
     * Normalize theme.json "tokens" whether structured ({label, type, css_var, default})
     * or flat CSS-variable map ("--color-bg": "#09080b") often generated by external AIs.
     *
     * @param  array<string, mixed>  $rawTokens
     * @return array<string, array<string, mixed>>
     */
    private static function normalizeTokensSchema(array $rawTokens): array
    {
        $normalized = [];

        foreach ($rawTokens as $key => $def) {
            if (! is_string($key) || $key === '') {
                continue;
            }

            if (is_array($def) && isset($def['css_var'])) {
                $normalized[$key] = $def;

                continue;
            }

            if (is_string($def)) {
                $cssVar = str_starts_with($key, '--') ? $key : '--'.Str::slug($key);
                if (! preg_match('/^--[a-zA-Z0-9_-]+$/', $cssVar)) {
                    continue;
                }
                $cleanKey = str_replace('-', '_', Str::slug(ltrim($cssVar, '-')));
                if ($cleanKey === '') {
                    continue;
                }
                $val = trim($def);
                $type = preg_match('/^#[0-9a-fA-F]{3,8}$/', $val)
                    ? 'color'
                    : (preg_match('/^\d{1,3}px$/', $val) ? 'px' : 'text');

                $normalized[$cleanKey] = [
                    'label' => Str::headline(ltrim($cssVar, '-')),
                    'type' => $type,
                    'css_var' => $cssVar,
                    'default' => $val,
                ];
            }
        }

        return $normalized;
    }

    /**
     * Normalize theme.json "presets" whether keyed object or indexed list ([{name, tokens}]).
     *
     * @param  array<int|string, mixed>  $rawPresets
     * @param  array<string, array<string, mixed>>  $tokensSchema
     * @return array<string, array<string, mixed>>
     */
    private static function normalizePresets(array $rawPresets, array $tokensSchema): array
    {
        $varToKey = [];
        foreach ($tokensSchema as $tKey => $tDef) {
            if (is_string($tDef['css_var'] ?? null)) {
                $varToKey[$tDef['css_var']] = $tKey;
            }
        }

        $normalized = [];
        foreach ($rawPresets as $pKey => $pDef) {
            if (! is_array($pDef) || ! is_array($pDef['tokens'] ?? null)) {
                continue;
            }

            $label = (string) ($pDef['label'] ?? ($pDef['name'] ?? (is_string($pKey) ? Str::headline($pKey) : 'Preset '.((int) $pKey + 1))));
            $slugKey = is_string($pKey) && ! is_numeric($pKey) ? $pKey : (Str::slug($label) ?: 'preset-'.((int) $pKey + 1));

            $mappedTokens = [];
            foreach ($pDef['tokens'] as $tk => $tv) {
                if (! is_string($tk) || ! is_string($tv)) {
                    continue;
                }
                $targetKey = $varToKey[$tk] ?? $tk;
                $mappedTokens[$targetKey] = $tv;
            }

            $entry = [
                'label' => $label,
                'tokens' => $mappedTokens,
            ];
            if (is_string($pDef['description'] ?? null)) {
                $entry['description'] = $pDef['description'];
            }
            if (is_array($pDef['design'] ?? null)) {
                $entry['design'] = $pDef['design'];
            }
            $normalized[$slugKey] = $entry;
        }

        return $normalized;
    }
}
