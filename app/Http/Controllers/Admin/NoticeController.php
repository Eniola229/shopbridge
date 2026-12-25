<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\Plan;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Broadcasts, reminder wording and email templates. */
class NoticeController extends Controller
{
    public function index()
    {
        $this->authorize('notifications.manage');
        $broadcasts = DB::table('notification_broadcasts')->orderByDesc('created_at')->limit(30)->get();
        foreach ($broadcasts as $b) {
            $rows = DB::table('app_notifications')->where('broadcast_id', $b->id);
            $b->read = (clone $rows)->whereNotNull('read_at')->count();
            $b->clicked = (clone $rows)->whereNotNull('clicked_at')->count();
        }

        return view('admin.notices.index', ['broadcasts' => $broadcasts, 'plans' => Plan::orderBy('sort')->get(), 'countries' => require resource_path('content/countries.php'),
            'triggers' => DB::table('notification_templates')->orderBy('key')->get(),
            'emails' => collect(self::mailables())->mapWithKeys(fn ($k) => [$k => DB::table('email_templates')->where('key', $k)->first()])]);
    }

    /** Every email class in the app, so a new one appears here by itself. */
    public static function mailables(): array
    {
        return collect(glob(app_path('Mail/*.php')))->map(fn ($f) => basename($f, '.php'))->reject(fn ($n) => in_array($n, ['NewsletterMail', 'MarketingMail'], true))->values()->all();
    }

    public function broadcast(Request $request)
    {
        $this->authorize('notifications.manage');
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:290'], 'url' => ['nullable', 'string', 'max:300', 'regex:#^(/(?!/)|https://)#'],
            'audience' => ['required', 'regex:/^(all|plan:[0-9a-f-]{36}|country:[A-Za-z]{2})$/'], 'scheduled_at' => ['nullable', 'date']]);
        DB::table('notification_broadcasts')->insert(['id' => (string) Str::orderedUuid(), 'email' => $request->boolean('email'),
            'scheduled_at' => empty($data['scheduled_at']) ? now() : \Illuminate\Support\Carbon::parse($data['scheduled_at']), 'created_at' => now(), 'updated_at' => now()] + collect($data)->except('scheduled_at')->all());
        AuditLogger::log('notification.scheduled', null, [], ['title' => $data['title'], 'audience' => $data['audience']]);

        return back()->with('status', 'Notification scheduled.');
    }

    public function trigger(Request $request, string $trigger)
    {
        $this->authorize('notifications.manage');
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:200']]);
        DB::table('notification_templates')->where('id', $trigger)->update($data + ['enabled' => $request->boolean('enabled')]);
        AuditLogger::log('notification.template', null, [], ['id' => $trigger]);

        return back()->with('status', 'Saved.');
    }

    public function email(Request $request, string $key)
    {
        $this->authorize('notifications.manage');
        abort_unless(in_array($key, self::mailables(), true), 404);
        $data = $request->validate(['subject' => ['nullable', 'string', 'max:190'], 'note' => ['nullable', 'string', 'max:1000']]);
        DB::table('email_templates')->updateOrInsert(['key' => $key], $data + ['id' => (string) Str::orderedUuid(), 'created_at' => now(), 'updated_at' => now()]);
        AuditLogger::log('email.template', null, [], ['key' => $key]);
        if ($request->boolean('test')) {
            $admin = $request->user('admin');
            try {
                Mail::to($admin->email)->send(new NoticeMail($data['subject'] ?? ('Test of '.Str::headline($key)), $data['note'] ?? 'No extra note.'));
            } catch (\Throwable $e) {
                report($e);

                return back()->with('error', 'Saved, but the test could not be sent: '.Str::limit($e->getMessage(), 200));
            }

            return back()->with('status', 'Saved and sent to '.$admin->email.'.');
        }

        return back()->with('status', 'Saved.');
    }
}
