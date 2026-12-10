<?php

namespace App\Support\Ai;

use App\Support\SiteMode;
use App\Support\ThemeManager;
use Illuminate\Support\Facades\File;

/**
 * Official Mudah CMS Zero-PHP Theme Specification & Prompt Builder
 * shared by BYOK AI Designer, External AI REST/MCP API, and Free Copy-Paste Mode.
 */
class AiThemeSpec
{
    /**
     * Structured machine-readable specification returned by GET /api/ai/v1/theme-spec & MCP.
     *
     * @return array<string, mixed>
     */
    public static function toArray(): array
    {
        return [
            'cms' => 'Mudah CMS',
            'spec_version' => '1.0',
            'active_site_mode' => SiteMode::current(),
            'sandbox_rules' => [
                'ZERO_PHP' => 'Never output <?php, <?=, <%, Blade directives (@if, @foreach), or .php files.',
                'ALLOWED_PATHS' => ['theme.json', 'templates/*.html', 'assets/css/*.css', 'assets/js/*.js'],
                'REQUIRED_FILES' => [
                    'theme.json',
                    'templates/layout.html',
                    'templates/home.html',
                    'templates/posts-index.html',
                    'templates/post-show.html',
                    'templates/page-show.html',
                    'assets/css/style.css',
                ],
                'REQUIRED_LAYOUT_SLOTS' => [
                    '{{{ slot.head }}} (inside <head> after stylesheet)',
                    '{{{ slot.body_start }}} (right after <body>)',
                    '{{{ slot.content }}} (inside <main>)',
                    '{{{ slot.footer_top }}} (before <footer>)',
                    '{{{ slot.body_end }}} (right before </body>)',
                ],
            ],
            'template_syntax' => [
                'escaped_variable' => '{{ site.title }}',
                'raw_trusted_html' => '{{{ slot.content }}}',
                'conditionals' => '{{#if var}} ... {{else}} ... {{/if}} and {{#unless var}} ... {{/unless}}',
                'loops' => '{{#each items}} ... {{else}} ... {{/each}} (supports @index, @number, @first, @last)',
                'helpers' => [
                    "theme_asset('css/style.css')" => 'Resolves URL to public/theme-assets/<slug>/...',
                    "cms.text('key', 'Default text')" => 'Inline-editable plain text (quoted string args only)',
                    "{{{ cms.richtext('key', '<p>Default</p>') }}}" => 'Inline-editable sanitized HTML',
                    "cms.image('key', '/theme-assets/starter/images/hero-placeholder.svg')" => 'Inline-swappable image URL',
                    "{{{ cms.attr('key', 'text', 'Label', 'group') }}}" => 'Outputs data-cms attributes when admin is logged in',
                    "{{{ addon('contact-form') }}}" => 'Renders an enabled Zero-PHP Add-on',
                    "lang('cms.front.home')" => 'Localized UI label',
                ],
            ],
            'context_variables' => [
                'common' => ['locale', 'year', 'site_mode', 'can_edit', 'is_home', 'is_news', 'meta_title', 'meta_description', 'site.{title,initial,tagline,logo,footer_text,phone,phone_href,whatsapp,whatsapp_url,email,address,socials}', 'nav_pages[].{title,slug,url,is_active}', 'routes.{home,news,admin}'],
                'business' => ['latest_posts[].{title,url,excerpt,featured_image,published_date,initial}'],
                'landing' => ['Use cms.text/richtext/image/attr + {{{ addon(\'faq-accordion\') }}} + {{{ addon(\'contact-form\') }}}'],
                'link-in-bio' => ['bio_links[].{title,subtitle,url,icon,is_highlight,is_outline}'],
                'gallery' => ['gallery_items[].{title,category,image_url,caption}', 'gallery_categories[].{name}'],
                'ecommerce' => ['products[].{id,name,category,price_sen,price_formatted,compare_price_formatted,image_url,short_description,is_available,is_low_stock,is_out_of_stock}', 'product_categories[].{name}', 'shop.{currency,checkout_url,csrf_token,payment_methods}'],
                'blog' => ['featured_post', 'other_blog_posts', 'post_categories[].{name,url,is_active}', 'selected_category', 'search_query'],
            ],
            'bundle_json_schema' => [
                'slug' => 'lowercase-kebab-slug',
                'name' => 'Human Readable Theme Name',
                'description' => 'Short description of the design',
                'files' => [
                    'theme.json' => 'JSON string with name, version, author, description, tokens, presets',
                    'templates/layout.html' => 'Full HTML5 document containing all 5 {{{ slot.* }}} tags',
                    'templates/home.html' => 'Main homepage template using Zero-PHP tags',
                    'assets/css/style.css' => 'Complete responsive CSS using CSS variables declared in theme.json tokens',
                    'assets/js/main.js' => 'Optional pure Vanilla JS',
                ],
            ],
        ];
    }

