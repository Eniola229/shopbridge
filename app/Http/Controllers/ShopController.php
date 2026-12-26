<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Customer;
use App\Models\Product;
use App\Services\Commerce\Gate as CommerceGate;
use App\Services\Commerce\GiftCards;
use App\Services\Commerce\Selling;
use App\Services\Features;
use App\Services\Growth\Automations;
use App\Services\Growth\Gate;
use App\Services\InventoryService;
use App\Services\OrderService;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Public order page, reached by QR code or a button on the merchant's website. */
class ShopController extends Controller
{
    public function show(Request $request, string $business)
    {
        $shop = $this->shop($business);
        [$currency, $rate, $lang] = $this->choices($request, $shop);

        $products = Product::where('status', 'active')->where('currency', $shop->currency)->orderBy('name')->limit(200)->get();

        $text = Selling::saved($business, 'shop_translations')[$lang] ?? [];

        return view('site.shop', ['currency' => $currency, 'rate' => $rate, 'lang' => $lang, 'text' => $text,
            'currencies' => array_merge([$shop->currency], array_keys(Selling::currencies($shop))), 'languages' => Selling::languages($business),
            'translated' => Selling::translations($products->pluck('id')->all(), $lang), 'shop' => $shop, 'products' => $products, 'canOrder' => $this->canOrder($business),
            'soldOut' => $this->waitlistOn($business) ? $products->filter(fn ($p) => $this->isSoldOut($p)) : collect(),
            'wholesale' => CommerceGate::allows($business, 'wholesale'),
            'giftCards' => ! $rate && CommerceGate::allows($business, 'gift_cards'),
            'sellCards' => ! $rate && $this->sellsCards($shop),
            // Gift cards and subscriptions stay in the shop's own currency.
            'subscribable' => ! $rate && $this->subscriptionsOn($business) ? $products->filter(fn ($p) => $p->subscribe_every && $p->type !== 'bundle') : collect()]);
    }

    /** The currency (with its rate, null for the shop's own) and language this visitor asked for. */
    private function choices(Request $request, Business $shop): array
    {
        $rates = Selling::currencies($shop);
        $currency = (string) $request->input('currency');
        $languages = Selling::languages($shop->id);
        $lang = in_array($request->input('lang'), $languages, true) ? $request->input('lang') : ($request->getPreferredLanguage($languages) ?: 'en');
        app()->setLocale($lang);

        return isset($rates[$currency]) ? [$currency, $rates[$currency], $lang] : [$shop->currency, null, $lang];
    }

