<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessMember extends Model
{
    use HasUuids;

    public const ROLES = [
        'owner' => 'Owner',
        'manager' => 'Manager',
        'sales_agent' => 'Sales agent',
        'viewer' => 'Viewer',
    ];

    /** Roles an Owner can give to someone else. */
    public const ASSIGNABLE = ['manager', 'sales_agent', 'viewer'];

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
