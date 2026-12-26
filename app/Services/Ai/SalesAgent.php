<?php

namespace App\Services\Ai;

use App\Models\AiApproval;
use App\Models\Business;
use App\Models\Connection;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Order;
use App\Models\Product;
use App\Services\AvailabilityChecker;
use App\Services\Billing\BachsClient;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Outbox;
use App\Services\Channels\Team;
use App\Services\Features;
use App\Services\OrderService;
use App\Services\Payments\PaymentService;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Answers customers. The model proposes words and actions; every price, stock number, order and
 * link comes from the database, and every action is checked against the owner's permissions.
 * Call only with tenancy.business set to the conversation's business.
 */
class SalesAgent
{
    private bool $wholesale = false;

    private bool $approvedBuyer = false;

    public function __construct(
        private AiRouter $ai,
        private Outbox $outbox,
        private PlanLimits $limits,
        private Features $features,
        private OrderService $orders,
        private ChatMedia $media,
        private AvailabilityChecker $checker,
    ) {
    }

    /** Is the assistant answering for this business right now? */
    public static function active(string $businessId): bool
    {
        $b = Business::find($businessId);
        if (! $b || ! Permissions::settings($b)['agent'] || \App\Models\Setting::bool('ai.kill')) {
            return false;
        }
        // A business that has lapsed gets its messages but no automatic answers.
        if (app(BachsClient::class)->configured() && ! $b->plan_id) {
            return false;
        }

        return app(Features::class)->for('ai_sales_agent', $businessId)['enabled'] && (bool) Models::forTask('sales_agent');
    }

    public function reply(Message $m): void
    {
        $to = Conversation::findOrFail($m->conversation_id);
        $business = Business::findOrFail($m->business_id);
        if (! $this->mayAnswer($to)) {
            return;
        }
        // Several quick messages get one answer, to the latest.
        if (Message::where('conversation_id', $to->id)->where('direction', 'in')->where('id', '>', $m->id)->exists()) {
            return;
        }
        $words = $this->words($m, $to);
        if ($words === null) {
            return;
        }
        $this->countConversation($to);

        $seen = $m->type === 'image' && $m->media_key ? $this->lookAt($m) : null;
        $search = $words.' '.($seen ? implode(' ', array_column($seen['matches'], 'name')) : '');
        $context = $this->context($business, $to, $search);
        $answer = $this->ask($business, $to, $context, $words, $seen);
        // One more look in the catalogue if the model asks for it.
        if (! empty($answer['search']) && is_array($answer['search'])) {
            $context['products'] = $this->products(implode(' ', array_filter($answer['search'], 'is_string')));
            $answer = $this->ask($business, $to, $context, $words, $seen);
        }

        // A person may have taken over while the model was thinking.
        if (! $this->mayAnswer($to->refresh())) {
            return;
        }
        $this->remember($to, $answer);
        $text = trim((string) ($answer['reply'] ?? ''));
        $action = is_array($answer['action'] ?? null) ? $answer['action'] : [];
        $type = (string) ($action['type'] ?? '');

        if ($text !== '' && ! self::amountsAreKnown($text, json_encode($context))) {
            $this->handOff($to, 'The assistant was about to quote a price that is not in your records, so it was not sent.');

            return;
        }
        $extra = $type !== '' && $type !== 'handoff' ? $this->act($business, $to, $type, $action) : null;
        $text = trim($text.($extra ? "\n\n".$extra : ''));
        if ($text !== '') {
            $this->say($to, $text);
        }
        if ($type === 'handoff') {
            $this->handOff($to, 'The assistant handed this conversation to you: '.Str::limit((string) ($action['reason'] ?? 'the customer needs a person'), 200));
        } elseif (($answer['sentiment'] ?? null) === 'negative' && $this->limits->limit('sentiment', $business->id) !== 0) {
            Team::tell($to, 'A customer seems unhappy', $to->label().' may need you. Open the conversation to take over.', null);
        }
    }

