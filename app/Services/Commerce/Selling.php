<?php

namespace App\Services\Commerce;

use App\Models\Business;
use App\Models\Product;
use App\Services\ExchangeRates;
use App\Services\Features;
use App\Services\InventoryService;
use App\Services\PlanLimits;
use App\Support\Fx;
use Illuminate\Support\Facades\DB;

/** What a shop offers besides its own currency and English. */
class Selling
{
    public const LANGUAGES = ['en' => 'English', 'fr' => 'Français', 'es' => 'Español', 'pt' => 'Português', 'ar' => 'العربية', 'sw' => 'Kiswahili'];

    /** @return array<int, string> */
    public static function currencyCodes(): array
    {
        return array_merge(['USD'], ExchangeRates::CURRENCIES);
    }

    public static function saved(string $businessId, string $column): array
    {
        return json_decode((string) DB::table('businesses')->where('id', $businessId)->value($column), true) ?: [];
    }

    /** How many the plan allows: 0 when off, null for no limit. */
    public static function quota(string $businessId, string $feature): ?int
    {
        return Gate::allows($businessId, $feature) ? app(Features::class)->for($feature, PlanLimits::root($businessId))['limit'] : 0;
    }

    private static function within(array $items, ?int $quota): array
    {
        return $quota === null ? $items : array_slice($items, 0, max(0, $quota), true);
    }

    /** @return array<string, float> extra currencies on offer now, with the rate to use */
    public static function currencies(Business $b): array
    {
        $daily = app(ExchangeRates::class)->all();
        $out = [];
        foreach (self::within(self::saved($b->id, 'sell_currencies'), self::quota($b->id, 'multi_currency')) as $code => $own) {
            $rate = $own ?: Fx::cross($daily, $b->currency, $code);
            if ($rate && $code !== $b->currency) {
                $out[$code] = (float) $rate;
            }
        }

        return $out;
    }

    /** @return array<int, string> English first, then the shop's other languages */
    public static function languages(string $businessId): array
    {
        return array_merge(['en'], array_values(self::within(self::saved($businessId, 'languages'), self::quota($businessId, 'multi_language'))));
    }

    /** The unit price of a product or option in another currency. */
    public static function price(Product $p, ?string $key, string $currency, float $rate): int
    {
        $variant = InventoryService::variant($p, $key);
        $own = ($variant['price_minor'] ?? null) !== null;
        $fixed = json_decode((string) $p->getAttribute('prices'), true)[$currency] ?? [];

        return Fx::price($fixed, $variant ? $key : '', $own, (int) ($own ? $variant['price_minor'] : $p->price_minor), $rate);
    }

    /** @return array<string, array{name: ?string, description: ?string, options: array}> by product id */
    public static function translations(array $productIds, string $locale): array
    {
        return DB::table('product_translations')->whereIn('product_id', $productIds)->where('locale', $locale)->get()
            ->mapWithKeys(fn ($r) => [$r->product_id => ['name' => $r->name, 'description' => $r->description, 'options' => json_decode((string) $r->options, true) ?: []]])->all();
    }
}
