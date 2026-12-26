<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off until the owner turns it on: nobody's catalogue goes public by itself.
        Schema::table('businesses', fn (Blueprint $t) => $t->boolean('web_ordering')->default(false));

        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return; // fresh install: FeatureSeeder adds it
        }
        DB::table('features')->insertOrIgnore(['key' => 'qr_ordering', 'name' => 'QR and website ordering', 'area' => 'Commerce', 'unit' => null, 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'qr_ordering', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('web_ordering'));
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'qr_ordering')->delete();
        }
        DB::table('features')->where('key', 'qr_ordering')->delete();
    }
};
