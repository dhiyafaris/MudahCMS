<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            if (! Schema::hasColumn('pages', 'sections_json')) {
                $table->longText('sections_json')->nullable()->after('body');
            }
            if (! Schema::hasColumn('pages', 'is_home')) {
                $table->boolean('is_home')->default(false)->index()->after('show_in_nav');
            }
        });
    }

    public function down(): void
    {
        Schema::table('pages', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('pages', 'sections_json')) {
                $cols[] = 'sections_json';
            }
            if (Schema::hasColumn('pages', 'is_home')) {
                $cols[] = 'is_home';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
