<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id');
            $t->string('name', 80);
            $t->string('address', 250)->nullable();
            $t->string('city', 80)->nullable();
            $t->string('country', 2)->nullable();
            $t->boolean('is_main')->default(false);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'name']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });
        // Stock held away from the main location. The main location holds the rest of products.stock.
        Schema::create('location_stocks', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('location_id');
            $t->uuid('product_id')->index();
            $t->string('variant_key', 120)->default(''); // '' is the product's own (shared) number
            $t->unsignedInteger('quantity')->default(0);
            $t->unique(['location_id', 'product_id', 'variant_key'], 'location_stock_unique');
            $t->foreign('location_id')->references('id')->on('locations')->cascadeOnDelete();
        });
        // What an order took from other locations, so it goes back to the same place.
        Schema::create('location_allocations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('order_id')->index();
            $t->uuid('location_id');
            $t->uuid('product_id');
            $t->string('variant_key', 120)->default('');
            $t->unsignedInteger('quantity');
            $t->foreign('location_id')->references('id')->on('locations')->cascadeOnDelete();
        });
        Schema::table('orders', fn (Blueprint $t) => $t->uuid('location_id')->nullable());
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->string('location', 190)->nullable());

        // A fresh install has no catalogue yet; FeatureSeeder adds it there.
        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        DB::table('features')->insertOrIgnore(['key' => 'multi_location', 'name' => 'Multiple locations', 'area' => 'Commerce', 'unit' => 'locations', 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'multi_location', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('inventory_movements', fn (Blueprint $t) => $t->dropColumn('location'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn('location_id'));
        Schema::dropIfExists('location_allocations');
        Schema::dropIfExists('location_stocks');
        Schema::dropIfExists('locations');
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'multi_location')->delete();
        }
        DB::table('features')->where('key', 'multi_location')->delete();
    }
};
