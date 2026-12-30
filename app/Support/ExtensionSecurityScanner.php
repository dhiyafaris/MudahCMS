<?php

namespace App\Support;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Security & Health Scanner for User-Created Themes and Add-ons.
 *
 * Enforces the Zero-PHP Sandbox boundary:
 * - Themes: Pure HTML templates + theme.json + CSS + optional safe assets/JS. Zero PHP!
 * - Add-ons: Strictly Declarative HTML + addon.json + CSS. Zero PHP AND Zero JS!
 */
class ExtensionSecurityScanner
{
    public const MAX_ZIP_FILES = 120;

    public const MAX_ZIP_UNCOMPRESSED_BYTES = 15 * 1024 * 1024; // 15 MB

    public const REQUIRED_THEME_TEMPLATES = [
        'templates/layout.html',
        'templates/home.html',
        'templates/posts-index.html',
        'templates/post-show.html',
        'templates/page-show.html',
    ];

    public const ALLOWED_ADDON_SLOTS = [
        'head_end',
        'body_start',
        'body_end',
        'footer_top',
        'shortcode',
    ];

    private const THEME_ALLOWED_EXTENSIONS = [
        'json', 'html', 'css', 'js',
        'png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'ico',
        'woff', 'woff2', 'txt', 'md',
    ];

    private const ADDON_ALLOWED_EXTENSIONS = [
        'json', 'html', 'css', 'txt', 'md',
    ];

    private const FORBIDDEN_EXTENSIONS = [
        'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8',
        'htaccess', 'htpasswd', 'sh', 'bash', 'bat', 'cmd', 'exe', 'dll',
        'cgi', 'pl', 'py', 'rb', 'jsp', 'asp', 'aspx', 'env', 'sqlite',
    ];

    /** @var array<string, array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}> */
    private static array $scanMemo = [];

    /**
     * Validate an entire Theme directory before activation or installation.
     *
     * @return array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}
     */
    public static function validateThemeDirectory(string $dir): array
    {
        return self::rememberScan('theme', $dir, fn () => self::scanThemeDirectory($dir));
    }

    /**
     * Validate an entire Add-on directory (Zero-PHP AND Zero-JS).
     *
     * @return array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}
     */
    public static function validateAddonDirectory(string $dir): array
    {
        return self::rememberScan('addon', $dir, fn () => self::scanAddonDirectory($dir));
    }

    /**
     * One page load lists themes and add-ons many times. A directory is scanned once per request and
     * scanned again as soon as any file in it changes: the key holds a hash of every file's contents.
     *
     * @param  callable(): array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}  $scan
     * @return array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}
     */
    private static function rememberScan(string $kind, string $dir, callable $scan): array
    {
        $fingerprint = self::directoryFingerprint($dir);
        if ($fingerprint === null) {
            return $scan();
        }

        if (count(self::$scanMemo) > 200) {
            self::$scanMemo = [];
        }

        return self::$scanMemo[$kind.'|'.$dir.'|'.$fingerprint] ??= $scan();
    }

    private static function directoryFingerprint(string $dir): ?string
    {
        if (! is_dir($dir)) {
            return null;
        }

        $parts = [];
        $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($items as $item) {
            $path = $item->getPathname();
            // Links and unreadable files make the scan fail anyway: never reuse a result for them.
            if ($item->isLink() || ! $item->isFile() || ($hash = @hash_file('xxh128', $path)) === false) {
                return null;
            }
            $parts[] = $path.':'.$hash;
        }
        sort($parts);

        return hash('xxh128', implode("\n", $parts));
    }

