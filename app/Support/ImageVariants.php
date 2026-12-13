<?php

namespace App\Support;

use App\Models\Media;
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
        if ($width < 1 || $height < 1 || $width * $height > self::MAX_PIXELS) {
            return 0;
        }

        $todo = array_filter(self::WIDTHS, fn (int $w) => $w < $width && ! File::isFile(self::variantPath($source, $w)));
        if ($todo === []) {
            return 0;
        }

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
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (! str_starts_with($path, '/uploads/') || str_contains($path, '..')) {
            return '';
        }

        $source = public_path(ltrim($path, '/'));
        $candidates = [];
        foreach (self::WIDTHS as $w) {
            if (File::isFile(self::variantPath($source, $w))) {
                $candidates[] = e(self::variantUrl($url, $w)).' '.$w.'w';
            }
        }
        if ($candidates === []) {
            return '';
        }

        $size = @getimagesize($source);
        if (is_array($size) && $size[0] > max(self::WIDTHS)) {
            // The original is still the best choice for very wide screens.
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
                self::generate($media);
                $done++;
            }
        }

        return [$done, self::missingCount()];
    }

    private static function needsCopies(Media $media): bool
    {
        if ($media->mime_type === 'image/gif' || (int) $media->width <= self::WIDTHS[0]
            || (int) $media->width * (int) $media->height > self::MAX_PIXELS) {
            return false;
        }
        $source = public_path($media->path);

        return File::isFile($source) && ! File::isFile(self::variantPath($source, self::WIDTHS[0]));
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
