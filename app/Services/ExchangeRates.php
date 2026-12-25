<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Rates are only for showing prices. Charging is always in USD. Fetched by the daily job, never on page load. */
class ExchangeRates
{
    public const URL = 'https://open.er-api.com/v6/latest/USD';

    public const CURRENCIES = ['NGN', 'GHS', 'KES', 'ZAR', 'GBP', 'EUR', 'CAD', 'INR', 'AUD', 'AED'];

    public function fetch(): void
    {
        $response = Http::timeout(15)->acceptJson()->get(self::URL);
        if ($response->failed() || $response->json('result') !== 'success') {
            throw new RuntimeException('No rates returned (HTTP '.$response->status().').');
        }
        $rows = [];
        foreach (self::CURRENCIES as $code) {
            $rate = $response->json('rates.'.$code);
            if (is_numeric($rate) && $rate > 0) {
                $rows[] = ['currency' => $code, 'rate' => $rate, 'fetched_at' => now()];
            }
        }
        if (! $rows) {
            throw new RuntimeException('The rate service returned none of our currencies.');
        }
        DB::table('exchange_rates')->upsert($rows, ['currency'], ['rate', 'fetched_at']);
        Setting::set('rates.fetched_at', now()->toIso8601String());
    }

    /** @return array<string, float> the last saved rates */
    public function all(): array
    {
        return DB::table('exchange_rates')->pluck('rate', 'currency')->map(fn ($r) => (float) $r)->all();
    }
}
