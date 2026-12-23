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

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }
}
