<?php

namespace App\Services\Growth;

use App\Models\Customer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Campaigns
{
    private const CHUNK = 50;

    public function __construct(private Messenger $messenger)
    {
    }

    public function run(): int
    {
        $sent = 0;
        foreach (DB::table('campaigns')->where(fn ($q) => $q->where('status', 'sending')->orWhere(fn ($q) => $q->where('status', 'scheduled')->where('scheduled_at', '<=', now())))->get() as $c) {
            if (! Gate::allows($c->business_id, 'campaigns')) {
                continue; // stays queued until the plan allows it again
            }
            app()->instance('tenancy.business', $c->business_id);
            try {
                if ($c->status === 'scheduled' && DB::table('campaigns')->where('id', $c->id)->where('status', 'scheduled')->update(['status' => 'sending', 'updated_at' => now()])) {
                    foreach (Segments::query($c->business_id, $c->segment)->pluck('id')->chunk(500) as $ids) {
                        DB::table('campaign_recipients')->insertOrIgnore($ids->map(fn ($id) => ['id' => (string) Str::orderedUuid(), 'campaign_id' => $c->id, 'customer_id' => $id])->values()->all());
                    }
                }
                $sent += $this->chunk($c);
            } finally {
                app()->forgetInstance('tenancy.business');
            }
        }

        return $sent;
    }

    /** Recommendations: the shop's best sellers this customer has not bought. */
    private function picks(Customer $c): string
    {
        $bought = DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.customer_id', $c->id)->pluck('product_id');

        return DB::table('products')->leftJoin('order_items', 'order_items.product_id', '=', 'products.id')->where('products.business_id', $c->business_id)
            ->where('products.status', 'active')->whereNull('products.deleted_at')->whereNotIn('products.id', $bought)
            ->groupBy('products.id', 'products.name')->orderByRaw('coalesce(sum(order_items.quantity), 0) desc')->limit(3)->pluck('products.name')->join(', ');
    }

    private function chunk(object $campaign): int
    {
        $sent = 0;
        $shop = DB::table('businesses')->where('id', $campaign->business_id)->value('name');
        foreach (DB::table('campaign_recipients')->where(['campaign_id' => $campaign->id, 'status' => 'pending'])->limit(self::CHUNK)->get() as $r) {
            if (! DB::table('campaign_recipients')->where('id', $r->id)->where('status', 'pending')->update(['status' => 'sending'])) {
                continue;
            }
            $result = ['status' => 'skipped', 'reason' => 'Customer removed', 'message_id' => null];
            try {
                if ($customer = Customer::find($r->customer_id)) {
                    $body = strtr($campaign->body, ['{name}' => Str::before($customer->name, ' ') ?: $customer->name, '{shop}' => $shop, '{code}' => (string) $campaign->discount_code, '{picks}' => $this->picks($customer)]);
                    $result = $this->messenger->send($customer, $campaign->subject ?: $campaign->name, $body, true, $campaign->channel);
                }
            } catch (\Throwable $e) {
                report($e);
                $result = ['status' => 'failed', 'reason' => 'Could not be sent', 'message_id' => null];
            }
            DB::table('campaign_recipients')->where('id', $r->id)->update(['status' => $result['status'], 'reason' => $result['reason'] ? mb_substr($result['reason'], 0, 190) : null, 'message_id' => $result['message_id']]);
            $sent += $result['status'] === 'sent' ? 1 : 0;
        }
        if (! DB::table('campaign_recipients')->where('campaign_id', $campaign->id)->whereIn('status', ['pending', 'sending'])->exists()) {
            DB::table('campaigns')->where('id', $campaign->id)->update(['status' => 'sent', 'updated_at' => now()]);
        }

        return $sent;
    }
}
