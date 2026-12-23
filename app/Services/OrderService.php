<?php

namespace App\Services;

use App\Mail\OrderStatusMail;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Product;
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
    public function create(Customer $customer, array $lines, ?string $note = null, ?string $code = null): Order
    {
        return DB::transaction(function () use ($customer, $lines, $note, $code) {
            $business = auth('web')->user()->business();
            $order = Order::create(['customer_id' => $customer->id, 'reference' => 'SB-'.Str::upper(Str::random(10)), 'status' => 'pending_payment', 'currency' => $business->currency, 'total_minor' => 0, 'note' => $note]);
            $this->fill($order, $customer, $lines, $code);
            $this->record($order, null, 'pending_payment');

            return $order;
        });
    }

    /** Only an order that has not been paid can have its items changed. */
    public function update(Order $order, array $lines, ?string $note, ?string $code): void
    {
        DB::transaction(function () use ($order, $lines, $note, $code) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending_payment') {
                throw ValidationException::withMessages(['items' => 'Only orders waiting for payment can be edited.']);
            }
            $this->release($locked, 'order_edited');
            $locked->items()->delete();
            $locked->update(['note' => $note]);
            $this->fill($locked, $locked->customer, $lines, $code);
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
            }
            $this->record($locked, $from, $to);
        });
        $order->refresh();

        if ($to === 'paid') {
            $this->delivery->deliver($order);
        }
        if ($notify) {
            $this->notify($order);
        }
    }

    public function notify(Order $order): void
    {
        $customer = $order->customer;
        if ($customer?->email) {
            $business = auth('web')->user()->business();
            Mail::to($customer->email)->queue(new OrderStatusMail($business->name, $order->reference, str_replace('_', ' ', $order->status), $order->currency.' '.number_format($order->total_minor / 100, 2)));
        }
    }

    private function fill(Order $order, Customer $customer, array $lines, ?string $code): void
    {
        $subtotal = 0;
        foreach (collect($lines)->sortBy('product_id') as $line) {
            $product = Product::whereKey($line['product_id'])->lockForUpdate()->first();
            $qty = (int) $line['quantity'];
            if (! $product || $product->status !== 'active' || $qty < 1) {
                throw ValidationException::withMessages(['items' => 'One of those products is not on sale.']);
            }
            if ($product->currency !== $order->currency) {
                throw ValidationException::withMessages(['items' => $product->name.' is priced in '.$product->currency.', not '.$order->currency.'.']);
            }
            $key = ($line['variant'] ?? '') ?: null;
            $variant = InventoryService::variant($product, $key);
            if (($product->variants ?: false) && ! $variant) {
                throw ValidationException::withMessages(['items' => 'Choose an option for '.$product->name.'.']);
            }
            $price = $variant['price_minor'] ?? $product->price_minor;
            $taken = $this->inventory->change($product, $variant ? $key : null, -$qty, 'order', $order->reference, $order->id);
            $order->items()->create(['product_id' => $product->id, 'name' => $product->name, 'variant' => $variant['name'] ?? null, 'variant_key' => $variant ? $key : null, 'type' => $product->type, 'price_minor' => $price, 'quantity' => $qty, 'stock_taken' => $taken]);
            $subtotal += $price * $qty;
        }

        $off = 0;
        $discount = null;
        if ($code) {
            $discount = Discount::where('code', Str::upper(trim($code)))->lockForUpdate()->first();
            if (! $discount || ! $discount->usable($subtotal)) {
                throw ValidationException::withMessages(['discount_code' => 'That discount code cannot be used on this order.']);
            }
            $off = $discount->amountOff($subtotal);
            $discount->increment('used');
        }
        $percent = auth('web')->user()->business()->taxPercent($customer->country);
        $tax = (int) round(($subtotal - $off) * $percent / 100);
        $order->update(['discount_code' => $discount?->code, 'discount_minor' => $off, 'tax_percent' => $percent, 'tax_minor' => $tax, 'total_minor' => $subtotal - $off + $tax]);
    }

    /** Puts stock and the discount use back. */
    private function release(Order $order, string $reason): void
    {
        foreach ($order->items()->where('stock_taken', true)->get()->sortBy('product_id') as $item) {
            // A product deleted since the sale still gets its stock back.
            $product = Product::withTrashed()->whereKey($item->product_id)->lockForUpdate()->first();
            if ($product && (! $item->variant_key || InventoryService::variant($product, $item->variant_key))) {
                $this->inventory->change($product, $item->variant_key, $item->quantity, $reason, $order->reference, $order->id);
            }
            $item->update(['stock_taken' => false]);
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
