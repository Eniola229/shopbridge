<?php

namespace App\Services\Growth;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Automations
{
    /** key => [name, what it does, default days or hours, unit, default message, is a promotion] */
    public const TYPES = [
        'abandoned' => ['Unfinished checkout', 'Reminds a customer whose order is still unpaid.', 3, 'hours', 'Hi {name}, your order {reference} is still waiting. You can finish it here: {link}', false],
        'follow_up' => ['Follow-up after delivery', 'Checks in after an order is delivered.', 3, 'days', 'Hi {name}, how is your order {reference}? Reply if anything is wrong.', false],
        'reengage' => ['Win back', 'Writes to customers who have not bought for a while.', 60, 'days', 'Hi {name}, it has been a while. Come and see what is new at {shop}.', true],
        'back_in_stock' => ['Back in stock', 'Tells waiting customers when a product returns.', null, null, 'Hi {name}, {product} is back in stock at {shop}.', false],
        'order_updates' => ['Order updates', 'Tells the customer when an order changes status.', null, null, 'Hi {name}, order {reference} is now {status}.', false],
    ];

    public function __construct(private Messenger $messenger)
    {
    }

    public static function settings(string $businessId, string $key): array
    {
        $row = DB::table('automations')->where(['business_id' => $businessId, 'key' => $key])->first();
        $config = json_decode((string) ($row->config ?? ''), true) ?: [];

        return ['enabled' => (bool) ($row->enabled ?? false), 'wait' => $config['wait'] ?? self::TYPES[$key][2], 'message' => $config['message'] ?? self::TYPES[$key][4]];
    }

    public function run(): int
    {
        $sent = 0;
        foreach (DB::table('automations')->where('enabled', true)->get() as $a) {
            if (! isset(self::TYPES[$a->key]) || $a->key === 'order_updates' || ! Gate::allows($a->business_id, 'automation')) {
                continue;
            }
            app()->instance('tenancy.business', $a->business_id);
            try {
                $sent += $this->{Str::camel($a->key)}($a->business_id, self::settings($a->business_id, $a->key));
            } catch (\Throwable $e) {
                report($e); // one shop's problem must not stop the others
            } finally {
                app()->forgetInstance('tenancy.business');
            }
        }

        return $sent;
    }

    /** Claims the subject first, so two runs at once cannot both send it. */
    private function once(string $key, string $subject, Customer $c, array $values, string $message): int
    {
        $row = ['business_id' => $c->business_id, 'key' => $key, 'subject' => $subject];
        if (! DB::table('automation_sends')->insertOrIgnore($row + ['id' => (string) Str::orderedUuid(), 'customer_id' => $c->id, 'status' => 'sending', 'created_at' => now(), 'updated_at' => now()])) {
            return 0;
        }
        $shop = DB::table('businesses')->where('id', $c->business_id)->value('name');
        $body = strtr($message, ['{name}' => Str::before($c->name, ' ') ?: $c->name, '{shop}' => $shop] + $values);
        try {
            $result = $this->messenger->send($c, self::TYPES[$key][0].' from '.$shop, $body, self::TYPES[$key][5]);
        } catch (\Throwable $e) {
            report($e);
            $result = ['status' => 'failed', 'channel' => null];
        }
        DB::table('automation_sends')->where($row)->update(['status' => $result['status'], 'channel' => $result['channel'], 'updated_at' => now()]);

        return $result['status'] === 'sent' ? 1 : 0;
    }

    private function abandoned(string $business, array $s): int
    {
        $n = 0;
        // Never chase orders older than a week.
        foreach (Order::where('status', 'pending_payment')->whereBetween('created_at', [now()->subDays(7), now()->subHours((int) $s['wait'])])->limit(100)->get() as $o) {
            if (! $o->pay_token) {
                $o->forceFill(['pay_token' => Str::random(40)])->save();
            }
            if ($o->customer) {
                $n += $this->once('abandoned', $o->id, $o->customer, ['{reference}' => $o->reference, '{link}' => route('pay.show', $o->pay_token)], $s['message']);
            }
        }

        return $n;
    }

    private function followUp(string $business, array $s): int
    {
        $n = 0;
        $before = now()->subDays((int) $s['wait']);
        foreach (Order::where('status', 'delivered')->whereBetween('updated_at', [(clone $before)->subDays(7), $before])->limit(100)->get() as $o) {
            if ($o->customer) {
                $n += $this->once('follow_up', $o->id, $o->customer, ['{reference}' => $o->reference], $s['message']);
            }
        }

        return $n;
    }

    private function reengage(string $business, array $s): int
    {
        $days = max(14, (int) $s['wait']);
        $paid = fn ($o) => $o->whereIn('status', Segments::PAID);
        $n = 0;
        // Filtered before the limit, so people already written to do not fill the batch.
        $q = Customer::whereNotNull('marketing_consent_at')->whereNull('marketing_opt_out_at')->whereHas('orders', $paid)
            ->whereDoesntHave('orders', fn ($o) => $paid($o)->where('created_at', '>=', now()->subDays($days)))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('automation_sends')->whereColumn('automation_sends.customer_id', 'customers.id')
                ->where('key', 'reengage')->where('automation_sends.created_at', '>=', now()->subDays($days)));
        foreach ($q->limit(50)->get() as $c) {
            $n += $this->once('reengage', $c->id.':'.now()->format('Y-m-d'), $c, [], $s['message']);
        }

        return $n;
    }

    private function backInStock(string $business, array $s): int
    {
        $n = 0;
        foreach (DB::table('stock_alerts')->where('business_id', $business)->whereNull('sent_at')->limit(200)->get() as $alert) {
            $p = Product::find($alert->product_id);
            $stock = $p?->variants ? collect($p->variants)->sum('stock') : $p?->stock;
            $customer = Customer::find($alert->customer_id);
            if (! $p || ! $customer || $p->status !== 'active' || $stock === null || $stock < 1) {
                continue;
            }
            DB::table('stock_alerts')->where('id', $alert->id)->update(['sent_at' => now()]);
            $n += $this->once('back_in_stock', $alert->id.':'.now()->timestamp, $customer, ['{product}' => $p->name], $s['message']);
        }

        return $n;
    }

    /** Called when an order changes status. The paid, shipped and delivered steps are the ones worth a message. */
    public function orderChanged(Order $o): void
    {
        $s = self::settings($o->business_id, 'order_updates');
        if (! $s['enabled'] || ! Gate::allows($o->business_id, 'automation') || ! in_array($o->status, ['paid', 'shipped', 'delivered', 'cancelled'], true)) {
            return;
        }
        if ($customer = Customer::withoutGlobalScope('business')->find($o->customer_id)) {
            $this->once('order_updates', $o->id.':'.$o->status, $customer, ['{reference}' => $o->reference, '{status}' => str_replace('_', ' ', $o->status)], $s['message']);
        }
    }
}
