<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use BelongsToBusiness, HasUuids;

    public const FLOW = [
        'pending_payment' => ['paid', 'cancelled'],
        'paid' => ['processing', 'cancelled', 'refunded'],
        'processing' => ['ready_for_shipment', 'cancelled', 'refunded'],
        'ready_for_shipment' => ['shipped', 'cancelled', 'refunded'],
        'shipped' => ['delivered', 'refunded'],
        'delivered' => ['refunded'],
        'cancelled' => [],
        'refunded' => [],
    ];

    protected $guarded = ['id', 'business_id'];

    /** What is still to be paid after any gift card. */
    public function amountDue(): int
    {
        return max(0, (int) $this->total_minor - (int) $this->gift_minor);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
}
