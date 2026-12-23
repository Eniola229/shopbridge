<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class Download extends Model
{
    use BelongsToBusiness, HasUuids;

    protected $guarded = ['id', 'business_id'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_downloaded_at' => 'datetime'];
    }

    public function usable(): bool
    {
        return ! $this->revoked_at && $this->count < $this->max_downloads && (! $this->expires_at || $this->expires_at->isFuture());
    }
}
