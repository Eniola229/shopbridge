<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentService;
use App\Services\Shipping\Carriers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

class ConnectionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);

        return view('app.connections.index', ['connections' => Connection::get()->keyBy('provider'), 'providers' => Carriers::NAMES + PaymentService::NAMES]);
    }

    public function save(Request $request, string $provider)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        abort_unless(isset(PaymentService::NAMES[$provider]) || isset(Carriers::NAMES[$provider]), 404);
        $existing = Connection::where('provider', $provider)->first();
        $data = $request->validate([
            'secret' => [Rule::requiredIf(! $existing), 'nullable', 'string', 'max:500'], 'webhook_secret' => ['nullable', 'string', 'max:500'],
            'meta' => ['nullable', 'array'], 'meta.*' => ['nullable', 'string', 'max:255'],
        ]);
        $c = $existing ?? new Connection(['provider' => $provider]);
        // Blank fields keep the stored key.
        foreach (['secret', 'webhook_secret'] as $field) {
            if (! empty($data[$field])) {
                $c->$field = trim($data[$field]);
            }
        }
        $c->meta = $data['meta'] ?? [];
        $c->save();
        AuditLogger::log('connection.saved', null, [], ['provider' => $provider]);

        return back()->with('status', 'Saved.');
    }

    /** A harmless read with their key: only "not authorised" means the key is wrong. */
    public function test(Request $request, string $provider)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $c = Connection::where('provider', $provider)->firstOrFail();
        $url = [
            'paystack' => 'https://api.paystack.co/transaction/verify/connection-test', 'flutterwave' => 'https://api.flutterwave.com/v3/transactions/verify_by_reference?tx_ref=connection-test',
            'stripe' => 'https://api.stripe.com/v1/checkout/sessions/connection-test', 'bachs' => (str_starts_with($c->secret, 'sk_live_') ? 'https://api.bachs.io' : 'https://sandbox-api.bachs.io').'/v1/checkout-sessions/connection-test',
            'shipbubble' => 'https://api.shipbubble.com/v1/shipping/address', 'easyship' => null,
        ][$provider] ?? null;
        if (! $url) {
            return back()->with('status', 'There is no safe test for this provider. Get a rate on an order to check the key.');
        }
        try {
            $status = Http::withToken($c->secret)->timeout(15)->get($url)->status();
        } catch (\Throwable) {
            $status = 0;
        }
        $ok = $status && $status < 500 && ! in_array($status, [401, 403], true);

        return back()->with($ok ? 'status' : 'error', $ok ? 'The key was accepted.' : 'The provider did not accept the key.');
    }

    public function destroy(Request $request, string $provider)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        Connection::where('provider', $provider)->delete();
        AuditLogger::log('connection.removed', null, [], ['provider' => $provider]);

        return back()->with('status', 'Disconnected.');
    }
}
