<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FEATURES = ['multi_currency' => ['Selling in other currencies', 'currencies'], 'multi_language' => ['Store languages', 'languages']];

    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $t) {
            $t->text('sell_currencies')->nullable(); // {"GHS": null or the owner's own rate}
            $t->text('languages')->nullable();       // ["fr","ar"]
            $t->text('shop_translations')->nullable();
        });
        Schema::table('products', fn (Blueprint $t) => $t->text('prices')->nullable()); // fixed prices in other currencies
        Schema::table('orders', function (Blueprint $t) {
            $t->decimal('fx_rate', 18, 8)->nullable(); // order currency per 1 of the shop's; null = shop currency
            $t->string('locale', 5)->nullable();
        });
        Schema::create('product_translations', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('product_id');
            $t->string('locale', 5);
            $t->string('name', 190)->nullable();
            $t->text('description')->nullable();
            $t->text('options')->nullable(); // {option key: translated name}
            $t->unique(['product_id', 'locale']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        // A fresh install has no catalogue yet; FeatureSeeder adds these there.
        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        foreach (self::FEATURES as $key => [$name, $unit]) {
            DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => 'Commerce', 'unit' => $unit, 'sort' => ++$sort]);
            foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
                DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'quota' => null]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_translations');
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['fx_rate', 'locale']));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn('prices'));
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn(['sell_currencies', 'languages', 'shop_translations']));
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->whereIn('feature_key', array_keys(self::FEATURES))->delete();
        }
        DB::table('features')->whereIn('key', array_keys(self::FEATURES))->delete();
    }
};
