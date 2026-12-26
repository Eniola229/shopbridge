<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return; // fresh install: FeatureSeeder adds it
        }
        DB::table('features')->insertOrIgnore(['key' => 'insights', 'name' => 'Sales forecasts and suggestions', 'area' => 'Commerce', 'unit' => null, 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'insights', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'insights')->delete();
        }
        DB::table('features')->where('key', 'insights')->delete();
    }
};
