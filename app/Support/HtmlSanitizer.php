<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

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

    /**
     * Allowlist for rendered add-on output (Zero-JS sandbox): layout, text, media, same-site
     * forms and simple icon SVGs. Attributes in ADDON_GLOBAL_ATTRS are allowed on every tag.
     *
     * @var array<string, list<string>>
     */
    private const ADDON_TAGS = [
        'section' => [], 'div' => [], 'span' => [], 'p' => [], 'br' => [], 'hr' => [],
        'header' => [], 'footer' => [], 'nav' => [], 'article' => [], 'aside' => [], 'address' => [],
        'h1' => [], 'h2' => [], 'h3' => [], 'h4' => [], 'h5' => [], 'h6' => [],
        'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'small' => [], 'mark' => [],
        'abbr' => [], 'code' => [], 'pre' => [], 'blockquote' => [], 'time' => ['datetime'],
        'ul' => [], 'ol' => [], 'li' => [], 'dl' => [], 'dt' => [], 'dd' => [],
        'figure' => [], 'figcaption' => [], 'details' => ['open'], 'summary' => [],
        'table' => [], 'thead' => [], 'tbody' => [], 'tfoot' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
        'a' => ['href', 'target', 'rel'],
        'img' => ['src', 'alt', 'width', 'height', 'loading'],
        'form' => ['method', 'action'],
        'fieldset' => [], 'legend' => [], 'label' => ['for'],
        'input' => ['type', 'name', 'value', 'placeholder', 'required', 'checked', 'disabled', 'readonly', 'min', 'max', 'step', 'minlength', 'maxlength', 'pattern', 'autocomplete', 'inputmode'],
        'textarea' => ['name', 'rows', 'cols', 'placeholder', 'required', 'disabled', 'readonly', 'minlength', 'maxlength', 'autocomplete'],
        'select' => ['name', 'required', 'multiple', 'disabled', 'autocomplete'],
        'option' => ['value', 'selected', 'disabled'],
        'optgroup' => ['label'],
        'button' => ['type', 'name', 'value', 'disabled'],
        'svg' => ['viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'xmlns'],
        'g' => ['fill', 'stroke', 'stroke-width', 'transform'],
        'path' => ['d', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'fill-rule', 'clip-rule'],
        'circle' => ['cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width'],
        'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width'],
        'line' => ['x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap'],
        'polyline' => ['points', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin'],
        'polygon' => ['points', 'fill', 'stroke', 'stroke-width'],
    ];

    private const ADDON_GLOBAL_ATTRS = ['class', 'id', 'style', 'title', 'role', 'hidden', 'tabindex', 'dir', 'lang'];

    /** Removed with everything inside: active content, and tags that change the page around them. */
    private const ADDON_DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'noscript', 'template',
        'meta', 'base', 'link', 'title', 'math', 'animate', 'animatemotion', 'animatetransform', 'set',
        'foreignobject', 'use', 'image', 'video', 'audio', 'source', 'portal',
    ];

    private const INPUT_TYPES = ['text', 'email', 'tel', 'number', 'url', 'date', 'time', 'datetime-local', 'month', 'week', 'search', 'hidden', 'checkbox', 'radio', 'range', 'color', 'submit', 'reset', 'button'];

    public static function sanitize(?string $html): string
    {
        return self::run($html, fn (DOMNode $root) => self::cleanNode($root));
    }

    /**
     * Final pass over rendered add-on HTML: whatever the template or its settings produced,
     * only allowlisted tags and attributes survive, and links / forms stay safe.
     */
    public static function sanitizeAddonHtml(?string $html): string
    {
        return self::run($html, fn (DOMNode $root) => self::cleanAddonNode($root));
    }

    /** @param  callable(DOMNode): void  $clean */
    private static function run(?string $html, callable $clean): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        $html = self::withoutPageTags($html);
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

        // A closing </div> too many ends the wrapper early: what comes after it belongs to the text too.
        for ($node = $root; $node !== null; $node = $node->parentNode) {
            while ($node->nextSibling) {
                $root->appendChild($node->nextSibling);
            }
        }

        $clean($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $dom->saveHTML($child);
        }

        return trim($output);
    }

    /**
     * Pasted <html> and <body> tags, and a comment that is never closed, would hide the text after them.
     * The tags inside stay, so nothing a writer typed gets lost.
     */
    private static function withoutPageTags(string $html): string
    {
        $html = preg_replace('/<(?:!doctype|\/?(?:html|body))(?=[\s\/>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*+>/i', '', $html) ?? $html;
        // Closed comments go first, read from the start: Word and email templates put text between two of them.
        $html = preg_replace('/<!---?>|<!--.*?-->/s', '', $html) ?? $html;
        $lastClose = strrpos($html, '-->');
        $open = $lastClose === false ? 0 : $lastClose + 3;

        return substr($html, 0, $open).str_replace('<!--', ' ', substr($html, $open));
    }

    public static function sanitizePlainText(?string $text): string
    {
        if ($text === null) {
            return '';
        }

        return trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) ?? '');
    }

    /**
     * What a visitor typed in a form, kept as typed ("under <RM500", line breaks). It is not safe HTML:
     * always escape it when shown. Only control characters and broken text encoding are removed.
     */
    public static function visitorText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", mb_scrub($text, 'UTF-8'));

        return trim(preg_replace('/[\x00-\x08\x0B-\x1F\x7F]/', '', $text) ?? '');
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
            // Comments and the like are never shown, and old servers and browsers disagree on where one ends.
            if (! $child instanceof DOMElement && ! $child instanceof DOMText) {
                $node->removeChild($child);

                continue;
            }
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
        return self::sanitizeLinkUrl($href) === $href;
    }

    private static function cleanAddonNode(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if (! $child instanceof DOMElement) {
                if (! $child instanceof DOMText) {
                    $node->removeChild($child);
                }

                continue;
            }

            $tag = strtolower($child->localName ?: $child->tagName);
            if (in_array($tag, self::ADDON_DROP_WITH_CONTENT, true)) {
                $node->removeChild($child);

                continue;
            }

            self::cleanAddonNode($child);

            if (! array_key_exists($tag, self::ADDON_TAGS)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }

            $allowed = array_merge(self::ADDON_TAGS[$tag], self::ADDON_GLOBAL_ATTRS);
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                $value = trim($attr->value);
                $keep = (in_array($name, $allowed, true) || str_starts_with($name, 'aria-'))
                    && self::addonAttrIsSafe($tag, $name, $value);
                if (! $keep) {
                    $child->removeAttribute($attr->name);
                }
            }

            if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                $child->setAttribute('rel', 'noopener noreferrer');
            }
        }
    }

    private static function addonAttrIsSafe(string $tag, string $name, string $value): bool
    {
        return match ($name) {
            'href' => self::isSafeHref($value),
            'src' => self::sanitizeImageUrl($value) !== '',
            'action' => self::isSameSiteUrl($value),
            'target' => in_array($value, ['_blank', '_self'], true),
            'method' => in_array(strtolower($value), ['get', 'post'], true),
            'type' => $tag === 'input' ? in_array(strtolower($value), self::INPUT_TYPES, true) : in_array(strtolower($value), ['submit', 'button', 'reset'], true),
            'style' => self::isHarmlessStyle($value),
            default => true, // every other allowlisted attribute is inert text
        };
    }

    /** Inline styles may set looks, but never load anything or use escapes to hide a keyword. */
    private static function isHarmlessStyle(string $style): bool
    {
        return ! preg_match('/url\s*\(|expression|javascript|@import|behavior|-moz-binding|\\\\|<|image-set/i', $style);
    }

    /** Form targets must stay on this site: a relative /path or this site's own host. */
    public static function isSameSiteUrl(string $url): bool
    {
        $safe = self::sanitizeLinkUrl($url);
        if ($safe === '' || $safe !== $url) {
            return false;
        }
        if (str_starts_with($safe, '/') || str_starts_with($safe, '#')) {
            return true;
        }

        $host = parse_url($safe, PHP_URL_HOST);
        $own = array_filter([parse_url((string) config('app.url'), PHP_URL_HOST), request()?->getHost()]);

        return is_string($host) && preg_match('#^https?://#i', $safe) && in_array(strtolower($host), array_map('strtolower', $own), true);
    }
}
