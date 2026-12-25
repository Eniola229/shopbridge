<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** One feature per platform, switched on for every existing plan. A fresh install gets them from FeatureSeeder. */
return new class extends Migration
{
    private const PLATFORMS = ['channel_whatsapp' => 'WhatsApp', 'channel_instagram' => 'Instagram', 'channel_messenger' => 'Facebook Messenger', 'channel_x' => 'X'];

    public function up(): void
    {
        $after = DB::table('features')->where('key', 'channels')->value('sort');
        if ($after === null) {
            return;
        }
        DB::transaction(function () use ($after) {
            DB::table('features')->where('sort', '>', $after)->increment('sort', 4);
            $sort = $after;
            foreach (self::PLATFORMS as $key => $name) {
                DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => 'Messaging', 'unit' => null, 'sort' => ++$sort]);
                foreach (DB::table('plan_features')->distinct()->pluck('plan_id') as $planId) {
                    DB::table('plan_features')->insertOrIgnore(['plan_id' => $planId, 'feature_key' => $key, 'enabled' => true, 'quota' => null]);
                }
            }
        });
    }

    public function down(): void
    {
        DB::table('plan_features')->whereIn('feature_key', array_keys(self::PLATFORMS))->delete();
        DB::table('feature_overrides')->whereIn('feature_key', array_keys(self::PLATFORMS))->delete();
        DB::table('features')->whereIn('key', array_keys(self::PLATFORMS))->delete();
    }
};
