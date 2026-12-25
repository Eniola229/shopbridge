<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Growth\Newsletters;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NewsletterController extends Controller
{
    public function index()
    {
        $this->authorize('newsletters.manage');
        $items = DB::table('newsletters')->orderByDesc('created_at')->paginate(25);
        foreach ($items as $n) {
            $n->on_blog = self::onBlog($n->id);
            // Delivery results come from the Brevo webhook, matched on the message ID.
            $n->report = DB::table('newsletter_sends')->leftJoin('email_messages', 'email_messages.message_id', '=', 'newsletter_sends.message_id')
                ->where('newsletter_id', $n->id)->selectRaw('variant, coalesce(email_messages.status, newsletter_sends.status) as state, count(*) as total')->groupBy('variant', 'state')->get();
        }

        return view('admin.newsletters.index', ['items' => $items, 'suppressed' => DB::table('suppressions')->count()]);
    }

    public function form(Request $request, ?string $newsletter = null)
    {
        $this->authorize('newsletters.manage');
        $item = $newsletter ? $this->find($newsletter) : null;
        // "From template" copies the blocks into a new draft.
        $from = ! $item && $request->query('from') ? $this->find($request->query('from')) : null;

        $source = $item ?? $from;

        return view('admin.newsletters.form', ['item' => $item, 'body' => $source ? Newsletters::bodyOf($source) : '<p>Hi {name},</p>', 'subject' => $source->subject ?? '',
            'segment' => json_decode($item->segment ?? '[]', true) ?: [], 'plans' => Plan::orderBy('sort')->get(), 'templates' => DB::table('newsletters')->where('is_template', true)->get(['id', 'subject']),
            'onBlog' => $item && self::onBlog($item->id)]);
    }

    public function save(Request $request, ?string $newsletter = null)
    {
        $this->authorize('newsletters.manage');
        $old = $newsletter ? $this->find($newsletter) : null;
        abort_if($old && ! in_array($old->status, ['draft', 'scheduled'], true), 422, 'This newsletter has already gone out.');
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:190'], 'subject_b' => ['nullable', 'string', 'max:190'], 'body' => ['nullable', 'string', 'max:500000'],
            'segment' => ['nullable', 'array'], 'segment.plan' => ['nullable', 'uuid'], 'segment.country' => ['nullable', 'alpha', 'size:2'], 'segment.language' => ['nullable', 'alpha', 'size:2'],
            'segment.joined_from' => ['nullable', 'date'], 'segment.joined_to' => ['nullable', 'date'], 'scheduled_at' => ['nullable', 'date'],
            'action' => ['required', Rule::in(['save', 'autosave', 'test', 'send', 'template', 'blog'])],
        ]);
        $body = RichText::clean((string) ($data['body'] ?? ''));
        $segment = array_filter($data['segment'] ?? []);
        if (isset($segment['country'])) {
            $segment['country'] = strtoupper($segment['country']);
        }
        $row = ['subject' => $data['subject'], 'subject_b' => $data['subject_b'] ?? null, 'blocks' => '[]', 'body' => $body, 'segment' => json_encode($segment),
            'show_in_blog' => $request->boolean('show_in_blog'), 'is_template' => $data['action'] === 'template', 'status' => 'draft', 'scheduled_at' => null, 'updated_at' => now()];
        if ($data['action'] === 'send') {
            if (! RichText::filled($body)) {
                throw ValidationException::withMessages(['body' => 'Add some content first.']);
            }
            $row['status'] = 'scheduled';
            $row['scheduled_at'] = empty($data['scheduled_at']) ? now() : \Illuminate\Support\Carbon::parse($data['scheduled_at']);
        }
        // "Save as template" keeps the draft and adds a copy.
        if ($data['action'] === 'template') {
            DB::table('newsletters')->insert($row + ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);

            return back()->withInput()->with('status', 'Template saved.');
        }
        $id = $old->id ?? (string) Str::orderedUuid();
        $old ? DB::table('newsletters')->where('id', $id)->update($row) : DB::table('newsletters')->insert($row + ['id' => $id, 'created_at' => now()]);
        if ($data['action'] === 'autosave') {
            return response()->json(['action' => route('admin.newsletters.update', $id), 'saved' => now()->format('H:i')]);
        }
        if ($data['action'] === 'test') {
            $admin = $request->user('admin');
            $me = new User(['name' => $admin->name, 'email' => $admin->email]);
            $me->id = $admin->id;
            try {
                Mail::to($admin->email)->send(Newsletters::mail($this->find($id), $me));
            } catch (\Throwable $e) {
                report($e);

                return redirect()->route('admin.newsletters.edit', $id)->with('error', 'The test could not be sent: '.Str::limit($e->getMessage(), 200));
            }

            return redirect()->route('admin.newsletters.edit', $id)->with('status', 'Test sent to '.$admin->email.'.');
        }
        if ($data['action'] === 'blog') {
            if (! RichText::filled($body)) {
                throw ValidationException::withMessages(['body' => 'Add some content first.']);
            }
            Newsletters::toBlog($this->find($id));
            AuditLogger::log('newsletter.blog', null, [], ['id' => $id, 'on' => true]);

            return redirect()->route('admin.newsletters.edit', $id)->with('status', 'Saved and published on the blog.');
        }
        if ($data['action'] === 'send') {
            AuditLogger::log('newsletter.scheduled', null, [], ['id' => $id, 'audience' => Newsletters::audience($segment)->count()]);

            return redirect()->route('admin.newsletters.index')->with('status', 'Scheduled for '.Newsletters::audience($segment)->count().' people.');
        }

        return redirect()->route('admin.newsletters.edit', $id)->with('status', 'Draft saved.');
    }

    /** Add any newsletter to the blog, or take it off again, sent or not. */
    public function blog(Request $request, string $newsletter)
    {
        $this->authorize('newsletters.manage');
        $n = $this->find($newsletter);
        $on = $request->boolean('on');
        if ($on && ! RichText::filled(Newsletters::bodyOf($n))) {
            return back()->with('error', 'This newsletter has no content yet.');
        }
        $on ? Newsletters::toBlog($n) : Newsletters::removeFromBlog($n);
        // A scheduled one must not publish itself again after being taken off.
        DB::table('newsletters')->where('id', $n->id)->update(['show_in_blog' => $on, 'updated_at' => now()]);
        AuditLogger::log('newsletter.blog', null, [], ['id' => $n->id, 'on' => $on]);

        return back()->with('status', $on ? 'Published on the blog.' : 'Removed from the blog.');
    }

    private static function onBlog(string $id): bool
    {
        return DB::table('contents')->where('type', 'post')->where('status', 'published')
            ->where(fn ($q) => $q->where('newsletter_id', $id)->orWhere(fn ($q) => $q->where('category', 'Newsletter')->where('slug', 'like', '%-'.substr($id, -6))))->exists();
    }

    public function destroy(string $newsletter)
    {
        $this->authorize('newsletters.manage');
        DB::table('newsletters')->where('id', $this->find($newsletter)->id)->delete();

        return back()->with('status', 'Deleted.');
    }

    private function find(string $id): object
    {
        return DB::table('newsletters')->where('id', $id)->first() ?? abort(404);
    }
}
