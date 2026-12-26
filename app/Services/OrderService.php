<?php

namespace App\Services;

use App\Mail\OrderStatusMail;
use App\Models\Business;
use App\Models\BundleItem;
use App\Support\DeliveryZones;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
use App\Services\Commerce\GiftCards;
use App\Services\Commerce\Locations;
use App\Services\Commerce\Selling;
use App\Support\Fx;
use App\Services\Commerce\Subscribers;
use App\Services\Commerce\Wholesale;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Orders are only created and moved through this class, so stock and history stay right. */
class OrderService
{
    public function __construct(private InventoryService $inventory, private DigitalDelivery $delivery)
    {
    }

    /** @param array<int, array{product_id: string, quantity: int, variant?: ?string}> $lines */
    public function create(Customer $customer, array $lines, ?string $note = null, ?string $code = null, ?string $zone = null, bool $public = false, ?string $currency = null): Order
    {
        return DB::transaction(function () use ($customer, $lines, $note, $code, $zone, $public, $currency) {
            // The assistant creates orders from a queued job, where nobody is signed in.
            $business = Business::findOrFail($customer->business_id);
            $rate = null;
            if ($currency && $currency !== $business->currency) {
                $rate = Selling::currencies($business)[$currency] ?? throw ValidationException::withMessages(['items' => 'This shop does not sell in '.$currency.'.']);
            }
            // The rate is kept on the order, so later edits and reports use the same one.
            $order = Order::create(['customer_id' => $customer->id, 'reference' => 'SB-'.Str::upper(Str::random(10)), 'status' => 'pending_payment', 'currency' => $rate ? $currency : $business->currency, 'fx_rate' => $rate, 'total_minor' => 0, 'note' => $note]);
            $this->fill($order, $customer, $lines, $code, $zone, $public);
            $this->record($order, null, 'pending_payment');

            return $order;
        });
    }

    /** A gift card bought on the store page: no stock, delivery, tax or discount. */
    public function createGiftCardOrder(Customer $customer, string $cardId, int $minor, string $currency): Order
    {
        return DB::transaction(function () use ($customer, $cardId, $minor, $currency) {
            $order = Order::create(['customer_id' => $customer->id, 'reference' => 'SB-'.Str::upper(Str::random(10)), 'status' => 'pending_payment', 'currency' => $currency, 'total_minor' => $minor, 'note' => 'Web order, gift card']);
            $order->items()->create(['product_id' => $cardId, 'name' => 'Gift card', 'type' => 'gift_card', 'price_minor' => $minor, 'quantity' => 1, 'stock_taken' => false]);
            $this->record($order, null, 'pending_payment');

            return $order;
        });
    }

