<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use InvalidArgumentException;

use function Illuminate\Support\defer;

class MediaUploader
{
    public static function uploadImage(UploadedFile $file, ?int $userId = null, ?string $altText = null): Media
    {
        $subDir = config('cms.uploads_dir', 'uploads').'/'.now()->format('Y/m');
        $targetDir = public_path($subDir);

        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        // Name the file after its detected content type, never the client's extension
        // (a GIF body uploaded as "evil.html" must not be stored or served as HTML).
        $extension = strtolower((string) $file->guessExtension());
        $allowed = (array) config('cms.allowed_image_mimes', ['jpg', 'jpeg', 'png', 'webp', 'gif']);
        if ($extension === '' || ! in_array($extension, $allowed, true)) {
            throw new InvalidArgumentException('Unsupported image type.');
        }
        $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'image';
        $baseName = Str::limit($baseName, 40, '');
        $filename = $baseName.'-'.Str::lower(Str::random(8)).'.'.$extension;

        $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        $size = (int) ($file->getSize() ?: 0);

        $width = null;
        $height = null;
        $realPath = $file->getRealPath();
        if ($realPath && @is_readable($realPath)) {
            $dimensions = @getimagesize($realPath);
            if (is_array($dimensions)) {
                $width = $dimensions[0] ?? null;
                $height = $dimensions[1] ?? null;
            }
        }

        $file->move($targetDir, $filename);
        @chmod($targetDir.'/'.$filename, 0644);

        $relativePath = $subDir.'/'.$filename;

        $media = Media::create([
            'filename' => $filename,
            'original_name' => $file->getClientOriginalName(),
            'path' => $relativePath,
            'mime_type' => $mimeType,
            'size' => $size,
            // No made-up alt text: a file name like IMG_2034 helps no one. Written in the Media Library.
            'alt_text' => trim((string) $altText) !== '' ? trim((string) $altText) : null,
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $userId,
        ]);

        // Smaller WebP copies after the response, so the upload itself stays quick.
        defer(fn () => ImageVariants::generate($media));

        return $media;
    }

    public static function deleteMedia(Media $media): void
    {
        $fullPath = public_path($media->path);
        if (File::isFile($fullPath)) {
            File::delete($fullPath);
        }
        ImageVariants::delete($media);

        $media->delete();
    }
}
