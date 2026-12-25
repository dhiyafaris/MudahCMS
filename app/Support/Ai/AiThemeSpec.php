<?php

namespace App\Support\Ai;

use App\Support\ExtensionSlug;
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
                'ALLOWED_PATHS' => ['theme.json', 'templates/*.html', 'assets/css/*.css'],
                'ZERO_JS' => 'AI themes contain no JavaScript: no .js files, <script> tags, on* event handlers or javascript: URLs. Use CSS for interactivity (e.g. :hover, details/summary, :target).',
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
                'where_values_go' => 'As text or inside a quoted attribute value, never in a tag or attribute name.',
                'raw_trusted_html' => '{{{ slot.content }}}',
                'conditionals' => '{{#if var}} ... {{else}} ... {{/if}} and {{#unless var}} ... {{/unless}}',
                'loops' => '{{#each items}} ... {{else}} ... {{/each}} (supports @index, @number, @first, @last)',
                'helpers' => [
                    "theme_asset('css/style.css')" => 'Resolves URL to public/theme-assets/<slug>/...',
                    "cms.text('key', 'Default text')" => 'Plain text (quoted string args only)',
                    "{{{ cms.richtext('key', '<p>Default</p>') }}}" => 'Sanitized HTML',
                    "cms.image('key', '/theme-assets/starter/images/hero-placeholder.svg')" => 'Image URL',
                    "{{{ addon('contact-form') }}}" => 'Renders an enabled Zero-PHP Add-on',
                    "lang('cms.front.home')" => 'Localized UI label',
                ],
            ],
            'context_variables' => [
                'common' => ['locale', 'year', 'site_mode', 'can_edit', 'is_home', 'is_news', 'meta_title', 'meta_description', 'site.{title,initial,tagline,logo,footer_text,phone,phone_href,whatsapp,whatsapp_url,email,address,socials}', 'nav_pages[].{title,slug,url,is_active}', 'routes.{home,news,admin}'],
                'business' => ['latest_posts[].{title,url,excerpt,featured_image,published_date,initial}'],
                'landing' => ['Use cms.text/richtext/image/attr + {{{ addon(\'contact-form\') }}}'],
                'link-in-bio' => ['bio_links[].{title,subtitle,url,icon,is_highlight,is_outline}'],
                'gallery' => ['gallery_items[].{title,category,image_url,caption}', 'gallery_categories[].{name}'],
                'ecommerce' => ['products[].{id,name,category,price_sen,price_formatted,compare_price_formatted,image_url,short_description,is_available,is_low_stock,is_out_of_stock}', 'product_categories[].{name}', 'shop.{currency,checkout_url,csrf_token,payment_methods}'],
                'blog' => ['featured_post', 'other_blog_posts', 'post_categories[].{name,url,is_active}', 'selected_category', 'search_query'],
            ],
            // Links: use routes.*, nav_pages[].url and the url fields above; never hard-code "/paths".
            // routes.news is empty while the blog is switched off, and shop is empty while the
            // shop is off: wrap their links in {{#if routes.news}} / {{#if shop.checkout_url}}.
            'link_rules' => 'Never hard-code site paths such as "/contact": use routes.home, routes.news, nav_pages[].url and the url fields. routes.news is empty when the blog is off and shop is empty when the shop is off, so wrap those links in {{#if routes.news}} or {{#if shop.checkout_url}}.',
            // Add-ons (like the contact form) draw their own boxes inside the theme.
            'color_rules' => 'Set background and text color together on every rule that changes either one, so text stays readable. Dark themes must still keep add-on boxes readable: never force all text light with a broad selector such as "* { color: #fff }".',
            // The site-mode lists above are for templates/home.html only. Every other template gets
            // the common variables plus only its own page's variables below.
            'page_variables' => [
                'templates/home.html' => 'common + the active site mode\'s list in context_variables (home only)',
                'templates/posts-index.html' => ['posts[].{title,url,excerpt,featured_image,published_date,author_name,category,initial}', 'pagination (HTML, output with {{{ pagination }}})', 'post_categories[].{name,url,is_active}', 'selected_category', 'search_query'],
                'templates/post-show.html' => ['post.{title,body,excerpt,featured_image,published_date,author_name,category,is_published,edit_url} (output the article with {{{ post.body }}})', 'related_posts[].{title,url,excerpt,featured_image,published_date,initial}'],
                'templates/page-show.html' => ['page.{title,body,featured_image,is_published,edit_url} (output the page with {{{ page.body }}})'],
            ],
            'bundle_json_schema' => [
                'slug' => 'lowercase-kebab-slug',
                'name' => 'Human Readable Theme Name',
                'description' => 'Short description of the design',
                'files' => [
                    'theme.json' => 'JSON object (or string) with name, version, author, description, tokens (key => {label, type, css_var, default}), and presets (key => {label, tokens})',
                    'templates/layout.html' => 'Full HTML5 document containing all 5 {{{ slot.* }}} tags and optional {{#if show_header}} / {{#if show_footer}} wrappers',
                    'templates/home.html' => 'Main homepage template using Zero-PHP tags',
                    'templates/posts-index.html' => 'Blog list page: loop {{#each posts}}, never the homepage-only lists (see page_variables)',
                    'templates/post-show.html' => 'Single article page: {{{ post.body }}} (see page_variables)',
                    'templates/page-show.html' => 'Single page: {{{ page.body }}} (see page_variables)',
                    'assets/css/style.css' => 'Complete responsive CSS using CSS variables declared in theme.json tokens',
                ],
            ],
        ];
    }

    /**
     * Build the strict System Prompt for any LLM generating or refining a Mudah CMS Zero-PHP Theme (API / JSON mode).
     */
    public static function systemPrompt(string $targetMode = 'business', string $author = ''): string
    {
        $specJson = json_encode(self::toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $cleanAuthor = trim(preg_replace('/[\r\n"]+/', ' ', $author) ?? '') ?: 'Custom Studio';

        return <<<PROMPT
You are an expert web designer building a production-ready, responsive Zero-PHP theme for Mudah CMS (target website concept: "{$targetMode}").

STRICT RULES:
1. Return ONLY a single valid JSON object wrapped inside a ```json fenced code block — no prose before or after.
2. Properly JSON-escape every double quote (\") and newline (\n) inside HTML/CSS string values. You may return "theme.json" as a nested JSON object.
3. ZERO PHP: Never include <?php, <?=, <%, Blade directives (@if, @foreach, @csrf), or .php files.
4. All template helpers like cms.text('key', 'Default') MUST use single-quoted or double-quoted literal string arguments (never pass unquoted variable paths inside helper parentheses).
5. templates/layout.html MUST include:
   - <link rel="stylesheet" href="{{ theme_asset('css/style.css') }}">
   - {{{ slot.head }}} inside <head>
   - {{{ slot.body_start }}} at top of <body>
   - Wrap <header class="site-header">...</header> in {{#if show_header}}...{{/if}}
   - {{{ slot.content }}} inside <main>
   - {{{ slot.footer_top }}} before <footer>
   - Wrap <footer class="site-footer">...</footer> in {{#if show_footer}}...{{/if}}
   - {{{ slot.body_end }}} right before </body>
6. theme.json MUST declare "name", "version", "author" ("{$cleanAuthor}"), "description", "tokens" (including --theme-accent, --theme-bg, --theme-tint, --theme-text), and "presets" (at least 2 presets).
7. HIGH-CONTRAST READABILITY (WCAG AA >= 4.5:1): Ensure every heading, body paragraph, link, button, and card is crisp and easily readable against both --theme-bg and --theme-tint. Never pair light text on a light background or dark text on a dark background. Use clean minimal inline SVGs instead of emojis.
8. Every {{#if}}, {{#unless}}, and {{#each}} tag MUST have an exact matching {{/if}}, {{/unless}}, or {{/each}} closing tag. Use {{ values }} only as text or inside a quoted attribute value, never in a tag or attribute name.
9. Each template only receives the variables listed for it in "page_variables". The site-mode lists (latest_posts, other_blog_posts, products, ...) exist on templates/home.html only: the blog list page must loop {{#each posts}}, the article page must output {{{ post.body }}}, and a page must output {{{ page.body }}}.

OFFICIAL SPEC:
{$specJson}

OUTPUT FORMAT (STRICT JSON INSIDE ```json CODE BLOCK):
```json
{
  "slug": "my-custom-theme",
  "name": "My Custom Theme",
  "description": "Short summary",
  "files": {
    "theme.json": {
      "name": "My Custom Theme",
      "version": "1.0.0",
      "author": "{$cleanAuthor}",
      "description": "Short summary",
      "tokens": {
        "accent_color": { "label": "Accent Color", "type": "color", "css_var": "--theme-accent", "default": "#2563eb" },
        "bg_color": { "label": "Background", "type": "color", "css_var": "--theme-bg", "default": "#ffffff" },
        "tint_color": { "label": "Tinted Section Surface", "type": "color", "css_var": "--theme-tint", "default": "#f8fafc" },
        "text_color": { "label": "Text Color", "type": "color", "css_var": "--theme-text", "default": "#0f172a" }
      },
      "presets": {
        "default": { "label": "Default", "tokens": { "accent_color": "#2563eb", "bg_color": "#ffffff", "tint_color": "#f8fafc", "text_color": "#0f172a" } }
      }
    },
    "templates/layout.html": "<!DOCTYPE html>...",
    "templates/home.html": "<section>...</section>",
    "assets/css/style.css": ":root { --theme-accent: #2563eb; --theme-bg: #ffffff; --theme-tint: #f8fafc; --theme-text: #0f172a; }"
  }
}
```
PROMPT;
    }

    /**
     * Build a rock-solid, copy-paste-safe prompt for ChatGPT / Gemini / Claude Web.
     * Uses a single ```text fenced multi-file bundle (=== FILE: ... ===) so AI never needs
     * to double-escape HTML/CSS quotes inside JSON and chat UIs never strip closing HTML tags.
     */
    public static function copyPastePrompt(string $userIdea, string $targetMode = 'business', string $slug = 'ai-custom-theme', string $author = ''): string
    {
        $cleanSlug = preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim($slug))) ?: 'ai-custom-theme';
        $cleanSlug = trim($cleanSlug, '-') ?: 'ai-custom-theme';
        $cleanAuthor = trim(preg_replace('/[\r\n"]+/', ' ', $author) ?? '') ?: 'Custom Studio';

        $idea = trim($userIdea) !== ''
            ? trim($userIdea)
            : 'Design a modern, clean, mobile-friendly Malaysian business theme with warm minimal aesthetics.';

        return <<<PROMPT
