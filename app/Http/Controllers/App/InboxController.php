<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\SendChatMessageRequest;
use App\Jobs\SendChatMessage;
use App\Models\BookableItem;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use App\Models\Order;
use App\Models\Upload;
use App\Services\AuditLogger;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Channels;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Outbox;
use App\Services\Channels\Realtime;
use App\Services\Channels\Team;
use App\Services\Channels\Templates;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** The shared inbox. The tenant scope on each model keeps businesses apart. */
class InboxController extends Controller
{
    private const PAGE = 40;

    public function index(Request $request)
    {
        $user = $request->user();

        return view('app.inbox.index', [
            'canReply' => $user->businessRole() !== 'viewer',
            'isLead' => $user->canManageProducts(),
            'team' => Team::members($user->business()->id)->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values(),
            'items' => BookableItem::where('status', 'active')->orderBy('name')->get(),
            'connected' => \App\Models\ChannelConnection::where('status', '!=', 'disconnected')->exists(),
            'storageReady' => ChatMedia::ready(),
        ]);
    }

    public function conversations(Request $request)
    {
        $data = $request->validate(['filter' => ['nullable', 'in:all,unread,mine,unassigned'], 'channel' => ['nullable', 'in:whatsapp,instagram,messenger,x,web'], 'q' => ['nullable', 'string', 'max:100'], 'limit' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $filter = $data['filter'] ?? 'all';
        $limit = (int) ($data['limit'] ?? self::PAGE);
        $rows = Conversation::with('assignee')
            ->when($data['channel'] ?? null, fn ($q, $channel) => $q->where('channel', $channel))
            ->when($filter === 'unread', fn ($q) => $q->where('unread_count', '>', 0))
            ->when($filter === 'mine', fn ($q) => $q->where('assigned_user_id', $request->user()->id))
            ->when($filter === 'unassigned', fn ($q) => $q->whereNull('assigned_user_id'))
            ->when($data['q'] ?? null, function ($q, $term) {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn ($w) => $w->where('contact_name', 'like', $like)->orWhere('contact_phone', 'like', $like)->orWhere('preview', 'like', $like));
            })
            ->orderByDesc('last_message_at')->limit($limit + 1)->get();

        return response()->json([
            'items' => $rows->take($limit)->map(fn ($c) => $this->summary($c))->values(),
            'more' => $rows->count() > $limit,
            'unread' => Conversation::where('unread_count', '>', 0)->count(),
        ]);
    }

    /** Newest page, an older page (?before=id), or everything changed since a moment (?since=). */
    public function messages(Request $request, Conversation $conversation)
    {
        $data = $request->validate(['before' => ['nullable', 'uuid'], 'since' => ['nullable', 'integer', 'min:0']]);
        $now = now()->timestamp;
        $query = $conversation->messages();
        $more = false;
        if (isset($data['since'])) {
            $rows = $query->where('updated_at', '>=', Carbon::createFromTimestamp($data['since'] - 3)->setTimezone(config('app.timezone')))->orderBy('created_at')->orderBy('id')->limit(200)->get();
        } else {
            if (! empty($data['before'])) {
                $edge = $conversation->messages()->findOrFail($data['before']);
                $query->where(fn ($q) => $q->where('created_at', '<', $edge->created_at)
                    ->orWhere(fn ($w) => $w->where('created_at', $edge->created_at)->where('id', '<', $edge->id)));
            }
            $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit(self::PAGE + 1)->get();
            $more = $rows->count() > self::PAGE;
            $rows = $rows->take(self::PAGE)->reverse()->values();
        }
        $names = Team::members($conversation->business_id)->pluck('name', 'id');

        return response()->json([
            'messages' => $rows->map(fn ($m) => $this->row($m, $names))->values(),
            'more' => $more,
            'now' => $now,
            'conversation' => $this->detail($request, $conversation),
        ]);
    }

    public function send(SendChatMessageRequest $request, Conversation $conversation, Outbox $outbox)
    {
        $file = null;
        if ($key = $request->validated('key')) {
            $file = Upload::whereNotNull('verified_at')->whereIn('purpose', ['chat', 'product', 'bookable'])->where('r2_key', $key)->firstOrFail();
        }

        return $this->guard(function () use ($request, $conversation, $outbox, $file) {
            $made = $outbox->send($conversation, 'user', $request->user()->id, $request->validated('text'), $file, $request->validated('token'));
            // Replying yourself takes the conversation over from the assistant.
            if ($conversation->mode === 'auto') {
                $this->takeOver($conversation, $request->user(), $outbox);
            }

            return response()->json(['ids' => array_map(fn ($m) => $m->id, $made)]);
        });
    }

    public function templates(Request $request, Conversation $conversation, Templates $templates)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        abort_unless($conversation->channel === 'whatsapp', 404);

        return $this->guard(function () use ($conversation, $templates) {
            $connection = $conversation->channelConnection()->withoutGlobalScope('business')->firstOrFail();
            abort_if($connection->status === 'disconnected', 422, 'This channel is disconnected.');

            return response()->json(['items' => array_map(fn ($t) => Templates::describe($t), $templates->approved($connection))]);
        });
    }

