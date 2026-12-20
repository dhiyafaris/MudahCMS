<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Smaller WebP copies of uploaded images (photo-1a2b3c4d-480w.webp next to photo-1a2b3c4d.jpg),
 * used through srcset so phones download far less. Copies are never wider than the original.
 * Everything here is skipped quietly when the server's PHP can't write WebP.
 */
final class ImageVariants
{
    /** @var list<int> */
    public const WIDTHS = [480, 960, 1600];

    /** Larger images would need too much memory on shared hosting to resize. */
    private const MAX_PIXELS = 24_000_000;

    /** Images that could not be resized (damaged files); skipped so they never block the rest. */
    private const FAILED_CACHE_KEY = 'cms.image_copies_failed';

    public static function supported(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatetruecolor');
    }

    /** Create any missing copies for one library image. Returns how many were written. */
    public static function generate(Media $media): int
    {
        $source = public_path($media->path);
        if (! self::supported() || ! File::isFile($source)) {
            return 0;
        }

        $info = @getimagesize($source);
        if (! is_array($info) || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            return 0; // GIFs may be animated; leave them alone.
        }
        [$width, $height] = $info;
        if (! self::canResize($width, $height)) {
            return 0;
        }

        $todo = array_filter(self::WIDTHS, fn (int $w) => $w < $width && ! File::isFile(self::variantPath($source, $w)));
        if ($todo === []) {
            return 0;
        }

        @set_time_limit(60); // each image gets its own time, also after an upload of many images

        try {
            $image = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($source),
                IMAGETYPE_PNG => @imagecreatefrompng($source),
                IMAGETYPE_WEBP => @imagecreatefromwebp($source),
            };
            if (! $image) {
                return 0;
            }

            $written = 0;
            foreach ($todo as $w) {
                $h = max(1, (int) round($height * $w / $width));
                $copy = imagecreatetruecolor($w, $h);
                imagealphablending($copy, false);
                imagesavealpha($copy, true);
                imagecopyresampled($copy, $image, 0, 0, 0, 0, $w, $h, $width, $height);
                if (imagewebp($copy, self::variantPath($source, $w), 80)) {
                    @chmod(self::variantPath($source, $w), 0644);
                    $written++;
                }
                imagedestroy($copy);
            }
            imagedestroy($image);

            return $written;
        } catch (Throwable $e) {
            Log::warning('Mudah CMS could not resize '.$media->path.': '.$e->getMessage());

            return 0;
        }
    }

    public static function delete(Media $media): void
    {
        foreach (self::WIDTHS as $w) {
            File::delete(self::variantPath(public_path($media->path), $w));
        }
    }

    /**
     * srcset/sizes attributes (with a leading space) for an uploaded image URL, or '' when the
     * image has no copies. The original stays in src for browsers without WebP.
     */
    public static function attributes(string $url, string $sizes = '100vw'): string
    {
        $path = Cms::uploadPath($url);
        if ($path === null) {
            return '';
        }

        $source = public_path($path);
        $candidates = [];
        $widest = 0;
        foreach (self::WIDTHS as $w) {
            if (File::isFile(self::variantPath($source, $w))) {
                $candidates[] = e(self::variantUrl($url, $w)).' '.$w.'w';
                $widest = $w;
            }
        }
        if ($candidates === []) {
            return '';
        }

        $size = @getimagesize($source);
        if (is_array($size) && $size[0] > $widest) {
            // Wider than every copy (say 1200px, with copies up to 960): the original is still the
            // sharpest choice for wide and retina screens.
            $candidates[] = e($url).' '.$size[0].'w';
        }

        return ' srcset="'.implode(', ', $candidates).'" sizes="'.e($sizes).'"';
    }

    /** Library images that are wide enough for copies but have none yet (for the System button). */
    public static function missingCount(): int
    {
        if (! self::supported()) {
            return 0;
        }

        return Media::query()->get(['id', 'path', 'width', 'height', 'mime_type'])
            ->filter(fn (Media $m) => self::needsCopies($m))
            ->count();
    }

    /** Create copies for up to $limit older images. Returns [images done, images still missing]. */
    public static function generateMissing(int $limit = 15): array
    {
        $done = 0;
        foreach (Media::query()->orderBy('id')->get() as $media) {
            if ($done >= $limit) {
                break;
            }
            if (self::needsCopies($media)) {
                if (self::generate($media) === 0) {
                    $failed = (array) Cache::get(self::FAILED_CACHE_KEY, []);
                    Cache::forever(self::FAILED_CACHE_KEY, array_values(array_unique([...$failed, $media->id])));
                }
                $done++;
            }
        }

        return [$done, self::missingCount()];
    }

    private static function needsCopies(Media $media): bool
    {
        if ($media->mime_type === 'image/gif' || (int) $media->width <= self::WIDTHS[0]
            || ! self::canResize((int) $media->width, (int) $media->height)
            || in_array($media->id, (array) Cache::get(self::FAILED_CACHE_KEY, []), true)) {
            return false;
        }
        $source = public_path($media->path);

        return File::isFile($source) && ! File::isFile(self::variantPath($source, self::WIDTHS[0]));
    }

    /**
     * Whether GD can open an image this size within PHP's memory limit. A decoded image takes about
     * 5 bytes a pixel, and running out of memory is a fatal error that no try/catch can stop.
     */
    private static function canResize(int $width, int $height): bool
    {
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return false;
        }
        $limit = self::bytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return true; // no limit
        }
        $largestCopy = max(self::WIDTHS) * (int) ceil($height * max(self::WIDTHS) / $width) * 5;
        $needed = $width * $height * 5 + $largestCopy + 16 * 1024 * 1024;

        return memory_get_usage() + $needed < $limit;
    }

    private static function bytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return -1;
        }
        $number = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $number * 1024 ** 3,
            'm' => $number * 1024 ** 2,
            'k' => $number * 1024,
            default => $number,
        };
    }

    private static function variantPath(string $source, int $width): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $source).'-'.$width.'w.webp';
    }

    private static function variantUrl(string $url, int $width): string
    {
        return preg_replace('/\.[a-z0-9]+($|\?)/i', '-'.$width.'w.webp$1', $url, 1);
    }
}