You are an expert web designer creating a production-ready, responsive Zero-PHP theme for Mudah CMS.

DESIGN BRIEF:
- Theme Slug: {$cleanSlug}
- Theme Author: {$cleanAuthor}
- Design Request: {$idea}

STRICT SANDBOX & DESIGN RULES (MUST FOLLOW):
1. ZERO PHP: Never output <?php, <?=, <%, Blade directives (@if, @foreach, @csrf), or .php files.
2. HIGH-CONTRAST READABILITY (WCAG AA >= 4.5:1):
   - Every heading, paragraph, link, button, and card MUST be crisp and clearly readable.
   - NEVER pair light text with a light background or dark text with a dark background.
   - Always define ALL 4 core CSS tokens in both `theme.json` AND `:root` of `assets/css/style.css`:
     * `--theme-bg` (main page background)
     * `--theme-tint` (alternate/tinted section & card surface — MUST match the light/dark polarity of `--theme-bg`!)
     * `--theme-text` (high-contrast main text color against BOTH `--theme-bg` and `--theme-tint`)
     * `--theme-accent` (primary button & highlight color)
   - Mudah CMS Visual Page Builder sections automatically inherit `--theme-bg`, `--theme-tint`, `--theme-text`, and `--theme-accent`.
3. KEEP IT COMPACT (~160–200 LINES TOTAL):
   - Write clean, concise code so the ENTIRE bundle finishes inside ONE message without getting cut off before `=== END_THEME ===`.
   - Only generate `theme.json`, `templates/layout.html`, `templates/home.html` (short fallback), and `assets/css/style.css`. NO JavaScript at all (no .js files, <script>, onclick=, javascript: links); a mobile menu can use <details><summary>.
   - Do NOT generate `posts-index.html`, `post-show.html`, or `page-show.html` (Mudah CMS provides them automatically).