    public function sendTemplate(Request $request, Conversation $conversation, Outbox $outbox)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:512'], 'language' => ['required', 'string', 'max:20'],
            'values' => ['nullable', 'array', 'max:40'], 'values.*' => ['nullable', 'string', 'max:1000'], 'token' => ['nullable', 'string', 'max:40'],
        ]);

        return $this->guard(function () use ($request, $conversation, $outbox, $data) {
            $m = $outbox->sendTemplate($conversation, $request->user()->id, $data['name'], $data['language'], $data['values'] ?? [], $data['token'] ?? null);
            if ($conversation->mode === 'auto') {
                $this->takeOver($conversation, $request->user(), $outbox);
            }

            return response()->json(['ids' => [$m->id]]);
        });
    }

    public function retry(Request $request, Message $message, Outbox $outbox)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        abort_unless($message->direction === 'out' && $message->status === 'failed', 422);

        return $this->guard(function () use ($message, $outbox) {
            if (! $message->template) {
                $outbox->window($message->conversation, true);
            }
            $message->update(['status' => 'queued', 'error' => null, 'sent_at' => null]);
            SendChatMessage::dispatch($message->id);

            return response()->json(['ok' => true]);
        });
    }

    public function read(Conversation $conversation)
    {
        // Viewers look without clearing the team's unread count.
        if (auth('web')->user()->businessRole() !== 'viewer' && $conversation->unread_count) {
            $conversation->update(['unread_count' => 0]);
        }

        return response()->json(['ok' => true]);
    }

    public function assign(Request $request, Conversation $conversation, Outbox $outbox)
    {
        $user = $request->user();
        abort_if($user->businessRole() === 'viewer', 403);
        $id = $request->validate(['user_id' => ['nullable', 'uuid']])['user_id'] ?? null;
        // A sales agent can take a conversation or give their own back; leads can give it to anyone.
        abort_unless($user->canManageProducts() || $id === $user->id || ($id === null && $conversation->assigned_user_id === $user->id), 403);
        $who = $id ? Team::members($conversation->business_id)->firstWhere('id', $id) : null;
        abort_if($id && ! $who, 422, 'That person cannot take conversations.');
        if ($conversation->assigned_user_id !== $id) {
            $conversation->update(['assigned_user_id' => $id]);
            $outbox->note($conversation, $who ? $user->name.' assigned this to '.$who->name : $user->name.' removed the assignment');
            if ($who && $who->id !== $user->id) {
                Team::tell($conversation, 'A conversation was assigned to you', $user->name.' assigned you a conversation with '.$conversation->label().'.', $user->id);
            }
            AuditLogger::log('conversation.assigned', null, [], ['conversation' => $conversation->id, 'user' => $id]);
        }

        return response()->json(['ok' => true]);
    }

    public function mode(Request $request, Conversation $conversation, Outbox $outbox)
    {
        $user = $request->user();
        abort_if($user->businessRole() === 'viewer', 403);
        $mode = $request->validate(['mode' => ['required', 'in:auto,human']])['mode'];
        if ($mode !== $conversation->mode) {
            if ($mode === 'human') {
                $this->takeOver($conversation, $user, $outbox);
            } else {
                $conversation->update(['mode' => 'auto']);
                $outbox->note($conversation, $user->name.' handed this back to the assistant');
            }
        }

        return response()->json(['ok' => true]);
    }

    public function customer(Request $request, Conversation $conversation)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate(['customer_id' => ['nullable', 'uuid'], 'create' => ['nullable', 'boolean'], 'unlink' => ['nullable', 'boolean']]);
        if ($request->boolean('unlink')) {
            $conversation->update(['customer_id' => null]);
        } elseif ($request->boolean('create')) {
            $customer = Customer::create(['name' => $conversation->label(), 'phone' => $conversation->contact_phone]);
            $conversation->update(['customer_id' => $customer->id]);
        } else {
            $conversation->update(['customer_id' => Customer::findOrFail($data['customer_id'] ?? null)->id]);
        }

        return response()->json(['ok' => true]);
    }

    public function customers(Request $request)
    {
        $q = (string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        $like = '%'.addcslashes($q, '%_\\').'%';

        return response()->json(Customer::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like))
            ->orderBy('name')->limit(8)->get(['id', 'name', 'phone', 'email']));
    }

    /** Lets the team see that a colleague is writing. */
    public function typing(Request $request, Conversation $conversation)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $key = 'typing:'.$conversation->id;
        $now = time();
        $people = array_filter((array) Cache::get($key, []), fn ($p) => $p['until'] > $now);
        $people[$request->user()->id] = ['name' => $request->user()->name, 'until' => $now + 6];
        Cache::put($key, $people, 30);

        return response()->json(['ok' => true]);
    }

    public function media(Message $message, ChatMedia $media)
    {
        abort_unless($message->media_key, 404);

        return redirect()->away($media->url($message, 10))->header('Cache-Control', 'private, no-store');
    }

    public function realtimeAuth(Request $request)
    {
        abort_unless(Realtime::enabled(), 404);
        $data = $request->validate(['socket_id' => ['required', 'regex:/^\d+\.\d+$/'], 'channel_name' => ['required', 'string', 'max:100']]);
        abort_unless($data['channel_name'] === Realtime::channel($request->user()->business()->id), 403);

        return response()->json(['auth' => Realtime::auth($data['socket_id'], $data['channel_name'], config('channels.realtime.key'), config('channels.realtime.secret'))]);
    }

    private function takeOver(Conversation $c, $user, Outbox $outbox): void
    {
        $c->update(['mode' => 'human', 'assigned_user_id' => $c->assigned_user_id ?: $user->id]);
        $outbox->note($c, $user->name.' took over. The assistant will not reply until it is handed back.');
        Team::tell($c, 'A teammate took over a conversation', $user->name.' is now handling the conversation with '.$c->label().'.', $user->id);
    }

    private function guard(\Closure $run)
    {
        try {
            return $run();
        } catch (ChannelException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    private function summary(Conversation $c): array
    {
        return ['id' => $c->id, 'name' => $c->label(), 'channel' => Channels::name($c->channel), 'preview' => $c->preview, 'unread' => $c->unread_count,
            'at' => $c->last_message_at?->toIso8601String(), 'assignee' => $c->assignee?->name, 'mode' => $c->mode];
    }

    private function row(Message $m, $names): array
    {
        return ['id' => $m->id, 'direction' => $m->direction, 'sender' => $m->sender, 'by' => $m->user_id ? ($names[$m->user_id] ?? 'Former teammate') : null,
            'type' => $m->type, 'body' => $m->body, 'status' => $m->status, 'error' => $m->error, 'at' => $m->created_at->toIso8601String(),
            'ref' => $m->external_id ? sha1($m->external_id) : null,
            'media' => $m->media_key ? route('app.inbox.media', $m) : null, 'name' => $m->media_name];
    }

    private function detail(Request $request, Conversation $c): array
    {
        $c->refresh();
        $hours = Channels::driver($c->channel)->windowHours();
        $closes = $hours && $c->last_inbound_at ? $c->last_inbound_at->copy()->addHours($hours) : null;
        $typing = collect((array) Cache::get('typing:'.$c->id, []))->filter(fn ($p, $id) => $id !== $request->user()->id && $p['until'] > time())->pluck('name')->values();
        $customer = $c->customer;
        $connection = $c->channelConnection()->withoutGlobalScope('business')->first();
        $blocked = $connection ? Channels::block($connection) : null;

        return $this->summary($c) + [
            'phone' => $c->contact_phone,
            'assignee_id' => $c->assigned_user_id,
            'typing' => $typing,
            'limit' => Channels::driver($c->channel)->textLimit(),
            'closed' => $blocked !== null || ($hours !== null && ! $closes?->isFuture()),
            'blocked' => $blocked,
            'closes' => $closes?->isFuture() ? $closes->toIso8601String() : null,
            'customer' => $customer ? [
                'name' => $customer->name, 'email' => $customer->email, 'phone' => $customer->phone, 'url' => route('app.customers.show', $customer),
                'orders' => Order::where('customer_id', $customer->id)->latest()->limit(5)->get()->map(fn ($o) => [
                    'label' => $o->reference.' · '.$o->currency.' '.number_format($o->total_minor / 100, 2).' · '.str_replace('_', ' ', $o->status), 'url' => route('app.orders.show', $o)]),
            ] : null,
            'bookings' => Booking::with('item')->where('conversation_id', $c->id)->latest()->limit(5)->get()
                ->map(fn ($b) => $b->reference.' · '.$b->item->name.' · '.$b->localStart()->format('j M Y H:i').' · '.$b->status),
        ];
    }
}
