<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use BelongsToBusiness, HasUuids, SoftDeletes;

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['images' => 'array', 'variants' => 'array', 'price_minor' => 'integer', 'compare_at_minor' => 'integer', 'stock' => 'integer', 'low_stock' => 'integer'];
    }

    /** Low on the product itself, or on any option that keeps its own number. */
    public function isLow(): bool
    {
        if ($this->low_stock === null) {
            return false;
        }

        return collect($this->variants ?? [])->pluck('stock')->push($this->stock)->contains(fn ($s) => $s !== null && (int) $s <= $this->low_stock);
    }

    /** @return array<int, string> */
    public static function lowStockIds(): array
    {
        return static::whereNotNull('low_stock')->get(['id', 'stock', 'low_stock', 'variants'])->filter->isLow()->pluck('id')->all();
    }

    public function imageUrl(): ?string
    {
        $key = $this->images[0] ?? null;

        return $key ? rtrim((string) config('r2.public_url'), '/').'/'.$key : null;
    }
}
