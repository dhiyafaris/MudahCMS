<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The cart sends one key per order, so sending the same order twice cannot create two. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('orders', 'checkout_key')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->string('checkout_key', 64)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('orders', 'checkout_key')) {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropUnique(['checkout_key']);
                $table->dropColumn('checkout_key');
            });
        }
    }
};
