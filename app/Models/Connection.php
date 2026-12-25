<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A merchant's own account with a payment or shipping provider. Keys are encrypted and never shown again. */
class Connection extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id', 'business_id'];

    protected $hidden = ['secret', 'webhook_secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'webhook_secret' => 'encrypted', 'meta' => 'array'];
    }
}
