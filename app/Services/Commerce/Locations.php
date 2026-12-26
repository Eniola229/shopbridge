<?php

namespace App\Services\Commerce;

use App\Models\BundleItem;
use App\Models\Product;
use App\Services\Features;
use App\Services\InventoryService;
use App\Services\PlanLimits;
use App\Support\StockSplit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * products.stock (and an option's stock) stays the total. location_stocks holds what is away from the
 * main location; the main location is the remainder. Call writes with the product row locked.
 * The main location is written as '' in the arrays here.
 */
class Locations
{
    public static function enabled(string $businessId): bool
    {
        return Gate::allows($businessId, 'multi_location');
    }

    /** Main first, then oldest first. */
    public static function all(string $businessId): Collection
    {
        return DB::table('locations')->where('business_id', $businessId)->orderByDesc('is_main')->orderBy('created_at')->orderBy('id')->get();
    }

    public static function mainName(string $businessId): string
    {
        return DB::table('locations')->where(['business_id' => $businessId, 'is_main' => true])->value('name') ?? 'Main location';
    }

    public function ensureMain(string $businessId): void
    {
        DB::transaction(function () use ($businessId) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->value('id');
            if (! DB::table('locations')->where(['business_id' => $businessId, 'is_main' => true])->exists()) {
                $this->insert($businessId, ['name' => 'Main location'], true);
            }
        });
    }

    /** The plan's number of locations counts the main one. The business row is locked so two requests cannot both pass. */
    public function create(string $businessId, array $data): void
    {
        $this->ensureMain($businessId);
        DB::transaction(function () use ($businessId, $data) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->value('id');
            $state = app(Features::class)->for('multi_location', PlanLimits::root($businessId));
            if (! self::enabled($businessId)) {
                throw ValidationException::withMessages(['name' => $state['message'] ?? 'Your plan does not include multiple locations. Upgrade your plan to add one.']);
            }
            if ($state['limit'] !== null && DB::table('locations')->where('business_id', $businessId)->count() >= $state['limit']) {
                throw ValidationException::withMessages(['name' => 'Your plan allows '.$state['limit'].' locations. Upgrade your plan to add more.']);
            }
            $this->insert($businessId, $data, false);
        });
    }

    private function insert(string $businessId, array $data, bool $main): void
    {
        DB::table('locations')->insert($data + ['id' => (string) Str::orderedUuid(), 'business_id' => $businessId, 'is_main' => $main, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** The key of the number a sale of this option comes out of. */
    public static function pool(Product $product, ?string $key): string
    {
        $variant = InventoryService::variant($product, $key);

        return $variant && ($variant['stock'] ?? null) !== null ? InventoryService::key($variant) : '';
    }

    public static function total(Product $product, string $pool): ?int
    {
        if ($pool === '') {
            return $product->stock;
        }
        $stock = InventoryService::variant($product, $pool)['stock'] ?? null;

        return $stock === null ? null : (int) $stock;
    }

    /** @return array<string, int> units away from main, by location */
    public function others(string $productId, string $pool): array
    {
        return DB::table('location_stocks')->where(['product_id' => $productId, 'variant_key' => $pool])->where('quantity', '>', 0)
            ->pluck('quantity', 'location_id')->map(fn ($q) => (int) $q)->all();
    }

    /**
     * Records where a sale comes from: the order's location, then main, then the rest, paused ones last.
     * $total is the stock before the sale. Returns the location names for the history.
     */
    public function sell(Product $product, string $pool, int $quantity, string $orderId, int $total): ?string
    {
        $others = $this->others($product->id, $pool);
        if (! $others) {
            return null;
        }
        $places = self::all($product->business_id);
        $preferred = DB::table('orders')->where('id', $orderId)->value('location_id');
        $main = $places->firstWhere('is_main', true);
        $first = $preferred && $preferred !== $main?->id ? $preferred : '';
        $order = collect([$first, ''])->merge($places->where('is_main', false)->sortByDesc('active')->pluck('id'))->unique()->values()->all();
        $taken = StockSplit::take($quantity, $others + ['' => max(0, $total - array_sum($others))], $order);

        $names = [];
        foreach ($taken as $location => $n) {
            if ($location === '') {
                $names[] = $main->name ?? 'Main location';

                continue;
            }
            $this->add($product, $pool, $location, -$n);
            DB::table('location_allocations')->insert(['id' => (string) Str::orderedUuid(), 'business_id' => $product->business_id, 'order_id' => $orderId,
                'location_id' => $location, 'product_id' => $product->id, 'variant_key' => $pool, 'quantity' => $n]);
            $names[] = $places->firstWhere('id', $location)?->name;
        }

        return implode(', ', array_filter($names)) ?: null;
    }

    /** Sends returned units back where they came from. Whatever is not listed goes to main by itself. */
    public function giveBack(Product $product, string $pool, int $quantity, string $orderId): void
    {
        $rows = DB::table('location_allocations')->where(['order_id' => $orderId, 'product_id' => $product->id, 'variant_key' => $pool])->get();
        foreach ($rows as $row) {
            if ($quantity <= 0) {
                break;
            }
            $n = min($quantity, (int) $row->quantity);
            $this->add($product, $pool, $row->location_id, $n);
            $n === (int) $row->quantity
                ? DB::table('location_allocations')->where('id', $row->id)->delete()
                : DB::table('location_allocations')->where('id', $row->id)->decrement('quantity', $n);
            $quantity -= $n;
        }
    }

    /** A change made by hand at one location (null is main). Returns the location's name. */
    public function adjust(Product $product, string $pool, ?string $locationId, int $by, int $total): ?string
    {
        $place = $locationId ? DB::table('locations')->where(['id' => $locationId, 'business_id' => $product->business_id])->first() : null;
        abort_if($locationId && ! $place, 404);
        $others = $this->others($product->id, $pool);
        if (! $place || $place->is_main) {
            if ($by < 0 && -$by > $total - array_sum($others)) {
                throw ValidationException::withMessages(['items' => 'The main location has only '.max(0, $total - array_sum($others)).' of '.$product->name.'. Choose another location or transfer stock first.']);
            }

            return $others || $place ? self::mainName($product->business_id) : null;
        }
        if ($by < 0 && -$by > ($others[$place->id] ?? 0)) {
            throw ValidationException::withMessages(['items' => $place->name.' has only '.($others[$place->id] ?? 0).' of '.$product->name.'.']);
        }
        if ($by > 0 && ! self::enabled($product->business_id)) {
            throw ValidationException::withMessages(['items' => 'Your plan does not include multiple locations.']);
        }
        $this->add($product, $pool, $place->id, $by);

        return $place->name;
    }

    /** Moves stock between two locations. The total does not change. */
    public function transfer(Product $product, ?string $key, string $from, string $to, int $quantity): void
    {
        DB::transaction(function () use ($product, $key, $from, $to, $quantity) {
            $locked = Product::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $pool = self::pool($locked, $key);
            $total = self::total($locked, $pool);
            if ($total === null) {
                throw ValidationException::withMessages(['items' => 'This product does not track stock.']);
            }
            $places = self::all($locked->business_id)->keyBy('id');
            abort_unless($places->has($from) && $places->has($to), 404);
            if ($from === $to) {
                throw ValidationException::withMessages(['items' => 'Choose two different locations.']);
            }
            if (! $places[$to]->is_main && ! self::enabled($locked->business_id)) {
                throw ValidationException::withMessages(['items' => 'Your plan does not include multiple locations.']);
            }
            $others = $this->others($locked->id, $pool);
            $there = $places[$from]->is_main ? $total - array_sum($others) : ($others[$from] ?? 0);
            if ($quantity > $there) {
                throw ValidationException::withMessages(['items' => $places[$from]->name.' has only '.max(0, $there).' of '.$locked->name.'.']);
            }
            foreach ([[$from, -$quantity], [$to, $quantity]] as [$id, $by]) {
                if (! $places[$id]->is_main) {
                    $this->add($locked, $pool, $id, $by);
                }
                app(InventoryService::class)->log($locked, $pool === '' ? null : InventoryService::variant($locked, $pool)['name'], $by, $total, 'transfer', null, null, $places[$id]->name);
            }
        });
    }

    private function add(Product $product, string $pool, string $locationId, int $by): void
    {
        $where = ['location_id' => $locationId, 'product_id' => $product->id, 'variant_key' => $pool];
        if (! DB::table('location_stocks')->where($where)->exists()) {
            DB::table('location_stocks')->insert($where + ['id' => (string) Str::orderedUuid(), 'business_id' => $product->business_id, 'quantity' => max(0, $by)]);

            return;
        }
        $by < 0 ? DB::table('location_stocks')->where($where)->decrement('quantity', -$by) : DB::table('location_stocks')->where($where)->increment('quantity', $by);
    }

    /** After a product is edited: other locations can never hold more than the total. */
    public function reconcile(Product $product): void
    {
        $rows = DB::table('location_stocks')->where('product_id', $product->id)->orderByDesc('location_id')->get()->groupBy('variant_key');
        foreach ($rows as $pool => $group) {
            $total = self::total($product, (string) $pool);
            foreach (StockSplit::excess((int) $total, $group->pluck('quantity', 'location_id')->map(fn ($q) => (int) $q)->all()) as $location => $n) {
                $this->add($product, (string) $pool, $location, -$n);
            }
        }
    }

    /**
     * The one active location that can fill the whole order, preferring the customer's country,
     * then main. Null lets the sale come from main first and the others after.
     *
     * @param  array<int, array{product_id: string, quantity: int, variant?: ?string}>  $lines
     */
    public function choose(string $businessId, array $lines, ?string $country): ?string
    {
        $places = self::all($businessId)->where('active', true);
        if ($places->where('is_main', false)->isEmpty() || ! self::enabled($businessId)) {
            return null;
        }
        $need = [];
        $products = Product::whereIn('id', array_column($lines, 'product_id'))->get()->keyBy('id');
        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);
            if (! $product) {
                continue;
            }
            $parts = $product->type === 'bundle'
                ? BundleItem::where('bundle_id', $product->id)->get()->map(fn ($p) => [Product::find($p->product_id), $p->variant_key, $p->quantity * (int) $line['quantity']])->all()
                : [[$product, ($line['variant'] ?? '') ?: null, (int) $line['quantity']]];
            foreach ($parts as [$item, $key, $quantity]) {
                if ($item && self::total($item, $pool = self::pool($item, $key)) !== null) {
                    $need[$item->id.'|'.$pool] = [$item, $pool, ($need[$item->id.'|'.$pool][2] ?? 0) + $quantity];
                }
            }
        }
        if (! $need) {
            return null;
        }
        $country = $country ? strtoupper($country) : null;
        foreach ($places->sortByDesc(fn ($p) => [$country && $p->country === $country, $p->is_main])->values() as $place) {
            $covers = collect($need)->every(function ($n) use ($place) {
                [$item, $pool, $quantity] = $n;
                $others = $this->others($item->id, $pool);

                return ($place->is_main ? self::total($item, $pool) - array_sum($others) : ($others[$place->id] ?? 0)) >= $quantity;
            });
            if ($covers) {
                return $place->id;
            }
        }

        return null;
    }

    /** @return array<string, int> location name => units, for a product's shared number or one option */
    public function breakdown(Product $product, string $pool, Collection $places): array
    {
        $others = $this->others($product->id, $pool);

        return $places->mapWithKeys(fn ($p) => [$p->name => $p->is_main ? max(0, (int) self::total($product, $pool) - array_sum($others)) : ($others[$p->id] ?? 0)])->all();
    }
}
