<?php

namespace App\Services\Shipping;

use App\Models\Connection;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Easyship Public API 2024-09: create a shipment, buy its label, read its state. */
class Easyship
{
    private function api(Connection $c)
    {
        return Http::withToken($c->secret)->baseUrl('https://public-api.easyship.com/2024-09')->acceptJson()->timeout(40);
    }

    /** A draft costs nothing. The label is bought separately, so a failed purchase can be retried safely. */
    public function create(Connection $c, array $quote, string $courierServiceId): string
    {
        $address = fn (array $a) => array_filter(['line_1' => $a['line'] ?? null, 'city' => $a['city'] ?? null, 'state' => $a['state'] ?? null, 'postal_code' => $a['postal'] ?? null, 'country_alpha2' => strtoupper($a['country']), 'contact_name' => $a['name'], 'contact_email' => $a['email'], 'contact_phone' => $a['phone']]);
        $p = $quote['parcel'];
        $r = $this->api($c)->post('/shipments', [
            'origin_address' => $address($quote['from']), 'destination_address' => $address($quote['to']),
            'courier_settings' => ['courier_service_id' => $courierServiceId],
            'shipping_settings' => ['buy_label' => false, 'units' => ['weight' => 'kg', 'dimensions' => 'cm']],
            'parcels' => [['total_actual_weight' => $p['weight'], 'box' => ['length' => $p['length'], 'width' => $p['width'], 'height' => $p['height']],
                'items' => [array_filter(['description' => $p['description'], 'category' => $c->meta['category'] ?? null, 'quantity' => 1, 'declared_currency' => $quote['currency'], 'declared_customs_value' => $p['value'], 'actual_weight' => $p['weight']])]]],
        ]);

        return $r->json('shipment.easyship_shipment_id') ?? throw new RuntimeException('Easyship could not create the shipment: '.($r->json('error.message') ?? 'HTTP '.$r->status()).'.');
    }

    /** Spends the merchant's Easyship balance. */
    public function buyLabel(Connection $c, string $id, string $courierServiceId): array
    {
        $r = $this->api($c)->post('/shipments/'.rawurlencode($id).'/label', ['courier_service_id' => $courierServiceId]);
        if ($r->failed()) {
            throw new RuntimeException('Easyship could not make the label: '.($r->json('error.message') ?? 'HTTP '.$r->status()).'.');
        }

        return $this->details($c, $id);
    }

    public function details(Connection $c, string $id): array
    {
        $s = $this->api($c)->get('/shipments/'.rawurlencode($id))->json('shipment') ?? [];
        $label = collect($s['shipping_documents'] ?? [])->firstWhere('category', 'label');

        return [
            'state' => (string) ($s['delivery_state'] ?? ''),
            'tracking_number' => $s['trackings'][0]['tracking_number'] ?? null,
            'tracking_url' => $s['tracking_page_url'] ?? null,
            'label_url' => $label['url'] ?? null,
        ];
    }

    /** The label link needs the merchant's token, so we fetch it for them. */
    public function labelFile(Connection $c, string $url)
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! str_ends_with('.'.$host, '.easyship.com')) {
            throw new RuntimeException('Open this label in your Easyship dashboard.');
        }

        return Http::withToken($c->secret)->timeout(40)->get($url)->throw();
    }
}
