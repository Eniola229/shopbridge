<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FEATURES = ['order_tracking' => 'Customer order tracking', 'returns' => 'Return and refund requests'];

    public function up(): void
    {
        Schema::create('return_requests', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->uuid('order_id')->index();
            $t->string('type', 10);
            $t->text('reason');
            $t->string('status', 10)->default('open')->index();
            $t->text('reply')->nullable();
            $t->uuid('decided_by')->nullable();
            $t->timestamps();
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
            $t->foreign('order_id')->references('id')->on('orders')->cascadeOnDelete();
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
        Schema::dropIfExists('return_requests');
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->whereIn('feature_key', array_keys(self::FEATURES))->delete();
        }
        DB::table('features')->whereIn('key', array_keys(self::FEATURES))->delete();
    }
};
