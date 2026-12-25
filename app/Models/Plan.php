<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['items' => 'array', 'limits' => 'array', 'active' => 'boolean', 'monthly_minor' => 'integer', 'yearly_discount' => 'integer', 'discount_value' => 'integer', 'discount_from' => 'datetime', 'discount_to' => 'datetime'];
    }

    /** Plans for the public pages. Falls back to the starting file until plans are seeded. */
    public static function forSite(): \Illuminate\Support\Collection
    {
        if (static::exists()) {
            return static::where('active', true)->orderBy('sort')->get();
        }

        return collect(require resource_path('content/plans.php'))->map(fn ($p) => new static([
            'name' => $p['name'], 'monthly_minor' => $p['monthly'], 'yearly_discount' => $p['discount'],
            'badge' => $p['badge'], 'description' => $p['description'], 'items' => $p['items'],
        ]));
    }
}
