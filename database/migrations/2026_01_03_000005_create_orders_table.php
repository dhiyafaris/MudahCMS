<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 40)->unique();
            $table->string('customer_name', 140);
            $table->string('customer_phone', 40);
            $table->string('customer_email', 150)->nullable();
            $table->text('customer_address')->nullable();
            $table->text('notes')->nullable();
            $table->json('items_json');
            $table->unsignedInteger('subtotal_sen')->default(0);
            $table->unsignedInteger('total_sen')->default(0);
            $table->string('currency', 10)->default('MYR');
            $table->string('payment_method', 40)->default('whatsapp')->index();
            $table->string('payment_status', 30)->default('unpaid')->index();
            $table->string('order_status', 30)->default('new')->index();
            $table->string('payment_reference', 120)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
