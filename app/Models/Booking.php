<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use BelongsToBusiness, HasUuids;

    public const FLOW = ['pending' => ['confirmed', 'cancelled'], 'confirmed' => ['completed', 'cancelled'], 'completed' => [], 'cancelled' => []];

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'quantity' => 'integer'];
    }

    public function item()
    {
        return $this->belongsTo(BookableItem::class, 'bookable_item_id')->withTrashed();
    }

    public function localStart()
    {
        return $this->starts_at->copy()->setTimezone($this->item->timezone);
    }
}
