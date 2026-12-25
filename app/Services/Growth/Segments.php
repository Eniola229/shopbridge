<?php

namespace App\Services\Growth;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

class Segments
{
    public const PAID = ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'];

    public const NAMES = ['all' => 'Everyone', 'new' => 'Added in the last 30 days', 'buyers' => 'Have bought', 'repeat' => 'Bought more than once', 'inactive' => 'No paid order for 60 days', 'never' => 'Never bought'];

    /** @param string $segment one of NAMES, or "tag:word" */
    public static function query(string $businessId, string $segment): Builder
    {
        $q = Customer::withoutGlobalScope('business')->where('customers.business_id', $businessId);
        $paid = fn ($o) => $o->withoutGlobalScope('business')->whereIn('status', self::PAID);

        return match (true) {
            $segment === 'new' => $q->where('created_at', '>=', now()->subDays(30)),
            $segment === 'buyers' => $q->whereHas('orders', $paid),
            $segment === 'repeat' => $q->whereHas('orders', $paid, '>=', 2),
            $segment === 'inactive' => $q->whereHas('orders', $paid)->whereDoesntHave('orders', fn ($o) => $paid($o)->where('created_at', '>=', now()->subDays(60))),
            $segment === 'never' => $q->whereDoesntHave('orders', $paid),
            str_starts_with($segment, 'tag:') => $q->where('tags', 'like', '%'.addcslashes(substr($segment, 4), '%_\\').'%'),
            default => $q,
        };
    }
}
