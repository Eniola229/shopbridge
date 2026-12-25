<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bundle_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bundle_id')->index();
            $t->uuid('product_id')->index();
            $t->string('variant_key', 120)->nullable();
            $t->unsignedInteger('quantity');
            $t->foreign('bundle_id')->references('id')->on('products')->cascadeOnDelete();
        });
        Schema::create('product_relations', function (Blueprint $t) {
            $t->uuid('product_id');
            $t->uuid('related_id')->index();
            $t->primary(['product_id', 'related_id']);
            $t->foreign('product_id')->references('id')->on('products')->cascadeOnDelete();
            $t->foreign('related_id')->references('id')->on('products')->cascadeOnDelete();
        });
        Schema::table('order_items', fn (Blueprint $t) => $t->text('components')->nullable());
        Schema::create('bookable_items', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('name', 190);
            $t->string('type', 20);
            $t->string('category', 80)->nullable();
            $t->text('description')->nullable();
            $t->text('images')->nullable();
            $t->string('location', 255)->nullable();
            $t->unsignedBigInteger('price_minor')->default(0);
            $t->unsignedBigInteger('deposit_minor')->default(0);
            $t->string('currency', 3);
            $t->unsignedInteger('capacity');
            $t->unsignedInteger('duration_minutes');
            $t->string('timezone', 64);
            $t->text('rules')->nullable();
            $t->text('cancellation_policy')->nullable();
            $t->string('status', 10)->default('draft');
            $t->timestamps();
            $t->softDeletes();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('availability_rules', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('bookable_item_id')->index();
            $t->unsignedTinyInteger('weekday')->nullable(); // 0 = Sunday
            $t->date('on_date')->nullable();
            $t->string('starts', 5);
            $t->string('ends', 5);
            $t->foreign('bookable_item_id')->references('id')->on('bookable_items')->cascadeOnDelete();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('bookable_item_id')->index();
            $t->string('reference', 20)->unique();
            $t->string('customer_name', 190);
            $t->string('customer_email', 190)->nullable();
            $t->string('customer_phone', 40)->nullable();
            $t->dateTime('starts_at'); // UTC
            $t->dateTime('ends_at');
            $t->unsignedInteger('quantity');
            $t->string('status', 12)->default('pending');
            $t->string('payment_status', 14);
            $t->unsignedBigInteger('amount_minor');
            $t->unsignedBigInteger('deposit_minor');
            $t->string('currency', 3);
            $t->timestamps();
            $t->index(['bookable_item_id', 'starts_at']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
            $t->foreign('bookable_item_id')->references('id')->on('bookable_items');
        });
        Schema::create('usage_counters', function (Blueprint $t) {
            $t->uuid('business_id');
            $t->string('feature', 40);
            $t->string('period', 7);
            $t->unsignedInteger('used')->default(0);
            $t->primary(['business_id', 'feature', 'period']);
        });
    }

    public function down(): void
    {
        foreach (['usage_counters', 'bookings', 'availability_rules', 'bookable_items', 'product_relations', 'bundle_items'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn('components'));
    }
};
