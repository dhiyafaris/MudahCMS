<?php

use App\Support\Update\OwnThemeRescue;
use Illuminate\Database\Migrations\Migration;

/**
 * This version adds the built-in Editorial, Storefront and Showcase themes in themes/editorial,
 * themes/storefront and themes/showcase. A site that already had its own theme in one of those
 * folders gets it back under a new name, from the update's copy of the old files.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (array_keys(OwnThemeRescue::SHIPPED) as $slug) {
            OwnThemeRescue::keep($slug);
        }
    }

    public function down(): void
    {
        // Nothing to do here: "Undo last update" puts the files and the database back as they were.
    }
};
