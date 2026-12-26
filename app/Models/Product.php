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

    protected static function booted(): void
    {
        static::saved(function (self $product) {
            if ($product->wasChanged(['stock', 'variants'])) {
                app(\App\Services\Commerce\Locations::class)->reconcile($product);
            }
        });
    }

    protected function casts(): array
    {
        return ['images' => 'array', 'variants' => 'array', 'price_minor' => 'integer', 'compare_at_minor' => 'integer', 'stock' => 'integer', 'low_stock' => 'integer'];
    }

    public function bundleItems()
    {
        return $this->hasMany(BundleItem::class, 'bundle_id');
    }

    public function related()
    {
        return $this->belongsToMany(self::class, 'product_relations', 'product_id', 'related_id');
    }

    /** A bundle can be sold as often as its scarcest part allows. Null means nothing limits it. */
    public function availableStock(): ?int
    {
        if ($this->type !== 'bundle') {
            return $this->stock;
        }
        $need = [];
        foreach ($this->bundleItems as $part) {
            $product = $part->product;
            $variant = $product && $part->variant_key ? \App\Services\InventoryService::variant($product, $part->variant_key) : null;
            if (! $product || $product->status !== 'active' || ($part->variant_key && ! $variant) || (! $part->variant_key && $product->variants)) {
                return 0;
            }
            // Options without their own number share the product's stock.
            $own = ($variant['stock'] ?? null) !== null;
            $stock = $own ? $variant['stock'] : $product->stock;
            if ($stock === null) {
                continue;
            }
            $pool = $product->id.($own ? '|'.$part->variant_key : '');
            $need[$pool] = [(int) $stock, ($need[$pool][1] ?? 0) + $part->quantity];
        }

        return $need ? min(array_map(fn ($n) => intdiv($n[0], $n[1]), $need)) : null;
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