4. Templates use Handlebars-style syntax ONLY (`{{ var }}`, `{{{ slot.content }}}`, `{{#if}}...{{/if}}`, `{{#each}}...{{/each}}`). Every opening block tag MUST have a matching closing tag. Use quoted string args for helpers like `{{ theme_asset('css/style.css') }}` and `{{ lang('cms.front.home') }}`.
5. `templates/layout.html` MUST include:
   - `<link rel="stylesheet" href="{{ theme_asset('css/style.css') }}">`
   - `{{{ slot.head }}}` in `<head>`, `{{{ slot.body_start }}}` after `<body>`, `<main>{{{ slot.content }}}</main>`, `{{{ slot.footer_top }}}` before footer, `{{{ slot.body_end }}}` before `</body>`.
   - Wrap header in `{{#if show_header}}<header class="site-header">...</header>{{/if}}` and footer in `{{#if show_footer}}<footer class="site-footer">...</footer>{{/if}}`.
   - Do NOT put an Admin login link in the public footer. Use minimal inline SVGs instead of emojis.

CRITICAL OUTPUT FORMAT:
Wrap your ENTIRE response inside ONE single ```text fenced code block using `=== FILE: path ===` markers and finish with `=== END_THEME ===`. Do NOT add prose before or after.

```text
=== THEME_SLUG: {$cleanSlug} ===
=== FILE: theme.json ===
{
  "name": "Theme Display Name",
  "version": "1.0.0",
  "author": "{$cleanAuthor}",
  "description": "Short summary",
  "tokens": {
    "accent_color": { "label": "Accent Color", "type": "color", "css_var": "--theme-accent", "default": "#2563eb" },
    "bg_color": { "label": "Background", "type": "color", "css_var": "--theme-bg", "default": "#ffffff" },
    "tint_color": { "label": "Section Tint", "type": "color", "css_var": "--theme-tint", "default": "#f8fafc" },
    "text_color": { "label": "Text Color", "type": "color", "css_var": "--theme-text", "default": "#0f172a" }
  },
  "presets": {
    "default": { "label": "Default", "tokens": { "accent_color": "#2563eb", "bg_color": "#ffffff", "tint_color": "#f8fafc", "text_color": "#0f172a" } },
    "dark": { "label": "Midnight", "tokens": { "accent_color": "#38bdf8", "bg_color": "#0b1120", "tint_color": "#111c33", "text_color": "#f8fafc" } }
  }
}
=== FILE: templates/layout.html ===
<!DOCTYPE html>
<html lang="{{ locale }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{{#if meta_title}}{{ meta_title }}{{else}}{{ site.title }}{{/if}}</title>
  <link rel="stylesheet" href="{{ theme_asset('css/style.css') }}">
  {{{ slot.head }}}