    /**
     * Every page reads these files, so a list where text belongs (npm's "author": {"name": ...}) must
     * not reach them. Returns the manifest without such values, and what was wrong.
     *
     * @param  array<string, mixed>  $manifest
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private static function cleanManifest(string $kind, array $manifest): array
    {
        $errors = [];
        $keep = function (array &$from, string $path, array $keys, bool $wantsList = false) use (&$errors, $kind): void {
            foreach ($keys as $key) {
                if (isset($from[$key]) && is_array($from[$key]) !== $wantsList) {
                    unset($from[$key]);
                    $errors[] = "{$kind}.json: \"{$path}{$key}\" must be ".($wantsList ? 'an object or list.' : 'plain text.');
                }
            }
        };

        $keep($manifest, '', ['name', 'slug', 'version', 'author', 'description']);
        $keep($manifest, '', [$kind === 'theme' ? 'tokens' : 'settings'], true);
        if (is_array($manifest['form'] ?? null)) {
            $keep($manifest['form'], 'form.', ['fields'], true);
        }

        if ($kind === 'addon') {
            $slots = $manifest['slots'] ?? null;
            $manifest['slots'] = is_array($slots)
                ? array_values(array_filter($slots, fn ($slot) => in_array($slot, self::ALLOWED_ADDON_SLOTS, true)))
                : [];
            if (! is_array($slots) || $slots === []) {
                $errors[] = 'addon.json must declare at least one allowed slot (e.g. "shortcode", "body_start", "body_end").';
            } elseif (count($slots) !== count($manifest['slots'])) {
                $errors[] = 'addon.json: "slots" may only list '.implode(', ', self::ALLOWED_ADDON_SLOTS).'.';
            }
        }

        $textIn = $kind === 'theme'
            ? ['tokens' => ['label', 'type', 'css_var', 'default'], 'presets' => ['label', 'name']]
            : ['settings' => ['label', 'type', 'default'], 'form.fields' => ['label', 'type', 'placeholder', 'max', 'required']];
        foreach ($textIn as $path => $keys) {
            $entries = Arr::get($manifest, $path);
            if (! is_array($entries)) {
                continue;
            }
            foreach ($entries as $name => $entry) {
                if (is_array($entry)) {
                    $keep($entries[$name], "{$path}.{$name}.", $keys);
                    // Lists whose every value must be text: a form field's choices, a preset's layout.
                    foreach (['form.fields' => 'options', 'presets' => 'design'] as $listPath => $list) {
                        if ($path === $listPath && is_array($entry[$list] ?? null)) {
                            $keep($entries[$name][$list], "{$path}.{$name}.{$list}.", array_keys($entry[$list]));
                        }
                    }
                }
            }
            Arr::set($manifest, $path, $entries);
        }

        return [$manifest, $errors];
    }

    /**
     * @return array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}
     */
    private static function scanThemeDirectory(string $dir): array
    {
        $errors = [];
        $manifest = null;

        if (! File::isDirectory($dir)) {
            return ['valid' => false, 'errors' => ['Theme directory does not exist.'], 'manifest' => null];
        }

        // 1. Validate theme.json
        $manifestPath = $dir.'/theme.json';
        if (! File::isFile($manifestPath)) {
            $errors[] = 'Missing required theme.json manifest file.';
        } else {
            $decoded = json_decode((string) File::get($manifestPath), true);
            if (! is_array($decoded)) {
                $errors[] = 'theme.json contains invalid JSON.';
            } else {
                $manifest = self::cleanManifest('theme', $decoded)[0];
                if (empty($decoded['name']) || ! is_string($decoded['name'])) {
                    $errors[] = 'theme.json must declare a string "name".';
                }
                if (empty($decoded['version']) || ! is_string($decoded['version'])) {
                    $errors[] = 'theme.json must declare a string "version".';
                }
            }
        }

        // 2. Check required templates
        foreach (self::REQUIRED_THEME_TEMPLATES as $reqTemplate) {
            if (! File::isFile($dir.'/'.$reqTemplate)) {
                $errors[] = "Missing required template file: {$reqTemplate}";
            }
        }

        // 3. Scan every file inside the theme folder
        $errors = array_merge($errors, self::scanAllFiles($dir, 'theme'));

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'manifest' => $manifest,
        ];
    }

    /**
     * @return array{valid: bool, errors: list<string>, manifest: ?array<string, mixed>}
     */
    private static function scanAddonDirectory(string $dir): array
    {
        $errors = [];
        $manifest = null;

        if (! File::isDirectory($dir)) {
            return ['valid' => false, 'errors' => ['Add-on directory does not exist.'], 'manifest' => null];
        }

        $manifestPath = $dir.'/addon.json';
        if (! File::isFile($manifestPath)) {
            $errors[] = 'Missing required addon.json manifest file.';
        } else {
            $decoded = json_decode((string) File::get($manifestPath), true);
            if (! is_array($decoded)) {
                $errors[] = 'addon.json contains invalid JSON.';
            } else {
                $manifest = self::cleanManifest('addon', $decoded)[0];
                if (empty($decoded['name']) || ! is_string($decoded['name'])) {
                    $errors[] = 'addon.json must declare a string "name".';
                }
                if (empty($decoded['version']) || ! is_string($decoded['version'])) {
                    $errors[] = 'addon.json must declare a string "version".';
                }
            }
        }

        if (! File::isFile($dir.'/template.html')) {
            $errors[] = 'Missing required template.html file.';
        }

        $errors = array_merge($errors, self::scanAllFiles($dir, 'addon'));

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'manifest' => $manifest,
        ];
    }

    /**
     * Validate a single file being edited inside Studio before writing to disk.
     *
     * @return list<string>
     */
    public static function validateSingleFile(string $kind, string $relativePath, string $content): array
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');

        if (str_contains($relativePath, '..') || str_starts_with($relativePath, '.')) {
            return ['Invalid or unsafe file path.'];
        }

        if ($problem = self::fileNameProblem($relativePath, $kind)) {
            return [$problem];
        }

        $ext = strtolower(pathinfo($relativePath, PATHINFO_EXTENSION));

        if ($kind === 'theme' && $ext === 'js' && ! str_starts_with($relativePath, 'assets/')) {
            return ['JavaScript files in a theme are only permitted inside the assets/ directory.'];
        }

        return self::scanFileContents($kind, $relativePath, $ext, $content);
    }

    /** Also double extensions like evil.php.jpg, which some servers run as PHP. */
    public static function isScriptName(string $filename): bool
    {
        return preg_match('/\.(php\d?|phtml|phar)(\.|$)/i', $filename) === 1;
    }

    /**
     * Why a file name is not allowed in a theme/add-on (hidden file, PHP double extension,
     * banned or unknown extension), or null. Shared by the ZIP listing and the folder scan.
     */
    private static function fileNameProblem(string $relative, string $kind): ?string
    {
        $filename = basename($relative);
        if (str_starts_with($filename, '.')) {
            return "Hidden file is not allowed: {$relative}";
        }
        if (self::isScriptName($filename)) {
            return "Forbidden executable/PHP filename detected: {$relative}";
        }
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowed = $kind === 'addon' ? self::ADDON_ALLOWED_EXTENSIONS : self::THEME_ALLOWED_EXTENSIONS;
        if (in_array($ext, self::FORBIDDEN_EXTENSIONS, true) || ! in_array($ext, $allowed, true)) {
            return "File '{$relative}' has disallowed extension '.{$ext}' for a {$kind}.";
        }

        return null;
    }

    /**
     * Safely extract and validate an uploaded Theme or Add-on ZIP archive into quarantine.
     *
     * @return array{valid: bool, errors: list<string>, slug: ?string, staging_dir: ?string, manifest: ?array<string, mixed>}
     */
    public static function stageAndValidateZip(string $zipPath, string $kind): array
    {
        if (! class_exists(ZipArchive::class)) {
            return ['valid' => false, 'errors' => ['PHP ZipArchive extension is not available.'], 'slug' => null, 'staging_dir' => null, 'manifest' => null];
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath) !== true) {
            return ['valid' => false, 'errors' => ['Could not open uploaded ZIP archive.'], 'slug' => null, 'staging_dir' => null, 'manifest' => null];
        }

        $numFiles = $zip->numFiles;
        if ($numFiles === 0 || $numFiles > self::MAX_ZIP_FILES) {
            $zip->close();

            return ['valid' => false, 'errors' => ['ZIP archive must contain between 1 and '.self::MAX_ZIP_FILES.' files.'], 'slug' => null, 'staging_dir' => null, 'manifest' => null];
        }

        // Detect optional single top-level directory inside ZIP
        $entries = [];
        $nameErrors = [];
        $totalSize = 0;
        $topDirs = [];

        for ($i = 0; $i < $numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if (! is_array($stat)) {
                continue;
            }

            $name = str_replace('\\', '/', $stat['name']);

            // Skip macOS metadata folders
            if (str_starts_with($name, '__MACOSX/') || str_contains($name, '/.DS_Store') || $name === '.DS_Store') {
                continue;
            }

            if (str_contains($name, '..') || str_starts_with($name, '/')) {
                $zip->close();

                return ['valid' => false, 'errors' => ["Unsafe path detected in ZIP: {$name}"], 'slug' => null, 'staging_dir' => null, 'manifest' => null];
            }

            $totalSize += (int) ($stat['size'] ?? 0);
            if ($totalSize > self::MAX_ZIP_UNCOMPRESSED_BYTES) {
                $zip->close();

                return ['valid' => false, 'errors' => ['ZIP archive exceeds maximum uncompressed size limit (15 MB).'], 'slug' => null, 'staging_dir' => null, 'manifest' => null];
            }

            $parts = explode('/', trim($name, '/'));
            if ($parts[0] !== '') {
                $topDirs[$parts[0]] = true;
            }

            // Refuse banned files from the ZIP's file list, before anything is written to disk,
            // so a PHP shell never lands on the server even for a moment.
            if (! str_ends_with($name, '/') && ($problem = self::fileNameProblem($name, $kind))) {
                $nameErrors[] = $problem;
            }

            $entries[] = [$i, $name];
        }

        if ($nameErrors !== []) {
            $zip->close();

            return ['valid' => false, 'errors' => $nameErrors, 'slug' => null, 'staging_dir' => null, 'manifest' => null];
        }

        $stripPrefix = '';
        if (count($topDirs) === 1) {
            $onlyTop = array_key_first($topDirs);
            $hasManifestInside = false;
            $manifestFile = $kind === 'addon' ? 'addon.json' : 'theme.json';
            foreach ($entries as [, $name]) {
                if ($name === $onlyTop.'/'.$manifestFile) {
                    $hasManifestInside = true;
                    break;
                }
            }
            if ($hasManifestInside) {
                $stripPrefix = $onlyTop.'/';
            }
        }

        $stagingDir = storage_path('app/private/staging-'.$kind.'-'.uniqid('', true));
        File::makeDirectory($stagingDir, 0755, true);

        foreach ($entries as [$index, $name]) {
            $rel = $stripPrefix !== '' && str_starts_with($name, $stripPrefix)
                ? substr($name, strlen($stripPrefix))
                : $name;

            $rel = ltrim($rel, '/');
            if ($rel === '' || str_ends_with($rel, '/')) {
                continue;
            }

            $target = $stagingDir.'/'.$rel;
            File::ensureDirectoryExists(dirname($target));

            $stream = $zip->getStream($name);
            if ($stream === false) {
                continue;
            }
            file_put_contents($target, stream_get_contents($stream));
            fclose($stream);
        }

        $zip->close();

        $result = $kind === 'addon'
            ? self::validateAddonDirectory($stagingDir)
            : self::validateThemeDirectory($stagingDir);

        if (! $result['valid']) {
            File::deleteDirectory($stagingDir);

            return [
                'valid' => false,
                'errors' => $result['errors'],
                'slug' => null,
                'staging_dir' => null,
                'manifest' => null,
            ];
        }

        $rawSlug = (string) ($result['manifest']['slug'] ?? ($stripPrefix !== '' ? rtrim($stripPrefix, '/') : ($result['manifest']['name'] ?? 'custom')));
        $slug = ExtensionSlug::normalize($rawSlug);
        if ($slug === '' || in_array($slug, ['starter', 'core', 'admin'], true) || ($kind === 'theme' && ThemeManager::isBuiltIn($slug))) {
            $slug = ExtensionSlug::normalize(($slug ?: $kind).'-custom');
        }

        return [
            'valid' => true,
            'errors' => [],
            'slug' => $slug,
            'staging_dir' => $stagingDir,
            'manifest' => $result['manifest'],
        ];
    }

    /**
     * Add-on CSS printed into <head>. A stylesheet that hides anything dangerous (even behind
     * CSS escapes like "@\69mport" or "\6a avascript:") is dropped whole rather than patched.
     */
    public static function sanitizeCss(string $css): string
    {
        return self::cssDangers($css, true) === [] ? trim($css) : '';
    }

    /**
     * @return list<string>
     */
    public static function cssDangers(string $css, bool $strict): array
    {
        $css = str_replace(["\r\n", "\r", "\f"], "\n", $css); // as a browser does first
        // Undo CSS escapes (\69 or \i) and comments so a keyword can't be split or disguised.
        $uncommented = preg_replace('#/\*.*?\*/#s', '', $css);
        $plain = $uncommented === null ? null : preg_replace_callback(
            '/\\\\([0-9a-f]{1,6})\s?|\\\\(.)/i',
            fn (array $m) => isset($m[2]) && $m[2] !== '' ? $m[2] : mb_chr((int) hexdec($m[1]) ?: 0xFFFD),
            $uncommented
        );
        if ($plain === null) {
            return ['This CSS is too long or too unusual to check.'];
        }

        $dangers = [];
        // A browser ends the <style> block at "</style" even inside a comment, so look at the CSS as written too.
        if (preg_match('#</\s*style#i', $css) || preg_match('#</\s*style|<\s*/?\s*script#i', $plain)) {
            $dangers[] = 'HTML tags such as </style> are not permitted inside CSS.';
        }
        if (preg_match('/expression\s*\(|(java|vb)script\s*:|(?<![\w-])behavior\s*:|-moz-binding/i', $plain)) {
            $dangers[] = 'Unsafe CSS expression/javascript URL detected.';
        }
        if ($strict && (preg_match('/@import\b/i', $plain) || self::commentsHideImport($css))) {
            $dangers[] = 'External @import rules are not permitted in Add-on CSS.';
        }

        return $dangers;
    }

    /**
     * Whether "@import" sits in what only looks like a comment. In '@charset "/*";@import "x";' the
     * browser reads the first slash and star as text, so the import after it is real.
     */
    private static function commentsHideImport(string $css): bool
    {
        $decoded = preg_replace_callback('/\\\\([0-9a-f]{1,6})\s?/i', fn (array $m) => mb_chr((int) hexdec($m[1]) ?: 0xFFFD), $css) ?? '@import';
        if (! preg_match('/@import\b/i', str_replace('\\', '', $decoded))) {
            return false;
        }
        $pieces = preg_split('#/\*.*?(?:\*/|$)#s', $css) ?: [];
        array_pop($pieces); // what follows the last comment starts none
        $line = '';
        $brackets = 0;
        $hadBracket = false;
        foreach ($pieces as $piece) {
            $piece = (string) preg_replace('/\\\\./s', '', $piece);
            $hadBracket = $hadBracket || str_contains($piece, '(');
            $brackets += substr_count($piece, '(') - substr_count($piece, ')');
            $newline = strrpos($piece, "\n");
            $line = $newline === false ? $line.$piece : substr($piece, $newline + 1);
            // Quotes that open and close on one line are safe to skip, unless a bracket such as "url(" came first.
            $line = $hadBracket ? $line : (string) preg_replace('/"[^"]*"|\'[^\']*\'/', '', $line);
            // An escaped slash, an open quote or an open bracket: what follows may not be a comment.
            if (str_ends_with($piece, '\\') || strpbrk($line, '"\'') !== false || $brackets !== 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private static function scanAllFiles(string $dir, string $kind): array
    {
        $errors = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
        );

        $realBase = realpath($dir) ?: $dir;

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }

            $fullPath = $fileInfo->getRealPath();
            if (! $fullPath) {
                continue;
            }

            $relative = ltrim(str_replace('\\', '/', substr($fullPath, strlen($realBase))), '/');
            $filename = $fileInfo->getFilename();

            if ($problem = self::fileNameProblem($relative, $kind)) {
                $errors[] = $problem;

                continue;
            }

            $ext = strtolower($fileInfo->getExtension());

            if ($kind === 'theme' && $ext === 'js' && ! str_starts_with($relative, 'assets/')) {
                $errors[] = "Theme JS file '{$relative}' must be placed inside assets/.";

                continue;
            }

            if (in_array($ext, ['html', 'css', 'js', 'json', 'svg'], true)) {
                $content = (string) File::get($fullPath);
                $errors = array_merge($errors, self::scanFileContents($kind, $relative, $ext, $content));
            }
        }

        return $errors;
    }

    /** Limits for AI / API file bundles, so one request can't fill the disk. */
    private const MAX_TEMPLATE_BYTES = 500_000;

    private const MAX_TEMPLATE_TAGS = 5_000;

    /** More places than this to look at, in every combination, and the template is refused. */
    private const MAX_PATHS = 2_000_000;

    /** One comment, block tag, {{{ raw }}} or {{ value }}. Never right after another "{", which the engine would read as part of it. */
    private const TEMPLATE_TAG = '/(?<!\{)\{\{(?:!(?:(?!\{\{|\}\}).)*+|\s*#(?:if|unless|each)\s+[\w.@-]+\s*|\s*\/(?:if|unless|each)\s*|\s*else\s*|\{\s*(?!else\b)[\w@][^{}]*\}|\s*(?!else\b)[\w@][^{}]*)\}\}/s';

    /** Tags a theme may use but an add-on may not. */
    private const ADDON_ONLY_TAGS = ['meta', 'base', 'link', 'style', 'animate', 'set', 'foreignobject'];

    /** Bytes no UTF-8 text contains, so they can mark places in it. */
    private const VALUE = "\xFF";

    private const VALUE_END = "\xFE";

    private const PLAIN_SIGN = "\xFD";

    public const MAX_BUNDLE_FILES = 30;

    public const MAX_BUNDLE_FILE_BYTES = 200_000;

    public const MAX_BUNDLE_TOTAL_BYTES = 1_000_000;

    /**
     * @param  array<array-key, mixed>  $files
     * @return list<string>
     */
    public static function bundleSizeErrors(array $files): array
    {
        if (count($files) > self::MAX_BUNDLE_FILES) {
            return ['Bundle has too many files (max '.self::MAX_BUNDLE_FILES.').'];
        }

        $total = 0;
        foreach ($files as $path => $content) {
            $bytes = is_string($content) ? strlen($content) : 0;
            if ($bytes > self::MAX_BUNDLE_FILE_BYTES) {
                return ["{$path}: file is too large (max ".intdiv(self::MAX_BUNDLE_FILE_BYTES, 1000).' KB).'];
            }
            $total += $bytes;
        }

        return $total > self::MAX_BUNDLE_TOTAL_BYTES
            ? ['Bundle is too large (max '.intdiv(self::MAX_BUNDLE_TOTAL_BYTES, 1000).' KB in total).']
            : [];
    }

    /**
     * The Zero-JS rules for HTML: used for every add-on template and for every HTML file an AI
     * writes into a theme (AI bundles may never add JavaScript; uploaded theme ZIPs are trusted).
     * Add-ons may not reach outside their own box either: no redirect, base address or page styles.
     *
     * @return list<string>
     */
    public static function zeroJsErrors(string $relative, string $html, bool $isAddon = false): array
    {
        if (strlen($html) > self::MAX_TEMPLATE_BYTES) {
            return ["{$relative}: This template is larger than ".(self::MAX_TEMPLATE_BYTES / 1000).' KB, too large to check.'];
        }

        // Only tags written exactly as the engine reads them: anything it could read another way than the
        // checks below do is refused here, instead of being guessed at.
        $rest = preg_replace(self::TEMPLATE_TAG, ' ', $html, -1, $tags);
        if ($rest === null || str_contains($rest, '{{')) {
            return ["{$relative}: A {{ tag is not written correctly. Use {{ name }}, {{ helper('text') }}, {{#if name}}, {{else}}, {{/if}} or {{! comment }}, with no braces inside."];
        }
        if ($tags > self::MAX_TEMPLATE_TAGS) {
            return ["{$relative}: This template has more than ".self::MAX_TEMPLATE_TAGS.' {{ }} tags, too many to check.'];
        }

        // As the engine does: comments vanish before anything else is read.
        $source = preg_replace('/\{\{!.*?\}\}/s', '', $html) ?? $html;
        $errors = [];
        // Checked as written and as rendered: either one alone can be tricked.
        $html = $source."\n".self::zeroJsView($source);
        if (preg_match('/<\s*script\b/i', $html)) {
            $errors[] = "{$relative}: <script> tags are forbidden here (Zero-JS Sandbox).";
        }
        if (preg_match('/\bon[a-z]+\s*=/i', $html)) {
            $errors[] = "{$relative}: Inline JS event handlers (onclick, onload, etc.) are forbidden here.";
        }
        // Entities decoded and ASCII whitespace/control characters dropped, as browsers do inside URLs:
        // "jav&#x61;script&colon;" and "java&#10;script:" are both still javascript:.
        $decoded = preg_replace('/[\x00-\x20]+/', '', self::decodeEntities($html)) ?? '';
        if (preg_match('/(javascript|vbscript):/i', $decoded)) {
            $errors[] = "{$relative}: javascript:/vbscript: URLs are forbidden here.";
        }
        if (preg_match('/<\s*(iframe|frame|frameset|object|embed|applet|portal)\b/i', $html)) {
            $errors[] = "{$relative}: Embedded active frames (<iframe/frame/object/embed>) are forbidden here.";
        }
        if (preg_match('/http-equiv=["\']?(refresh|\{\{)/i', $decoded)) {
            $errors[] = "{$relative}: <meta http-equiv=\"refresh\"> is forbidden here: it sends visitors to another page.";
        }
        if ($isAddon && preg_match('/<\s*('.implode('|', self::ADDON_ONLY_TAGS).')\b/i', $html)) {
            $errors[] = "{$relative}: <meta>, <base>, <link>, <style> and SVG animation tags are not allowed in Add-ons (put styles in style.css).";
        }
        if ($errors === [] && str_contains($source, '{{')) {
            $page = self::possiblePage($source);
            $misplaced = $page === null ? 'block' : self::misplacedInTag($page);
            if ($misplaced === 'block') {
                $errors[] = "{$relative}: Every {{#if}}, {{#unless}} and {{#each}} needs its own closing tag, in the right order.";
            } elseif ($misplaced === 'value') {
                $errors[] = "{$relative}: A {{ value }} cannot be part of a tag or attribute name, and {{{ raw }}} or rich text cannot be inside a tag. Put it inside the quotes of an attribute, such as class=\"{{ value }}\".";
            } elseif ($misplaced === 'handler' || self::partsCanSpellScript($page, $isAddon)) {
                $errors[] = "{$relative}: The parts of an {{#if}}, {{#each}} or {{ value }} could join into a script, frame, redirect or event handler (Zero-JS Sandbox).";
            }
        }

        return $errors;
    }

    /**
     * Entities as the browser reads them, "&#115" without its semicolon included. A decoded quote, "<",
     * "=" or "&" is only a character there and never opens anything, so it gets a mark of its own.
     */
    private static function decodeEntities(string $html): string
    {
        return preg_replace_callback('/&(?:#(?:x([0-9a-f]+)|([0-9]+));?|[a-z][a-z0-9]*;)/i', function (array $m): string {
            $char = match (true) {
                ($m[2] ?? '') !== '' => (string) mb_chr((int) $m[2]),
                ($m[1] ?? '') !== '' => (string) mb_chr((int) hexdec($m[1])),
                default => html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            };

            return match (true) {
                $char === '' => self::PLAIN_SIGN,
                strlen($char) === 1 && ord($char) <= 32 => "\x01",
                default => strtr($char === $m[0] ? $char : str_replace('&', self::PLAIN_SIGN, $char), array_fill_keys(['<', '>', '"', "'", '=', '`'], self::PLAIN_SIGN)),
            };
        }, $html) ?? '';
    }

    /**
     * The template as one text plus every way the engine can move through it: blocks can be left out,
     * swapped for their {{else}} or repeated, and each {{ value }} can print nothing, its own fallback
     * text or something unknown. Null when it cannot be read.
     *
     * @return array{text: string, jumps: array<int, list<int>>, values: array<int, array{end: int, texts: list<int>, raw: bool}>}|null
     */
    private static function possiblePage(string $source): ?array
    {
        $parts = preg_split('/(\{\{\s*(?:#(?:if|unless|each)\b[^}]*|\/(?:if|unless|each)|else)\s*\}\})/', $source, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return null;
        }
        // A run of spaces says no more than one does, and is much slower to follow.
        $parts = preg_replace('/\s{2,}/', "\n", $parts);

        $text = '';
        $jumps = [];
        $values = [];
        $open = [];
        foreach ($parts as $i => $part) {
            $at = strlen($text);
            if ($i % 2 === 0) {
                // The same pattern as SafeTemplateEngine::replaceExpressions().
                $pieces = preg_split('/(\{\{\{\s*.+?\s*\}\}\}|\{\{\s*.+?\s*\}\})/s', $part, -1, PREG_SPLIT_DELIM_CAPTURE);
                if ($pieces === false) {
                    return null;
                }
                foreach ($pieces as $n => $piece) {
                    if ($n % 2 === 0) {
                        $text .= strtolower(self::decodeEntities($piece));

                        continue;
                    }
                    if (preg_match('/^\{+\s*cms\.attr\s*\([^)]*\)\s*\}+$/', $piece)) {
                        continue; // always prints nothing; older themes have it inside their tags
                    }
                    $start = strlen($text);
                    $text .= self::VALUE;
                    $texts = [];
                    $ends = [];
                    preg_match_all("/'((?:\\\\'|[^'])*)'|\"((?:\\\\\"|[^\"])*)\"/", $piece, $quoted, PREG_SET_ORDER);
                    foreach ($quoted as $q) {
                        $texts[] = strlen($text);
                        // Printed escaped, so these signs cannot open or close anything.
                        $text .= strtolower(strtr(stripslashes($q[1] !== '' ? $q[1] : ($q[2] ?? '')), array_fill_keys(['&', '<', '>', '"', "'"], self::PLAIN_SIGN)));
                        $ends[] = strlen($text);
                        $text .= self::VALUE_END;
                    }
                    $values[$start] = [
                        'end' => strlen($text),
                        'texts' => $texts,
                        // Printed as HTML: {{{ name }}}, and these two helpers in any braces.
                        'raw' => preg_match('/^\{\{\{(?!\s*[\w.]+\s*\()|^\{+\s*(cms\.richtext|addon)\s*\(/', $piece) === 1,
                    ];
                    foreach ($ends as $end) {
                        $jumps[$end][] = strlen($text);
                    }
                }
            } else {
                preg_match('/if|unless|each|else/', $part, $type);
                $last = array_key_last($open);
                if (str_contains($part, '#')) {
                    $open[] = ['type' => $type[0], 'start' => $at, 'else' => null];
                } elseif ($last === null || ($type[0] !== 'else' && $type[0] !== $open[$last]['type'])) {
                    return null;
                } elseif ($type[0] === 'else') {
                    if ($open[$last]['else'] === null) {
                        $jumps[$open[$last]['start']][] = $at;
                        $open[$last]['else'] = $at;
                    }
                } else {
                    $block = array_pop($open);
                    $jumps[$block['else'] ?? $block['start']][] = $at;
                    if ($block['type'] === 'each') {
                        $jumps[$block['else'] ?? $at][] = $block['start'];
                    }
                }
            }
        }
        if ($open !== []) {
            return null;
        }

        // The page goes on after the template, so what stands last in it can still end a tag's name.
        return ['text' => $text."\n", 'jumps' => $jumps, 'values' => $values];
    }

    /**
     * Reads every tag the way a browser does, along every path. Returns 'value' when a {{ value }} can stand
     * anywhere but in an attribute's value, as "<{{ x }}>" or "o{{ x }}error=" could become anything, or when
     * raw HTML stands in a tag at all, where a quote in it would end the attribute. Returns 'handler' when the
     * parts can join into an attribute that starts with "on".
     *
     * @param  array{text: string, jumps: array<int, list<int>>, values: array<int, array{end: int, texts: list<int>, raw: bool}>}  $page
     */
    private static function misplacedInTag(array $page): ?string
    {
        ['text' => $text, 'jumps' => $jumps, 'values' => $values] = $page;
        $length = strlen($text);
        // Where in a tag we are: just after "<", its name, between attributes, an attribute's name, after
        // that name, after "=", in quotes, without quotes, and without quotes after a {{ value }}. Then the
        // same for a name that starts with "o", with "on", and after one that starts with "on".
        [$opened, $name, $gap, $attribute, $named, $equals, $double, $single, $bare, $bareValue, $o, $on, $onNamed] = range(0, 12);
        $seen = [];
        for ($start = 0; $start < $length; $start++) {
            $queue = $text[$start] === '<' ? [[$start + 1, $opened]] : [];
            while (($step = array_pop($queue)) !== null) {
                [$pos, $state] = $step;
                $key = $pos * 13 + $state;
                if ($pos >= $length || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                foreach ($jumps[$pos] ?? [] as $to) {
                    $queue[] = [$to, $state];
                }

                $char = $text[$pos];
                if ($char === self::VALUE && isset($values[$pos])) {
                    if ($values[$pos]['raw'] ? $state !== $opened : ! in_array($state, [$equals, $double, $single, $bare], true)) {
                        return 'value';
                    }
                    $queue[] = [$values[$pos]['end'], in_array($state, [$double, $single], true) ? $state : $bareValue];

                    continue;
                }
                $isSpace = str_contains(" \t\r\n\f", $char);
                if (($state === $bareValue || $state === $gap) && $char === '=') {
                    // Text from an unquoted {{ value }} could have been the attribute's name.
                    return 'value';
                }
                if ($char === '=' && ($state === $on || $state === $onNamed)) {
                    return 'handler';
                }
                $next = match ($state) {
                    $opened => $char === '/' || ctype_alpha($char) ? $name : null,
                    $double => $char === '"' ? $gap : $double,
                    $single => $char === "'" ? $gap : $single,
                    $equals => match (true) {
                        $isSpace => $equals,
                        $char === '"' => $double,
                        $char === "'" => $single,
                        default => $char === '>' ? null : $bare,
                    },
                    $bare, $bareValue => $isSpace ? $gap : ($char === '>' ? null : $state),
                    default => match (true) {
                        $char === '>' => null,
                        $isSpace => match ($state) {
                            $on, $onNamed => $onNamed,
                            $attribute, $o, $named => $named,
                            default => $gap,
                        },
                        $char === '/' => $gap,
                        $char === '=' && $state !== $name => $equals,
                        $state === $name, $state === $on => $state,
                        $state === $o => $char === 'n' ? $on : $attribute,
                        default => $state !== $attribute && $char === 'o' ? $o : $attribute,
                    },
                };
                if ($next !== null) {
                    $queue[] = [$pos + 1, $next];
                }
            }
        }

        return null;
    }

    /**
     * Whether the parts can join into something the checks above only find in one piece, as in
     * "<{{#if a}}b{{else}}script{{/if}}>", "java{{ cms.setting('x', 'script:') }}" or an entity cut in two.
     *
     * @param  array{text: string, jumps: array<int, list<int>>, values: array<int, array{end: int, texts: list<int>, raw: bool}>}  $page
     */
    private static function partsCanSpellScript(array $page, bool $isAddon): bool
    {
        ['text' => $text, 'jumps' => $jumps, 'values' => $values] = $page;

        // Each step: the characters it accepts, whether it may repeat or be left out, and whether an
        // unknown {{ value }} may supply it.
        $wordChars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $space = implode('', array_map('chr', range(0, 32)));
        $wordEnd = $space.'/>"\'=<';
        $spell = fn (string $word, bool $spaced = false, bool $any = false): array => array_merge(...array_map(
            fn (string $c) => $spaced ? [[$c, false, $any], [$space, true, $any]] : [[$c, false, $any]],
            str_split($word)
        ));
        $is = [[$space, true, false], ['=', false, false], [$space.'"\'', true, true]];
        $patterns = [
            $spell('javascript:', true),
            $spell('vbscript:', true),
            [...$spell('http-equiv'), ...$is, ...$spell('refresh', any: true)],
            [['&', false, false], ['#', false, false], ['x0123456789', false, true]],
            [['&', false, false], [$wordChars, false, false], [$wordChars, true, false], [';', false, false]],
        ];
        $schemeAt = [];
        foreach (['href', 'src', 'action'] as $attribute) {
            $schemeAt[count($patterns)] = strlen($attribute) + count($is);
            $patterns[] = [...$spell($attribute), ...$is, ...$spell('javascript', true, true), [':', false, false]];
        }
        foreach (['script', 'iframe', 'frame', 'frameset', 'object', 'embed', 'applet', 'portal', ...($isAddon ? self::ADDON_ONLY_TAGS : [])] as $tag) {
            $patterns[] = [...$spell('<'.$tag), [$wordEnd, false, false]];
        }

        $length = strlen($text);
        $seen = [];
        for ($start = 0; $start < $length; $start++) {
            $queue = [];
            foreach ($patterns as $p => $steps) {
                if ($text[$start] === $steps[0][0]) {
                    $queue[] = [$start, $p, 0];
                }
            }
            while (($state = array_pop($queue)) !== null) {
                [$pos, $p, $step] = $state;
                $key = ($p * 64 + $step) * $length + $pos; // one number, as nested lists would use far more memory
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                if (count($seen) > self::MAX_PATHS) {
                    return true;
                }
                foreach ($jumps[$pos] ?? [] as $to) {
                    $queue[] = [$to, $p, $step];
                }
                if (isset($values[$pos])) {
                    foreach ([$values[$pos]['end'], ...$values[$pos]['texts']] as $to) {
                        $queue[] = [$to, $p, $step];
                    }
                    for ($s = $step; $patterns[$p][$s][2]; $s++) {
                        if (! isset($patterns[$p][$s + 1])) {
                            return true;
                        }
                        // One value as the whole word before ":" is an ordinary address, as in "{{ site.url }}:8080".
                        if (! isset($schemeAt[$p]) || $step > $schemeAt[$p] || $s + 3 < count($patterns[$p])) {
                            $queue[] = [$values[$pos]['end'], $p, $s + 1];
                        }
                    }

                    continue;
                }
                for ($s = $step; $pos < $length; $s++) {
                    [$accepts, $optional] = $patterns[$p][$s];
                    if (str_contains($accepts, $text[$pos])) {
                        if (! $optional && ! isset($patterns[$p][$s + 1])) {
                            return true;
                        }
                        $queue[] = [$pos + 1, $p, $optional ? $s : $s + 1];
                    }
                    if (! $optional || ! isset($patterns[$p][$s + 1])) {
                        break;
                    }
                }
            }
        }

        return false;
    }

    /**
     * The template as the browser could end up seeing it: any
     * {{ value }} may render empty, so "<{{! x }}script>" or "o{{ x }}nerror" must be checked
     * as "<script>" and "onerror".
     */
    private static function zeroJsView(string $html): string
    {
        return preg_replace('/\{\{\{?.*?\}?\}\}/s', '', $html) ?? $html;
    }

    /**
     * @return list<string>
     */
    private static function scanFileContents(string $kind, string $relative, string $ext, string $content): array
    {
        $errors = [];

        // Global rule: ZERO PHP tags in ANY text file inside themes/ or addons/
        if (preg_match('/<\?(php|=)|<%/i', $content)) {
            $errors[] = "{$relative}: PHP or server-side script tags are strictly forbidden.";
        }

        if ($ext === 'json') {
            $decoded = json_decode($content, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $errors[] = "{$relative}: Invalid JSON — ".json_last_error_msg();
            } elseif ($relative === $kind.'.json' && is_array($decoded)) {
                array_push($errors, ...self::cleanManifest($kind, $decoded)[1]);
            }
        }

        if ($ext === 'html') {
            foreach (SafeTemplateEngine::validateSyntax($content) as $syntaxError) {
                $errors[] = "{$relative}: {$syntaxError}";
            }

            if ($kind === 'addon') {
                array_push($errors, ...self::zeroJsErrors($relative, $content, true));
            }
        }

        if ($ext === 'css') {
            foreach (self::cssDangers($content, $kind === 'addon') as $danger) {
                $errors[] = "{$relative}: {$danger}";
            }
        }

        if ($ext === 'svg') {
            // Decode entities first: "jav&#x61;script:" must not slip through.
            $decoded = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            if (preg_match('/<\s*(script|foreignobject|animate|set|handler|iframe|embed|object)\b|\bon[a-z]+\s*=|(java|vb)script\s*:|<!ENTITY/i', $decoded)) {
                $errors[] = "{$relative}: Unsafe script, animation or event handler detected inside SVG image.";
            }
        }

        if ($ext === 'js' && $kind === 'theme') {
            if (preg_match('/\beval\s*\(|\bFunction\s*\(|document\.cookie\b/', $content)) {
                $errors[] = "{$relative}: Unsafe JS pattern (eval, Function, or document.cookie) is forbidden in Theme scripts.";
            }
        }

        return $errors;
    }
}
