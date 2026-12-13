<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_api_tokens', function (Blueprint $table) {
            if (! Schema::hasColumn('ai_api_tokens', 'theme_slugs')) {
                $table->json('theme_slugs')->nullable()->after('abilities');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ai_api_tokens', function (Blueprint $table) {
            if (Schema::hasColumn('ai_api_tokens', 'theme_slugs')) {
                $table->dropColumn('theme_slugs');
            }
        });
    }
};
