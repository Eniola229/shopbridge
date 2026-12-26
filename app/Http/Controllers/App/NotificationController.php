<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Notify\Notifier;
use App\Services\Notify\WebPush;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    public function index()
    {
        return view('app.notifications.index', [
            'notices' => $this->mine()->orderByDesc('created_at')->orderByDesc('id')->paginate(20),
            'prefs' => Notifier::prefs(auth('web')->user()), 'push' => WebPush::configured() ? config('services.vapid.public') : null,
        ]);
    }

    public function open(string $notice)
    {
        $n = $this->mine()->where('id', $notice)->first();
        abort_unless($n, 404);
        $this->mine()->where('id', $notice)->update(['read_at' => $n->read_at ?? now(), 'clicked_at' => $n->clicked_at ?? now(), 'popup_seen_at' => $n->popup_seen_at ?? now()]);
        // Only our own pages: an absolute link from a broadcast must still be https.
        $url = $n->url && (str_starts_with($n->url, '/') && ! str_starts_with($n->url, '//') || str_starts_with($n->url, 'https://')) ? $n->url : null;

        return $url ? redirect()->to($url) : back();
    }

    /** The person closed the pop-up, so it does not show again. */
    public function seen(string $notice)
    {
        $this->mine()->where('id', $notice)->whereNull('popup_seen_at')->update(['popup_seen_at' => now(), 'read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function readAll()
    {
        $this->mine()->whereNull('read_at')->update(['read_at' => now()]);

        return back();
    }

    public function latest()
    {
        $n = $this->mine()->whereNull('read_at')->orderByDesc('created_at')->orderByDesc('id')->first();

        return response()->json($n ? ['title' => $n->title, 'body' => $n->body, 'url' => route('app.notifications.open', $n->id, false)] : []);
    }

    public function preferences(Request $request)
    {
        $data = $request->validate(['quiet_from' => ['required', 'integer', 'between:0,23'], 'quiet_to' => ['required', 'integer', 'between:0,23'], 'language' => ['required', 'alpha', 'size:2']]);
        $request->user()->forceFill(['language' => strtolower($data['language']), 'marketing_opt_in' => $request->boolean('marketing'),
            'notify_prefs' => json_encode(['reminders' => $request->boolean('reminders'), 'email' => $request->boolean('email'), 'push' => $request->boolean('push'),
                'quiet_from' => (int) $data['quiet_from'], 'quiet_to' => (int) $data['quiet_to']])])->save();

        return back()->with('status', 'Preferences saved.');
    }

    public function subscribe(Request $request)
    {
        $data = $request->validate(['endpoint' => ['required', 'url', 'max:500']]);
        abort_unless(WebPush::allowed($data['endpoint']), 422, 'This browser’s push service is not supported.');
        $hash = hash('sha256', $data['endpoint']);
        DB::table('push_subscriptions')->updateOrInsert(['endpoint_hash' => $hash], ['id' => (string) Str::orderedUuid(), 'user_id' => $request->user()->id, 'endpoint' => $data['endpoint'], 'created_at' => now(), 'updated_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function mine()
    {
        return DB::table('app_notifications')->where('user_id', auth('web')->id());
    }
}
