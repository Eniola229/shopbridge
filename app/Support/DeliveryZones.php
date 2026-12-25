<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** One zone per line: name | countries | fee | free over (optional). Countries are two-letter codes, or * for everywhere. */
class DeliveryZones
{
    /** @return list<array{name: string, countries: list<string>, fee_minor: int, free_over_minor: ?int}> */
    public static function parse(string $text): array
    {
        $zones = [];
        foreach (preg_split('/\R/', trim($text)) as $line) {
            if (trim($line) === '') {
                continue;
            }
            [$name, $countries, $fee, $free] = array_pad(array_map('trim', explode('|', $line)), 4, '');
            $codes = array_values(array_filter(array_map(fn ($c) => strtoupper(trim($c)), explode(',', $countries))));
            $bad = $name === '' || mb_strlen($name) > 60 || isset($zones[$name]) || ! $codes || preg_grep('/^([A-Z]{2}|\*)$/', $codes, PREG_GREP_INVERT)
                || ! is_numeric($fee) || $fee < 0 || $fee > 100000000 || ($free !== '' && (! is_numeric($free) || $free < 0));
            if ($bad) {
                throw ValidationException::withMessages(['delivery_zones' => 'Check this zone line: '.$line]);
            }
            $zones[$name] = ['name' => $name, 'countries' => $codes, 'fee_minor' => (int) round($fee * 100), 'free_over_minor' => $free === '' ? null : (int) round($free * 100)];
        }

        return array_values($zones);
    }

    public static function text(array $zones): string
    {
        return collect($zones)->map(fn ($z) => implode(' | ', array_filter([$z['name'], implode(',', $z['countries']), $z['fee_minor'] / 100, $z['free_over_minor'] === null ? null : $z['free_over_minor'] / 100], fn ($v) => $v !== null)))->implode("\n");
    }

    /** A chosen zone must serve the customer's country. With no choice, the country's own zone wins over *. */
    public static function pick(array $zones, ?string $country, ?string $chosen): ?array
    {
        if ($chosen === 'none' || ! $zones) {
            return null;
        }
        $country = strtoupper((string) $country);
        $serves = fn ($z) => $country === '' || in_array($country, $z['countries'], true) || in_array('*', $z['countries'], true);
        if ($chosen) {
            $zone = collect($zones)->firstWhere('name', $chosen);
            if (! $zone || ! $serves($zone)) {
                throw ValidationException::withMessages(['delivery_zone' => 'That delivery option does not cover this customer.']);
            }

            return $zone;
        }
        $zone = collect($zones)->first(fn ($z) => in_array($country, $z['countries'], true)) ?? collect($zones)->first(fn ($z) => in_array('*', $z['countries'], true));
        // Never deliver for free by accident because no zone matched.
        if (! $zone) {
            throw ValidationException::withMessages(['delivery_zone' => 'No delivery zone covers this customer. Choose "No delivery fee" or add a zone.']);
        }

        return $zone;
    }
}
