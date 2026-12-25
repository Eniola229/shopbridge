<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use App\Support\HelpCentre;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContentController extends Controller
{
    private const PICTURES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    private const TYPES = ['help' => 'Help article', 'faq' => 'Common question', 'post' => 'Blog post', 'job' => 'Job opening'];

    /** Help and common questions need help.manage; blog and careers need content.manage. */
    private const ABILITY = ['help' => 'help.manage', 'faq' => 'help.manage', 'post' => 'content.manage', 'job' => 'content.manage'];

    private function allowed(Request $request): array
    {
        return array_filter(self::TYPES, fn ($type) => $request->user('admin')->can(self::ABILITY[$type]), ARRAY_FILTER_USE_KEY);
    }

    public function index(Request $request)
    {
        $types = $this->allowed($request);
        abort_unless($types, 403);
        $type = (string) $request->query('type');
        $type = isset(self::TYPES[$type]) ? $type : array_key_first($types);
        $this->authorize(self::ABILITY[$type]);

        return view('admin.content.index', ['type' => $type, 'types' => $types,
            'items' => DB::table('contents')->where('type', $type)->when($type === 'faq', fn ($q) => $q->orderBy('sort'), fn ($q) => $q->orderByDesc('updated_at'))->paginate(25)->withQueryString(),
            'applications' => $type === 'job' ? DB::table('job_applications')->join('contents', 'contents.id', '=', 'job_applications.content_id')->orderByDesc('job_applications.created_at')->limit(100)->get(['job_applications.*', 'contents.title']) : collect()]);
    }

    public function form(Request $request, ?string $content = null)
    {
        $item = $content ? (DB::table('contents')->where('id', $content)->first() ?? abort(404)) : null;
        $type = (string) ($item->type ?? $request->query('type', 'help'));
        abort_unless(isset(self::TYPES[$type]), 404);
        $this->authorize(self::ABILITY[$type]);

        return view('admin.content.form', ['item' => $item, 'type' => $type, 'label' => self::TYPES[$type], 'pages' => self::helpPages()]);
    }

    /** Where a help article can be linked from: a dashboard page, or a channel card on the help page. */
    private static function helpPages(): array
    {
        $pages = [];
        foreach (config('menus.app') as $i) {
            if (isset($i['route'])) {
                $pages[preg_replace('/\.(index|edit|plans)$/', '', $i['route'])] = 'Dashboard: '.$i['label'];
            }
        }

        return $pages + ['channel.whatsapp' => 'Help page card: WhatsApp', 'channel.instagram' => 'Help page card: Instagram',
            'channel.messenger' => 'Help page card: Messenger', 'channel.x' => 'Help page card: X'];
    }

    public function save(Request $request, ?string $content = null)
    {
        $old = $content ? (DB::table('contents')->where('id', $content)->first() ?? abort(404)) : null;
        $type = (string) ($old->type ?? $request->input('type'));
        abort_unless(isset(self::TYPES[$type]), 404);
        $this->authorize(self::ABILITY[$type]);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:190'], 'slug' => ['nullable', 'alpha_dash:ascii', 'max:140'],
            'category' => ['nullable', 'string', 'max:80'], 'summary' => ['nullable', 'string', 'max:300'], 'body' => ['required', 'string', 'max:500000'],
            'author' => ['nullable', 'string', 'max:120'], 'cover_url' => ['nullable', 'url:https', 'max:500'], 'video_url' => ['nullable', 'url:https', 'max:500'],
            'location' => ['nullable', 'string', 'max:120'], 'employment' => ['nullable', Rule::in(['FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'INTERN'])],
            'context' => ['nullable', 'string', 'max:60'], 'status' => ['required', Rule::in(['draft', 'published', 'closed'])], 'published_at' => ['nullable', 'date'],
            'places' => ['nullable', 'array'], 'places.*' => [Rule::in(array_keys(HelpCentre::PLACES))], 'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
        $data['body'] = RichText::clean($data['body']);
        if (! RichText::filled($data['body'])) {
            throw ValidationException::withMessages(['body' => 'Write some text first.']);
        }
        $data['format'] = 'html';
        $data['places'] = $type === 'faq' ? implode(',', $data['places'] ?? []) : null;
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['slug'] = Str::lower($data['slug'] ?? '') ?: ($old->slug ?? (Str::slug(Str::limit($data['title'], 100, '')) ?: Str::lower(Str::random(10))));
        validator($data, ['slug' => ['required', Rule::unique('contents')->where('type', $type)->ignore($old?->id)]])->validate();
        // A future date schedules it.
        $data['published_at'] = ! empty($data['published_at']) ? \Illuminate\Support\Carbon::parse($data['published_at']) : ($old->published_at ?? ($data['status'] === 'draft' ? null : now()));
        $id = $old->id ?? (string) Str::orderedUuid();
        $old
            ? DB::table('contents')->where('id', $id)->update($data + ['updated_at' => now()])
            : DB::table('contents')->insert($data + ['id' => $id, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        AuditLogger::log('content.saved', null, [], ['id' => $id, 'type' => $type, 'status' => $data['status']]);

        return redirect()->route('admin.content.index', ['type' => $type])->with('status', 'Saved.');
    }

    public function destroy(string $content)
    {
        $item = DB::table('contents')->where('id', $content)->first() ?? abort(404);
        $this->authorize(self::ABILITY[$item->type]);
        foreach (DB::table('job_applications')->where('content_id', $content)->pluck('cv_key') as $key) {
            rescue(fn () => app(R2Storage::class)->private()->delete($key));
        }
        DB::table('contents')->where('id', $content)->delete();
        AuditLogger::log('content.deleted', null, [], ['id' => $content, 'title' => $item->title]);

        return back()->with('status', 'Deleted.');
    }

    /** Pictures for posts and newsletters go from the browser straight to R2, then are checked. */
    public function presign(Request $request, R2Storage $r2)
    {
        abort_unless($request->user('admin')->canAny(['content.manage', 'help.manage', 'newsletters.manage']), 403);
        $data = $request->validate(['type' => ['required', Rule::in(array_keys(self::PICTURES))], 'size' => ['required', 'integer', 'min:1', 'max:5242880']]);
        abort_unless($r2->configured(), 422, 'R2 is not set up yet.');
        $key = 'platform/content/'.Str::orderedUuid().'.'.self::PICTURES[$data['type']];
        $request->session()->put('content_upload', ['key' => $key] + $data);

        return response()->json(['url' => $r2->presignPut($key, $data['type'])]);
    }

    public function complete(Request $request, R2Storage $r2)
    {
        abort_unless($request->user('admin')->canAny(['content.manage', 'help.manage', 'newsletters.manage']), 403);
        $up = $request->session()->pull('content_upload');
        abort_unless($up, 422, 'Start the upload again.');
        $head = $r2->head($up['key']);
        $real = $head ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($r2->firstBytes($up['key'])) : null;
        if (! $head || $head['size'] > 5242880 || $real !== $up['type']) {
            rescue(fn () => $r2->delete($up['key']));
            abort(422, 'That file is not the picture it claims to be.');
        }

        return response()->json(['url' => rtrim((string) config('r2.public_url'), '/').'/'.$up['key']]);
    }

    public function cv(R2Storage $r2, string $application)
    {
        $this->authorize('content.manage');
        $a = DB::table('job_applications')->where('id', $application)->first() ?? abort(404);
        abort_unless($r2->configured(), 422, 'R2 is not set up.');

        return redirect()->away($r2->private()->presignDownload($a->cv_key, 'cv-'.Str::slug($a->name).'.'.pathinfo($a->cv_key, PATHINFO_EXTENSION), 5));
    }
}
