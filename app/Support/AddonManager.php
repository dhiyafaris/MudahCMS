<?php

namespace App\Support;

use App\Models\AddonState;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AddonManager
{
    /** @var array<string, AddonState>|null */
    private static ?array $statesCache = null;

    public static function flushCache(): void
    {
        self::$statesCache = null;
    }

    public static function addonsPath(): string
    {
        return rtrim((string) config('cms.addons_path', base_path('addons')), '/');
    }

    /**
     * Discover all add-ons in /addons along with DB state and security scan status.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        $root = self::addonsPath();
        if (! File::isDirectory($root)) {
            return [];
        }

        $states = self::states();
        $result = [];

        foreach (File::directories($root) as $dir) {
            $slug = basename($dir);
            $scan = ExtensionSecurityScanner::validateAddonDirectory($dir);
            $manifest = $scan['manifest'] ?? [
                'name' => Str::headline($slug),
                'version' => '1.0.0',
                'author' => 'Custom',
                'description' => '',
                'slots' => [],
                'settings' => [],
            ];

            $state = $states[$slug] ?? null;
            $defaults = self::extractDefaultConfig($manifest);
            $mergedConfig = array_merge($defaults, is_array($state?->config) ? $state->config : []);

            $result[$slug] = [
                'slug' => $slug,
                'path' => $dir,
                'name' => (string) ($manifest['name'] ?? Str::headline($slug)),
                'version' => (string) ($manifest['version'] ?? '1.0.0'),
                'author' => (string) ($manifest['author'] ?? 'Custom'),
                'description' => (string) ($manifest['description'] ?? ''),
                'slots' => is_array($manifest['slots'] ?? null) ? $manifest['slots'] : [],
                'settings_schema' => is_array($manifest['settings'] ?? null) ? $manifest['settings'] : [],
                'form_schema' => is_array($manifest['form'] ?? null) ? $manifest['form'] : null,
                'config' => $mergedConfig,
                'is_enabled' => (bool) ($state?->is_enabled ?? false) && $scan['valid'],
                'is_valid' => $scan['valid'],
                'errors' => $scan['errors'],
                'last_error' => $state?->last_error,
                'manifest' => $manifest,
            ];
        }

        ksort($result);

        return $result;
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
     * Collect sanitized CSS from all enabled add-ons to inject once in <head>.
     */
    public static function renderEnabledStyles(): string
    {
        $chunks = [];

        foreach (self::all() as $addon) {
            if (! $addon['is_enabled']) {
                continue;
            }

            $cssPath = $addon['path'].'/style.css';
            if (! File::isFile($cssPath)) {
                continue;
            }

            $safeCss = ExtensionSecurityScanner::sanitizeCss((string) File::get($cssPath));
            if ($safeCss !== '') {
                $chunks[] = "<style data-cms-addon=\"".e($addon['slug'])."\">\n{$safeCss}\n</style>";
            }
        }

        return implode("\n", $chunks);
    }

    /**
     * Render all enabled add-ons registered for a given layout slot (fault-isolated).
     */
    public static function renderSlot(string $slot): string
    {
        if (! in_array($slot, ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS, true)) {
            return '';
        }

        $output = [];
        foreach (self::all() as $addon) {
            if (! $addon['is_enabled'] || ! in_array($slot, $addon['slots'], true)) {
                continue;
            }

            $rendered = self::renderAddon($addon['slug']);
            if ($rendered !== '') {
                $output[] = $rendered;
            }
        }

        return implode("\n", $output);
    }

    /**
     * Render a single add-on safely inside a fault-isolation boundary.
     */
    public static function renderAddon(string $slug): string
    {
        $slug = preg_replace('/[^a-zA-Z0-9_-]/', '', $slug) ?: '';
        if ($slug === '') {
            return '';
        }

        $addon = self::find($slug);
        if (! $addon || ! $addon['is_enabled'] || ! $addon['is_valid']) {
            return '';
        }

        try {
            $templatePath = $addon['path'].'/template.html';
            if (! File::isFile($templatePath)) {
                return '';
            }

            $template = (string) File::get($templatePath);

            // Parse repeater lines if any setting uses "repeater" type (format: Title | Answer per line)
            $config = $addon['config'];
            $parsedLists = [];
            foreach ($addon['settings_schema'] as $fieldKey => $fieldDef) {
                if (($fieldDef['type'] ?? '') === 'repeater') {
                    $parsedLists[$fieldKey] = self::parseRepeaterLines((string) ($config[$fieldKey] ?? ''));
                }
            }

            $context = [
                'addon' => [
                    'slug' => $addon['slug'],
                    'name' => $addon['name'],
                ],
                'config' => $config,
                'lists' => $parsedLists,
                'site' => [
                    'title' => (string) Cms::setting('site_title', 'Website'),
                    'phone' => (string) Cms::setting('phone', ''),
                    'whatsapp' => (string) Cms::setting('whatsapp', ''),
                    'whatsapp_url' => Cms::whatsappUrl() ?: '',
                    'email' => (string) Cms::setting('email', ''),
                ],
                'form' => self::buildFormContext($addon),
            ];

            $engine = new SafeTemplateEngine();
            $html = $engine->render($template, $context);

            // Final defense-in-depth: guarantee zero <script> or inline JS event handlers in Add-on output
            $html = preg_replace('#<\s*script\b[^>]*>.*?<\s*/\s*script\s*>#is', '', $html) ?? $html;
            $html = preg_replace('/\son[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;

            return $html;
        } catch (Throwable $e) {
            Log::warning("Add-on [{$slug}] render error: ".$e->getMessage());
            self::recordError($slug, $e->getMessage());

            return '';
        }
    }

    /**
     * Expand [addon:slug] shortcodes inside sanitized Post / Page HTML bodies.
     */
    public static function expandShortcodes(string $html): string
    {
        if (! str_contains($html, '[addon:')) {
            return $html;
        }

        return preg_replace_callback(
            '/(?:<p>\s*)?\[addon:([a-zA-Z0-9_-]+)\](?:\s*<\/p>)?/',
            fn (array $m): string => self::renderAddon($m[1]),
            $html
        ) ?? $html;
    }

    /**
     * Toggle an add-on ON/OFF (refuses to enable if security scan fails).
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function setEnabled(string $slug, bool $enabled): array
    {
        $dir = self::addonsPath().'/'.$slug;
        if ($enabled) {
            $scan = ExtensionSecurityScanner::validateAddonDirectory($dir);
            if (! $scan['valid']) {
                return ['ok' => false, 'errors' => $scan['errors']];
            }
        }

        AddonState::updateOrCreate(
            ['slug' => $slug],
            ['is_enabled' => $enabled, 'last_error' => null]
        );

        self::flushCache();

        return ['ok' => true, 'errors' => []];
    }

    /**
     * Save validated configuration values for an add-on.
     *
     * @param  array<string, mixed>  $values
     */
    public static function saveConfig(string $slug, array $values): void
    {
        $addon = self::find($slug);
        if (! $addon) {
            return;
        }

        $clean = [];
        foreach ($addon['settings_schema'] as $key => $def) {
            $type = $def['type'] ?? 'text';
            $raw = $values[$key] ?? ($def['default'] ?? '');

            $clean[$key] = match ($type) {
                'toggle' => ! empty($raw),
                'color' => preg_match('/^#[0-9a-fA-F]{3,8}$/', (string) $raw) ? (string) $raw : (string) ($def['default'] ?? '#1d4ed8'),
                'url' => HtmlSanitizer::sanitizeImageUrl((string) $raw),
                'textarea', 'repeater' => trim(strip_tags((string) $raw)),
                default => HtmlSanitizer::sanitizePlainText((string) $raw),
            };
        }

        $state = AddonState::firstOrNew(['slug' => $slug]);
        $state->config = $clean;
        $state->save();

        self::flushCache();
    }

    /**
     * Scaffold a new clean Zero-PHP, Zero-JS Add-on blueprint.
     *
     * @return array{ok: bool, slug: string, error?: string}
     */
    public static function scaffold(string $slug, string $name, string $slot = 'shortcode', string $description = ''): array
    {
        $slug = Str::slug($slug);
        if ($slug === '') {
            return ['ok' => false, 'slug' => '', 'error' => 'Invalid add-on slug.'];
        }

        $targetDir = self::addonsPath().'/'.$slug;
        if (File::exists($targetDir)) {
            return ['ok' => false, 'slug' => $slug, 'error' => "Add-on '{$slug}' already exists."];
        }

        if (! in_array($slot, ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS, true)) {
            $slot = 'shortcode';
        }

        File::makeDirectory($targetDir, 0755, true);

        $manifest = [
            'name' => $name ?: Str::headline($slug),
            'version' => '1.0.0',
            'author' => 'Custom',
            'description' => $description ?: 'Safe Zero-PHP declarative add-on.',
            'slots' => [$slot],
            'settings' => [
                'heading' => [
                    'label' => 'Heading',
                    'type' => 'text',
                    'default' => $name ?: Str::headline($slug),
                ],
                'body' => [
                    'label' => 'Message',
                    'type' => 'textarea',
                    'default' => 'Edit this add-on message anytime from Admin Panel -> Add-ons.',
                ],
                'accent_color' => [
                    'label' => 'Accent Color',
                    'type' => 'color',
                    'default' => '#1d4ed8',
                ],
            ],
        ];

        $template = <<<HTML
<section class="addon-{$slug}" style="--addon-accent: {{ config.accent_color }};">
    <div class="addon-{$slug}-inner">
        {{#if config.heading}}
            <h3 class="addon-{$slug}-title">{{ config.heading }}</h3>
        {{/if}}
        {{#if config.body}}
            <p class="addon-{$slug}-body">{{ config.body }}</p>
        {{/if}}
    </div>
</section>
HTML;

        $css = <<<CSS
.addon-{$slug} {
    margin: 24px 0;
    padding: 22px 24px;
    border-radius: 12px;
    border: 1px solid #e2e8f0;
    border-left: 4px solid var(--addon-accent, #1d4ed8);
    background: #f8fafc;
}
.addon-{$slug}-title {
    margin: 0 0 8px;
    font-size: 19px;
    color: #0f172a;
}
.addon-{$slug}-body {
    margin: 0;
    color: #475569;
}
CSS;

        File::put($targetDir.'/addon.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        File::put($targetDir.'/template.html', $template."\n");
        File::put($targetDir.'/style.css', $css."\n");

        self::flushCache();

        return ['ok' => true, 'slug' => $slug];
    }

    /**
     * Build declarative Zero-PHP form rendering helpers when an add-on defines a "form" schema.
     *
     * @param  array<string, mixed>  $addon
     * @return array<string, mixed>
     */
    private static function buildFormContext(array $addon): array
    {
        $schema = $addon['form_schema'];
        if (! is_array($schema) || empty($schema['fields'])) {
            return [];
        }

        $slug = $addon['slug'];
        $action = route('cms.forms.submit', $slug);
        $csrf = '<input type="hidden" name="_token" value="'.e(csrf_token()).'">';
        $honeypot = '<div style="position:absolute;left:-9999px;opacity:0;height:0;overflow:hidden;" aria-hidden="true">'
            .'<label>Leave empty <input type="text" name="_hp_website" tabindex="-1" autocomplete="off"></label></div>';

        $oldInput = session()->getOldInput();
        $errorBag = session('errors');
        $formBag = $errorBag ? $errorBag->getBag('addon_form_'.$slug) : null;

        $fieldsHtml = '';
        foreach ($schema['fields'] as $fieldName => $def) {
            $label = e((string) ($def['label'] ?? Str::headline($fieldName)));
            $type = (string) ($def['type'] ?? 'text');
            $required = ! empty($def['required']);
            $placeholder = e((string) ($def['placeholder'] ?? ''));
            $val = e((string) ($oldInput[$fieldName] ?? ''));
            $reqAttr = $required ? ' required' : '';
            $reqMark = $required ? ' <span class="cms-form-req">*</span>' : '';
            $id = 'addon-field-'.e($slug).'-'.e($fieldName);

            $errHtml = '';
            if ($formBag && $formBag->has($fieldName)) {
                $errHtml = '<div class="cms-form-err">'.e($formBag->first($fieldName)).'</div>';
            }

            if ($type === 'textarea') {
                $inputHtml = "<textarea id=\"{$id}\" name=\"".e($fieldName)."\" rows=\"4\" placeholder=\"{$placeholder}\"{$reqAttr}>{$val}</textarea>";
            } elseif ($type === 'select' && is_array($def['options'] ?? null)) {
                $opts = '';
                foreach ($def['options'] as $optVal => $optLabel) {
                    $selected = ((string) $optVal === (string) ($oldInput[$fieldName] ?? '')) ? ' selected' : '';
                    $opts .= '<option value="'.e((string) $optVal).'"'.$selected.'>'.e((string) $optLabel).'</option>';
                }
                $inputHtml = "<select id=\"{$id}\" name=\"".e($fieldName)."\"{$reqAttr}>{$opts}</select>";
            } else {
                $safeType = in_array($type, ['text', 'email', 'tel', 'number'], true) ? $type : 'text';
                $inputHtml = "<input id=\"{$id}\" type=\"{$safeType}\" name=\"".e($fieldName)."\" value=\"{$val}\" placeholder=\"{$placeholder}\"{$reqAttr}>";
            }

            $fieldsHtml .= "<div class=\"cms-form-field\"><label for=\"{$id}\">{$label}{$reqMark}</label>{$inputHtml}{$errHtml}</div>\n";
        }

        return [
            'action' => $action,
            'csrf' => $csrf,
            'honeypot' => $honeypot,
            'fields_html' => $fieldsHtml,
            'success' => session('addon_form_success_'.$slug, ''),
            'has_errors' => $formBag && $formBag->any(),
        ];
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private static function extractDefaultConfig(array $manifest): array
    {
        $defaults = [];
        foreach (($manifest['settings'] ?? []) as $key => $def) {
            $defaults[$key] = $def['default'] ?? '';
        }

        return $defaults;
    }

    /**
     * Parse simple "Title | Description" lines for repeater settings (e.g. FAQ items).
     *
     * @return list<array{title: string, body: string}>
     */
    private static function parseRepeaterLines(string $raw): array
    {
        $items = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($raw)) ?: [] as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode('|', $line, 2);
            $items[] = [
                'title' => trim($parts[0]),
                'body' => trim($parts[1] ?? ''),
            ];
        }

        return $items;
    }

    /**
     * @return array<string, AddonState>
     */
    private static function states(): array
    {
        if (self::$statesCache !== null) {
            return self::$statesCache;
        }

        if (! Schema::hasTable('addons')) {
            return [];
        }

        self::$statesCache = AddonState::query()->get()->keyBy('slug')->all();

        return self::$statesCache;
    }

    private static function recordError(string $slug, string $message): void
    {
        try {
            if (Schema::hasTable('addons')) {
                AddonState::where('slug', $slug)->update(['last_error' => Str::limit($message, 500)]);
            }
        } catch (Throwable) {
            // Never allow error logging to crash the request
        }
    }
}
