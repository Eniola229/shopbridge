<?php

namespace App\Services\Payments;

/** The app stores hundredths. Some currencies have no smaller unit at providers that expect one. */
class Money
{
    public const WHOLE = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    public static function decimal(int $minor): string
    {
        return number_format($minor / 100, 2, '.', '');
    }

    public static function minor(mixed $decimal): int
    {
        return (int) round((float) $decimal * 100);
    }
}
