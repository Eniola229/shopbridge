<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasUuids;

    /** States that give the plan. past_due keeps it while Bachs retries the card. */
    public const LIVE = ['trialing', 'active', 'past_due'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['trial_ends_at' => 'datetime', 'current_period_start' => 'datetime', 'current_period_end' => 'datetime', 'last_event_at' => 'datetime', 'cancel_at_period_end' => 'boolean'];
    }

    /** Null when no further charge is expected. */
    public function nextPaymentAt()
    {
        if ($this->cancel_at_period_end || ! in_array($this->status, self::LIVE, true)) {
            return null;
        }

        return $this->status === 'trialing' ? ($this->trial_ends_at ?? $this->current_period_end) : $this->current_period_end;
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }
}
