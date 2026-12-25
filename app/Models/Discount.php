<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Discount extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['value' => 'integer', 'min_minor' => 'integer', 'max_uses' => 'integer', 'used' => 'integer', 'active' => 'boolean', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function usable(int $subtotal): bool
    {
        return $this->active && $subtotal >= $this->min_minor
            && ($this->max_uses === null || $this->used < $this->max_uses)
            && (! $this->starts_on || $this->starts_on->startOfDay()->isPast())
            && (! $this->ends_on || $this->ends_on->endOfDay()->isFuture());
    }

    public function amountOff(int $subtotal): int
    {
        if ($this->type === 'shipping') {
            return 0; // it removes the delivery fee instead
        }

        return min($subtotal, $this->type === 'percent' ? (int) round($subtotal * $this->value / 100) : $this->value);
    }
}
