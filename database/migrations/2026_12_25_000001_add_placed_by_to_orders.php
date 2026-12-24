<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A keyed hash of the visitor's IP address, so one visitor cannot hold a shop's stock with many unpaid orders. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'placed_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('placed_by', 64)->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'placed_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex(['placed_by']);
                $table->dropColumn('placed_by');
            });
        }
    }
};
