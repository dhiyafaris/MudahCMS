<?php

use App\Support\Update\OwnThemeRescue;
use Illuminate\Database\Migrations\Migration;

/**
 * This version adds the built-in Editorial theme in themes/editorial. A site that already had its
 * own theme in that folder gets it back, under a new name, from the update's copy of the old files.
 */
return new class extends Migration
{
    public function up(): void
    {
        OwnThemeRescue::editorial();
    }

    public function down(): void
    {
        // Nothing to undo: "Undo last update" puts the old folder back, and the copy can be deleted in Themes.
    }
};
