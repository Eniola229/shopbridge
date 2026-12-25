@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Support chat')
@section('content')
<link rel="stylesheet" href="{{ asset('css/support.css') }}?v=5">
<a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1 mb-3" href="{{ route('admin.support.page') }}"><x-icon name="arrow-left" /> All chats</a>

<div class="row sp-desk" id="sp-desk" data-base="{{ route('admin.support.page') }}" data-ticket="{{ $t->id }}">
  <div class="col-12 col-xl-8">
    <div class="card">
      <div class="card-header"><h2 class="h5 mb-0 text-break">{{ $t->subject }}</h2></div>
      <div class="card-body">
        <div class="alert alert-warning" id="sp-offline" role="status" hidden>Can't load new messages. <button type="button" class="btn btn-sm btn-outline-secondary" id="sp-retry">Reconnect</button></div>
        <div class="sp-thread" id="sp-thread" aria-live="polite"></div>
      </div>
      <div class="card-footer">
        <div class="text-danger small mb-2" id="sp-error" role="alert"></div>
        <p class="text-body-secondary mb-0" id="sp-closed" @if ($t->status !== 'closed') hidden @endif>This chat is closed. Change its status to reply.</p>
        <form id="sp-reply" @if ($t->status === 'closed') hidden @endif>
          <textarea class="form-control mb-2" id="sp-text" rows="3" maxlength="4000" placeholder="Write a reply" aria-label="Reply"></textarea>
          <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="button" class="btn btn-outline-secondary" id="sp-attach"><x-icon name="paperclip" /> Attach</button>
            <button type="button" class="btn btn-outline-secondary" id="sp-ask"><x-icon name="file-text" /> Send a form</button>
            <div class="form-check ms-1 mb-0"><input class="form-check-input" type="checkbox" id="sp-internal"><label class="form-check-label" for="sp-internal">Internal note (the user cannot see it)</label></div>
            <button type="submit" class="btn btn-primary ms-auto" id="sp-send"><x-icon name="send" /> Send</button>
          </div>
        </form>
        <div id="sp-builder" class="mt-3" hidden></div>
      </div>
    </div>
  </div>

  <div class="col-12 col-xl-4" id="sp-side">
    <div class="card">
      <div class="card-header"><h2 class="h5 mb-0">User</h2></div>
      <div class="card-body">
        @if (! $customer)
          <p class="mb-0">This user was deleted.</p>
        @else
          @php $profile = ! $customer->trashed() && auth('admin')->user()->can('customers.view') ? route('admin.customers.show', $customer) : null; @endphp
          <div class="fw-bold">@if ($profile)<a href="{{ $profile }}">{{ $customer->name }}</a>@else{{ $customer->name }}@endif</div>
          <div class="text-break mb-2">@if ($profile)<a href="{{ $profile }}">{{ $customer->email }}</a>@else{{ $customer->email }}@endif</div>
          <dl class="row mb-0 small">
            <dt class="col-5">Country</dt><dd class="col-7">{{ $customer->country ?: 'Not set' }}</dd>
            <dt class="col-5">Joined</dt><dd class="col-7">{{ $customer->created_at->format('j M Y') }}</dd>
            <dt class="col-5">Account</dt><dd class="col-7 mb-0">{{ ucfirst($customer->status) }}</dd>
          </dl>
        @endif
      </div>
    </div>

    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center"><h2 class="h5 mb-0">Ticket</h2>@include('support.badge', ['status' => $t->status])</div>
      <div class="card-body">
        <form method="POST" action="{{ route('admin.support.action', $t->id) }}" class="mb-3">@csrf<input type="hidden" name="do" value="status">
          <label class="form-label" for="sp-status">Status</label>
          <div class="d-flex gap-2"><select class="form-select" id="sp-status" name="status">@foreach (['open' => 'Open', 'in_progress' => 'In progress', 'closed' => 'Closed'] as $value => $label)<option value="{{ $value }}" @selected($t->status === $value)>{{ $label }}</option>@endforeach</select><button class="btn btn-outline-primary">Update</button></div>
        </form>
        @if ($t->status !== 'closed')
          <form method="POST" action="{{ route('admin.support.action', $t->id) }}" class="mb-3">@csrf<input type="hidden" name="do" value="assign">
            <label class="form-label" for="sp-agent">Transfer to</label>
            <div class="d-flex gap-2"><select class="form-select" id="sp-agent" name="agent_id" required><option value="">Choose an agent</option>@foreach ($agents as $a)@if ($a->id !== $t->agent_id)<option value="{{ $a->id }}">{{ $a->name }}</option>@endif @endforeach</select><button class="btn btn-outline-primary">Transfer</button></div>
          </form>
          <div class="d-flex flex-wrap gap-2">
            @if ($t->agent_id !== auth('admin')->id())
              <form method="POST" action="{{ route('admin.support.action', $t->id) }}">@csrf<input type="hidden" name="do" value="join"><button class="btn btn-primary">Join chat</button></form>
            @endif
            <form method="POST" action="{{ route('admin.support.action', $t->id) }}" onsubmit="return confirm('Close this ticket? The user will be asked to rate the chat.')">@csrf<input type="hidden" name="do" value="close"><button class="btn btn-outline-danger">Close ticket</button></form>
          </div>
        @else
          <form method="POST" action="{{ route('admin.support.action', $t->id) }}" onsubmit="return confirm('Reopen this ticket? Any rating on it is removed.')">@csrf<input type="hidden" name="do" value="reopen"><button class="btn btn-outline-primary">Reopen ticket</button></form>
        @endif
        <dl class="row mb-0 mt-3 small">
          <dt class="col-5">Opened</dt><dd class="col-7">{{ $t->created_at->format('j M Y H:i') }}</dd>
          <dt class="col-5">Last activity</dt><dd class="col-7 mb-0">{{ $t->updated_at->diffForHumans() }}</dd>
        </dl>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2 class="h5 mb-0">Agents in this chat</h2></div>
      <div class="card-body">
        @forelse ($agentsIn as $name)
          <div class="d-flex justify-content-between align-items-center {{ $loop->last ? '' : 'mb-2' }}"><span>{{ $name }}</span>@if ($name === $agents->firstWhere('id', $t->agent_id)?->name)<span class="badge bg-primary-subtle text-primary-emphasis">Handling now</span>@endif</div>
        @empty
          <p class="mb-0 text-body-secondary">No agent has joined yet.</p>
        @endforelse
      </div>
    </div>

    <div class="card">
      <div class="card-header"><h2 class="h5 mb-0">Rating</h2></div>
      <div class="card-body">
        @if ($t->rating)
          <div class="sp-score" role="img" aria-label="{{ $t->rating }} of 5">@for ($i = 1; $i <= 5; $i++)<span class="{{ $i <= $t->rating ? 'on' : '' }}">★</span>@endfor <strong>{{ $t->rating }} of 5</strong></div>
          <p class="mb-0 text-break">{{ $t->rating_comment ?: 'No comment left.' }}</p>
        @else
          <p class="mb-0 text-body-secondary">{{ $t->status === 'closed' ? 'The user has not rated this chat.' : 'The user can rate after the chat is closed.' }}</p>
        @endif
      </div>
    </div>

    @if ($others->isNotEmpty())
    <div class="card">
      <div class="card-header"><h2 class="h5 mb-0">Other chats from this user</h2></div>
      <div class="card-body"><div class="table-responsive"><table class="table align-middle mb-0"><tbody>
        @foreach ($others as $o)
          <tr><td><a href="{{ route('admin.support.chat', $o->id) }}">{{ \Illuminate\Support\Str::limit($o->subject, 30) }}</a></td><td class="text-end">@include('support.badge', ['status' => $o->status])</td></tr>
        @endforeach
      </tbody></table></div></div>
    </div>
    @endif
  </div>
</div>
<script src="{{ asset('js/support-chat.js') }}?v=5" defer></script>
<script src="{{ asset('js/support-desk.js') }}?v=5" defer></script>
@endsection
