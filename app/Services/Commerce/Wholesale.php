<?php

namespace App\Services\Commerce;

use App\Models\Customer;
use App\Models\Product;

class Wholesale
{
    /**
     * The unit price for this line. Approved-only prices are never given on the public store page,
     * where anyone can type someone else's email.
     */
    public static function price(Product $product, int $retail, int $quantity, Customer $customer, bool $public): int
    {
        $price = $product->wholesale_price_minor;
        if ($price === null || $price >= $retail || $quantity < max(1, (int) $product->wholesale_min_qty)) {
            return $retail;
        }
        if ($product->wholesale_approved_only && ($public || ! $customer->wholesale)) {
            return $retail;
        }

        return Gate::allows($customer->business_id, 'wholesale') ? (int) $price : $retail;
    }
}
