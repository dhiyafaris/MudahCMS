<?php

namespace App\Support;

use RuntimeException;

/**
 * Pure-PHP Zero-Execution-Risk Template Engine for User Themes & Add-ons.
 *
 * Unlike Blade or WordPress PHP templates, templates rendered by this engine
 * CANNOT execute PHP code, call arbitrary functions, or access server internals.
 */
class SafeTemplateEngine
{
    private const MAX_DEPTH = 12;

    /** Loops inside loops multiply: past these a page is refused instead of running until PHP gives up. */
    private const MAX_LOOP_TURNS = 20_000;

    private const MAX_OUTPUT_BYTES = 8 * 1024 * 1024;

    /** Values and blocks worked out for one page, those that print nothing included. */
    private const MAX_STEPS = 300_000;

    /** Looking through this much template takes about as long as working out one value. */
    private const BYTES_PER_STEP = 300;

    private int $loopTurns = 0;

    private int $steps = 0;

    private int $outputBytes = 0;

    /** @var array<string, string> Add-ons already rendered for this template */
    private array $renderedAddons = [];

    /**
     * Settings a template may read via cms.setting(). Everything else (SMTP, Telegram,
     * security, admin path, AI keys) is private and returns the template's default.
     */
    private const PUBLIC_SETTING_KEYS = [
        'site_title', 'site_tagline', 'phone', 'whatsapp', 'email', 'address', 'footer_text',
    ];

    /** @var array<string, mixed> */
    private array $rootContext = [];

    /** @var callable(string): string|null */
    private $addonRenderer;

    /** @var callable(string): string|null */
    private $themeAssetResolver;

    /**
     * @param  callable(string): string|null  $addonRenderer
     * @param  callable(string): string|null  $themeAssetResolver
     */
    public function __construct(?callable $addonRenderer = null, ?callable $themeAssetResolver = null)
    {
        $this->addonRenderer = $addonRenderer;
        $this->themeAssetResolver = $themeAssetResolver;
    }

    /**
     * Validate template syntax before saving or activating a theme/add-on.
     *
     * @return list<string> List of syntax/security error messages (empty if valid)
     */
    public static function validateSyntax(string $template): array
    {
        $errors = [];

        if (preg_match('/<\?(php|=)?|<%/i', $template)) {
            $errors[] = 'PHP or server-side script tags (<?php, <?=, <%) are strictly forbidden in templates.';
        }

        // Verify balanced block tags ({{#if}}, {{#unless}}, {{#each}} ... {{/if}}, {{/unless}}, {{/each}})
        preg_match_all('/\{\{\s*(#if|#unless|#each|\/if|\/unless|\/each|else)\b([^}]*)\}\}/', $template, $matches, PREG_OFFSET_CAPTURE);

        $stack = [];
        foreach ($matches[1] as $idx => [$tag, $offset]) {
            $line = substr_count(substr($template, 0, $offset), "\n") + 1;

            if (str_starts_with($tag, '#')) {
                $expr = trim($matches[2][$idx][0]);
                if ($expr === '') {
                    $errors[] = "Line {$line}: Block tag '{{{{$tag}}}}' is missing a variable name.";
                }
                $stack[] = [substr($tag, 1), $line];
            } elseif ($tag === 'else') {
                if ($stack === []) {
                    $errors[] = "Line {$line}: Unexpected '{{else}}' outside of an open block.";
                }
            } elseif (str_starts_with($tag, '/')) {
                $closing = substr($tag, 1);
                if ($stack === []) {
                    $errors[] = "Line {$line}: Unexpected closing tag '{{{{/{$closing}}}}' with no matching opening tag.";
                } else {
                    [$opened, $openLine] = array_pop($stack);
                    if ($opened !== $closing) {
                        $errors[] = "Line {$line}: Mismatched closing tag '{{{{/{$closing}}}}' (expected '{{{{/{$opened}}}}' opened on line {$openLine}).";
                    }
                }
            }
        }

        foreach ($stack as [$opened, $openLine]) {
            $errors[] = "Line {$openLine}: Unclosed block tag '{{{{#{$opened}}}}' — missing '{{{{/{$opened}}}}'.";
        }

        return $errors;
    }