    private function mayAnswer(Conversation $to): bool
    {
        $c = $to->channelConnection()->withoutGlobalScope('business')->first();

        return $c && $c->auto_reply && $c->status === 'active' && $to->mode === 'auto' && self::active($to->business_id)
            && ! \App\Services\Channels\Channels::block($c);
    }

    /** What the customer said, as text. Null when there is nothing to answer. */
    private function words(Message $m, Conversation $to): ?string
    {
        if ($m->type === 'audio' && $m->media_key) {
            $this->limits->ensureEnabled('voice', 'voice', $m->business_id);
            $heard = $this->ai->transcribe($this->media->bytes($m), 'voice.'.(ChatMedia::TYPES[$m->media_mime] ?? 'ogg'));
            if ($heard !== '') {
                $this->outbox->note($to, 'Voice note, as heard: '.mb_substr($heard, 0, 800));
            }

            return $heard === '' ? null : $heard;
        }
        if ($m->type === 'image') {
            return (string) $m->body === '' ? '(sent a picture)' : (string) $m->body;
        }

        return trim((string) $m->body) === '' ? null : mb_substr((string) $m->body, 0, 2000);
    }

    /** One AI conversation per customer thread per billing month. */
    private function countConversation(Conversation $to): void
    {
        $period = $this->limits->period($to->business_id, 'ai_conversations');
        $mark = ['conversation_id' => $to->id, 'period' => $period];
        if (! DB::table('ai_conversation_marks')->insertOrIgnore($mark)) {
            return;
        }
        try {
            $this->limits->take($to->business_id, 'ai_conversations', 1);
        } catch (AiBlocked $e) {
            DB::table('ai_conversation_marks')->where($mark)->delete();
            throw $e;
        }
    }

    private function lookAt(Message $m): ?array
    {
        try {
            $this->limits->reserve($m->business_id, 'availability_checks');
        } catch (\Throwable) {
            return null;
        }
        try {
            return $this->checker->check($this->checker->image($this->media->bytes($m)));
        } catch (\Throwable $e) {
            $this->limits->refund($m->business_id, 'availability_checks');
            report($e);

            return null;
        }
    }

    private function context(Business $b, Conversation $to, string $search): array
    {
        $money = fn (?int $minor, ?string $currency = null) => ($currency ?: $b->currency).' '.number_format((int) $minor / 100, 2);
        $customer = $to->customer_id ? Customer::find($to->customer_id) : null;
        $this->wholesale = \App\Services\Commerce\Gate::allows($b->id, 'wholesale');
        $this->approvedBuyer = (bool) $customer?->wholesale;

        return [
            'shop' => ['name' => $b->name, 'about' => Str::limit((string) $b->description, 800), 'phone' => $b->phone, 'address' => $b->address,
                'return_policy' => Str::limit((string) $b->return_policy, 1500), 'refund_policy' => Str::limit((string) $b->refund_policy, 1500),
                'shipping_policy' => Str::limit((string) $b->shipping_policy, 1500), 'currency' => $b->currency,
                'delivery' => collect($b->zones())->map(fn ($z) => ['zone' => $z['name'], 'countries' => $z['countries'], 'fee' => $money($z['fee_minor']), 'free_over' => $z['free_over_minor'] === null ? null : $money($z['free_over_minor'])])->all(),
                'pays_with' => Connection::whereIn('provider', array_keys(PaymentService::NAMES))->pluck('provider')->map(fn ($p) => PaymentService::NAMES[$p])->values()->all()],
            'customer' => ['name' => $customer?->name ?? $to->contact_name, 'remembered' => $customer?->ai_notes,
                'orders' => $customer ? $customer->orders()->latest()->limit(5)->get()->map(fn ($o) => ['reference' => $o->reference, 'status' => str_replace('_', ' ', $o->status), 'total' => $money($o->total_minor, $o->currency)])->all() : []],
            'categories' => Product::where('status', 'active')->whereNotNull('category')->distinct()->limit(50)->pluck('category')->all(),
            'products' => $this->products($search),
        ];
    }

