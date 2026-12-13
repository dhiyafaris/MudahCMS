<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * Allowed HTML tags for rich content (Blog posts, Custom Pages, Inline RichText).
     *
     * @var array<string, list<string>>
     */
    private const ALLOWED_TAGS = [
        'p' => ['class', 'style'],
        'br' => [],
        'strong' => [],
        'b' => [],
        'em' => [],
        'i' => [],
        'u' => [],
        's' => [],
        'del' => [],
        'mark' => ['style'],
        'h2' => ['class', 'style'],
        'h3' => ['class', 'style'],
        'h4' => ['class', 'style'],
        'ul' => ['class', 'style'],
        'ol' => ['class', 'style'],
        'li' => ['style'],
        'blockquote' => ['class', 'style'],
        'hr' => [],
        'a' => ['href', 'title', 'target', 'rel'],
        'img' => ['src', 'alt', 'title', 'class'],
        'figure' => ['class', 'style'],
        'figcaption' => ['style'],
        'pre' => ['class'],
        'code' => ['class'],
        'span' => ['class', 'style'],
        'div' => ['class', 'style'],
        'table' => ['class', 'style'],
        'thead' => [],
        'tbody' => [],
        'tr' => [],
        'th' => ['style', 'colspan', 'rowspan'],
        'td' => ['style', 'colspan', 'rowspan'],
    ];

    private const DROP_WITH_CONTENT = [
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'form',
        'input',
        'textarea',
        'button',
    ];

    public static function sanitize(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $previous = libxml_use_internal_errors(true);

        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__cms_root__">'.$html.'</div></body></html>';
        $dom->loadHTML('<?xml encoding="UTF-8">'.$wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__cms_root__');
        if (! $root) {
            return e(strip_tags($html));
        }

        self::cleanNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    public static function sanitizePlainText(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '');
    }

    /**
     * Allowlist for link targets (href / redirects): #anchors, same-site /paths,
     * http(s), mailto: and tel:. Anything else, including javascript: hidden behind
     * tabs or control characters and protocol-relative //host or /\host, returns ''.
     */
    public static function sanitizeLinkUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '';
        }

        $url = preg_replace('/["\'<>]/', '', $url) ?? '';

        if (str_starts_with($url, '#')) {
            return $url;
        }
        if (str_starts_with($url, '/')) {
            // "//host" and "/\host" (any backslash) would leave the site.
            return str_starts_with($url, '//') || str_contains($url, '\\') ? '' : $url;
        }
        if (preg_match('#^https?://[^\s/\\\\?\#]#i', $url) || preg_match('/^(mailto|tel):\S/i', $url)) {
            return $url;
        }

        return '';
    }

    public static function sanitizeImageUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            return '';
        }

        if (str_starts_with($url, '/')) {
            // "//host" and "/\host" (any backslash) would leave the site.
            return str_starts_with($url, '//') || str_contains($url, '\\') ? '' : $url;
        }

        if (preg_match('#^https?://#i', $url)) {
            return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
        }

        return '';
    }

    private static function cleanNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $node->removeChild($child);
                    continue;
                }

                self::cleanNode($child);

                if (! array_key_exists($tag, self::ALLOWED_TAGS)) {
                    // Unwrap disallowed tag while keeping safe text/children
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                $allowedAttrs = self::ALLOWED_TAGS[$tag];
                $attrsToRemove = [];

                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->name);
                    if (! in_array($attrName, $allowedAttrs, true)) {
                        $attrsToRemove[] = $attr->name;
                        continue;
                    }

                    $value = trim($attr->value);

                    if ($attrName === 'href' && ! self::isSafeHref($value)) {
                        $attrsToRemove[] = $attr->name;
                    }

                    if ($attrName === 'src' && self::sanitizeImageUrl($value) === '') {
                        $attrsToRemove[] = $attr->name;
                    }

                    if ($attrName === 'target' && ! in_array($value, ['_blank', '_self'], true)) {
                        $attrsToRemove[] = $attr->name;
                    }

                    if ($attrName === 'style') {
                        $safeStyles = [];
                        if (preg_match('/(?:^|;)\s*text-align\s*:\s*(left|center|right|justify)\b/i', $value, $m)) {
                            $safeStyles[] = 'text-align: '.strtolower($m[1]);
                        }
                        if (preg_match('/(?:^|;)\s*color\s*:\s*(#[0-9a-f]{3,6}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\))/i', $value, $m)) {
                            $safeStyles[] = 'color: '.strtolower($m[1]);
                        }
                        if (preg_match('/(?:^|;)\s*background-color\s*:\s*(#[0-9a-f]{3,6}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\))/i', $value, $m)) {
                            $safeStyles[] = 'background-color: '.strtolower($m[1]);
                        }
                        if ($safeStyles !== []) {
                            $child->setAttribute('style', implode('; ', $safeStyles).';');
                        } else {
                            $attrsToRemove[] = $attr->name;
                        }
                    }
                }

                foreach ($attrsToRemove as $attrName) {
                    $child->removeAttribute($attrName);
                }

                if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }
            }
        }
    }

    private static function isSafeHref(string $href): bool
    {
        if ($href === '' || str_starts_with($href, '#') || (str_starts_with($href, '/') && ! str_starts_with($href, '//'))) {
            return true;
        }

        return (bool) preg_match('#^(https?|mailto|tel):#i', $href);
    }
}
