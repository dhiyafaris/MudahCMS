<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sites set up with the web installer before v1.1.6 never had the contact-form add-on switched on,
 * so their contact forms answered "404" and visitors' messages were lost. Switch it on where the
 * owner has never set it either way; a site where it was turned off on purpose is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('addons') || DB::table('addons')->where('slug', 'contact-form')->exists()) {
            return;
        }

        DB::table('addons')->insert([
            'slug' => 'contact-form',
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Nothing to undo: the owner can switch the add-on off in Add-ons.
    }
};
