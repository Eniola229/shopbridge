<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    use BelongsToBusiness, HasUuids;

    public const STATUSES = ['pending' => 'Waiting', 'booked' => 'Booked', 'in_transit' => 'On the way', 'delivered' => 'Delivered', 'failed' => 'Failed'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['address' => 'array'];
    }
}
