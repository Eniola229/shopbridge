<?php
namespace App\Http\Controllers;

use App\Mail\SupportMail;
use App\Models\Admin;
use App\Models\SupportMessage;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\R2Storage;
use App\Support\HelpCentre;
use App\Support\RichText;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** One controller for both sides. admin.* routes are the agent side. */
class SupportController extends Controller
{
    private function agent(Request $r): ?Admin
    {
        if (! $r->routeIs('admin.*')) {
            return null;
        }
        abort_unless($r->user('admin')->hasPermission('support.manage'), 403);

        return $r->user('admin');
    }

    private function ticket(Request $r, string $id): SupportTicket
    {
        return SupportTicket::when(! $this->agent($r), fn ($q) => $q->where('user_id', $r->user('web')->id))->findOrFail($id);
    }

    /** Admin: the table of all chats. */
    public function page(Request $r)
    {
        $agent = $this->agent($r);
        // Links in older emails point here with ?support=ID.
        if (Str::isUuid($id = (string) $r->query('support'))) {
            return redirect()->route('admin.support.chat', $id);
        }
        $status = (string) $r->query('status');
        $q = trim((string) $r->query('q'));
        $tickets = SupportTicket::query()
            ->when(in_array($status, ['open', 'in_progress', 'closed'], true), fn ($x) => $x->where('status', $status))
            ->when($status === 'mine', fn ($x) => $x->where('agent_id', $agent->id))
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('subject', 'like', "%$q%")
                ->orWhereIn('user_id', User::withTrashed()->where(fn ($u) => $u->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%"))->select('id'))))
            ->latest('updated_at')->paginate(20)->withQueryString();
        $counts = SupportTicket::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $rating = SupportTicket::whereNotNull('rating')->avg('rating');

        return view('support.admin', [
            'tickets' => $tickets,
            'users' => User::withTrashed()->whereIn('id', $tickets->pluck('user_id'))->get()->keyBy('id'),
            'agentsIn' => $this->agentsIn($tickets->getCollection()),
            'stats' => ['Open' => (int) ($counts['open'] ?? 0), 'In progress' => (int) ($counts['in_progress'] ?? 0), 'Closed' => (int) ($counts['closed'] ?? 0),
                'Average rating' => $rating ? number_format($rating, 1).' of 5' : 'None yet'],
        ]);
    }

    /** Admin: one chat, with the customer and the controls beside it. */
    public function chat(Request $r, string $ticket)
    {
        $this->agent($r);
        $t = $this->ticket($r, $ticket);

        return view('support.chat', [
            't' => $t,
            'customer' => User::withTrashed()->find($t->user_id),
            'agentsIn' => $this->agentsIn(collect([$t]))[$t->id],
            'agents' => $this->supportAgents(),
            'others' => SupportTicket::where('user_id', $t->user_id)->whereKeyNot($t->id)->latest('updated_at')->limit(5)->get(),
        ]);
    }

    /** Common questions and help articles for the pop-up, straight from the database. */
    public function help()
    {
        $item = fn ($row, string $kind) => ['kind' => $kind, 'title' => $row->title, 'summary' => (string) $row->summary, 'html' => RichText::render($row->body, $row->format)];

        return response()->json(['items' => HelpCentre::faqs('popup')->map(fn ($f) => $item($f, 'faq'))
            ->concat(HelpCentre::live('help')->orderBy('category')->orderBy('title')->get()->map(fn ($a) => $item($a, 'article')))->values()]);
    }

    /** The user's own chats, for the pop-up. */
    public function index(Request $r)
    {
        $rows = SupportTicket::where('user_id', $r->user('web')->id)->latest('updated_at')->limit(100)->get();
        $agents = Admin::whereIn('id', $rows->pluck('agent_id')->filter())->pluck('name', 'id');

        return response()->json(['tickets' => $rows->map(fn ($t) => [
            'id' => $t->id, 'subject' => $t->subject, 'status' => $t->status, 'agent' => $agents[$t->agent_id] ?? null,
            'at' => $t->updated_at->toIso8601String(),
            'unread' => $t->agent_msg_at && (! $t->user_read_at || $t->agent_msg_at > $t->user_read_at),
        ])]);
    }

    private function supportAgents()
    {
        return Admin::orderBy('name')->get()->filter(fn ($a) => ! $a->isSuspended() && $a->hasPermission('support.manage'))->values();
    }

    /** Everyone who has joined or replied in each chat: [ticket id => [names]]. */
    private function agentsIn($tickets): array
    {
        $joined = ' has joined this chat.';
        $found = SupportMessage::whereIn('ticket_id', $tickets->pluck('id'))
            ->where(fn ($q) => $q->where('sender', 'agent')->orWhere(fn ($s) => $s->where('sender', 'system')->where('body', 'like', '%'.$joined)))
            ->oldest()->get(['ticket_id', 'sender', 'name', 'body'])->groupBy('ticket_id');
        $current = Admin::whereIn('id', $tickets->pluck('agent_id')->filter())->pluck('name', 'id');

        return $tickets->mapWithKeys(fn ($t) => [$t->id => collect($found[$t->id] ?? [])
            ->map(fn ($m) => $m->sender === 'agent' ? $m->name : Str::beforeLast($m->body, $joined))
            ->push($current[$t->agent_id] ?? null)->filter()->unique()->values()->all()])->all();
    }

    public function show(Request $r, string $ticket)
    {
        $agent = $this->agent($r);
        $t = $this->ticket($r, $ticket);
        SupportTicket::whereKey($t->id)->toBase()->update([$agent ? 'agent_read_at' : 'user_read_at' => now()]); // keeps updated_at
        $messages = SupportMessage::where('ticket_id', $t->id)->when(! $agent, fn ($q) => $q->where('internal', false))
            ->latest()->latest('id')->limit(200)->get()->reverse()->values();
        $base = $agent ? 'admin.support.' : 'app.support.';
        // When the other side last had this chat open.
        $theirRead = $agent ? $t->user_read_at : $t->agent_read_at;
        $theirRead = $theirRead ? Carbon::parse($theirRead) : null;
        $mine = $agent ? 'agent' : 'user';

        // A filled form shows twice: the form itself, then the user's response at the time it was sent.
        $customer = User::withTrashed()->whereKey($t->user_id)->value('name');
        $responses = $messages->filter(fn ($m) => $m->form && $m->answered_at)->map(fn ($m) => [
            'id' => $m->id.'-response', 'sender' => 'user', 'name' => $customer, 'body' => null, 'internal' => false,
            'at' => $m->answered_at->toIso8601String(), 'mime' => null, 'url' => null, 'form' => null, 'answers' => null, 'answered' => true,
            'seen' => $agent ? null : (bool) $theirRead?->gt($m->answered_at),
            'response' => ['title' => $m->form['title'], 'rows' => collect($m->form['fields'])->map(fn ($f, $i) => [$f['label'], $m->answers[$i] ?? null])->values()],
        ]);
        // Chats answered before this change also have a "sent the form" notice. The response box replaces it.
        $messages = $messages->reject(fn ($m) => $m->sender === 'system' && str_contains((string) $m->body, ' sent the form "'));

        return response()->json([
            'ticket' => ['id' => $t->id, 'subject' => $t->subject, 'status' => $t->status, 'rating' => $t->rating, 'comment' => $t->rating_comment,
                'agent_id' => $t->agent_id, 'agent' => Admin::whereKey($t->agent_id)->value('name')],
            'messages' => $messages->map(fn ($m) => ['id' => $m->id, 'sender' => $m->sender, 'name' => $m->name, 'body' => $m->body, 'internal' => (bool) $m->internal,
                // null: no mark (their message, a notice or an internal note). Otherwise seen or not yet.
                'seen' => $m->sender === $mine && ! $m->internal ? (bool) $theirRead?->gt($m->created_at) : null,
                'at' => $m->created_at->toIso8601String(), 'mime' => $m->file_mime, 'form' => $m->form, 'answers' => $m->answers, 'answered' => (bool) $m->answered_at, 'url' => $m->file_key ? route($base.'file', $m->id) : null])->values()->concat($responses->values())->sortBy('at')->values(),
        ]);
    }

    public function store(Request $r)
    {
        $body = (string) ($r->validate(['body' => ['nullable', 'string', 'max:4000']])['body'] ?? '');
        $user = $r->user('web');
        $t = DB::transaction(function () use ($body, $user) {
            $t = SupportTicket::create(['user_id' => $user->id, 'subject' => Str::limit($body ?: 'Attachment', 80), 'user_msg_at' => now()]);
            if ($body !== '') {
                SupportMessage::create(['ticket_id' => $t->id, 'sender' => 'user', 'name' => $user->name, 'body' => $body]);
            }

            return $t;
        });
        Mail::to($user->email)->queue(new SupportMail('We received your message', "Hello {$user->name}, your chat \"{$t->subject}\" is open. We will email you when an agent replies.", route('app.profile', ['support' => $t->id])));
        if ($to = config('support.notify')) {
            Mail::to($to)->queue(new SupportMail('New support chat', "{$user->name} ({$user->email}) has created a chat:\n\n".($body ?: 'Attachment'), route('admin.support.chat', $t->id)));
        }

        return response()->json(['id' => $t->id]);
    }

    public function presign(Request $r, string $ticket, R2Storage $r2)
    {
        $t = $this->ticket($r, $ticket);
        abort_if($t->status === 'closed', 422, 'This chat is closed.');
        abort_unless($r2->configured() && config('r2.private_bucket'), 503, 'File storage is not set up yet.');
        $d = $r->validate(['type' => ['required', Rule::in(array_keys(config('support.types')))], 'size' => ['required', 'integer', 'min:1', 'max:'.config('support.max_mb') * 1048576]]);
        $key = 'support/'.$t->id.'/'.Str::uuid7().'.'.config('support.types')[$d['type']];

        return response()->json(['key' => $key, 'url' => $r2->private()->presignPut($key, $d['type'])]);
    }

    public function send(Request $r, string $ticket, R2Storage $r2)
    {
        $agent = $this->agent($r);
        $t = $this->ticket($r, $ticket);
        abort_if($t->status === 'closed', 422, 'This chat is closed.');
        $d = $r->validate(['body' => ['nullable', 'required_without_all:key,form', 'string', 'max:4000'], 'key' => ['nullable', 'string', 'max:200'], 'internal' => ['boolean'],
            'form' => ['nullable', 'array'], 'form.title' => ['required_with:form', 'string', 'max:120'],
            'form.fields' => ['required_with:form', 'array', 'min:1', 'max:15'], 'form.fields.*.label' => ['required', 'string', 'max:120'],
            'form.fields.*.type' => ['required', Rule::in(['text', 'textarea', 'number', 'date', 'yesno'])], 'form.fields.*.required' => ['boolean']]);
        $form = $d['form'] ?? null;
        abort_if($form && ! $agent, 403);
        $mime = null;
        if ($key = $d['key'] ?? null) {
            abort_unless(preg_match('#^support/'.preg_quote($t->id, '#').'/[a-f0-9-]+\.[a-z0-9]+$#', $key), 422);
            $store = $r2->private();
            $head = $store->head($key);
            abort_unless($head, 422, 'The file did not arrive.');
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($store->firstBytes($key));
            if ($head['size'] > config('support.max_mb') * 1048576 || ! isset(config('support.types')[$mime])) {
                $store->delete($key);
                abort(422, 'That file type or size is not allowed.');
            }
        }
        $internal = $agent && ! $form && ($d['internal'] ?? false);
        if ($agent && ! $internal && $t->agent_id !== $agent->id) {
            $this->join($t, $agent);
        }
        SupportMessage::create(['ticket_id' => $t->id, 'sender' => $agent ? 'agent' : 'user', 'name' => ($agent ?? $r->user('web'))->name,
            'body' => $d['body'] ?? null, 'file_key' => $key, 'file_mime' => $mime, 'internal' => $internal,
            'form' => $form ? ['title' => $form['title'], 'fields' => array_values($form['fields'])] : null]);
        if (! $internal) {
            $t->forceFill([$agent ? 'agent_msg_at' : 'user_msg_at' => now()])->save();
        }
        if ($agent && ! $internal && ($user = User::find($t->user_id))) {
            Mail::to($user->email)->queue(new SupportMail('Support replied to your chat', "{$agent->name} replied:\n\n".($d['body'] ?? ($form ? 'Please fill in the form "'.$form['title'].'" in the chat.' : 'Sent you a file.')), route('app.profile', ['support' => $t->id])));
        }

        return response()->noContent();
    }

    /** The user sends a filled form, once. */
    public function answer(Request $r, string $ticket, string $message)
    {
        $t = $this->ticket($r, $ticket);
        abort_if($t->status === 'closed', 422, 'This chat is closed.');
        DB::transaction(function () use ($r, $t, $message) {
            $m = SupportMessage::where('ticket_id', $t->id)->whereNotNull('form')->lockForUpdate()->findOrFail($message);
            abort_if($m->answered_at, 422, 'This form was already sent.');
            $rules = ['answers' => ['present', 'array']];
            $names = [];
            foreach ($m->form['fields'] as $i => $f) {
                $type = ['text' => ['string', 'max:255'], 'textarea' => ['string', 'max:2000'], 'number' => ['numeric'], 'date' => ['date'], 'yesno' => [Rule::in(['Yes', 'No'])]][$f['type']];
                $rules["answers.$i"] = array_merge([($f['required'] ?? false) ? 'required' : 'nullable'], $type);
                $names["answers.$i"] = $f['label'];
            }
            $given = $r->validate($rules, [], $names)['answers'] ?? [];
            $m->forceFill(['answers' => array_map(fn ($i) => $given[$i] ?? null, array_keys($m->form['fields'])), 'answered_at' => now()])->save();
            $t->forceFill(['user_msg_at' => now()])->save();
        });

        return response()->noContent();
    }

    private function note(SupportTicket $t, string $text): void
    {
        SupportMessage::create(['ticket_id' => $t->id, 'sender' => 'system', 'body' => $text]);
    }

    private function join(SupportTicket $t, Admin $agent): void
    {
        $t->forceFill(['agent_id' => $agent->id, 'status' => 'in_progress'])->save();
        $this->note($t, $agent->name.' has joined this chat.');
    }

    public function action(Request $r, string $ticket)
    {
        $agent = $this->agent($r);
        $t = $this->ticket($r, $ticket);
        $do = $r->validate(['do' => ['required', Rule::in($agent ? ['join', 'close', 'reopen', 'assign', 'status'] : ['close', 'rate'])]])['do'];
        if ($do === 'join' && $t->status !== 'closed' && $t->agent_id !== $agent->id) {
            $this->join($t, $agent);
        } elseif ($do === 'assign') {
            $to = Admin::findOrFail($r->input('agent_id'));
            abort_unless(! $to->isSuspended() && $to->hasPermission('support.manage') && $t->status !== 'closed', 422);
            if ($t->agent_id !== $to->id) {
                $this->join($t, $to);
            }
        } elseif ($do === 'status') {
            $this->setStatus($t, $r->validate(['status' => ['required', Rule::in(['open', 'in_progress', 'closed'])]])['status'], $agent);
        } elseif ($do === 'close') {
            $this->setStatus($t, 'closed', $agent);
        } elseif ($do === 'reopen' && $t->status === 'closed') {
            $this->setStatus($t, $t->agent_id ? 'in_progress' : 'open', $agent);
        } elseif ($do === 'rate') {
            abort_unless($t->status === 'closed' && ! $t->rating, 422);
            $d = $r->validate(['rating' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:500']]);
            $t->forceFill(['rating' => $d['rating'], 'rating_comment' => $d['comment'] ?? null])->save();
        }

        // The pop-up calls this with JavaScript; the admin chat page posts a normal form.
        return $r->expectsJson() ? response()->noContent() : back()->with('status', 'Chat updated.');
    }

    /** $agent is null when the user ends their own chat. */
    private function setStatus(SupportTicket $t, string $to, ?Admin $agent): void
    {
        if ($t->status === $to) {
            return;
        }
        if ($to === 'closed') {
            $t->forceFill(['status' => 'closed'])->save();
            $this->note($t, 'This chat was closed.');

            return;
        }
        if ($t->status === 'closed') {
            $t->forceFill(['rating' => null, 'rating_comment' => null]);
            $this->note($t, 'This chat was reopened.');
        }
        if ($to === 'open') {
            $t->forceFill(['status' => 'open', 'agent_id' => null])->save();
            $this->note($t, 'This chat is waiting for an agent.');
        } elseif ($t->agent_id) {
            $t->forceFill(['status' => 'in_progress'])->save();
        } else {
            $this->join($t, $agent);
        }
    }

    public function file(Request $r, string $message, R2Storage $r2)
    {
        $m = SupportMessage::whereNotNull('file_key')->findOrFail($message);
        $this->ticket($r, $m->ticket_id);
        abort_if($m->internal && ! $this->agent($r), 404);

        return redirect()->away($r2->private()->presignGet($m->file_key));
    }
}
