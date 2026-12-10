<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            if (! Schema::hasColumn('pages', 'hide_header')) {
                $table->boolean('hide_header')->default(false)->after('is_home');
            }
            if (! Schema::hasColumn('pages', 'hide_footer')) {
                $table->boolean('hide_footer')->default(false)->after('hide_header');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            if (Schema::hasColumn('pages', 'hide_footer')) {
                $table->dropColumn('hide_footer');
            }
            if (Schema::hasColumn('pages', 'hide_header')) {
                $table->dropColumn('hide_header');
            }
        });
    }
};