    /** A customer joins the list the existing back-in-stock automation already sends to. */
    public function wait(Request $request, string $business)
    {
        $this->choices($request, $this->shop($business));
        abort_unless($this->waitlistOn($business), 404);
        $data = $request->validate(['product_id' => 'required|uuid', 'name' => 'required|string|max:190', 'email' => 'required|email|max:190']);
        $product = Product::where('status', 'active')->findOrFail($data['product_id']);
        abort_unless($this->isSoldOut($product), 404);
        $email = Str::lower($data['email']);
        $customer = Customer::where('email', $email)->first() ?? Customer::create(['name' => $data['name'], 'email' => $email]);
        $keys = ['customer_id' => $customer->id, 'product_id' => $product->id];
        if (! DB::table('stock_alerts')->where($keys)->whereNull('sent_at')->exists()) {
            DB::table('stock_alerts')->updateOrInsert($keys, ['id' => (string) Str::orderedUuid(), 'business_id' => $business, 'sent_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        }

        return back()->with('done', __('You are on the list. We will tell you when it is back.'));
    }

    private function sellsCards(Business $shop): bool
    {
        return $shop->gift_card_sales && $this->canOrder($shop->id) && CommerceGate::allows($shop->id, 'gift_cards') && CommerceGate::allows($shop->id, 'merchant_payments');
    }

    private function subscriptionsOn(string $business): bool
    {
        return $this->canOrder($business) && CommerceGate::allows($business, 'product_subscriptions') && CommerceGate::allows($business, 'merchant_payments');
    }

    /** Unpaid orders hold stock, so cap how many this public page can open per hour. Call inside a transaction. */
    private function ensureNotFlooded(string $business): void
    {
        DB::table('businesses')->where('id', $business)->lockForUpdate()->first();
        $recent = DB::table('orders')->where(['business_id' => $business, 'status' => 'pending_payment'])
            ->where('note', 'like', 'Web order%')->where('created_at', '>', now()->subHour())->count();
        if ($recent >= 30) {
            throw ValidationException::withMessages(['q' => 'This shop is busy. Please try again later.']);
        }
    }

    public function buyCard(Request $request, string $business, OrderService $orders)
    {
        $shop = $this->shop($business);
        abort_unless($this->sellsCards($shop), 403);
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:100000', 'name' => 'required|string|max:190', 'email' => 'required|email|max:190',
            'recipient_email' => 'required|email|max:190', 'recipient_name' => 'nullable|string|max:190', 'message' => 'nullable|string|max:500']);

        $order = DB::transaction(function () use ($shop, $business, $data, $orders) {
            $this->ensureNotFlooded($business);
            $customer = Customer::where('email', Str::lower($data['email']))->first() ?? Customer::create(['name' => $data['name'], 'email' => Str::lower($data['email'])]);
            $id = (string) Str::orderedUuid();
            $minor = (int) round($data['amount'] * 100);
            $order = $orders->createGiftCardOrder($customer, $id, $minor, $shop->currency);
            DB::table('gift_cards')->insert(['id' => $id, 'business_id' => $business, 'code' => GiftCards::code(), 'currency' => $shop->currency,
                'initial_minor' => $minor, 'balance_minor' => $minor, 'active' => false, 'pending' => true, 'purchase_order_id' => $order->id,
                'recipient_email' => Str::lower($data['recipient_email']), 'recipient_name' => $data['recipient_name'] ?? null,
                'message' => $data['message'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            $order->update(['pay_token' => Str::random(40)]);

            return $order;
        });

        return redirect()->route('pay.show', $order->pay_token);
    }

    public function subscribe(Request $request, string $business, OrderService $orders)
    {
        $this->shop($business);
        abort_unless($this->subscriptionsOn($business), 403);
        $data = $request->validate(['product_id' => 'required|uuid', 'variant' => 'nullable|string|max:190', 'quantity' => 'required|integer|min:1|max:20',
            'name' => 'required|string|max:190', 'email' => 'required|email|max:190', 'country' => 'required|alpha|size:2']);
        $product = Product::where('status', 'active')->whereNotNull('subscribe_every')->where('type', '!=', 'bundle')->findOrFail($data['product_id']);

        $order = DB::transaction(function () use ($business, $data, $product, $orders) {
            $this->ensureNotFlooded($business);
            $customer = Customer::where('email', Str::lower($data['email']))->first()
                ?? Customer::create(['name' => $data['name'], 'email' => Str::lower($data['email']), 'country' => Str::upper($data['country'])]);
            $order = $orders->create($customer, [['product_id' => $product->id, 'variant' => $data['variant'] ?? null, 'quantity' => (int) $data['quantity']]], 'Web order, subscription', public: true);
            $order->update(['pay_token' => Str::random(40)]);
            DB::table('product_subscriptions')->insert(['id' => (string) Str::orderedUuid(), 'business_id' => $business, 'customer_id' => $customer->id,
                'product_id' => $product->id, 'variant_key' => $data['variant'] ?? null, 'quantity' => (int) $data['quantity'], 'every' => $product->subscribe_every,
                'first_order_id' => $order->id, 'last_order_id' => $order->id, 'created_at' => now(), 'updated_at' => now()]);

            return $order;
        });

        return redirect()->route('pay.show', $order->pay_token);
    }

    /** Reached by a signed link in the subscriber's email. Works whatever the shop's plan is. */
    public function cancelSubscription(Request $request, string $business, string $subscription)
    {
        $sub = DB::table('product_subscriptions')->where(['id' => $subscription, 'business_id' => $business])->first();
        abort_unless($sub, 404);
        if ($request->isMethod('post')) {
            DB::table('product_subscriptions')->where('id', $sub->id)->update(['status' => 'cancelled', 'updated_at' => now()]);
        }

        return view('site.subscription-cancel', ['shop' => Business::findOrFail($business), 'cancelled' => $request->isMethod('post') || $sub->status === 'cancelled',
            'product' => DB::table('products')->where('id', $sub->product_id)->value('name')]);
    }

    private function canOrder(string $business): bool
    {
        return app(Features::class)->for('qr_ordering', PlanLimits::root($business))['enabled'];
    }

    /** Only offered while the message would really be sent. */
    private function waitlistOn(string $business): bool
    {
        return $this->canOrder($business) && Automations::settings($business, 'back_in_stock')['enabled'] && Gate::allows($business, 'automation');
    }

    /** Same stock count the back-in-stock sender uses, so a sign-up is not answered at once. */
    private function isSoldOut(Product $p): bool
    {
        $stock = $p->variants ? (collect($p->variants)->contains(fn ($v) => ($v['stock'] ?? null) !== null) ? collect($p->variants)->sum('stock') : null) : $p->stock;

        return $p->type !== 'bundle' && $stock !== null && $stock < 1;
    }

    public function order(Request $request, string $business, OrderService $orders)
    {
        $shop = $this->shop($business);
        abort_unless($this->canOrder($business), 403);
        [$currency, , $lang] = $this->choices($request, $shop);
        $data = $request->validate([
            'name' => 'required|string|max:190', 'email' => 'required|email|max:190', 'phone' => 'nullable|string|max:40',
            'country' => 'required|alpha|size:2', 'table' => 'nullable|string|max:30', 'code' => 'nullable|string|max:40', 'gift_card' => 'nullable|string|max:20', 'q' => 'required|array|max:200', 'q.*' => 'nullable|integer|min:0|max:1000',
        ]);
        $lines = [];
        foreach ($data['q'] as $key => $qty) {
            [$id, $variant] = array_pad(explode('|', (string) $key, 2), 2, null);
            if ($qty > 0 && Str::isUuid($id)) {
                $lines[] = ['product_id' => $id, 'variant' => $variant, 'quantity' => (int) $qty];
            }
        }
        if (! $lines || count($lines) > 30) {
            throw ValidationException::withMessages(['q' => __('Choose between 1 and 30 items.')]);
        }
        // More than 20 of one line is only for products with a public wholesale price.
        $bulk = CommerceGate::allows($business, 'wholesale')
            ? Product::whereNotNull('wholesale_price_minor')->where('wholesale_approved_only', false)->pluck('id')->all() : [];
        if (collect($lines)->contains(fn ($l) => $l['quantity'] > 20 && ! in_array($l['product_id'], $bulk, true))) {
            throw ValidationException::withMessages(['q' => __('You can order up to 20 of that item.')]);
        }

        $order = DB::transaction(function () use ($business, $data, $lines, $orders, $currency, $lang) {
            $this->ensureNotFlooded($business);
            $customer = Customer::where('email', Str::lower($data['email']))->first()
                ?? Customer::create(['name' => $data['name'], 'email' => Str::lower($data['email']), 'phone' => $data['phone'] ?? null, 'country' => Str::upper($data['country'])]);

            $order = $orders->create($customer, $lines, 'Web order'.(empty($data['table']) ? '' : ', table '.$data['table']), $data['code'] ?? null, public: true, currency: $currency);
            $order->update(['locale' => $lang]);
            if (! empty($data['gift_card'])) {
                // A refusal here also undoes the order and its stock.
                app(GiftCards::class)->apply($order, $data['gift_card']);
            }

            return $order;
        });

        if ($order->gift_card_id && $order->amountDue() === 0) {
            $orders->move($order, 'paid', true);

            return back()->with('done', __('Order :reference paid with your gift card.', ['reference' => $order->reference]));
        }

        if (app(Features::class)->for('merchant_payments', $business)['enabled']) {
            $order->update(['pay_token' => Str::random(40)]);

            return redirect()->route('pay.show', $order->pay_token);
        }

        return back()->with('done', __('Order :reference received. The shop will contact you about payment.', ['reference' => $order->reference]));
    }

    private function shop(string $id): Business
    {
        $shop = Business::find($id);
        abort_unless($shop && $shop->web_ordering && ! \App\Services\PlanStatus::lapsed($id), 404);
        app()->instance('tenancy.business', $id); // every tenant query below is this shop's

        return $shop;
    }

    public static function variantKey(array $variant): string
    {
        return (string) InventoryService::key($variant);
    }
}
