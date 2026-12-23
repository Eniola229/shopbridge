<?php

namespace App\Support;

/** Marketing pictures by slot: resources/content/media.php maps a slot to an R2 object key. Empty slots show the drawn placeholder. */
class Media
{
    public static function get(string $slot): ?array
    {
        $map = require resource_path('content/media.php');
        $base = rtrim((string) config('r2.public_url'), '/');

        return isset($map[$slot]) && $base ? ['url' => $base.'/'.$map[$slot], 'kind' => 'image', 'alt' => '', 'poster' => null] : null;
    }
}
