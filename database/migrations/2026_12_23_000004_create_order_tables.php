<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('name', 190);
            $t->string('email', 190)->nullable();
            $t->string('phone', 40)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('orders', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('customer_id')->index();
            $t->string('reference', 20)->unique();
            $t->string('status', 20)->index();
            $t->string('currency', 3);
            $t->unsignedBigInteger('total_minor');
            $t->text('note')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
            $t->foreign('customer_id')->references('id')->on('customers');
        });
        Schema::create('order_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('order_id')->index();
            $t->uuid('product_id')->index();
            $t->string('name', 190);
            $t->unsignedBigInteger('price_minor');
            $t->unsignedInteger('quantity');
            $t->boolean('stock_taken')->default(false);
            $t->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
        Schema::create('order_events', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('order_id')->index();
            $t->string('from_status', 20)->nullable();
            $t->string('to_status', 20);
            $t->string('actor', 190);
            $t->timestamp('created_at');
            $t->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['order_events', 'order_items', 'orders', 'customers'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
