<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BusinessInvitation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'accepted_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /** Returns [invitation, plain token]. Only the hash is stored. */
    public static function issue(Business $business, string $email, string $role, string $invitedBy): array
    {
        $plain = Str::random(64);
        $invitation = self::create([
            'business_id' => $business->id,
            'email' => strtolower($email),
            'role' => $role,
            'token_hash' => hash('sha256', $plain),
            'invited_by' => $invitedBy,
            'expires_at' => now()->addHours(config('shopbridge.admin.invite_hours')),
        ]);

        return [$invitation, $plain];
    }

    public static function findUsable(string $plain): ?self
    {
        $invitation = self::with('business')->where('token_hash', hash('sha256', $plain))->first();

        return $invitation && $invitation->business && $invitation->status() === 'pending' ? $invitation : null;
    }

    public function status(): string
    {
        return match (true) {
            $this->accepted_at !== null => 'accepted',
            $this->revoked_at !== null => 'revoked',
            $this->expires_at->isPast() => 'expired',
            default => 'pending',
        };
    }
}
