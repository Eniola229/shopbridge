<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        // Never overwrites plans the admin has already edited.
        if (Plan::exists()) {
            $this->call(FeatureSeeder::class);

            return;
        }
        foreach (require resource_path('content/plans.php') as $i => $p) {
            Plan::create([
                'name' => $p['name'], 'slug' => 'plan-'.($i + 1), 'badge' => $p['badge'], 'description' => $p['description'], 'sort' => $i + 1,
                'monthly_minor' => $p['monthly'], 'yearly_discount' => $p['discount'], 'items' => $p['items'],
            ]);
        }
        $this->call(FeatureSeeder::class);
    }
}
