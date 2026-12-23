<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Ramsey\Uuid\Uuid;

class Permission extends Model
{
    use HasUuids;

    protected $guarded = [];

    /** Fixed namespace so the same key always gets the same id (the SQL file relies on this). */
    public const NAMESPACE = '6ba7b810-9dad-11d1-80b4-00c04fd430c8';

    public static function idFor(string $key): string
    {
        return Uuid::uuid5(self::NAMESPACE, 'permission:'.$key)->toString();
    }
}