    /**
     * Build the strict System Prompt for any LLM generating or refining a Mudah CMS Zero-PHP Theme.
     */
    public static function systemPrompt(string $targetMode = 'business'): string
    {
        $specJson = json_encode(self::toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return <<<PROMPT
You are an expert web designer building a production-ready, responsive Zero-PHP theme for Mudah CMS (target website concept: "{$targetMode}").

STRICT RULES:
1. Return ONLY a single valid JSON object matching the bundle schema below — no prose before or after.
2. ZERO PHP: Never include <?php, <?=, <%, Blade directives (@if, @foreach, @csrf), or .php files.
3. All template helpers like cms.text('key', 'Default') MUST use single-quoted or double-quoted literal string arguments (never pass unquoted variable paths inside helper parentheses).
4. templates/layout.html MUST include:
   - <link rel="stylesheet" href="{{ theme_asset('css/style.css') }}">
   - {{{ slot.head }}} inside <head>
   - {{{ slot.body_start }}} at top of <body>
   - {{{ slot.content }}} inside <main>
   - {{{ slot.footer_top }}} before <footer>
   - {{{ slot.body_end }}} right before </body>
5. theme.json MUST declare "name", "version", "author", "description", "tokens" (CSS variables used in style.css), and "presets" (at least 2 color presets).
6. Make the design modern, clean, accessible, mobile-responsive, and use inline-editing attributes ({{{ cms.attr(...) }}}) on hero/section headings so clients can click-to-edit live.
7. Every {{#if}}, {{#unless}}, and {{#each}} tag MUST have an exact matching {{/if}}, {{/unless}}, or {{/each}} closing tag.

OFFICIAL SPEC:
{$specJson}

OUTPUT FORMAT (STRICT JSON ONLY):
{
  "slug": "my-custom-theme",
  "name": "My Custom Theme",
  "description": "Short summary",
  "files": {
    "theme.json": "{...}",
    "templates/layout.html": "<!DOCTYPE html>...",
    "templates/home.html": "<section>...</section>",
    "assets/css/style.css": ":root { ... }",
    "assets/js/main.js": "// optional"
  }
}
PROMPT;
    }

    /**
     * Build a ready-to-copy prompt for Free Copy-Paste Mode (ChatGPT / Gemini / Claude Web).
     */
    public static function copyPastePrompt(string $userIdea, string $targetMode = 'business', string $slug = 'ai-custom-theme'): string
    {
        $idea = trim($userIdea) !== ''
            ? trim($userIdea)
            : 'Design a modern, clean, mobile-friendly Malaysian business theme with warm minimal aesthetics.';

        return self::systemPrompt($targetMode)."\n\nUSER DESIGN BRIEF:\n- Desired Theme Slug: {$slug}\n- Website Concept: {$targetMode}\n- Design Request: {$idea}\n\nRespond with ONLY the JSON object.";
    }

    /**
     * Load existing theme files to include as context during iterative AI refinement.
     *
     * @return array<string, string>
     */
    public static function readThemeContextFiles(string $slug): array
    {
        $dir = ThemeManager::themesPath().'/'.$slug;
        if (! File::isDirectory($dir)) {
            return [];
        }

        $out = [];
        foreach (['theme.json', 'templates/layout.html', 'templates/home.html', 'assets/css/style.css', 'assets/js/main.js'] as $rel) {
            if (File::isFile($dir.'/'.$rel)) {
                $out[$rel] = (string) File::get($dir.'/'.$rel);
            }
        }

        return $out;
    }

    /**
     * Extract and normalize a theme JSON bundle from raw LLM output (handles markdown fences).
     *
     * @return array{ok: bool, slug?: string, name?: string, files?: array<string, string>, error?: string}
     */
    public static function parseBundleFromText(string $rawText): array
    {
        $text = trim($rawText);
        if ($text === '') {
            return ['ok' => false, 'error' => 'Empty AI response.'];
        }

        // Strip ```json ... ``` or ``` ... ``` markdown code fences if present
        if (preg_match('/```(?:json)?\s*(\{.*\})\s*```/s', $text, $m)) {
            $text = $m[1];
        } else {
            $firstBrace = strpos($text, '{');
            $lastBrace = strrpos($text, '}');
            if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
                $text = substr($text, $firstBrace, $lastBrace - $firstBrace + 1);
            }
        }

        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            return ['ok' => false, 'error' => 'Could not parse valid JSON from AI response ('.json_last_error_msg().').'];
        }

        $rawFiles = $decoded['files'] ?? null;
        if (! is_array($rawFiles) || $rawFiles === []) {
            return ['ok' => false, 'error' => 'JSON bundle must include a non-empty "files" object.'];
        }

        $normalizedFiles = [];
        foreach ($rawFiles as $path => $content) {
            if (! is_string($path)) {
                continue;
            }
            if ($path === 'theme.json' && is_array($content)) {
                $normalizedFiles[$path] = json_encode($content, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            } elseif (is_string($content)) {
                $normalizedFiles[$path] = $content;
            }
        }

        if ($normalizedFiles === []) {
            return ['ok' => false, 'error' => 'No valid text files found inside bundle "files".'];
        }

        return [
            'ok' => true,
            'slug' => is_string($decoded['slug'] ?? null) ? $decoded['slug'] : '',
            'name' => is_string($decoded['name'] ?? null) ? $decoded['name'] : '',
            'files' => $normalizedFiles,
        ];
    }
}