</head>
<body>
  {{{ slot.body_start }}}
  {{#if show_header}}<header class="site-header">...</header>{{/if}}
  <main>{{{ slot.content }}}</main>
  {{{ slot.footer_top }}}
  {{#if show_footer}}<footer class="site-footer">...</footer>{{/if}}
  {{{ slot.body_end }}}
</body>
</html>
=== FILE: templates/home.html ===
<section>...</section>
=== FILE: assets/css/style.css ===
:root { --theme-accent: #2563eb; --theme-bg: #ffffff; --theme-tint: #f8fafc; --theme-text: #0f172a; }
/* Clean, compact, high-contrast responsive styles */
=== END_THEME ===
```
PROMPT;
    }

    /**
     * Load existing theme files to include as context during iterative AI refinement.
     *
     * @return array<string, string>
     */
    public static function readThemeContextFiles(string $slug): array
    {
        $dir = ExtensionSlug::directory(ThemeManager::themesPath(), $slug);
        if ($dir === null || ! File::isDirectory($dir)) {
            return [];
        }

        $out = [];
        foreach (['theme.json', 'templates/layout.html', 'templates/home.html', 'assets/css/style.css'] as $rel) {
            if (File::isFile($dir.'/'.$rel)) {
                $content = (string) File::get($dir.'/'.$rel);
                // AI themes may not contain JavaScript. Leave the existing theme's <script> tags
                // out of the context, or the AI copies them and its theme is rejected.
                if (str_ends_with($rel, '.html')) {
                    $content = (string) preg_replace('#[ \t]*<script\b[^>]*>.*?</script>\s*#is', '', $content);
                }
                $out[$rel] = $content;
            }
        }

        return $out;
    }

    /**
     * Extract and normalize a theme bundle from raw LLM output.
     * Supports BOTH:
     * 1. Clean multi-file delimited format (=== FILE: path === ... === END_THEME ===)
     * 2. Standard JSON bundles (raw or wrapped in ```json fences, with resilient cleanup)
     *
     * @return array{ok: bool, slug?: string, name?: string, files?: array<string, string>, error?: string}
     */
    public static function parseBundleFromText(string $rawText): array
    {
        // Strip UTF-8 BOM & normalize line endings
        $text = preg_replace('/^\xEF\xBB\xBF/', '', $rawText) ?? $rawText;
        $text = str_replace(["\r\n", "\r"], "\n", trim($text));

        if ($text === '') {
            return ['ok' => false, 'error' => 'Empty AI response.'];
        }

        // 1. Try clean multi-file delimited format (=== FILE: path ===)
        if (preg_match('/^===\s*FILE:\s*.+?\s*===/m', $text)) {
            return self::parseDelimitedBundle($text);
        }

        // 2. Try standard JSON extraction (check fenced blocks first, then outer braces)
        $candidates = [];

        if (preg_match_all('/```(?:json)?\s*\n?(\{.*?\})\s*```/s', $text, $matches)) {
            foreach ($matches[1] as $block) {
                $candidates[] = trim($block);
            }
        }

        $firstBrace = strpos($text, '{');
        $lastBrace = strrpos($text, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $candidates[] = substr($text, $firstBrace, $lastBrace - $firstBrace + 1);
        }

        $lastJsonError = 'Syntax error';
        $decoded = null;

        foreach ($candidates as $candidate) {
            $decoded = self::tryDecodeJsonLenient($candidate, $lastJsonError);
            if (is_array($decoded) && isset($decoded['files']) && is_array($decoded['files'])) {
                break;
            }
            $decoded = null;
        }

        if (! is_array($decoded)) {
            // Detect common copy-paste Markdown corruption (unescaped quotes inside HTML/theme.json or auto-linked URLs)
            $looksMarkdownCorrupted = str_contains($text, '"files"')
                && (preg_match('/\[https?:\/\/[^\]]+\]\(https?:\/\/[^)]+\)/', $text)
                    || preg_match('/"theme\.json"\s*:\s*"\{\s*(?:\\\\n|\n)\s*"name"/', $text)
                    || preg_match('/<html\s+lang="\{\{/', $text));

            if ($looksMarkdownCorrupted) {
                return [
                    'ok' => false,
                    'error' => 'The pasted AI output was altered by chat Markdown (quotes/HTML tags were unescaped or stripped). Click "Copy Code" inside the AI code box, or re-copy the updated Mudah CMS prompt above which uses the === FILE: ... === format (no JSON escaping required).',
                ];
            }

            return [
                'ok' => false,
                'error' => 'Could not parse valid theme bundle from AI response ('.$lastJsonError.'). Tip: Use the updated Copy Prompt above (=== FILE: ... === format) or click the "Copy code" button on the AI code block.',
            ];
        }

        return self::normalizeDecodedBundle($decoded);
    }

    /**
     * Parse the copy-paste-safe === FILE: path === multi-file bundle format.
     *
     * @return array{ok: bool, slug?: string, name?: string, files?: array<string, string>, error?: string}
     */
    private static function parseDelimitedBundle(string $text): array
    {
        // Strip outer ```text / ``` fence if the entire bundle is inside one code fence
        $inner = $text;
        if (preg_match('/^```[a-zA-Z0-9_-]*\s*\n(.*?)\n```\s*$/s', $inner, $m)) {
            $inner = $m[1];
        }

        $hasEndMarker = (bool) preg_match('/^===\s*END_THEME\s*===/m', $inner);

        // Remove trailing === END_THEME === marker and anything after it
        $inner = preg_replace('/^===\s*END_THEME\s*===.*$/ms', '', $inner) ?? $inner;

        $slug = '';
        if (preg_match('/^===\s*THEME_SLUG:\s*([a-zA-Z0-9_-]+)\s*===/m', $inner, $sm)) {
            $slug = trim($sm[1]);
        }

        $parts = preg_split('/^===\s*FILE:\s*([^\r\n=]+?)\s*===\s*$/m', $inner, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (! is_array($parts) || count($parts) < 3) {
            return ['ok' => false, 'error' => 'No === FILE: ... === sections found in AI response.'];
        }

        $files = [];
        for ($i = 1; $i < count($parts); $i += 2) {
            $path = trim($parts[$i]);
            $body = (string) ($parts[$i + 1] ?? '');

            // Strip optional per-file markdown fences (in case AI wrapped each file individually)
            $body = trim($body);
            if (preg_match('/^```[a-zA-Z0-9_-]*\s*\n(.*?)\n```$/s', $body, $fm)) {
                $body = $fm[1];
            }

            // Strip accidental trailing ``` if outer fence wasn't matched at start
            $body = preg_replace('/\n```\s*$/', '', $body) ?? $body;

            if ($path !== '' && trim($body) !== '') {
                $files[$path] = rtrim($body)."\n";
            }
        }

        if ($files === []) {
            return ['ok' => false, 'error' => 'No valid files found inside === FILE: ... === sections.'];
        }

        // Detect truncated AI chat output (e.g. cut off mid-layout before CSS / === END_THEME ===)
        if (! $hasEndMarker) {
            $layoutIncomplete = isset($files['templates/layout.html']) && ! str_contains(strtolower($files['templates/layout.html']), '</html>');
            if ($layoutIncomplete || ! isset($files['assets/css/style.css'])) {
                return [
                    'ok' => false,
                    'error' => 'The AI output was cut off mid-way (incomplete response — missing === END_THEME ===). Ask your AI to "continue" or "regenerate more concisely in one complete block".',
                ];
            }
        }

        $name = '';
        if (isset($files['theme.json'])) {
            $manifestErr = '';
            $manifest = self::tryDecodeJsonLenient($files['theme.json'], $manifestErr);
            if (is_array($manifest)) {
                $name = is_string($manifest['name'] ?? null) ? $manifest['name'] : '';
                $files['theme.json'] = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            }
        }

        return [
            'ok' => true,
            'slug' => $slug,
            'name' => $name,
            'files' => $files,
        ];
    }

    /**
     * Try strict json_decode first, then repair common LLM JSON quirks
     * (trailing commas, unescaped raw newlines/tabs inside JSON strings).
     *
     * @return array<string, mixed>|null
     */
    private static function tryDecodeJsonLenient(string $json, string &$lastError): ?array
    {
        $decoded = json_decode($json, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $lastError = json_last_error_msg();

        // Repair 1: remove trailing commas before } or ]
        $repaired = preg_replace('/,\s*([}\]])/', '$1', $json) ?? $json;

        // Repair 2: escape literal newlines & tabs inside JSON string literals
        $repaired = self::escapeControlCharsInJsonStrings($repaired);

        $decoded = json_decode($repaired, true);
        if (is_array($decoded)) {
            return $decoded;
        }
        $lastError = json_last_error_msg();

        return null;
    }

    private static function escapeControlCharsInJsonStrings(string $json): string
    {
        $out = '';
        $inString = false;
        $escaped = false;
        $len = strlen($json);

        for ($i = 0; $i < $len; $i++) {
            $ch = $json[$i];
            if ($inString) {
                if ($escaped) {
                    $out .= $ch;
                    $escaped = false;
                } elseif ($ch === '\\') {
                    $out .= $ch;
                    $escaped = true;
                } elseif ($ch === '"') {
                    $out .= $ch;
                    $inString = false;
                } elseif ($ch === "\n") {
                    $out .= '\\n';
                } elseif ($ch === "\r") {
                    $out .= '\\r';
                } elseif ($ch === "\t") {
                    $out .= '\\t';
                } else {
                    $out .= $ch;
                }
            } else {
                if ($ch === '"') {
                    $inString = true;
                }
                $out .= $ch;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $decoded
     * @return array{ok: bool, slug?: string, name?: string, files?: array<string, string>, error?: string}
     */
    private static function normalizeDecodedBundle(array $decoded): array
    {
        $rawFiles = $decoded['files'] ?? null;
        if (! is_array($rawFiles) || $rawFiles === []) {
            return ['ok' => false, 'error' => 'Bundle must include a non-empty "files" object.'];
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