    /** Only an order that has not been paid can have its items changed. */
    public function update(Order $order, array $lines, ?string $note, ?string $code, ?string $zone = null): void
    {
        DB::transaction(function () use ($order, $lines, $note, $code, $zone) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                throw ValidationException::withMessages(['items' => 'Only orders waiting for payment can be edited.']);
            }
            if ($locked->items()->where('type', 'gift_card')->exists()) {
                throw ValidationException::withMessages(['items' => 'A gift card order cannot be edited. Cancel it instead.']);
            }
            $cardId = $locked->gift_card_id;
            app(GiftCards::class)->release($locked);
            $this->release($locked, 'order_edited');
            $locked->items()->delete();
            $locked->update(['note' => $note]);
            $this->fill($locked, $locked->customer, $lines, $code, $zone);
            // Take the same card again for the new total, if it can still be used.
            if ($cardId && ($code = DB::table('gift_cards')->where('id', $cardId)->value('code'))) {
                try {
                    app(GiftCards::class)->apply($locked, $code);
                } catch (ValidationException) {
                    // The money is already back on the card.
                }
            }
            $this->record($locked, 'pending_payment', 'pending_payment');
        });
        $order->refresh();
    }

    public function move(Order $order, string $to, bool $notify = false): void
    {
        DB::transaction(function () use ($order, $to) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! in_array($to, Order::FLOW[$from] ?? [], true)) {
                throw ValidationException::withMessages(['status' => 'That status change is not allowed.']);
            }
            $locked->update(['status' => $to]);
            // Goods that already left are not put back automatically: add them in Inventory when they return.
            if ($to === 'cancelled' || ($to === 'refunded' && ! in_array($from, ['shipped', 'delivered'], true))) {
                $this->release($locked, 'order_'.$to);
            }
            if (in_array($to, ['cancelled', 'refunded'], true)) {
                $this->delivery->revoke($locked);
                app(GiftCards::class)->release($locked);
                app(GiftCards::class)->void($locked);
            }
            $this->record($locked, $from, $to);
        });
        $order->refresh();

        if ($to === 'paid') {
            $this->delivery->deliver($order);
            app(GiftCards::class)->activate($order);
            app(Subscribers::class)->activate($order);
        }
        if ($notify) {
            $this->notify($order);
        }
    }

    /** Moves an order that has not left yet to another location. Totals stay the same; only the places change. */
    public function setLocation(Order $order, string $locationId): void
    {
        DB::transaction(function () use ($order, $locationId) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! in_array($locked->status, ['pending_payment', 'paid', 'processing', 'ready_for_shipment'], true)) {
                throw ValidationException::withMessages(['status' => 'This order has already left, so its location cannot change.']);
            }
            if (! Locations::enabled($locked->business_id)) {
                throw ValidationException::withMessages(['status' => 'Your plan does not include multiple locations.']);
            }
            $parts = $locked->items()->where('stock_taken', true)->get()
                ->flatMap(fn ($i) => $i->components ?? [['product_id' => $i->product_id, 'variant_key' => $i->variant_key, 'quantity' => $i->quantity, 'taken' => true]])
                ->where('taken', true);
            $products = Product::withTrashed()->whereIn('id', $parts->pluck('product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $locked->update(['location_id' => $locationId]);

            $sold = [];
            foreach ($parts as $part) {
                if ($product = $products->get($part['product_id'])) {
                    $pool = Locations::pool($product, $part['variant_key']);
                    $sold[$product->id.'|'.$pool] = [$product, $pool, ($sold[$product->id.'|'.$pool][2] ?? 0) + $part['quantity']];
                }
            }
            $locations = app(Locations::class);
            foreach ($sold as [$product, $pool, $quantity]) {
                $locations->giveBack($product, $pool, $quantity, $locked->id);
                // The total is already down by this order, so add it back to see what each place had.
                if (($total = Locations::total($product, $pool)) !== null) {
                    $locations->sell($product, $pool, $quantity, $locked->id, $total + $quantity);
                }
            }
        });
        $order->refresh();
    }

    public function notify(Order $order): void
    {
        $customer = $order->customer;
        if ($customer?->email) {
            $business = \App\Models\Business::findOrFail($order->business_id);
            Mail::to($customer->email)->queue(new OrderStatusMail($business->name, $order->reference, str_replace('_', ' ', $order->status), $order->currency.' '.number_format($order->total_minor / 100, 2)));
        }
    }

    private function fill(Order $order, Customer $customer, array $lines, ?string $code, ?string $zone, bool $public = false): void
    {
        $subtotal = 0;
        // Lock every product involved, parts of bundles included, in one fixed order to avoid deadlocks.
        $ids = collect($lines)->pluck('product_id');
        $ids = $ids->merge(BundleItem::whereIn('bundle_id', $ids)->pluck('product_id'))->unique();
        $locked = Product::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

        // Keep a location already set on the order; otherwise pick one that can fill all of it.
        if (! $order->location_id) {
            $order->update(['location_id' => app(Locations::class)->choose($order->business_id, $lines, $customer->country)]);
        }

        $business = Business::findOrFail($order->business_id);
        $rate = $order->fx_rate ? (float) $order->fx_rate : null;

        foreach (collect($lines)->sortBy('product_id') as $line) {
            $product = $locked->get($line['product_id']);
            $qty = (int) $line['quantity'];
            if (! $product || $product->status !== 'active' || $qty < 1) {
                throw ValidationException::withMessages(['items' => 'One of those products is not on sale.']);
            }
            if ($product->currency !== ($rate ? $business->currency : $order->currency)) {
                throw ValidationException::withMessages(['items' => $product->name.' is priced in '.$product->currency.', not '.$order->currency.'.']);
            }
            if ($product->type === 'bundle') {
                $components = $this->takeBundle($product, $qty, $order, $locked);
                $unit = $rate ? Selling::price($product, null, $order->currency, $rate) : $product->price_minor;
                $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'type' => 'bundle', 'price_minor' => $unit, 'quantity' => $qty, 'components' => $components, 'stock_taken' => in_array(true, array_column($components, 'taken'), true)]);
                $subtotal += $unit * $qty;
                continue;
            }
            $key = ($line['variant'] ?? '') ?: null;
            $variant = InventoryService::variant($product, $key);
            if (($product->variants ?: false) && ! $variant) {
                throw ValidationException::withMessages(['items' => 'Choose an option for '.$product->name.'.']);
            }
            // Wholesale quantity counts every option of the same product together.
            $together = (int) collect($lines)->where('product_id', $product->id)->sum('quantity');
            $retail = (int) ($variant['price_minor'] ?? $product->price_minor);
            $price = Wholesale::price($product, $retail, $together, $customer, $public);
            if ($rate) {
                $local = Selling::price($product, $variant ? $key : null, $order->currency, $rate);
                $price = $price < $retail ? min($local, Fx::convert($price, $rate)) : $local;
            }
            $taken = $this->inventory->change($product, $variant ? $key : null, -$qty, 'order', $order->reference, $order->id);
            $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'variant' => $variant['name'] ?? null, 'variant_key' => $variant ? $key : null, 'type' => $product->type, 'price_minor' => $price, 'quantity' => $qty, 'stock_taken' => $taken]);
            $subtotal += $price * $qty;
        }

        $off = 0;
        $discount = null;
        if ($code) {
            $discount = Discount::where('code', Str::upper(trim($code)))->lockForUpdate()->first();
            // Discount amounts and minimums are written in the shop's currency.
            $inShop = $rate ? (int) round($subtotal / $rate) : $subtotal;
            if (! $discount || ! $discount->usable($inShop)) {
                throw ValidationException::withMessages(['discount_code' => 'That discount code cannot be used on this order.']);
            }
            $off = $rate && $discount->type !== 'percent' ? min($subtotal, Fx::convert($discount->amountOff($inShop), $rate)) : $discount->amountOff($subtotal);
            $discount->increment('used');
        }
        // Only things that must be delivered carry a delivery fee.
        $physical = $order->items()->get()->contains(fn ($i) => $i->components ? collect($i->components)->contains('type', '!=', 'digital') : $i->type !== 'digital');
        $delivery = $physical ? DeliveryZones::pick($business->zones(), $customer->country, $zone) : null;
        if ($rate && $delivery) {
            $delivery['fee_minor'] = Fx::convert($delivery['fee_minor'], $rate);
            $delivery['free_over_minor'] = $delivery['free_over_minor'] === null ? null : Fx::convert($delivery['free_over_minor'], $rate);
        }
        $free = $delivery && ($discount?->type === 'shipping' || ($delivery['free_over_minor'] !== null && $subtotal - $off >= $delivery['free_over_minor']));
        $shipping = $delivery && ! $free ? $delivery['fee_minor'] : 0;

        $percent = $business->taxPercent($customer->country);
        $taxable = $subtotal - $off + ($business->tax_shipping ? $shipping : 0);
        // Inclusive prices already contain the tax, so it is only shown; otherwise it is added.
        $inclusive = (bool) $business->tax_inclusive;
        $tax = (int) round($inclusive ? $taxable * $percent / (100 + $percent) : $taxable * $percent / 100);
        $order->update(['discount_code' => $discount?->code, 'discount_minor' => $off, 'shipping_minor' => $shipping, 'delivery_zone' => $delivery['name'] ?? null, 'tax_percent' => $percent, 'tax_minor' => $tax, 'tax_inclusive' => $inclusive, 'total_minor' => $subtotal - $off + $shipping + ($inclusive ? 0 : $tax)]);
    }

    /** Takes each part from stock and remembers exactly what was taken, so a later edit to the bundle cannot skew a refund. */
    private function takeBundle(Product $bundle, int $qty, Order $order, $locked): array
    {
        $parts = $bundle->bundleItems()->orderBy('product_id')->get();
        $fail = fn () => throw ValidationException::withMessages(['items' => $bundle->name.' cannot be sold: something in it is no longer on sale.']);
        if ($parts->isEmpty()) {
            $fail();
        }

        return $parts->map(function ($part) use ($qty, $order, $locked, $fail) {
            $product = $locked->get($part->product_id);
            if (! $product || $product->status !== 'active' || ($product->variants && ! InventoryService::variant($product, $part->variant_key))) {
                $fail();
            }
            $total = $part->quantity * $qty;

            return ['product_id' => $product->id, 'name' => $product->name, 'variant_key' => $part->variant_key, 'type' => $product->type, 'quantity' => $total,
                'taken' => $this->inventory->change($product, $part->variant_key, -$total, 'order', $order->reference, $order->id)];
        })->all();
    }

    /** Puts stock and the discount use back. */
    private function release(Order $order, string $reason): void
    {
        $back = [];
        foreach ($order->items()->where('stock_taken', true)->get() as $item) {
            $parts = $item->components ?? [['product_id' => $item->product_id, 'variant_key' => $item->variant_key, 'quantity' => $item->quantity, 'taken' => true]];
            foreach ($parts as $part) {
                if ($part['taken']) {
                    $back[] = $part;
                }
            }
            $item->update(['stock_taken' => false]);
        }
        // A product deleted since the sale still gets its stock back.
        $locked = Product::withTrashed()->whereIn('id', array_column($back, 'product_id'))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($back as $part) {
            $product = $locked->get($part['product_id']);
            if ($product && (! $part['variant_key'] || InventoryService::variant($product, $part['variant_key']))) {
                $this->inventory->change($product, $part['variant_key'], $part['quantity'], $reason, $order->reference, $order->id);
            }
        }
        if ($order->discount_code) {
            Discount::where('code', $order->discount_code)->where('used', '>', 0)->decrement('used');
        }
    }

    private function record(Order $order, ?string $from, string $to): void
    {
        DB::table('order_events')->insert(['id' => (string) Str::orderedUuid(), 'order_id' => $order->id, 'from_status' => $from, 'to_status' => $to, 'actor' => auth('web')->user()?->email ?? 'system', 'created_at' => now()]);
    }
}
