<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A merchant's WhatsApp number, Instagram account, Facebook Page or X account. Tokens are encrypted. */
class ChannelConnection extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'meta' => 'array', 'auto_reply' => 'boolean',
            'token_expires_at' => 'datetime', 'connected_at' => 'datetime', 'last_inbound_at' => 'datetime', 'last_outbound_at' => 'datetime',
        ];
    }
}
