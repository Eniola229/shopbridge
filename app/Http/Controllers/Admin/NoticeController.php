<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\NoticeMail;
use App\Models\Plan;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Broadcasts, reminder wording and email templates. */
class NoticeController extends Controller
{
    /** What a pop-up may show: real type => [file ending, largest size in bytes]. */
    private const MEDIA = ['image/png' => ['png', 5242880], 'image/jpeg' => ['jpg', 5242880], 'image/webp' => ['webp', 5242880],
        'image/gif' => ['gif', 5242880], 'video/mp4' => ['mp4', 52428800], 'video/webm' => ['webm', 52428800]];

    public function index(Request $request, R2Storage $r2)
    {
        $this->authorize('notifications.manage');
        $broadcasts = DB::table('notification_broadcasts')->orderByDesc('created_at')->limit(30)->get();
        foreach ($broadcasts as $b) {
            $rows = DB::table('app_notifications')->where('broadcast_id', $b->id);
            $b->read = (clone $rows)->whereNotNull('read_at')->count();
            $b->clicked = (clone $rows)->whereNotNull('clicked_at')->count();
        }

        // Only a notice that has not gone out can be edited.
        $id = (string) $request->query('edit');
        $edit = Str::isUuid($id) ? DB::table('notification_broadcasts')->where('id', $id)->whereNull('sent_at')->first() : null;

        return view('admin.notices.index', ['edit' => $edit, 'broadcasts' => $broadcasts, 'plans' => Plan::orderBy('sort')->get(), 'countries' => require resource_path('content/countries.php'),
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
        $data = $this->notice($request);
        if ($data instanceof RedirectResponse) {
            return $data;
        }
        DB::table('notification_broadcasts')->insert(['id' => (string) Str::orderedUuid(), 'created_at' => now()] + $data);
        AuditLogger::log('notification.scheduled', null, [], ['title' => $data['title'], 'audience' => $data['audience']]);

        return back()->with('status', 'Notification scheduled.');
    }

    public function update(Request $request, R2Storage $r2, string $notice)
    {
        $this->authorize('notifications.manage');
        $old = DB::table('notification_broadcasts')->where('id', $notice)->first();
        abort_unless($old, 404);
        $data = $this->notice($request, $old);
        if ($data instanceof RedirectResponse) {
            return $data;
        }
        // The sent_at check stops a change to a notice that went out while the form was open.
        if (! DB::table('notification_broadcasts')->where('id', $notice)->whereNull('sent_at')->update($data)) {
            return redirect()->route('admin.notices.index')->with('error', 'This notification has already been sent, so it was not changed.');
        }
        if ($old->media_key && $old->media_key !== $data['media_key']) {
            rescue(fn () => $r2->delete($old->media_key));
        }
        AuditLogger::log('notification.updated', null, [], ['title' => $data['title'], 'audience' => $data['audience']]);

        return redirect()->route('admin.notices.index')->with('status', 'Notification updated.');
    }

    public function destroy(R2Storage $r2, string $notice)
    {
        $this->authorize('notifications.manage');
        $old = DB::table('notification_broadcasts')->where('id', $notice)->first();
        abort_unless($old, 404);
        if (! DB::table('notification_broadcasts')->where('id', $notice)->whereNull('sent_at')->delete()) {
            return redirect()->route('admin.notices.index')->with('error', 'This notification has already been sent, so it cannot be deleted.');
        }
        if ($old->media_key) {
            rescue(fn () => $r2->delete($old->media_key));
        }
        AuditLogger::log('notification.deleted', null, [], ['title' => $old->title]);

        return redirect()->route('admin.notices.index')->with('status', 'Notification deleted.');
    }

    /** The checked form as a database row, or a redirect back when the attached file is not allowed. */
    private function notice(Request $request, ?object $old = null): array|RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:290'], 'url' => ['nullable', 'string', 'max:300', 'regex:#^(/(?!/)|https://)#'],
            'audience' => ['required', 'regex:/^(all|plan:[0-9a-f-]{36}|country:[A-Za-z]{2})$/'], 'scheduled_at' => ['nullable', 'date'], 'tz' => ['nullable', 'timezone:all_with_bc'],
            'media_key' => ['nullable', 'string', 'max:200'], 'button_label' => ['nullable', 'string', 'max:40']]);
        $popup = $request->boolean('popup');
        $mediaType = null;
        if ($popup && ! empty($data['media_key'])) {
            // Only a file this admin uploaded here, and that passed the check, can be attached.
            $mediaType = $request->session()->get('notice_media', [])[$data['media_key']] ?? null;
            if (! $mediaType) {
                return back()->withInput()->withErrors(['media_key' => 'Upload the picture or video again.']);
            }
        }
        $data['media_key'] = $mediaType ? $data['media_key'] : null;
        // Editing without a new upload keeps the file already attached.
        if ($popup && ! $mediaType && $old && $old->media_key && ! $request->boolean('remove_media')) {
            [$data['media_key'], $mediaType] = [$old->media_key, $old->media_type];
        }
        $data['media_type'] = $mediaType;
        $data['button_label'] = $popup ? ($data['button_label'] ?? null) : null;
        return ['email' => $request->boolean('email'), 'popup' => $popup,
            'scheduled_at' => empty($data['scheduled_at']) ? now() : \Illuminate\Support\Carbon::parse($data['scheduled_at'], $data['tz'] ?? 'UTC')->utc(), 'updated_at' => now()] + collect($data)->except(['scheduled_at', 'tz'])->all();
    }

    public function presign(Request $request, R2Storage $r2)
    {
        $this->authorize('notifications.manage');
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(self::MEDIA))], 'size' => ['required', 'integer', 'min:1']]);
        [$ending, $max] = self::MEDIA[$data['type']];
        abort_if($data['size'] > $max, 422, 'Pictures can be up to 5 MB and videos up to 50 MB.');
        abort_unless($r2->configured(), 422, 'R2 is not set up yet.');
        $key = 'platform/notices/'.Str::orderedUuid().'.'.$ending;
        $request->session()->put('notice_upload', ['key' => $key, 'type' => $data['type']]);

        return response()->json(['url' => $r2->presignPut($key, $data['type'])]);
    }

    public function complete(Request $request, R2Storage $r2)
    {
        $this->authorize('notifications.manage');
        $up = $request->session()->pull('notice_upload');
        abort_unless($up, 422, 'Start the upload again.');
        $head = $r2->head($up['key']);
        $real = $head ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($r2->firstBytes($up['key'])) : null;
        if (! $head || $head['size'] > self::MEDIA[$up['type']][1] || $real !== $up['type']) {
            rescue(fn () => $r2->delete($up['key']));
            abort(422, 'That file did not pass the check.');
        }
        $request->session()->put('notice_media', [$up['key'] => $up['type']] + $request->session()->get('notice_media', []));

        return response()->json(['key' => $up['key']]);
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
