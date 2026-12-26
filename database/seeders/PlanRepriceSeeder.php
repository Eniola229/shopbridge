<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** Run once, on purpose: replaces the four standard plans' prices and features. */
class PlanRepriceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            foreach (require resource_path('content/plans.php') as $i => $p) {
                $plan = Plan::updateOrCreate(['slug' => 'plan-'.($i + 1)], ['name' => $p['name'], 'badge' => $p['badge'], 'description' => $p['description'],
                    'sort' => $i + 1, 'monthly_minor' => $p['monthly'], 'yearly_discount' => $p['discount'], 'items' => $p['items'], 'limits' => null]);
                DB::table('plan_features')->where('plan_id', $plan->id)->delete();
            }
            $this->call(FeatureSeeder::class);
        });
    }
}
