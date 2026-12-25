<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookableItem extends Model
{
    use BelongsToBusiness, HasUuids, SoftDeletes;

    public const TYPES = ['room' => 'Room (booked by the night)', 'table' => 'Table or seat', 'appointment' => 'Appointment', 'event' => 'Event', 'other' => 'Other'];

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['images' => 'array', 'price_minor' => 'integer', 'deposit_minor' => 'integer', 'capacity' => 'integer', 'duration_minutes' => 'integer'];
    }

    public function availability()
    {
        return $this->hasMany(AvailabilityRule::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
