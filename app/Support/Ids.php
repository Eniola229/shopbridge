<?php

namespace App\Support;

use App\Models\Permission;
use Ramsey\Uuid\Uuid;

/** Same name, same id, every time. The seeders and the SQL file both rely on this. */
class Ids
{
    public static function for(string $name): string
    {
        return Uuid::uuid5(Permission::NAMESPACE, $name)->toString();
    }
}
