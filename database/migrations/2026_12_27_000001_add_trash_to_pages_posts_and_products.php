<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['pages', 'posts', 'products'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && ! Schema::hasColumn($name, 'trashed_at')) {
                Schema::table($name, fn (Blueprint $table) => $table->timestamp('trashed_at')->nullable()->index());
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasTable($name) && Schema::hasColumn($name, 'trashed_at')) {
                Schema::table($name, function (Blueprint $table): void {
                    $table->dropIndex(['trashed_at']);
                    $table->dropColumn('trashed_at');
                });
            }
        }
    }
};
