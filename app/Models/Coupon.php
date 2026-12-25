<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean'];
    }

    public function usableFor(Plan $plan): bool
    {
        return $this->active && (! $this->plan_id || $this->plan_id === $plan->id)
            && (! $this->starts_at || $this->starts_at->isPast()) && (! $this->ends_at || $this->ends_at->isFuture())
            && ($this->max_redemptions === null || $this->redeemed < $this->max_redemptions);
    }
}