    /**
     * Render a declarative HTML template safely with the given context.
     *
     * @param  array<string, mixed>  $context
     */
    public function render(string $template, array $context = []): string
    {
        $syntaxErrors = self::validateSyntax($template);
        if ($syntaxErrors !== []) {
            throw new RuntimeException('Template syntax error: '.implode(' ', $syntaxErrors));
        }

        $this->rootContext = $context;
        $this->loopTurns = 0;
        $this->steps = 0;
        $this->outputBytes = 0;
        $this->renderedAddons = [];

        // Comments go once, before anything else: taken out again further in, what is left of one could form a new tag.
        $template = preg_replace('/\{\{!.*?\}\}/s', '', $template) ?? $template;

        return $this->renderSegment($template, $context, 0);
    }

    private function countSteps(int $steps): void
    {
        $this->steps += $steps;
        if ($this->steps > self::MAX_STEPS) {
            throw new RuntimeException('This template has too much to work out: loops inside loops grow very quickly.');
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function renderSegment(string $segment, array $context, int $depth): string
    {
        if ($depth > self::MAX_DEPTH) {
            throw new RuntimeException('Maximum template nesting depth exceeded.');
        }

        $this->countSteps(1 + intdiv(strlen($segment), self::BYTES_PER_STEP));

        // Process top-level block tags ({{#if}}, {{#unless}}, {{#each}}) sequentially
        $output = '';
        $cursor = 0;
        $length = strlen($segment);

        while ($cursor < $length) {
            if (! preg_match('/\{\{\s*#(if|unless|each)\s+([^}]+?)\s*\}\}/', $segment, $openMatch, PREG_OFFSET_CAPTURE, $cursor)) {
                $output .= $this->replaceExpressions(substr($segment, $cursor), $context);
                break;
            }

            $openPos = $openMatch[0][1];
            $openLen = strlen($openMatch[0][0]);
            $blockType = $openMatch[1][0];
            $blockExpr = trim($openMatch[2][0]);

            // Render text before this block
            if ($openPos > $cursor) {
                $output .= $this->replaceExpressions(substr($segment, $cursor, $openPos - $cursor), $context);
            }

            // Find matching closing tag and optional top-level {{else}}
            [$body, $elseBody, $afterClose] = $this->extractBlockParts($segment, $blockType, $openPos + $openLen);

            if ($blockType === 'if') {
                $val = $this->resolvePath($blockExpr, $context);
                $truthy = $this->isTruthy($val);
                $branch = $truthy ? $body : $elseBody;
                if ($branch !== '') {
                    $output .= $this->renderSegment($branch, $context, $depth + 1);
                }
            } elseif ($blockType === 'unless') {
                $val = $this->resolvePath($blockExpr, $context);
                $truthy = $this->isTruthy($val);
                $branch = ! $truthy ? $body : $elseBody;
                if ($branch !== '') {
                    $output .= $this->renderSegment($branch, $context, $depth + 1);
                }
            } elseif ($blockType === 'each') {
                $items = $this->resolvePath($blockExpr, $context);
                if (is_iterable($items)) {
                    $list = is_array($items) ? array_values($items) : iterator_to_array($items, false);
                } else {
                    $list = [];
                }

                if ($list === []) {
                    if ($elseBody !== '') {
                        $output .= $this->renderSegment($elseBody, $context, $depth + 1);
                    }
                } else {
                    $total = count($list);
                    foreach ($list as $idx => $item) {
                        if (++$this->loopTurns > self::MAX_LOOP_TURNS) {
                            throw new RuntimeException('Too many {{#each}} turns: loops inside loops grow very quickly.');
                        }
                        $loopContext = is_array($item) ? $item : ['this' => $item];
                        $loopContext['@index'] = $idx;
                        $loopContext['@number'] = $idx + 1;
                        $loopContext['@first'] = $idx === 0;
                        $loopContext['@last'] = $idx === ($total - 1);
                        // Keep root keys accessible unless shadowed by loop item
                        $merged = array_merge($this->rootContext, $context, $loopContext);
                        $output .= $this->renderSegment($body, $merged, $depth + 1);
                    }
                }
            }

            $cursor = $afterClose;
        }

        return $output;
    }

    /**
     * @return array{0: string, 1: string, 2: int} [body, elseBody, endOffset]
     */
    private function extractBlockParts(string $segment, string $blockType, int $startOffset): array
    {
        $pattern = '/\{\{\s*(#(?:if|unless|each)\b[^}]*|\/(?:if|unless|each)|else)\s*\}\}/';
        $found = (int) preg_match_all($pattern, $segment, $matches, PREG_OFFSET_CAPTURE, $startOffset);
        // Reading a tag takes about a tenth of the time it takes to work out a value.
        $this->countSteps(1 + intdiv($found, 10) + intdiv(strlen($segment) - $startOffset, self::BYTES_PER_STEP));

        $nesting = 0;
        $elsePos = null;
        $elseLen = 0;

        foreach ($matches[1] as $idx => [$token, $tokenOffset]) {
            $fullMatchOffset = $matches[0][$idx][1];
            $fullMatchLen = strlen($matches[0][$idx][0]);
            $trimmed = trim($token);

            if (str_starts_with($trimmed, '#')) {
                $nesting++;
            } elseif ($trimmed === 'else' && $nesting === 0 && $elsePos === null) {
                $elsePos = $fullMatchOffset;
                $elseLen = $fullMatchLen;
            } elseif (str_starts_with($trimmed, '/')) {
                if ($nesting === 0 && substr($trimmed, 1) === $blockType) {
                    if ($elsePos !== null) {
                        $body = substr($segment, $startOffset, $elsePos - $startOffset);
                        $elseBody = substr($segment, $elsePos + $elseLen, $fullMatchOffset - ($elsePos + $elseLen));
                    } else {
                        $body = substr($segment, $startOffset, $fullMatchOffset - $startOffset);
                        $elseBody = '';
                    }

                    return [$body, $elseBody, $fullMatchOffset + $fullMatchLen];
                }
                $nesting--;
            }
        }

        throw new RuntimeException("Unclosed block '{{{{#{$blockType}}}}'.");
    }

    /**
     * Replace {{{ raw }}} and {{ escaped }} expressions in a single left-to-right pass.
     *
     * Substituted values are never scanned again, so user content that contains
     * "{{" or "}}" is output literally instead of being evaluated as template code.
     *
     * @param  array<string, mixed>  $context
     */
    private function replaceExpressions(string $text, array $context): string
    {
        $out = preg_replace_callback(
            '/\{\{\{\s*(.+?)\s*\}\}\}|\{\{\s*(.+?)\s*\}\}/s',
            function (array $m) use ($context): string {
                $this->countSteps(1);
                $isRaw = $m[1] !== null;

                return $this->evaluateExpression($isRaw ? $m[1] : $m[2], $context, $isRaw);
            },
            $text,
            flags: PREG_UNMATCHED_AS_NULL
        ) ?? $text;

        $this->outputBytes += strlen($out);
        if ($this->outputBytes > self::MAX_OUTPUT_BYTES) {
            throw new RuntimeException('The page made by this template is too large.');
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function evaluateExpression(string $expr, array $context, bool $raw): string
    {
        $expr = trim($expr);

        // Allowlisted helper calls: helper_name('arg1', 'arg2', ...)
        if (preg_match('/^([a-zA-Z0-9_.]+)\s*\((.*)\)$/s', $expr, $m)) {
            $helper = $m[1];
            $args = $this->parseHelperArgs($m[2]);

            return $this->runHelper($helper, $args, $raw);
        }

        $value = $this->resolvePath($expr, $context);

        if ($value === null || is_array($value) || is_object($value)) {
            return '';
        }

        $str = (string) $value;

        return $raw ? $str : e($str);
    }

    /**
     * @return list<string>
     */
    private function parseHelperArgs(string $rawArgs): array
    {
        if (trim($rawArgs) === '') {
            return [];
        }

        $args = [];
        preg_match_all("/'((?:\\\\'|[^'])*)'|\"((?:\\\\\"|[^\"])*)\"/", $rawArgs, $matches, PREG_SET_ORDER);

        foreach ($matches as $match) {
            if ($match[1] !== '' || (isset($match[0][0]) && $match[0][0] === "'")) {
                $args[] = str_replace("\\'", "'", $match[1]);
            } else {
                $args[] = str_replace('\\"', '"', $match[2] ?? '');
            }
        }

        return $args;
    }

    /**
     * Execute strictly allowlisted CMS template helpers.
     *
     * @param  list<string>  $args
     */
    private function runHelper(string $helper, array $args, bool $raw): string
    {
        return match ($helper) {
            'cms.text' => e(Cms::text($args[0] ?? '', $args[1] ?? '')),

            'cms.richtext' => (string) Cms::richtext($args[0] ?? '', $args[1] ?? ''),

            'cms.image' => e($this->resolveCmsImage($args[0] ?? '', $args[1] ?? '')),

            'cms.attr' => '', // the old click-to-edit hook; kept so older themes still render

            'cms.setting' => e(in_array($args[0] ?? '', self::PUBLIC_SETTING_KEYS, true)
                ? (string) Cms::setting($args[0], $args[1] ?? '')
                : ($args[1] ?? '')),

            'theme_asset' => e($this->resolveThemeAsset($args[0] ?? '')),

            'addon' => $this->renderedAddons[$args[0] ?? ''] ??= $this->addonRenderer ? (string) ($this->addonRenderer)($args[0] ?? '') : '',

            'lang' => e((string) __($args[0] ?? '')),

            'route' => e($this->resolveSafeRoute($args[0] ?? '')),

            default => '',
        };
    }

    private function resolveCmsImage(string $key, string $default): string
    {
        $fallback = $default;
        if ($fallback !== '' && ! str_starts_with($fallback, '/') && ! preg_match('#^https?://#i', $fallback)) {
            $fallback = $this->resolveThemeAsset($fallback);
        }

        return Cms::image($key, $fallback);
    }

    private function resolveThemeAsset(string $path): string
    {
        if ($this->themeAssetResolver) {
            return (string) ($this->themeAssetResolver)($path);
        }

        return Cms::themeAsset($path);
    }

    private function resolveSafeRoute(string $name): string
    {
        return match ($name) {
            'home' => route('home'),
            'news.index' => Cms::blogUrl(),
            'admin.dashboard' => route('admin.dashboard'),
            'login' => route('login'),
            default => '#',
        };
    }

    /**
     * Resolve dot-notation variable paths against local or root context.
     *
     * @param  array<string, mixed>  $context
     */
    private function resolvePath(string $path, array $context): mixed
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }

        $value = $this->lookupDot($path, $context);
        if ($value === null && $context !== $this->rootContext) {
            $value = $this->lookupDot($path, $this->rootContext);
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function lookupDot(string $path, array $data): mixed
    {
        if (array_key_exists($path, $data)) {
            return $data[$path];
        }

        $segments = explode('.', $path);
        $current = $data;

        foreach ($segments as $segment) {
            if (is_array($current) && array_key_exists($segment, $current)) {
                $current = $current[$segment];
            } else {
                return null;
            }
        }

        return $current;
    }

    private function isTruthy(mixed $value): bool
    {
        if (is_array($value)) {
            return count($value) > 0;
        }

        return ! empty($value);
    }
}
