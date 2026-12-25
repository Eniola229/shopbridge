<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Business extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    /** @return array<string, float> country code (or * for everywhere else) => percent */
    public function taxRates(): array
    {
        return json_decode((string) $this->tax_rates, true) ?: [];
    }

    public function zones(): array
    {
        return json_decode((string) $this->delivery_zones, true) ?: [];
    }

    public function taxPercent(?string $country): float
    {
        $rates = $this->taxRates();

        return (float) ($rates[strtoupper((string) $country)] ?? $rates['*'] ?? 0);
    }
}
