<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Order;
use App\Models\Setting;
use App\Models\Shipment;
use App\Services\AuditLogger;
use App\Services\OrderService;
use App\Services\Shipping\Carriers;
use App\Services\Shipping\Easyship;
use App\Services\Shipping\Tracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ShippingController extends Controller
{
    public function show(Request $request, Order $order)
    {
        $this->allow($request);

        return view('app.shipping.show', [
            'order' => $order, 'shipments' => Shipment::where('order_id', $order->id)->latest()->get(),
            'carriers' => Connection::whereIn('provider', array_keys(Carriers::NAMES))->get(),
            'settings' => Setting::json($this->key($request)), 'quote' => session('quote'),
        ]);
    }

    /** The seller's pickup address and flat fallback fee. */
    public function settings(Request $request)
    {
        $this->allow($request);
        $data = $request->validate(['from' => ['required', 'array']] + $this->addressRules('from') + ['flat' => ['nullable', 'numeric', 'min:0'], 'free_over' => ['nullable', 'numeric', 'min:0']]);
        Setting::set($this->key($request), $data);

        return back()->with('status', 'Shipping settings saved.');
    }

    public function quote(Request $request, Order $order, Carriers $carriers)
    {
        $this->allow($request);
        $data = $request->validate($this->addressRules('to') + [
            'connection' => ['required', 'uuid'], 'weight' => ['required', 'numeric', 'min:0.01', 'max:1000'],
            'length' => ['required', 'integer', 'min:1'], 'width' => ['required', 'integer', 'min:1'], 'height' => ['required', 'integer', 'min:1'],
        ]);
        $settings = Setting::json($this->key($request));
        if (empty($settings['from'])) {
            return back()->withInput()->with('error', 'Save your pickup address first.');
        }
        $c = Connection::findOrFail($data['connection']);
        $total = $order->total_minor / 100;
        $parcel = ['weight' => (float) $data['weight'], 'length' => (int) $data['length'], 'width' => (int) $data['width'], 'height' => (int) $data['height'], 'value' => $total, 'description' => 'Order '.$order->reference];
        try {
            $rates = $carriers->rates($c, $settings['from'], $data['to'], $parcel, $order->currency);
        } catch (\Throwable $e) {
            report($e);
            $flat = isset($settings['flat']) ? ' Your flat fee is '.$order->currency.' '.number_format($settings['flat'], 2).'.' : '';

            return back()->withInput()->with('error', ($e instanceof \RuntimeException ? $e->getMessage() : 'The carrier did not respond.').$flat);
        }
        // Kept on the server, so a price can never be edited in the browser.
        $id = (string) Str::uuid();
        Cache::put('quote:'.$id, ['order' => $order->id, 'provider' => $c->provider, 'connection' => $c->id, 'rates' => $rates, 'to' => $data['to'], 'from' => $settings['from'], 'parcel' => $parcel, 'currency' => $order->currency], now()->addMinutes(30));

        return back()->withInput()->with('quote', ['id' => $id, 'rates' => $rates]);
    }

    public function store(Request $request, Order $order, Carriers $carriers)
    {
        $this->allow($request);
        abort_if(in_array($order->status, ['cancelled', 'refunded'], true), 422);
        if ($request->filled('quote')) {
            $data = $request->validate(['quote' => ['uuid'], 'rate' => ['required', 'string']]);
            // Pulled, so a double click cannot book and charge twice.
            $quote = Cache::pull('quote:'.$data['quote']);
            $rate = $quote && $quote['order'] === $order->id ? collect($quote['rates'])->firstWhere('id', $data['rate']) : null;
            if (! $rate) {
                return back()->with('error', 'Those rates have expired. Get them again.');
            }
            $shipment = ['provider' => $quote['provider'], 'courier' => $rate['courier'], 'cost_minor' => $rate['cost_minor'], 'currency' => $rate['currency'], 'address' => $quote['to'], 'status' => 'pending'];
            $shipment['connection_id'] = $quote['connection'];
            $connection = Connection::findOrFail($quote['connection']);
            try {
                if ($quote['provider'] === 'shipbubble') {
                    $booked = $carriers->book($connection, $rate['meta']);
                    $shipment = $booked + ['status' => 'booked', 'provider_ref' => $booked['tracking_number']] + $shipment;
                } else {
                    $easyship = app(Easyship::class);
                    $shipment += ['provider_ref' => $easyship->create($connection, $quote, $rate['id']), 'courier_ref' => $rate['id']];
                }
            } catch (\RuntimeException $e) {
                return back()->with('error', $e->getMessage());
            }
        } else {
            $data = $request->validate(['courier' => ['required', 'string', 'max:120'], 'tracking_number' => ['nullable', 'string', 'max:120'], 'tracking_url' => ['nullable', 'url:https,http', 'max:500']]);
            $shipment = $data + ['provider' => 'manual', 'currency' => $order->currency, 'address' => [], 'status' => 'booked'];
        }
        $saved = Shipment::forceCreate($shipment + ['business_id' => $order->business_id, 'order_id' => $order->id]);
        AuditLogger::log('shipment.created', null, [], ['order' => $order->reference]);
        // Saved first: if the purchase fails, the draft stays and "Buy label" tries again.
        if ($saved->provider === 'easyship' && ($error = $this->purchase($saved))) {
            return back()->with('error', $error);
        }

        return back()->with('status', 'Shipment saved.');
    }

    public function label(Request $request, Shipment $shipment)
    {
        $this->allow($request);
        abort_unless($shipment->provider === 'easyship' && $shipment->provider_ref && $shipment->status === 'pending', 422);
        $error = $this->purchase($shipment);

        return back()->with($error ? 'error' : 'status', $error ?? 'Label bought.');
    }

    public function document(Request $request, Shipment $shipment, Easyship $easyship)
    {
        $this->allow($request);
        abort_unless($shipment->label_url, 404);
        try {
            $file = $easyship->labelFile(Connection::findOrFail($shipment->connection_id), $shipment->label_url);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The label could not be downloaded. Open it in your Easyship dashboard.');
        }
        $type = str_contains((string) $file->header('Content-Type'), 'png') ? 'png' : 'pdf';

        return response($file->body(), 200, ['Content-Type' => $type === 'png' ? 'image/png' : 'application/pdf', 'Content-Disposition' => 'attachment; filename="label.'.$type.'"']);
    }

    private function purchase(Shipment $shipment): ?string
    {
        // One purchase at a time per shipment, so a double click cannot pay twice.
        $lock = Cache::lock('label:'.$shipment->id, 60);
        if (! $lock->get()) {
            return 'The label is already being bought.';
        }
        try {
            if ($shipment->fresh()->status !== 'pending') {
                return null;
            }
            $d = app(Easyship::class)->buyLabel(Connection::findOrFail($shipment->connection_id), $shipment->provider_ref, $shipment->courier_ref);
            $shipment->update(array_filter(['tracking_number' => $d['tracking_number'], 'tracking_url' => $d['tracking_url'], 'label_url' => $d['label_url']]) + ['status' => 'booked']);

            return null;
        } catch (\Throwable $e) {
            report($e);

            return $e instanceof \RuntimeException ? $e->getMessage() : 'Easyship did not respond. Check your Easyship dashboard before trying again.';
        } finally {
            $lock->release();
        }
    }

    public function update(Request $request, Shipment $shipment, OrderService $orders)
    {
        $this->allow($request);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Shipment::STATUSES))], 'tracking_number' => ['nullable', 'string', 'max:120']]);
        $shipment->update(array_filter($data));
        app(Tracking::class)->advance($shipment);

        return back()->with('status', 'Shipment updated.');
    }

    private function addressRules(string $p): array
    {
        return [$p.'.name' => ['required', 'string', 'max:100'], $p.'.email' => ['required', 'email'], $p.'.phone' => ['required', 'string', 'max:30'], $p.'.line' => ['required', 'string', 'max:190'],
            $p.'.city' => ['required', 'string', 'max:80'], $p.'.state' => ['nullable', 'string', 'max:80'], $p.'.postal' => ['nullable', 'string', 'max:20'], $p.'.country' => ['required', 'string', 'size:2']];
    }

    private function key(Request $request): string
    {
        return 'shipping.'.$request->user()->business()->id;
    }

    private function allow(Request $request): void
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
    }
}
