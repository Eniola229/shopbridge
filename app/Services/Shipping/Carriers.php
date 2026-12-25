<?php

namespace App\Services\Shipping;

use App\Models\Connection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Rates from the merchant's own carrier accounts. */
class Carriers
{
    public const NAMES = ['shipbubble' => 'Shipbubble', 'easyship' => 'Easyship (international)'];

    /**
     * @param  array{name: string, email: string, phone: string, line: string, city: string, state: ?string, postal: ?string, country: string}  $from
     * @param  array  $to  same shape
     * @param  array{weight: float, length: int, width: int, height: int, value: float, description: string}  $parcel
     * @return list<array{id: string, courier: string, cost_minor: int, currency: string, meta: array}>
     */
    public function rates(Connection $c, array $from, array $to, array $parcel, string $currency): array
    {
        // State and postal code are optional, so they may be missing altogether.
        $from += ['state' => null, 'postal' => null];
        $to += ['state' => null, 'postal' => null];
        return $c->provider === 'shipbubble' ? $this->shipbubble($c, $from, $to, $parcel) : $this->easyship($c, $from, $to, $parcel, $currency);
    }

    private function shipbubbleApi(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl('https://api.shipbubble.com/v1')->acceptJson()->timeout(25);
    }

    private function shipbubble(Connection $c, array $from, array $to, array $parcel): array
    {
        $code = function (array $a) use ($c) {
            $r = $this->shipbubbleApi($c)->post('/shipping/address/validate', ['name' => $a['name'], 'email' => $a['email'], 'phone' => $a['phone'], 'address' => implode(', ', array_filter([$a['line'], $a['city'], $a['state'], $a['country']]))]);

            return $r->json('data.address_code') ?? throw new RuntimeException('Shipbubble could not find an address: '.$a['line'].'.');
        };
        $r = $this->shipbubbleApi($c)->post('/shipping/fetch_rates', [
            'sender_address_code' => $code($from), 'reciever_address_code' => $code($to), 'pickup_date' => now()->addDay()->format('Y-m-d'),
            'category_id' => (int) ($c->meta['category_id'] ?? 0),
            'package_items' => [['name' => $parcel['description'], 'description' => $parcel['description'], 'unit_weight' => (string) $parcel['weight'], 'unit_amount' => (string) $parcel['value'], 'quantity' => '1']],
            'package_dimension' => ['length' => $parcel['length'], 'width' => $parcel['width'], 'height' => $parcel['height']],
        ]);
        $token = $r->json('data.request_token') ?? throw new RuntimeException('Shipbubble returned no rates (HTTP '.$r->status().').');

        return collect($r->json('data.couriers'))->map(fn ($x) => [
            'id' => $x['courier_id'].'|'.$x['service_code'], 'courier' => $x['courier_name'], 'cost_minor' => (int) round($x['total'] * 100), 'currency' => $x['currency'],
            'meta' => ['request_token' => $token, 'courier_id' => $x['courier_id'], 'service_code' => $x['service_code']],
        ])->values()->all();
    }

    private function easyship(Connection $c, array $from, array $to, array $parcel, string $currency): array
    {
        $address = fn (array $a) => array_filter(['line_1' => $a['line'], 'city' => $a['city'], 'state' => $a['state'], 'postal_code' => $a['postal'], 'country_alpha2' => strtoupper($a['country']), 'contact_name' => $a['name'], 'contact_email' => $a['email'], 'contact_phone' => $a['phone']]);
        $r = Http::withToken($c->secret)->acceptJson()->timeout(25)->post('https://public-api.easyship.com/2024-09/rates', [
            'origin_address' => $address($from), 'destination_address' => $address($to),
            'parcels' => [['total_actual_weight' => $parcel['weight'], 'box' => ['length' => $parcel['length'], 'width' => $parcel['width'], 'height' => $parcel['height']],
                'items' => [['description' => $parcel['description'], 'quantity' => 1, 'declared_currency' => $currency, 'declared_customs_value' => $parcel['value'], 'actual_weight' => $parcel['weight']]]]],
        ]);
        if ($r->failed()) {
            throw new RuntimeException('Easyship returned no rates (HTTP '.$r->status().').');
        }

        return collect($r->json('rates'))->map(fn ($x) => [
            'id' => (string) ($x['courier_service']['id'] ?? $x['courier_service']['name']), 'courier' => $x['courier_service']['name'] ?? 'Courier',
            'cost_minor' => (int) round(($x['total_charge'] ?? 0) * 100), 'currency' => $x['currency'] ?? $currency, 'meta' => [],
        ])->values()->all();
    }

    /** Books a Shipbubble label from a rate already fetched. This spends the merchant's wallet. */
    public function book(Connection $c, array $meta): array
    {
        $r = $this->shipbubbleApi($c)->post('/shipping/labels', $meta);
        if ($r->failed() || $r->json('status') !== 'success') {
            throw new RuntimeException('Shipbubble could not book it (HTTP '.$r->status().').');
        }

        return ['tracking_number' => $r->json('data.order_id'), 'tracking_url' => $r->json('data.tracking_url')];
    }
}
