<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->string('resource_type', 50)->index(); // post, page, block, theme_file, theme_tokens
            $table->string('resource_key', 190)->index(); // e.g. post id, block key, starter:templates/home.html
            $table->string('label', 200);
            $table->longText('payload'); // JSON snapshot
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['resource_type', 'resource_key', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
