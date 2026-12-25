<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Safe to run again after every update: it adds what is missing and never overwrites admin changes. */
class FeatureSeeder extends Seeder
{
    public function run(): void
    {
        $catalogue = require resource_path('content/features.php');
        $sort = 0;
        foreach ($catalogue as $key => [$name, $area, $unit]) {
            DB::table('features')->insertOrIgnore(['key' => $key, 'name' => $name, 'area' => $area, 'unit' => $unit, 'sort' => ++$sort]);
        }
        foreach (Plan::all() as $plan) {
            // The three starter plans get starting values; plans you made yourself start with everything off.
            $column = preg_match('/^plan-([123])$/', $plan->slug, $m) ? 2 + (int) $m[1] : null;
            foreach ($catalogue as $key => $row) {
                $value = $column === null ? false : $row[$column];
                if ($value !== false && isset($plan->limits[$key])) {
                    $value = (int) $plan->limits[$key]; // a limit already edited in admin
                }
                if (str_starts_with($key, 'channel_')) {
                    $value = true; // every plan starts with all platforms; the admin switches them off
                }
                DB::table('plan_features')->insertOrIgnore(['plan_id' => $plan->id, 'feature_key' => $key, 'enabled' => $value !== false, 'quota' => is_int($value) ? $value : null]);
            }
        }
    }
}
