<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 180)->unique();
            $table->string('category', 80)->nullable()->index();
            $table->unsignedInteger('price_sen')->default(0);
            $table->unsignedInteger('compare_price_sen')->nullable();
            $table->string('image_url', 500)->nullable();
            $table->string('short_description', 300)->nullable();
            $table->text('description')->nullable();
            $table->string('stock_status', 30)->default('in_stock')->index();
            $table->unsignedInteger('stock_qty')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_active')->default(true)->index();
            $table->integer('sort_order')->default(0)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
