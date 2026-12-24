<?php

namespace App\Support\Ai;

use App\Support\ExtensionSecurityScanner;
use Illuminate\Support\Str;

/**
 * Authoritative specification, prompt builder, and tolerant parser for AI-generated
 * Zero-PHP & Zero-JS Mudah CMS Add-ons (addon.json, template.html, style.css).
 */
class AiAddonSpec
{
    public static function systemPrompt(string $slot = 'shortcode', string $author = 'Custom Studio'): string
    {
        $cleanAuthor = trim(preg_replace('/[\r\n"]+/', ' ', $author) ?? '') ?: 'Custom Studio';
        $safeSlot = in_array($slot, ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS, true) ? $slot : 'shortcode';

        return <<<PROMPT
You are an expert UI designer and frontend engineer creating a Zero-PHP, Zero-JS Sandboxed Add-on for Mudah CMS.

STRICT SECURITY & SANDBOX RULES (violating ANY rule causes automatic rejection):
1. ZERO PHP anywhere (never output <?php, <?=, or .php files).
2. ZERO JAVASCRIPT anywhere (NO <script> tags, NO inline onclick/onload/onmouseover attributes, NO javascript: URLs, NO .js files). Use pure HTML + CSS only (native <details>/<summary>, CSS :hover/:checked, semantic HTML).
3. ONLY output these 3 files:
   - addon.json (valid JSON with "name", "version", "author": "{$cleanAuthor}", "description", "slots": ["{$safeSlot}"], and "settings": { key: { "label", "type": "text|textarea|color|url|toggle|repeater", "default" } })
   - template.html (pure semantic HTML using SafeTemplateEngine variables: {{ config.* }}, {{ site.title }}, {{ site.phone }}, {{ site.whatsapp }}, {{ site.whatsapp_url }}, {{ site.email }}, {{#if ...}}...{{/if}}, {{#each lists.*}}...{{/each}})
     Use {{ values }} only as text or inside a quoted attribute value, never in a tag or attribute name.
   - style.css (pure CSS — NO @import, NO expression(), NO javascript:, NO behavior:)
4. VISUAL READABILITY & ACCESSIBILITY:
   - Guarantee WCAG AA contrast (>= 4.5:1) between text and background.
   - The add-on appears on light AND dark themes: whenever you set a background on a box or input, set its text color on the same rule (e.g. background: #ffffff; color: #0f172a). Never rely on the page's text color.
   - Scope ALL CSS classes uniquely using the add-on slug prefix (e.g. .addon-my-slug) so you never break the host theme.
   - Mobile responsive out of the box.
   - Do NOT use Unicode emojis; use clean minimal inline stroke SVGs (<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">...) if an icon is helpful.
5. Every {{#if ...}}, {{#unless ...}}, and {{#each ...}} block MUST be properly closed with {{/if}}, {{/unless}}, {{/each}}.

REQUIRED OUTPUT FORMAT — wrap inside ONE markdown code block using exact file markers:
```
=== ADDON_SLUG: my-addon ===
=== FILE: addon.json ===
{ ...valid JSON... }
=== FILE: template.html ===
<section class="addon-my-addon">...</section>
=== FILE: style.css ===
.addon-my-addon { ... }
```
PROMPT;
    }

    public static function copyPastePrompt(string $userIdea = '', string $slot = 'shortcode', string $slug = 'ai-custom-addon', string $author = 'Custom Studio'): string
    {
        $idea = trim($userIdea) !== ''
            ? trim($userIdea)
            : 'Build a clean Business Operating Hours & Location card with a subtle open-hours badge and WhatsApp quick link.';
        $cleanSlug = Str::slug($slug) ?: 'ai-custom-addon';
        $cleanAuthor = trim(preg_replace('/[\r\n"]+/', ' ', $author) ?? '') ?: 'Custom Studio';
        $safeSlot = in_array($slot, ExtensionSecurityScanner::ALLOWED_ADDON_SLOTS, true) ? $slot : 'shortcode';

        return self::systemPrompt($safeSlot, $cleanAuthor)
            ."\n\nADD-ON REQUEST:\n"
            ."- Add-on slug: {$cleanSlug}\n"
            ."- Add-on author: {$cleanAuthor}\n"
            ."- Placement slot: {$safeSlot}\n"
            ."- Brief: {$idea}\n\n"
            .'Output ONLY the === FILE: ... === block inside ONE fenced code block now.';
    }

    /**
     * Extract an add-on bundle from AI output (supports === FILE: ... === markers OR JSON).
     *
     * @return array{ok: bool, slug?: string, files?: array<string, string>, error?: string}
     */
    public static function parseBundleFromText(string $raw): array
    {
        $text = trim($raw);
        if ($text === '') {
            return ['ok' => false, 'error' => 'AI response was empty.'];
        }

        // Unwrap outer fenced code block if present
        if (preg_match('/^```[a-zA-Z0-9_-]*\s*\R(.*)\R```\s*$/s', $text, $m)) {
            $text = trim($m[1]);
        }

        // 1. Prefer === FILE: ... === marker format
        if (preg_match('/===\s*FILE:\s*([a-zA-Z0-9_.-]+)\s*===/i', $text)) {
            $slug = '';
            if (preg_match('/===\s*ADDON_SLUG:\s*([a-zA-Z0-9_-]+)\s*===/i', $text, $sm)) {
                $slug = Str::slug($sm[1]);
            }

            preg_match_all('/===\s*FILE:\s*([a-zA-Z0-9_.-]+)\s*===\s*\R(.*?)(?=\R===\s*(?:FILE:|ADDON_SLUG:|END)|\z)/is', $text, $matches, PREG_SET_ORDER);

            $files = [];
            foreach ($matches as $match) {
                $path = trim($match[1]);
                $content = trim($match[2]);
                // Strip accidental inner markdown fences around individual files
                if (preg_match('/^```[a-zA-Z0-9_-]*\s*\R(.*)\R```$/s', $content, $fm)) {
                    $content = trim($fm[1]);
                }
                if ($path !== '' && $content !== '') {
                    $files[$path] = $content."\n";
                }
            }

            if ($files !== []) {
                return [
                    'ok' => true,
                    'slug' => $slug,
                    'files' => $files,
                ];
            }
        }

        // 2. Fallback: JSON object with "files" map
        $decoded = json_decode($text, true);
        if (! is_array($decoded)) {
            $start = strpos($text, '{');
            $end = strrpos($text, '}');
            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($text, $start, $end - $start + 1), true);
            }
        }

        $fileMap = null;
        if (is_array($decoded) && is_array($decoded['files'] ?? null)) {
            $fileMap = $decoded['files'];
        } elseif (is_array($decoded) && (isset($decoded['addon.json']) || isset($decoded['template.html']))) {
            $fileMap = array_intersect_key($decoded, array_flip(['addon.json', 'template.html', 'style.css']));
        }

        if (! is_array($fileMap)) {
            return ['ok' => false, 'error' => 'Could not parse valid === FILE: ... === markers or JSON add-on bundle from AI response.'];
        }

        $files = [];
        foreach ($fileMap as $path => $val) {
            if (! is_string($path)) {
                continue;
            }
            if (is_array($val) && $path === 'addon.json') {
                $files[$path] = json_encode($val, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n";
            } elseif (is_string($val)) {
                $files[$path] = $val;
            }
        }

        if ($files === []) {
            return ['ok' => false, 'error' => 'Parsed add-on bundle contains no valid files.'];
        }

        return [
            'ok' => true,
            'slug' => is_string($decoded['slug'] ?? null) ? Str::slug($decoded['slug']) : '',
            'files' => $files,
        ];
    }
}
