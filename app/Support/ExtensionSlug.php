<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Single source of truth for theme/add-on slugs and the relative file paths inside them.
 *
 * Every slug or path that reaches the filesystem must pass these checks first, so values
 * such as ".", "..", "../vendor" or "templates/../../.env" can never escape themes/ or addons/.
 */
final class ExtensionSlug
{
    /** Route-constraint pattern (no anchors, no delimiters). */
    public const PATTERN = '[a-z0-9][a-z0-9_-]{0,59}';

    public static function isValid(string $slug): bool
    {
        return preg_match('/^'.self::PATTERN.'$/D', $slug) === 1;
    }

    /**
     * Turn a name or slug from a manifest, form, AI reply or API call into a slug that passes
     * isValid() (underscores kept, at most 60 characters), or '' when nothing usable is left.
     * Every place that creates a theme or add-on uses this, so it can always be opened, edited
     * and deleted again.
     */
    public static function normalize(string $raw): string
    {
        $slug = strtolower(Str::ascii(trim($raw)));
        $slug = (string) preg_replace('/[^a-z0-9_-]+/', '-', $slug);
        $slug = (string) preg_replace('/-{2,}/', '-', $slug);
        $slug = rtrim(substr(ltrim($slug, '-_'), 0, 60), '-_');

        return self::isValid($slug) ? $slug : '';
    }

    /**
     * A relative path inside an extension folder: forward slashes only, no traversal,
     * no absolute/drive paths, no NUL, no ":" (Windows streams), no empty segments.
     */
    public static function isSafeRelativePath(string $path): bool
    {
        if ($path === '' || preg_match('/[\x00-\x1F\\\\:*?"<>|]/', $path)) {
            return false;
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }
        }

        return true;
    }

    /**
     * Absolute directory for a slug under $base, or null if the slug is invalid or the
     * existing directory resolves (e.g. through a symlink) outside $base.
     */
    public static function directory(string $base, string $slug): ?string
    {
        if (! self::isValid($slug)) {
            return null;
        }

        $dir = rtrim($base, '/\\').DIRECTORY_SEPARATOR.$slug;
        if (! file_exists($dir)) {
            return $dir;
        }

        $realBase = realpath($base);
        $realDir = realpath($dir);

        if ($realBase === false || $realDir === false
            || ! str_starts_with($realDir, rtrim($realBase, '/\\').DIRECTORY_SEPARATOR)) {
            return null;
        }

        return $dir;
    }
}
