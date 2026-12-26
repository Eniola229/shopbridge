<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FEATURES = ['wholesale' => 'Wholesale prices', 'product_subscriptions' => 'Subscription products'];

    public function up(): void
    {
        Schema::table('gift_cards', function (Blueprint $t) {
            $t->string('recipient_email', 190)->nullable();
            $t->string('recipient_name', 190)->nullable();
            $t->string('message', 500)->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->uuid('purchase_order_id')->nullable()->index();
            $t->boolean('pending')->default(false); // bought online and not paid for yet
        });
        Schema::table('orders', function (Blueprint $t) {
            $t->unsignedBigInteger('gift_minor')->default(0);
            $t->uuid('gift_card_id')->nullable();
            $t->timestamp('gift_applied_at')->nullable();
        });
        Schema::table('businesses', fn (Blueprint $t) => $t->boolean('gift_card_sales')->default(false));
        Schema::table('products', function (Blueprint $t) {
            $t->unsignedBigInteger('wholesale_price_minor')->nullable();
            $t->unsignedInteger('wholesale_min_qty')->nullable();
            $t->boolean('wholesale_approved_only')->default(false);
            $t->string('subscribe_every', 5)->nullable(); // week | month
        });
        Schema::table('customers', fn (Blueprint $t) => $t->boolean('wholesale')->default(false));
        Schema::create('product_subscriptions', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('customer_id')->index();
            $t->uuid('product_id');
            $t->string('variant_key', 190)->nullable();
            $t->unsignedInteger('quantity');
            $t->string('every', 5);
            $t->string('status', 10)->default('pending')->index();
            $t->uuid('first_order_id')->index();
            $t->uuid('last_order_id');
            $t->timestamp('started_at')->nullable();
            $t->unsignedInteger('cycles')->default(0);
            $t->unsignedTinyInteger('missed')->default(0);
            $t->timestamp('next_order_at')->nullable()->index();
            $t->string('problem', 250)->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        // A fresh install has no catalogue yet; FeatureSeeder adds these there.
        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        foreach (self::FEATURES as $key => $name) {
            DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => 'Commerce', 'unit' => null, 'sort' => ++$sort]);
            foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
                DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'quota' => null]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_subscriptions');
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('wholesale'));
        Schema::table('products', fn (Blueprint $t) => $t->dropColumn(['wholesale_price_minor', 'wholesale_min_qty', 'wholesale_approved_only', 'subscribe_every']));
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('gift_card_sales'));
        Schema::table('orders', fn (Blueprint $t) => $t->dropColumn(['gift_minor', 'gift_card_id', 'gift_applied_at']));
        Schema::table('gift_cards', function (Blueprint $t) {
            $t->dropIndex(['purchase_order_id']);
            $t->dropColumn(['recipient_email', 'recipient_name', 'message', 'expires_at', 'purchase_order_id', 'pending']);
        });
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->whereIn('feature_key', array_keys(self::FEATURES))->delete();
        }
        DB::table('features')->whereIn('key', array_keys(self::FEATURES))->delete();
    }
};
