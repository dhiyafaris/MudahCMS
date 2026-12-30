<?php

namespace App\Support;

use App\Models\AddonState;
use App\Models\Revision;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class AddonManager
{
    /** Add-ons that ship with Mudah CMS: every update replaces their files with the new version's. */
    public const BUILT_IN = ['announcement-bar', 'contact-form', 'whatsapp-float'];

    /** How a new site starts: the contact form and WhatsApp button on, the announcement bar off. */
    public const DEFAULT_STATES = ['contact-form' => true, 'whatsapp-float' => true, 'announcement-bar' => false];

    /** Gives each built-in add-on its starting state, leaving any the owner has already set alone. */
    public static function applyDefaultStates(): void
    {
        foreach (self::DEFAULT_STATES as $slug => $enabled) {
            AddonState::firstOrCreate(['slug' => $slug], ['is_enabled' => $enabled]);
        }
        self::flushCache();
    }

    /** @var array<string, AddonState>|null */
    private static ?array $statesCache = null;

    public static function flushCache(): void
    {
        self::$statesCache = null;
    }

    /**
     * The add-ons that ship with Mudah CMS carry English text in addon.json. Each piece that is still
     * exactly the shipped English is shown in the site's language; anything the owner changed stays.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    private static function localizeShippedText(string $slug, array $manifest): array
    {
        $key = 'cms.addon_text.'.str_replace('-', '_', $slug);
        $english = Lang::get($key, [], 'en');
        if (! is_array($english)) {
            return $manifest;
        }

        foreach (Arr::dot($english) as $path => $text) {
            if (Arr::get($manifest, $path) === $text) {
                Arr::set($manifest, $path, (string) __($key.'.'.$path));
            }
        }

        return $manifest;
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

            $manifest = self::localizeShippedText($slug, $manifest);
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
                $chunks[] = '<style data-cms-addon="'.e($addon['slug'])."\">\n{$safeCss}\n</style>";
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
                // "/contact" must point inside the site's folder on sites installed in one (/web).
                if (($fieldDef['type'] ?? '') === 'url' && is_string($config[$fieldKey] ?? null)) {
                    $config[$fieldKey] = Cms::siteHref($config[$fieldKey]);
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

            $engine = new SafeTemplateEngine;
            $html = $engine->render($template, $context);

            // Final pass: only allowlisted tags/attributes survive (Zero-JS sandbox), whatever the
            // template or its settings produced. Catches entity-encoded javascript:, SVG animation,
            // <meta refresh>, <base>, <style>@import and forms posting to other sites.
            return HtmlSanitizer::sanitizeAddonHtml($html);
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

        // Only expand shortcodes found in text, never inside a tag (e.g. title="[addon:x]"), where the
        // add-on's HTML would break out of the attribute. Text nodes get a random marker, then the
        // markers are swapped for the rendered add-ons.
        $previous = libxml_use_internal_errors(true);
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->loadHTML('<?xml encoding="UTF-8"><div id="__cms_sc__">'.$html.'</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__cms_sc__');
        if (! $root) {
            return $html;
        }

        $marker = 'cms-sc-'.Str::random(16);
        $found = [];
        foreach (iterator_to_array((new \DOMXPath($dom))->query('.//text()', $root)) as $textNode) {
            $textNode->nodeValue = (string) preg_replace_callback('/\[addon:([a-zA-Z0-9_-]+)\]/', function (array $m) use (&$found, $marker) {
                $found[] = $m[1];

                return "{{$marker}-".(count($found) - 1).'}';
            }, (string) $textNode->nodeValue);
        }

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        foreach ($found as $i => $slug) {
            $token = preg_quote("{{$marker}-{$i}}", '/');
            $rendered = self::renderAddon($slug);
            // A shortcode alone in its paragraph replaces the whole <p>.
            $out = (string) preg_replace_callback("/<p>\\s*{$token}\\s*<\\/p>|{$token}/", fn () => $rendered, $out, 1);
        }

        return $out;
    }

    /**
     * Toggle an add-on ON/OFF (refuses to enable if security scan fails).
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function setEnabled(string $slug, bool $enabled): array
    {
        $dir = ExtensionSlug::directory(self::addonsPath(), $slug);
        if ($dir === null) {
            return ['ok' => false, 'errors' => ['Invalid add-on slug.']];
        }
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
     * Save validated configuration values (and optional custom form fields) for an add-on.
     *
     * @param  array<string, mixed>  $values
     * @param  array<int, array<string, mixed>>|null  $customFields
     */
    public static function saveConfig(string $slug, array $values, ?array $customFields = null, bool $resetFormFields = false): void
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
                // A link setting may be "#contact", mailto: or tel:, not only a picture address.
                'url' => HtmlSanitizer::sanitizeLinkUrl((string) $raw),
                'textarea', 'repeater' => trim(strip_tags((string) $raw)),
                default => HtmlSanitizer::sanitizePlainText((string) $raw),
            };
        }

        $state = AddonState::firstOrNew(['slug' => $slug]);
        $existingConfig = is_array($state->config) ? $state->config : [];

        if (! $resetFormFields) {
            if ($customFields !== null) {
                $sanitizedFields = self::sanitizeFormFields($customFields);
                if ($sanitizedFields !== []) {
                    $clean['custom_fields'] = $sanitizedFields;
                }
            } elseif (! empty($existingConfig['custom_fields']) && is_array($existingConfig['custom_fields'])) {
                $clean['custom_fields'] = $existingConfig['custom_fields'];
            }
        }

        $state->config = $clean;
        $state->save();

        self::flushCache();
    }

    /**
     * Resolve effective form fields for a declarative Form Add-on (custom user fields override addon.json defaults).
     *
     * @param  array<string, mixed>  $addon
     * @return array<string, array<string, mixed>>
     */
    public static function resolveFormFields(array $addon): array
    {
        $custom = $addon['config']['custom_fields'] ?? null;
        if (is_array($custom) && $custom !== []) {
            return $custom;
        }

        $schemaFields = $addon['form_schema']['fields'] ?? null;

        return is_array($schemaFields) ? $schemaFields : [];
    }

    /**
     * Validate and normalize user-defined form fields from the Custom Form Builder UI.
     *
     * @param  array<int|string, mixed>  $rawFields
     * @return array<string, array<string, mixed>>
     */
    public static function sanitizeFormFields(array $rawFields): array
    {
        $allowedTypes = ['text', 'email', 'tel', 'number', 'textarea', 'select', 'checkbox'];
        $clean = [];
        $usedKeys = [];

        foreach ($rawFields as $row) {
            if (! is_array($row)) {
                continue;
            }
            $label = HtmlSanitizer::sanitizePlainText((string) ($row['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $rawKey = trim((string) ($row['key'] ?? ''));
            $baseKey = preg_replace('/[^a-z0-9_]+/', '_', strtolower($rawKey !== '' ? $rawKey : Str::slug($label, '_'))) ?: 'field';
            $baseKey = trim($baseKey, '_') ?: 'field';
            if (in_array($baseKey, ['_token', '_method', '_hp_website'], true)) {
                $baseKey = 'field_'.$baseKey;
            }

            $key = $baseKey;
            $suffix = 2;
            while (isset($usedKeys[$key])) {
                $key = $baseKey.'_'.$suffix++;
            }
            $usedKeys[$key] = true;

            $type = (string) ($row['type'] ?? 'text');
            if (! in_array($type, $allowedTypes, true)) {
                $type = 'text';
            }

            $fieldDef = [
                'label' => Str::limit($label, 120, ''),
                'type' => $type,
                'required' => ! empty($row['required']),
                'max' => $type === 'textarea' ? 3000 : 255,
                'placeholder' => Str::limit(HtmlSanitizer::sanitizePlainText((string) ($row['placeholder'] ?? '')), 160, ''),
            ];

            if ($type === 'select') {
                $optsRaw = $row['options'] ?? '';
                $options = [];
                if (is_array($optsRaw)) {
                    foreach ($optsRaw as $ok => $ov) {
                        $ol = HtmlSanitizer::sanitizePlainText((string) $ov);
                        if ($ol !== '') {
                            $options[(string) $ok] = $ol;
                        }
                    }
                } else {
                    foreach (preg_split('/[\r\n,]+/', (string) $optsRaw) ?: [] as $part) {
                        $ol = HtmlSanitizer::sanitizePlainText($part);
                        if ($ol !== '') {
                            $options[$ol] = $ol;
                        }
                    }
                }
                if ($options === []) {
                    $options = ['Option 1' => 'Option 1', 'Option 2' => 'Option 2'];
                }
                $fieldDef['options'] = $options;
            }

            $clean[$key] = $fieldDef;
            if (count($clean) >= 20) {
                break;
            }
        }

        return $clean;
    }

    /**
     * Validate and install/update a Zero-PHP & Zero-JS Add-on from an AI-generated file bundle.
     *
     * @param  array<string, string>  $files  Map of relative paths ('addon.json', 'template.html', 'style.css') to contents
     * @return array{ok: bool, slug: string, enabled: bool, errors: list<string>}
     */
    public static function applyBundle(string $slug, array $files, bool $enable = false, ?int $userId = null): array
    {
        $slug = ExtensionSlug::normalize($slug);
        if ($slug === '' || in_array($slug, ['core', 'admin', 'contact-form'], true)) {
            return [
                'ok' => false,
                'slug' => $slug,
                'enabled' => false,
                'errors' => ['Add-on slug is invalid or reserved (built-in "contact-form" cannot be overwritten by AI).'],
            ];
        }

        $allowedFiles = ['addon.json', 'template.html', 'style.css'];
        $cleanFiles = [];
        $errors = ExtensionSecurityScanner::bundleSizeErrors($files);
        if ($errors !== []) {
            return ['ok' => false, 'slug' => $slug, 'enabled' => false, 'errors' => $errors];
        }

        foreach ($files as $rawPath => $content) {
            if (! is_string($rawPath) || ! is_string($content)) {
                $errors[] = 'Every bundle entry must map a file path to text content.';

                continue;
            }
            $relPath = ltrim(str_replace('\\', '/', trim($rawPath)), '/');
            if (! in_array($relPath, $allowedFiles, true)) {
                $errors[] = "Disallowed file in add-on bundle (only addon.json, template.html, style.css allowed): {$relPath}";

                continue;
            }
            $cleanFiles[$relPath] = $content;
        }

        if ($errors !== []) {
            return ['ok' => false, 'slug' => $slug, 'enabled' => false, 'errors' => $errors];
        }

        if (! isset($cleanFiles['addon.json']) || ! isset($cleanFiles['template.html'])) {
            return [
                'ok' => false,
                'slug' => $slug,
                'enabled' => false,
                'errors' => ['Add-on bundle must include both addon.json and template.html.'],
            ];
        }

        $stagingDir = storage_path('app/private/staging-ai-addon-'.Str::random(10));
        File::ensureDirectoryExists($stagingDir);

        try {
            $staged = true;
            foreach ($cleanFiles as $relPath => $content) {
                $staged = File::put($stagingDir.'/'.$relPath, $content) === strlen($content) && $staged;
            }
            if (! File::isFile($stagingDir.'/style.css')) {
                File::put($stagingDir.'/style.css', "/* {$slug} add-on styles */\n");
            }

            // Strict Zero-PHP & Zero-JS Security + SafeTemplateEngine Syntax Scan
            $scan = ExtensionSecurityScanner::validateAddonDirectory($stagingDir);
            if (! $scan['valid']) {
                return [
                    'ok' => false,
                    'slug' => $slug,
                    'enabled' => false,
                    'errors' => $scan['errors'],
                ];
            }

            $targetDir = self::addonsPath().'/'.$slug;

            $lock = ExtensionReplacer::lock('addon', $slug);
            // Keep the files being replaced, so an AI overwrite can be rolled back from Revisions.
            foreach (array_keys($cleanFiles) as $relPath) {
                if (File::isFile($targetDir.'/'.$relPath)) {
                    Revision::record(
                        Revision::TYPE_ADDON_FILE,
                        $slug.':'.$relPath,
                        __('cms.revisions.label_ai_snapshot', ['path' => $slug.'/'.$relPath]),
                        ['slug' => $slug, 'file' => $relPath, 'content' => (string) File::get($targetDir.'/'.$relPath)],
                        $userId,
                        (int) config('cms.max_revisions', 20)
                    );
                }
            }

            if (! $staged || ! ExtensionReplacer::copyOver($stagingDir, $targetDir)) {
                return ['ok' => false, 'slug' => $slug, 'enabled' => false, 'errors' => [__('cms.studio.install_failed')]];
            }
            self::flushCache();

            $isEnabled = false;
            if ($enable) {
                $res = self::setEnabled($slug, true);
                $isEnabled = $res['ok'];
            }

            return [
                'ok' => true,
                'slug' => $slug,
                'enabled' => $isEnabled,
                'errors' => [],
            ];
        } finally {
            File::deleteDirectory($stagingDir);
        }
    }

    /**
     * Scaffold a new clean Zero-PHP, Zero-JS Add-on blueprint.
     *
     * @return array{ok: bool, slug: string, error?: string}
     */
    public static function scaffold(string $slug, string $name, string $slot = 'shortcode', string $description = ''): array
    {
        $slug = ExtensionSlug::normalize($slug);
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
     * Render sanitized HTML fields for any declarative Form Add-on (shared by Add-ons and Page Builder Contact Form).
     *
     * @param  array<string, mixed>  $addon
     */
    public static function renderFormFieldsHtml(array $addon, string $fieldClass = 'cms-form-field'): string
    {
        $fields = self::resolveFormFields($addon);
        if ($fields === []) {
            return '';
        }

        $slug = (string) $addon['slug'];
        $oldInput = array_filter(session()->getOldInput(), is_scalar(...));
        $errorBag = session('errors');
        $formBag = $errorBag ? $errorBag->getBag('addon_form_'.$slug) : null;

        $fieldsHtml = '';
        foreach ($fields as $fieldName => $def) {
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
                $errHtml = '<div class="cms-form-err" style="color:#dc2626;font-size:0.84rem;margin-top:4px;">'.e($formBag->first($fieldName)).'</div>';
            }

            if ($type === 'checkbox') {
                $checked = ! empty($oldInput[$fieldName]) ? ' checked' : '';
                $fieldsHtml .= "<div class=\"{$fieldClass}\"><label for=\"{$id}\" style=\"display:inline-flex;align-items:center;gap:8px;cursor:pointer;\"><input id=\"{$id}\" type=\"checkbox\" name=\"".e($fieldName)."\" value=\"1\" style=\"width:18px;height:18px;\"{$checked}{$reqAttr}><span>{$label}{$reqMark}</span></label>{$errHtml}</div>\n";

                continue;
            }

            if ($type === 'textarea') {
                $inputHtml = "<textarea id=\"{$id}\" name=\"".e($fieldName)."\" rows=\"4\" placeholder=\"{$placeholder}\"{$reqAttr}>{$val}</textarea>";
            } elseif ($type === 'select' && is_array($def['options'] ?? null)) {
                $opts = '<option value="">-- '.e($placeholder !== '' ? html_entity_decode($placeholder, ENT_QUOTES, 'UTF-8') : __('cms.front.select_placeholder')).' --</option>';
                foreach ($def['options'] as $optVal => $optLabel) {
                    $selected = ((string) $optVal === (string) ($oldInput[$fieldName] ?? '')) ? ' selected' : '';
                    $opts .= '<option value="'.e((string) $optVal).'"'.$selected.'>'.e((string) $optLabel).'</option>';
                }
                $inputHtml = "<select id=\"{$id}\" name=\"".e($fieldName)."\"{$reqAttr}>{$opts}</select>";
            } else {
                $safeType = in_array($type, ['text', 'email', 'tel', 'number'], true) ? $type : 'text';
                $step = $safeType === 'number' ? ' step="any"' : '';
                $inputHtml = "<input id=\"{$id}\" type=\"{$safeType}\"{$step} name=\"".e($fieldName)."\" value=\"{$val}\" placeholder=\"{$placeholder}\"{$reqAttr}>";
            }

            $fieldsHtml .= "<div class=\"{$fieldClass}\"><label for=\"{$id}\">{$label}{$reqMark}</label>{$inputHtml}{$errHtml}</div>\n";
        }

        return $fieldsHtml;
    }

    /**
     * Build declarative Zero-PHP form rendering helpers when an add-on defines a "form" schema.
     *
     * @param  array<string, mixed>  $addon
     * @return array<string, mixed>
     */
    private static function buildFormContext(array $addon): array
    {
        $fields = self::resolveFormFields($addon);
        if ($fields === []) {
            return [];
        }

        $slug = $addon['slug'];
        $action = route('cms.forms.submit', $slug);
        $csrf = '<input type="hidden" name="_token" value="'.e(csrf_token()).'">';
        $honeypot = '<div style="position:absolute;left:-9999px;opacity:0;height:0;overflow:hidden;" aria-hidden="true">'
            .'<label>Leave empty <input type="text" name="_hp_website" tabindex="-1" autocomplete="off"></label></div>';

        $errorBag = session('errors');
        $formBag = $errorBag ? $errorBag->getBag('addon_form_'.$slug) : null;

        return [
            'action' => $action,
            'csrf' => $csrf,
            'honeypot' => $honeypot,
            'fields_html' => self::renderFormFieldsHtml($addon, 'cms-form-field'),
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
     * Human-friendly localized labels for each allowed Add-on placement slot.
     *
     * @return array<string, string>
     */
    public static function slotOptions(): array
    {
        return [
            'body_end' => __('cms.studio.slot_body_end'),
            'body_start' => __('cms.studio.slot_body_start'),
            'footer_top' => __('cms.studio.slot_footer_top'),
            'shortcode' => __('cms.studio.slot_shortcode'),
            'head_end' => __('cms.studio.slot_head_end'),
        ];
    }

    public static function slotLabel(string $slot): string
    {
        $options = self::slotOptions();

        return $options[$slot] ?? $slot;
    }

    /**
     * Super Admin helper: safely update an add-on's primary display placement slot in addon.json.
     *
     * @return array{ok: bool, errors: list<string>}
     */
    public static function updatePrimarySlot(string $slug, string $slot): array
    {
        if (! in_array($slot, ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS, true)) {
            return ['ok' => false, 'errors' => ['Invalid add-on placement slot.']];
        }

        $addon = self::find($slug);
        if (! $addon) {
            return ['ok' => false, 'errors' => ['Add-on not found.']];
        }

        $manifestPath = $addon['path'].'/addon.json';
        if (! File::isFile($manifestPath)) {
            return ['ok' => false, 'errors' => ['addon.json is missing.']];
        }

        $lock = ExtensionReplacer::lock('addon', $slug);
        $decoded = json_decode((string) File::get($manifestPath), true);
        if (! is_array($decoded)) {
            return ['ok' => false, 'errors' => ['addon.json contains invalid JSON.']];
        }

        $decoded['slots'] = [$slot];
        $encoded = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";

        $errors = ExtensionSecurityScanner::validateSingleFile('addon', 'addon.json', $encoded);
        if ($errors !== []) {
            return ['ok' => false, 'errors' => $errors];
        }

        ExtensionReplacer::putFile($manifestPath, $encoded);
        self::flushCache();

        return ['ok' => true, 'errors' => []];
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
