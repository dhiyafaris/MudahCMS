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

        $textIn = $kind === 'theme'
            ? ['tokens' => ['label', 'type', 'css_var', 'default'], 'presets' => ['label', 'name']]
            : ['settings' => ['label', 'type'], 'form.fields' => ['label', 'type']];
        foreach ($textIn as $path => $keys) {
            $entries = Arr::get($manifest, $path);
            if (! is_array($entries)) {
                continue;
            }
            foreach ($entries as $name => $entry) {
                if (is_array($entry)) {
                    $keep($entries[$name], "{$path}.{$name}.", $keys);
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
                $slots = $decoded['slots'] ?? [];
                if (! is_array($slots) || $slots === []) {
                    $errors[] = 'addon.json must declare at least one allowed slot (e.g. "shortcode", "body_start", "body_end").';
                } else {
                    foreach ($slots as $slot) {
                        if (! in_array($slot, self::ALLOWED_ADDON_SLOTS, true)) {
                            $errors[] = "Disallowed add-on slot: '{$slot}'. Allowed: ".implode(', ', self::ALLOWED_ADDON_SLOTS).'.';
                        }
                    }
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
        // Double extensions like evil.php.jpg or shell.php.html
        if (preg_match('/\.(php\d?|phtml|phar)(\.|$)/i', $filename)) {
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
        // Undo CSS escapes (\69 or \i) and comments so a keyword can't be split or disguised.
        $plain = (string) preg_replace_callback(
            '/\\\\([0-9a-f]{1,6})\s?|\\\\(.)/i',
            fn (array $m) => isset($m[2]) && $m[2] !== '' ? $m[2] : mb_chr((int) hexdec($m[1]) ?: 0xFFFD),
            (string) preg_replace('#/\*.*?\*/#s', '', $css)
        );

        $dangers = [];
        if (preg_match('#</\s*style|<\s*/?\s*script#i', $plain)) {
            $dangers[] = 'HTML tags such as </style> are not permitted inside CSS.';
        }
        if (preg_match('/expression\s*\(|(java|vb)script\s*:|behavior\s*:|-moz-binding/i', $plain)) {
            $dangers[] = 'Unsafe CSS expression/javascript URL detected.';
        }
        if ($strict && preg_match('/@import\b/i', $plain)) {
            $dangers[] = 'External @import rules are not permitted in Add-on CSS.';
        }

        return $dangers;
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
     *
     * @return list<string>
     */
    public static function zeroJsErrors(string $relative, string $html): array
    {
        // As the engine does: comments vanish before anything else is read.
        $source = preg_replace('/\{\{!.*?\}\}/s', '', $html) ?? $html;
        $errors = [];
        // The engine prints the text before an inner tag as it is, so "{{ <script>{{#if x}}" would hide the script here.
        if (preg_match('/\{\{(?:(?!\}\}).)*?\{\{/s', $source) !== 0) {
            $errors[] = "{$relative}: A {{ tag is not closed before the next one starts.";
        }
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
        $decoded = preg_replace('/[\x00-\x20]+/', '', html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';
        if (preg_match('/(javascript|vbscript):/i', $decoded)) {
            $errors[] = "{$relative}: javascript:/vbscript: URLs are forbidden here.";
        }
        if (preg_match('/<\s*(iframe|frame|frameset|object|embed|applet|portal)\b/i', $html)) {
            $errors[] = "{$relative}: Embedded active frames (<iframe/frame/object/embed>) are forbidden here.";
        }

        return $errors;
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
                array_push($errors, ...self::zeroJsErrors($relative, $content));
                // Tags that would reach outside the add-on's own box (redirect, rebase links, restyle the page).
                if (preg_match('/<\s*(meta|base|link|style|animate|set|foreignobject)\b/i', $content)) {
                    $errors[] = "{$relative}: <meta>, <base>, <link>, <style> and SVG animation tags are not allowed in Add-ons (put styles in style.css).";
                }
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
