<?php

namespace App\Support;

/** The arithmetic of sharing stock between locations. No framework, no database. */
class StockSplit
{
    /**
     * Takes $quantity from the locations in $order.
     *
     * @param  array<string, int>  $available  location key => units there
     * @param  array<int, string>  $order  location keys, first choice first
     * @return array<string, int> location key => units taken
     */
    public static function take(int $quantity, array $available, array $order): array
    {
        $taken = [];
        foreach ($order as $key) {
            $n = min($quantity, max(0, $available[$key] ?? 0));
            if ($n > 0) {
                $taken[$key] = $n;
                $quantity -= $n;
            }
        }

        return $taken;
    }

    /**
     * How much to cut from other locations when the total has dropped below what they hold.
     *
     * @param  array<string, int>  $others  in the order they should be cut
     * @return array<string, int>
     */
    public static function excess(int $total, array $others): array
    {
        return self::take(max(0, array_sum($others) - max(0, $total)), $others, array_keys($others));
    }
}
