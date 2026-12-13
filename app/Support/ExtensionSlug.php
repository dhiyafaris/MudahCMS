<?php

namespace App\Support;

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
