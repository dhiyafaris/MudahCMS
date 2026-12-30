<?php

use App\Models\Media;
use App\Support\ImageVariants;
use Illuminate\Database\Migrations\Migration;

/**
 * Before v1.1.9 the smaller copies of photos taken upright on a phone were made lying on their side.
 * Without a copy the site shows the photo itself; System & Backup offers to make the copies again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Media::query()->select(['id', 'path'])->where('mime_type', 'image/jpeg')->lazyById()->each(function (Media $media): void {
            if (ImageVariants::orientation(public_path($media->path)) > 1) {
                ImageVariants::delete($media);
            }
        });
    }

    public function down(): void
    {
        // Nothing to undo: the copies can be made again at any time.
    }
};
