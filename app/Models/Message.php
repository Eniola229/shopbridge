<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    use BelongsToBusiness, HasUuids;

    /** Delivery states only move forward. */
    public const RANK = ['queued' => 0, 'failed' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4];

    protected $guarded = ['id'];

    /** Time-ordered, so messages saved in the same second keep their order. */
    public function newUniqueId(): string
    {
        return (string) \Illuminate\Support\Str::uuid7();
    }

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'media_private' => 'boolean', 'template' => 'array'];
    }

    public function conversation()
    {
        return $this->belongsTo(Conversation::class);
    }
}
