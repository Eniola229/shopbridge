<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gift_cards', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->uuid('business_id')->index();
            $t->string('code', 20);
            $t->string('currency', 3);
            $t->unsignedBigInteger('initial_minor');
            $t->unsignedBigInteger('balance_minor');
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->unique(['business_id', 'code']);
            $t->foreign('business_id')->references('id')->on('businesses')->cascadeOnDelete();
        });

        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        DB::table('features')->insertOrIgnore(['key' => 'gift_cards', 'name' => 'Gift cards', 'area' => 'Commerce', 'unit' => null, 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'gift_cards', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('gift_cards');
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'gift_cards')->delete();
        }
        DB::table('features')->where('key', 'gift_cards')->delete();
    }
};
