<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasUuids, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'google_id', 'two_factor_secret', 'two_factor_recovery_codes'];

    private ?Business $businessCache = null;

    private ?string $roleCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'password' => 'hashed', 'terms_accepted_at' => 'datetime',
            'suspended_at' => 'datetime', 'last_login_at' => 'datetime', 'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted', 'two_factor_recovery_codes' => 'encrypted:array', 'marketing_opt_in' => 'boolean', 'tracking_consent' => 'boolean',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new QueuedVerifyEmail());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new QueuedResetPassword($token));
    }

    public function isSuspended(): bool
    {
        return $this->status === 'suspended';
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }

    public function avatarUrl(): ?string
    {
        return $this->avatar_key ? rtrim((string) config('r2.public_url'), '/').'/'.$this->avatar_key : null;
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(BusinessMember::class);
    }

    /** The business this person is working in now. A person's own business is created on first use. */
    public function business(): Business
    {
        return $this->businessCache ??= $this->findBusiness() ?? $this->createBusiness();
    }

    public function businessRole(): string
    {
        return $this->roleCache ??= (string) DB::table('business_members')
            ->where('user_id', $this->id)->where('business_id', $this->business()->id)->value('role');
    }

    public function isBusinessOwner(): bool
    {
        return $this->businessRole() === 'owner';
    }

    public function canManageProducts(): bool
    {
        return in_array($this->businessRole(), ['owner', 'manager'], true);
    }

    public function switchBusiness(string $businessId): void
    {
        abort_unless($this->memberships()->where('business_id', $businessId)->exists(), 404);
        $this->forceFill(['current_business_id' => $businessId])->save();
        $this->forgetBusiness();
    }

    public function forgetBusiness(): void
    {
        $this->businessCache = null;
        $this->roleCache = null;
    }

    private function findBusiness(): ?Business
    {
        $ids = DB::table('business_members')->where('user_id', $this->id)->orderBy('created_at')->pluck('business_id');
        if ($ids->isEmpty()) {
            return null;
        }
        $id = $ids->contains($this->current_business_id) ? $this->current_business_id : $ids->first();

        return Business::find($id);
    }

    private function createBusiness(): Business
    {
        return DB::transaction(function () {
            self::whereKey($this->id)->lockForUpdate()->first(); // stops two requests making two businesses
            if ($existing = $this->findBusiness()) {
                return $existing;
            }
            $business = Business::create(['owner_id' => $this->id, 'name' => $this->name, 'currency' => config('shopbridge.currency')]);
            BusinessMember::create(['business_id' => $business->id, 'user_id' => $this->id, 'role' => 'owner']);

            return $business;
        });
    }
}
