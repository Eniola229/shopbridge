<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AdminInvitation extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public static function hashToken(string $plain): string
    {
        return hash('sha256', $plain);
    }

    /** Creates an invitation and returns [model, plain token]. The plain token is never stored. */
    public static function issue(string $name, string $email, string $roleId, ?string $invitedBy): array
    {
        $plain = Str::random(64);

        $invitation = self::create([
            'name' => $name,
            'email' => strtolower($email),
            'role_id' => $roleId,
            'token_hash' => self::hashToken($plain),
            'invited_by' => $invitedBy,
            'expires_at' => now()->addHours(config('shopbridge.admin.invite_hours')),
        ]);

        return [$invitation, $plain];
    }

    public function isUsable(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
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

    public static function findUsable(string $plain): ?self
    {
        $invitation = self::where('token_hash', self::hashToken($plain))->first();

        return $invitation && $invitation->isUsable() ? $invitation : null;
    }
}
