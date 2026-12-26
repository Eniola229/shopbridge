<?php

namespace App\Services;

use App\Mail\LowStockMail;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Services\Commerce\Locations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/** The only place stock changes, so every change leaves a row in inventory_movements. */
class InventoryService
{
    /** The stable handle of an option. Older options have no id, so their name is used. */
    public static function key(array $variant): string
    {
        return $variant['id'] ?? $variant['name'];
    }

    public static function variant(Product $product, ?string $key): ?array
    {
        return collect($product->variants ?? [])->first(fn ($v) => self::key($v) === $key);
    }

    /**
     * Adds or takes stock. Call inside a transaction with the product row locked.
     * Returns false when that product or option does not track stock.
     * An option with its own stock number uses it; otherwise the product's number is shared.
     */
    public function change(Product $product, ?string $key, int $by, string $reason, ?string $note = null, ?string $orderId = null, ?string $locationId = null): bool
    {
        $variants = $product->variants ?? [];
        $i = collect($variants)->search(fn ($v) => $key !== null && self::key($v) === $key);
        $own = $i !== false && ($variants[$i]['stock'] ?? null) !== null;
        $before = $own ? (int) $variants[$i]['stock'] : $product->stock;

        if ($before === null) {
            return false;
        }
        $after = $before + $by;
        if ($after < 0) {
            throw ValidationException::withMessages(['items' => 'Not enough stock for '.$product->name.'.']);
        }

        // Location rows first: saving the product trims any location holding more than the new total.
        $locations = app(Locations::class);
        $pool = $own ? self::key($variants[$i]) : '';
        $place = null;
        if ($orderId === null) {
            $place = $locations->adjust($product, $pool, $locationId, $by, (int) $before);
        } elseif ($by < 0) {
            $place = $locations->sell($product, $pool, -$by, $orderId, (int) $before);
        }

        if ($own) {
            $variants[$i]['stock'] = $after;
            $product->variants = $variants;
        } else {
            $product->stock = $after;
        }
        $product->save();
        // Returns go back after the total has grown, so the trim never sees more than the total.
        if ($orderId !== null && $by > 0) {
            $locations->giveBack($product, $pool, $by, $orderId);
        }
        $this->log($product, $own ? $variants[$i]['name'] : null, $by, $after, $reason, $note, $orderId, $place);

        if ($by < 0 && $product->low_stock !== null && $before > $product->low_stock && $after <= $product->low_stock) {
            $this->warn($product, $own ? $variants[$i]['name'] : null, $after);
        }

        return true;
    }

    public function log(Product $product, ?string $variant, int $change, int $after, string $reason, ?string $note = null, ?string $orderId = null, ?string $location = null): void
    {
        DB::table('inventory_movements')->insert([
            'id' => (string) \Illuminate\Support\Str::orderedUuid(), 'business_id' => $product->business_id, 'product_id' => $product->id,
            'order_id' => $orderId, 'variant' => $variant, 'change' => $change, 'stock_after' => $after, 'reason' => $reason,
            'note' => $note, 'location' => $location, 'actor' => auth('web')->user()?->email ?? 'system', 'created_at' => now(),
        ]);
    }

    private function warn(Product $product, ?string $variant, int $left): void
    {
        $owner = User::find(Business::find($product->business_id)?->owner_id);
        if ($owner) {
            Mail::to($owner->email)->queue((new LowStockMail($product->name.($variant ? ' ('.$variant.')' : ''), $left, route('app.inventory.index')))->afterCommit());
        }
    }
}
