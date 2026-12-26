<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('affiliates', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('name', 190);
            $t->string('code', 40);
            $t->unsignedTinyInteger('percent');
            $t->unsignedBigInteger('paid_minor')->default(0);
            $t->timestamps();
            $t->unique(['business_id', 'code']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        DB::table('features')->insertOrIgnore(['key' => 'affiliates', 'name' => 'Affiliate programme', 'area' => 'Commerce', 'unit' => null, 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'affiliates', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('affiliates');
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'affiliates')->delete();
        }
        DB::table('features')->where('key', 'affiliates')->delete();
    }
};
