<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', fn (Blueprint $t) => $t->string('web_chat_greeting', 200)->nullable());

        // A fresh install has no catalogue yet; FeatureSeeder adds it there.
        $sort = DB::table('features')->max('sort');
        if ($sort === null) {
            return;
        }
        DB::table('features')->insertOrIgnore(['key' => 'web_chat', 'name' => 'Website chat assistant', 'area' => 'Commerce', 'unit' => null, 'sort' => $sort + 1]);
        foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $plan) {
            DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan, 'feature_key' => 'web_chat', 'enabled' => true, 'quota' => null]);
        }
    }

    public function down(): void
    {
        DB::table('channel_connections')->where('channel', 'web')->delete();
        Schema::table('businesses', fn (Blueprint $t) => $t->dropColumn('web_chat_greeting'));
        foreach (['plan_features', 'feature_overrides'] as $table) {
            DB::table($table)->where('feature_key', 'web_chat')->delete();
        }
        DB::table('features')->where('key', 'web_chat')->delete();
    }
};