    /** Up to 12 products on sale that match the words, with live price and stock. */
    private function products(string $search): array
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($search)))->filter(fn ($w) => mb_strlen($w) > 2)->unique()->take(20);
        $all = Product::where('status', 'active')->latest()->limit(1000)->get();
        $ranked = $all->map(fn ($p) => [$p, $words->sum(fn ($w) => (str_contains(mb_strtolower($p->name.' '.$p->category), $w) ? 3 : 0) + (str_contains(mb_strtolower((string) $p->description), $w) ? 1 : 0))])
            ->sortByDesc(fn ($x) => $x[1])->take(12)->pluck(0);

        return $ranked->map(function (Product $p) {
            $bulk = $this->wholesale && $p->wholesale_price_minor !== null && (! $p->wholesale_approved_only || $this->approvedBuyer);
            $price = fn ($minor) => $p->currency.' '.number_format((int) $minor / 100, 2);

            return [
                'id' => $p->id, 'name' => $p->name, 'category' => $p->category, 'price' => $price($p->price_minor), 'about' => Str::limit((string) $p->description, 300),
                'stock' => $p->type === 'digital' ? 'always available' : ($p->availableStock() ?? 'not tracked'),
                'options' => collect($p->type === 'bundle' ? [] : ($p->variants ?? []))->map(fn ($v) => ['name' => $v['name'], 'price' => $price($v['price_minor'] ?? $p->price_minor), 'stock' => $v['stock'] ?? $p->stock ?? 'not tracked'])->all(),
                'wholesale' => $bulk ? $price($p->wholesale_price_minor).' each from '.$p->wholesale_min_qty.' units' : null,
                // Only when there is more than one place, so pickup and "where is it" questions can be answered.
                'stock_by_location' => $this->byLocation($p),
                'names_in_other_languages' => \Illuminate\Support\Facades\DB::table('product_translations')->where('product_id', $p->id)->pluck('name', 'locale')->filter()->all() ?: null,
                'goes_with' => $p->related()->where('status', 'active')->limit(3)->pluck('name')->all(),
            ];
        })->values()->all();
    }

    private function byLocation(Product $p): ?array
    {
        $places = \App\Services\Commerce\Locations::all($p->business_id)->where('active', true);
        if ($places->count() < 2 || $p->type !== 'physical') {
            return null;
        }
        $locations = app(\App\Services\Commerce\Locations::class);
        $label = fn ($rows) => collect($rows)->mapWithKeys(fn ($n, $name) => [$name.(($city = $places->firstWhere('name', $name)?->city) ? ', '.$city : '') => $n])->all();
        $out = $p->stock === null ? [] : ['all' => $label($locations->breakdown($p, '', $places))];
        foreach ($p->variants ?? [] as $v) {
            if (($v['stock'] ?? null) !== null) {
                $out[$v['name']] = $label($locations->breakdown($p, \App\Services\InventoryService::key($v), $places));
            }
        }

        return $out ?: null;
    }

    private function ask(Business $b, Conversation $to, array $context, string $words, ?array $seen): array
    {
        $allowed = collect(Permissions::ACTIONS)->keys()->filter(fn ($a) => Permissions::mode($b, $a) !== 'off')->values()->all();
        // Payment links are sent with a new order, or again for an unpaid one.
        $translate = $this->limits->limit('translation', $b->id) !== 0;
        $system = Skills::for('sales_agent')."\n".Skills::also('safety', 'recommendations', ...($translate ? ['translation'] : []), ...($this->limits->limit('sentiment', $b->id) !== 0 ? ['sentiment'] : []))
            ."\nOwner's style: ".Str::limit((string) $b->ai_personality, 800)
            ."\nLanguages: ".($translate ? 'answer in the customer\'s language' : 'answer only in '.($b->ai_languages ?: 'English'))
            ."\nQuote prices exactly as written in the data. Do not add up totals; the shop does that."
            ."\nActions you may ask for: ".($allowed ? implode(', ', $allowed) : 'none').'. You can always ask for handoff.'
            ."\nReply with JSON only: {\"reply\":\"text for the customer\",\"search\":[words to look up in the catalogue, only if the data lacks the product],"
            ."\"action\":null or one of {\"type\":\"handoff\",\"reason\":\"\"} | {\"type\":\"create_orders\",\"items\":[{\"product_id\":\"\",\"quantity\":1,\"variant\":null}],\"name\":\"\",\"email\":\"\",\"phone\":\"\",\"zone\":null} (only after the customer has clearly confirmed)"
            ." | {\"type\":\"payment_links\",\"reference\":\"\"} | {\"type\":\"cancel_orders\",\"reference\":\"\"} | {\"type\":\"refunds\",\"reference\":\"\",\"reason\":\"\"} | {\"type\":\"discounts\",\"reference\":\"\",\"reason\":\"\"},"
            .'"sentiment":"positive|neutral|negative","language":"","remember":"a lasting preference the customer stated, or empty"}';
        $history = Message::where('conversation_id', $to->id)->where('sender', '!=', 'system')->orderByDesc('id')->limit(12)->get()->reverse()
            ->map(fn ($x) => ['from' => $x->direction === 'in' ? 'customer' : 'shop', 'text' => Str::limit((string) ($x->body ?? '('.$x->type.')'), 600)])->values()->all();
        $text = $this->ai->complete($system, json_encode(['shop_data' => $context, 'conversation' => $history, 'latest_from_customer' => $words,
            'their_picture_matches' => $seen]), 'sales_agent');
        $data = preg_match('/\{.*\}/s', $text, $found) ? json_decode($found[0], true) : null;
        if (! is_array($data)) {
            throw new \RuntimeException('The AI reply could not be read.');
        }

        return $data;
    }

    /** Refuses a reply that states money the records do not contain. */
    public static function amountsAreKnown(string $reply, string $data): bool
    {
        $codes = '(?:USD|GBP|EUR|NGN|GHS|KES|ZAR|CAD|AUD|INR|AED|XOF|XAF|JPY|CNY|[$£€₦₹¥₵])';
        $number = '\d(?:[\d,]*\d)?(?:\.\d+)?';
        preg_match_all("/$codes\\s?($number)|($number)\\s?$codes/u", $reply, $said);
        preg_match_all("/$number/", $data, $known);
        $have = array_flip(array_map(fn ($n) => number_format((float) str_replace(',', '', $n), 2, '.', ''), $known[0]));
        foreach (array_filter(array_merge($said[1], $said[2]), 'strlen') as $n) {
            if (! isset($have[number_format((float) str_replace(',', '', $n), 2, '.', '')])) {
                return false;
            }
        }

        return true;
    }

    private function remember(Conversation $to, array $answer): void
    {
        $fill = [];
        if (in_array($answer['sentiment'] ?? null, ['positive', 'neutral', 'negative'], true)) {
            $fill['sentiment'] = $answer['sentiment'];
        }
        if (is_string($answer['language'] ?? null)) {
            $fill['language'] = mb_substr($answer['language'], 0, 20);
        }
        if ($fill) {
            $to->forceFill($fill)->save();
        }
        $note = is_string($answer['remember'] ?? null) ? trim($answer['remember']) : '';
        // Card or account numbers are never kept.
        if ($note !== '' && $to->customer_id && ! preg_match('/(?:\d[ -]?){9,}/', $note) && ($customer = Customer::find($to->customer_id))) {
            if (! str_contains((string) $customer->ai_notes, $note)) {
                $customer->forceFill(['ai_notes' => mb_substr(trim($customer->ai_notes."\n".mb_substr($note, 0, 200)), -1000)])->save();
            }
        }
    }

    /** Returns text to add to the reply, written from the database. */
    private function act(Business $b, Conversation $to, string $type, array $action): ?string
    {
        if (! isset(Permissions::ACTIONS[$type]) || Permissions::mode($b, $type) === 'off') {
            $this->handOff($to, 'The customer asked for something the assistant is not allowed to do.');

            return 'I have asked a member of the team to help with that.';
        }
        $mode = Permissions::mode($b, $type);
        if ($type === 'create_orders') {
            $lines = $this->lines($action['items'] ?? null);
            if (! $lines) {
                return 'Which item would you like, and how many?';
            }
            $payload = ['lines' => $lines, 'name' => Str::limit(trim((string) ($action['name'] ?? '')), 180, ''), 'email' => filter_var($action['email'] ?? null, FILTER_VALIDATE_EMAIL) ?: null,
                'phone' => preg_match('/^\+?[\d ()-]{6,30}$/', (string) ($action['phone'] ?? '')) ? $action['phone'] : null, 'zone' => is_string($action['zone'] ?? null) ? $action['zone'] : null];
            $summary = 'Order: '.collect($lines)->map(fn ($l) => $l['quantity'].' x '.Product::find($l['product_id'])->name.($l['variant'] ? ' ('.$l['variant'].')' : ''))->join(', ');
            if ($mode === 'ask') {
                $this->askOwner($to, $type, $summary, $payload);

                return 'I have sent your order to the team to confirm.';
            }
            // The same order twice in a few minutes is a repeat, not a second order.
            if (! Cache::add('ai-order:'.$to->id.':'.sha1(json_encode($lines)), 1, now()->addMinutes(10))) {
                return null;
            }
            try {
                return $this->placeOrder($b, $to, $payload);
            } catch (\Illuminate\Validation\ValidationException $e) {
                Cache::forget('ai-order:'.$to->id.':'.sha1(json_encode($lines)));
                $this->handOff($to, 'The assistant could not create an order: '.$e->getMessage());

                return 'I could not place that order myself. Someone from the team will help you.';
            }
        }
        // The rest concern an existing order, which must belong to this customer.
        $order = $to->customer_id ? Order::where('customer_id', $to->customer_id)->where('reference', (string) ($action['reference'] ?? ''))->first() : null;
        if (! $order) {
            $this->handOff($to, 'The customer asked about an order the assistant could not match to them.');

            return 'I could not find that order under your details, so I have asked the team to help.';
        }
        if ($type === 'payment_links') {
            $link = $order->status === 'pending_payment' ? $this->payLink($b, $order) : null;

            return $link ? 'Pay for order '.$order->reference.' here: '.$link : 'Order '.$order->reference.' has nothing to pay through a link.';
        }
        if ($type === 'cancel_orders' && $order->status !== 'pending_payment') {
            $this->handOff($to, 'The customer wants to cancel order '.$order->reference.', which is no longer unpaid.');

            return 'That order can only be cancelled by the team, so I have passed it on.';
        }
        if ($type === 'cancel_orders' && $mode === 'auto') {
            $this->orders->move($order, 'cancelled');

            return 'Order '.$order->reference.' is cancelled.';
        }
        $label = ['cancel_orders' => 'Cancel', 'refunds' => 'Refund', 'discounts' => 'Discount for'][$type];
        $this->askOwner($to, $type, $label.' order '.$order->reference.'. '.Str::limit((string) ($action['reason'] ?? ''), 200), ['order_id' => $order->id]);

        return 'I have passed your request about order '.$order->reference.' to the team.';
    }

    /** Keeps only real, active products of this shop, with sensible quantities. */
    private function lines(mixed $items): array
    {
        $lines = [];
        foreach (array_slice(is_array($items) ? $items : [], 0, 20) as $i) {
            $id = (string) ($i['product_id'] ?? '');
            $qty = (int) ($i['quantity'] ?? 0);
            if ($qty < 1 || $qty > 100 || ! Str::isUuid($id) || ! Product::where('status', 'active')->whereKey($id)->exists()) {
                return [];
            }
            $lines[] = ['product_id' => $id, 'quantity' => $qty, 'variant' => is_string($i['variant'] ?? null) && $i['variant'] !== '' ? $i['variant'] : null];
        }

        return $lines;
    }

    /** Also used when the owner approves. Returns the confirmation text for the customer. */
    public function placeOrder(Business $b, Conversation $to, array $p): string
    {
        $customer = $to->customer_id ? Customer::find($to->customer_id) : null;
        if (! $customer) {
            // Never attach to an existing record on an email or phone typed in chat: that would expose someone's orders.
            $customer = Customer::create([
                'name' => $p['name'] ?: $to->label(),
                'email' => $p['email'] && ! Customer::where('email', $p['email'])->exists() ? $p['email'] : null,
                'phone' => $to->contact_phone ?: $p['phone'],
            ]);
            $to->forceFill(['customer_id' => $customer->id])->save();
        }
        $note = 'Created by the assistant from a chat';
        try {
            $order = $this->orders->create($customer, $p['lines'], $note, $this->affiliateCode($b, $to), $p['zone']);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if (! isset($e->errors()['discount_code'])) {
                throw $e;
            }
            // An expired or used-up code must not lose the sale.
            $order = $this->orders->create($customer, $p['lines'], $note, null, $p['zone']);
        }
        $text = "Your order {$order->reference} is in:\n".$order->items()->get()->map(fn ($i) => $i->quantity.' x '.$i->name.($i->variant ? ' ('.$i->variant.')' : ''))->join("\n")
            ."\nTotal: ".$order->currency.' '.number_format($order->total_minor / 100, 2);
        if (Permissions::mode($b, 'payment_links') === 'auto' && ($link = $this->payLink($b, $order))) {
            $text .= "\nPay here: ".$link;
        }

        return $text;
    }

    /** The latest affiliate code the customer typed in this chat. Matched in code, never chosen by the model. */
    private function affiliateCode(Business $b, Conversation $to): ?string
    {
        if (! $this->features->for('affiliates', $b->id)['enabled']) {
            return null;
        }
        $codes = DB::table('affiliates')->where('business_id', $b->id)->pluck('code');
        if ($codes->isEmpty()) {
            return null;
        }
        $said = DB::table('messages')->where(['conversation_id' => $to->id, 'direction' => 'in'])
            ->where('created_at', '>', now()->subDays(7))->orderByDesc('created_at')->limit(30)->pluck('body');
        foreach ($said as $body) {
            foreach ($codes as $code) {
                if (preg_match('/(?<![A-Za-z0-9])'.preg_quote($code, '/').'(?![A-Za-z0-9])/i', (string) $body)) {
                    return $code;
                }
            }
        }

        return null;
    }

    private function payLink(Business $b, Order $order): ?string
    {
        if (! $this->features->for('merchant_payments', $b->id)['enabled'] || ! Connection::whereIn('provider', array_keys(PaymentService::NAMES))->exists()) {
            return null;
        }
        $order->update(['pay_token' => $order->pay_token ?: Str::random(40)]);

        return route('pay.show', $order->pay_token);
    }

    private function askOwner(Conversation $to, string $action, string $summary, array $payload): void
    {
        $open = AiApproval::where(['conversation_id' => $to->id, 'action' => $action, 'status' => 'pending'])->where('summary', mb_substr($summary, 0, 500))->exists();
        if ($open) {
            return;
        }
        AiApproval::create(['conversation_id' => $to->id, 'action' => $action, 'summary' => mb_substr($summary, 0, 500), 'payload' => $payload])
            ->forceFill(['business_id' => $to->business_id])->save();
        $this->outbox->note($to, 'Waiting for approval: '.$summary);
        Team::tell($to, 'The assistant needs your approval', $summary, null);
    }

    /** Sends in pieces the platform accepts. */
    public function say(Conversation $to, string $text): void
    {
        $limit = \App\Services\Channels\Channels::driver($to->channel)->textLimit();
        foreach (array_slice(mb_str_split($text, max(200, intdiv($limit, 4))), 0, 4) as $part) {
            $this->outbox->send($to, 'assistant', null, $part);
        }
    }

    public function handOff(Conversation $to, string $why): void
    {
        $to->update(['mode' => 'human']);
        $this->outbox->note($to, $why);
        Team::tell($to, 'A conversation needs you', $to->label().' is waiting for a person.', null);
    }
}
