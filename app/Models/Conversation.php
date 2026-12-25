<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Conversation extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'last_inbound_at' => 'datetime', 'unread_count' => 'integer'];
    }

    public function channelConnection()
    {
        return $this->belongsTo(ChannelConnection::class, 'channel_connection_id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_user_id');
    }

    public function label(): string
    {
        return $this->contact_name ?: ($this->contact_phone ?: 'Customer '.substr($this->contact_id, -6));
    }
}
