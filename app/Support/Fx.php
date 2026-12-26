<?php

namespace App\Support;

/** Currency arithmetic. No framework, no database. */
class Fx
{
    /** How many of $to make one $from, from rates quoted per US dollar. Null when either is unknown. */
    public static function cross(array $perUsd, string $from, string $to): ?float
    {
        $perUsd['USD'] = 1.0;

        return empty($perUsd[$from]) || empty($perUsd[$to]) ? null : $perUsd[$to] / $perUsd[$from];
    }

    public static function convert(int $minor, float $rate): int
    {
        return (int) round($minor * $rate);
    }

    /** A fixed price wins; an option without its own price also uses the product's fixed price. */
    public static function price(array $fixed, ?string $key, bool $hasOwnPrice, int $baseMinor, float $rate): int
    {
        if ($key !== null && isset($fixed[$key])) {
            return (int) $fixed[$key];
        }

        return ! $hasOwnPrice && isset($fixed['']) ? (int) $fixed[''] : self::convert($baseMinor, $rate);
    }
}
