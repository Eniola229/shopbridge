<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\Tracking\Senders;
use App\Services\Tracking\Tracking;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TrackingController extends Controller
{
    public function index()
    {
        $this->authorize('tracking.manage');

        return view('admin.tracking.index', [
            'services' => config('tracking.services'), 'events' => config('tracking.events'), 'switches' => Setting::json('tracking.switches'),
            'log' => DB::table('tracking_deliveries as d')->join('tracking_events as e', 'e.id', '=', 'd.tracking_event_id')
                ->orderByDesc('d.created_at')->limit(50)->get(['d.service', 'd.status', 'd.attempts', 'd.error', 'd.created_at', 'e.name']),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorize('tracking.manage');
        $switches = [];
        foreach (array_keys(config('tracking.services')) as $service) {
            $switches[$service] = ['on' => $request->boolean("on.$service"), 'events' => []];
            foreach (array_keys(config('tracking.events')) as $event) {
                $switches[$service]['events'][$event] = $request->boolean("events.$service.$event");
            }
        }
        Setting::set('tracking.switches', $switches);
        AuditLogger::log('tracking.updated', null, [], $switches);

        return back()->with('status', 'Saved.');
    }

    public function test(Request $request, Senders $senders, string $service)
    {
        $this->authorize('tracking.manage');
        abort_unless(array_key_exists($service, config('tracking.services')) && Tracking::serverReady($service), 404);
        if (in_array($service, ['meta', 'tiktok'], true) && ! config("tracking.$service.test_code")) {
            return back()->with('error', 'Add the test event code to .env first, so the test does not count as a real sign-up.');
        }
        if ($service === 'x' && ! config('tracking.events.registration.x')) {
            return back()->with('error', 'Add X_EVENT_REGISTRATION to .env first.');
        }
        try {
            $senders->send($service, ['name' => 'registration', 'event_id' => 'test-'.Str::uuid(), 'time' => time(), 'url' => url('/'),
                'email' => hash('sha256', strtolower($request->user('admin')->email)), 'ip' => $request->ip(), 'user_agent' => (string) $request->userAgent(), 'data' => []], true);
        } catch (\Throwable $e) {
            return back()->with('error', Str::limit($e->getMessage(), 250));
        }

        return back()->with('status', 'Test event accepted.');
    }
}
