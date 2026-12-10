<?php

namespace App\Support;

use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class MediaUploader
{
    public static function uploadImage(UploadedFile $file, ?int $userId = null, ?string $altText = null): Media
    {
        $subDir = config('cms.uploads_dir', 'uploads').'/'.now()->format('Y/m');
        $targetDir = public_path($subDir);

        if (! File::isDirectory($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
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

        return Media::create([
            'filename' => $filename,
            'original_name' => $file->getClientOriginalName(),
            'path' => $relativePath,
            'mime_type' => $mimeType,
            'size' => $size,
            'alt_text' => $altText ?: pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME),
            'width' => $width,
            'height' => $height,
            'uploaded_by' => $userId,
        ]);
    }

    public static function deleteMedia(Media $media): void
    {
        $fullPath = public_path($media->path);
        if (File::isFile($fullPath)) {
            File::delete($fullPath);
        }

        $media->delete();
    }
}
