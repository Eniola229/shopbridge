<?php

namespace App\Services\Billing;

use App\Models\Coupon;
use App\Models\Plan;

/** Every amount is worked out here from stored values, in US cents. */
class Pricing
{
    public function full(Plan $plan, string $interval): int
    {
        return $interval === 'year' ? (int) round($plan->monthly_minor * 12 * (100 - $plan->yearly_discount) / 100) : $plan->monthly_minor;
    }

    /** The plan's own time-limited discount. */
    public function price(Plan $plan, string $interval): int
    {
        $on = $plan->discount_type && (! $plan->discount_from || now()->gte($plan->discount_from)) && (! $plan->discount_to || now()->lte($plan->discount_to));

        return $on ? $this->cut($this->full($plan, $interval), $plan->discount_type, $plan->discount_value) : $this->full($plan, $interval);
    }

    /**
     * What a plan card shows. "Was" for a year is twelve normal monthly payments, so the saving is what the customer really keeps.
     *
     * @return array{month: array{price: int, was: int}, year: array{price: int, was: int, save: int, percent: int, monthly: int}}
     */
    public function display(Plan $plan): array
    {
        $month = $this->price($plan, 'month');
        $year = $this->price($plan, 'year');
        $was = $plan->monthly_minor * 12;

        return [
            'month' => ['price' => $month, 'was' => $plan->monthly_minor],
            'year' => ['price' => $year, 'was' => $was, 'save' => max(0, $was - $year), 'percent' => $was ? (int) round(max(0, $was - $year) * 100 / $was) : 0, 'monthly' => (int) round($year / 12)],
        ];
    }

    /** US dollars, with cents only when there are some. */
    public static function money(int $minor): string
    {
        return '$'.number_format($minor / 100, $minor % 100 ? 2 : 0);
    }

    /** Discounts never stack: the customer gets the better of the plan discount and the coupon. */
    public function withCoupon(Plan $plan, string $interval, ?Coupon $coupon): array
    {
        $plain = $this->price($plan, $interval);
        $coupled = $coupon ? $this->cut($this->full($plan, $interval), $coupon->type, $coupon->value) : $plain;

        return $coupled < $plain ? [$coupled, $coupon] : [$plain, null];
    }

    private function cut(int $amount, string $type, int $value): int
    {
        // Never below 50 cents; a free plan is made as its own plan.
        return max(min($amount, 50), $type === 'percent' ? (int) round($amount * (100 - min($value, 100)) / 100) : $amount - $value);
    }
}
