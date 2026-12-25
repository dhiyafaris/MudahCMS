<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * placed_by: a keyed hash of the visitor's IP address, so one visitor cannot hold a shop's stock with many unpaid orders.
 * held_since: when the owner last changed the order's status, so a re-opened order gets its full hold time again.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'placed_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('placed_by', 64)->nullable()->index();
            });
        }
        if (! Schema::hasColumn('orders', 'held_since')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->timestamp('held_since')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'held_since')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropColumn('held_since');
            });
        }
        if (Schema::hasColumn('orders', 'placed_by')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropIndex(['placed_by']);
                $table->dropColumn('placed_by');
            });
        }
    }
};
