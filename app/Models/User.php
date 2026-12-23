<?php

namespace App\Models;

use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasUuids, Notifiable, SoftDeletes;

    protected $guarded = [];

    protected $hidden = ['password', 'remember_token', 'google_id'];

    private ?Business $businessCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime', 'password' => 'hashed', 'terms_accepted_at' => 'datetime',
            'suspended_at' => 'datetime', 'last_login_at' => 'datetime', 'marketing_opt_in' => 'boolean', 'tracking_consent' => 'boolean',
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

    /** The business this person works in. Created on first use. */
    public function business(): Business
    {
        if ($this->businessCache) {
            return $this->businessCache;
        }

        return $this->businessCache = DB::transaction(function () {
            self::whereKey($this->id)->lockForUpdate()->first();
            $id = DB::table('business_members')->where('user_id', $this->id)->orderBy('created_at')->value('business_id');
            if ($id && ($found = Business::find($id))) {
                return $found;
            }
            $business = Business::create([
                'owner_id' => $this->id,
                'name' => $this->name,
                'currency' => config('shopbridge.currency'),
            ]);
            DB::table('business_members')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid7(), 'business_id' => $business->id, 'user_id' => $this->id,
                'role' => 'owner', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return $business;
        });
    }
}
