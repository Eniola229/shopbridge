<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Ramsey\Uuid\Uuid;

class Role extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_protected' => 'boolean'];
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_has_permissions', 'role_id', 'permission_id');
    }
    public function admins(): HasMany
    {
        return $this->hasMany(Admin::class);
    }

    public static function idFor(string $slug): string
    {
        return Uuid::uuid5(Permission::NAMESPACE, 'role:'.$slug)->toString();
    }

    public function isSuper(): bool
    {
        return $this->slug === 'super-admin';
    }
}
