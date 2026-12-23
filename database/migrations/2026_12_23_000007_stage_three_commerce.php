<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_movements', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('product_id')->index();
            $t->uuid('order_id')->nullable()->index();
            $t->string('variant', 120)->nullable();
            $t->integer('change');
            $t->unsignedInteger('stock_after');
            $t->string('reason', 30);
            $t->string('note', 190)->nullable();
            $t->string('actor', 190);
            $t->timestamp('created_at')->useCurrent();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::table('order_items', function (Blueprint $t) {
            $t->string('variant_key', 120)->nullable();
            $t->string('variant', 120)->nullable();
            $t->string('type', 10)->default('physical');
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('discount_minor')->default(0);
            $t->unsignedBigInteger('tax_minor')->default(0);
            $t->decimal('tax_percent', 5, 2)->default(0);
            $t->string('discount_code', 40)->nullable();
        });
        Schema::table('businesses', fn (Blueprint $t) => $t->text('tax_rates')->nullable());
        Schema::table('customers', function (Blueprint $t) {
            $t->string('country', 2)->nullable();
            $t->string('tags', 255)->nullable();
        });
        Schema::create('discounts', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('code', 40);
            $t->string('type', 10); // percent | fixed
            $t->unsignedBigInteger('value'); // whole percent, or minor units
            $t->unsignedBigInteger('min_minor')->default(0);
            $t->unsignedInteger('max_uses')->nullable();
            $t->unsignedInteger('used')->default(0);
            $t->date('starts_on')->nullable();
            $t->date('ends_on')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'code']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('product_files', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('product_id')->index();
            $t->string('r2_key')->unique();
            $t->string('name', 190);
            $t->unsignedBigInteger('size');
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
            $t->softDeletes();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        Schema::create('downloads', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('order_id')->index();
            $t->uuid('product_file_id')->index();
            $t->char('token_hash', 64)->unique();
            $t->unsignedInteger('max_downloads');
            $t->unsignedInteger('count')->default(0);
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('last_downloaded_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
            $t->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['downloads', 'product_files', 'discounts', 'inventory_movements'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('order_items', fn (Blueprint $t) => $t->dropColumn(['variant_key', 'variant', 'type']));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['discount_minor', 'tax_minor', 'tax_percent', 'discount_code']));
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('tax_rates'));
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn(['country', 'tags']));
    }
};
