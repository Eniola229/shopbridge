@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'AI assistant')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

@if ($owner)<p><a class="btn btn-outline-primary btn-sm" href="{{ route('app.setup-chat') }}">Set up your shop by chat</a></p>@endif

@if ($approvals->isNotEmpty())
<div class="card"><div class="card-body">
  <h2 class="h5">Waiting for your approval</h2>
  @foreach ($approvals as $a)
    <div class="border rounded p-2 mb-2 d-flex flex-wrap gap-2 align-items-center">
      <div class="me-auto">{{ $a->summary }}<div class="small text-body-secondary">{{ $a->created_at->diffForHumans() }}@if ($a->conversation_id) &middot; <a href="{{ route('app.inbox.index', ['c' => $a->conversation_id]) }}">Open conversation</a>@endif</div></div>
      @if (auth('web')->user()->canManageProducts())
        <form method="POST" action="{{ route('app.assistant.decide', [$a->id, 'approve']) }}" class="d-flex gap-2">@csrf
          @if ($a->action === 'discounts')<select name="code" class="form-select form-select-sm" aria-label="Discount code" required><option value="">Choose a code</option>@foreach ($codes as $c)<option>{{ $c }}</option>@endforeach</select>@endif
          <button class="btn btn-sm btn-primary">Approve</button></form>
        <form method="POST" action="{{ route('app.assistant.decide', [$a->id, 'reject']) }}">@csrf<button class="btn btn-sm btn-outline-danger">Reject</button></form>
      @endif
    </div>
  @endforeach
</div></div>
@endif

<div class="card"><div class="card-body">
  <h2 class="h5">Sales assistant</h2>
  @if (! $state['enabled'])<div class="alert alert-warning">{{ $state['message'] ?? 'Your plan does not include the sales assistant.' }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>
  @elseif (! $ready)<div class="alert alert-warning">The assistant is not available yet. The platform has not set up its AI model.</div>@endif
  <form method="POST" action="{{ route('app.assistant.save') }}">@csrf
    <fieldset @disabled(! $owner)>
      <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="agent" value="1" @checked($settings['agent'])> <span class="form-check-label">Answer customers automatically on connected channels</span></label>
      <p class="small text-body-secondary">It answers from your products and policies, only on channels with automatic replies on, and stops as soon as you take over a conversation. Set its style and languages in <a href="{{ route('app.setup', 'assistant') }}">setup</a>.</p>
      @include('partials.ai-permissions')
      @if ($owner)<button class="btn btn-primary">Save</button>@else<p class="small">Only the owner can change these.</p>@endif
    </fieldset>
  </form>
</div></div>

<div class="card"><div class="card-body">
  <h2 class="h5">Used this billing month</h2>
  @foreach ($usage as $label => [$used, $limit])
    @php $pct = $limit ? min(100, (int) round($used / $limit * 100)) : 0; @endphp
    <div class="mb-2"><div class="d-flex justify-content-between small"><span>{{ $label }}</span><span>{{ number_format($used) }} of {{ $limit === null ? 'no limit' : number_format($limit) }}</span></div>
      <div class="progress" role="progressbar" aria-label="{{ $label }}" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar {{ $pct >= 100 ? 'bg-danger' : ($pct >= 80 ? 'bg-warning' : '') }}" style="width:{{ $pct }}%"></div></div>
      @if ($limit !== null && $pct >= 80)<div class="small">{{ $pct >= 100 ? 'All used.' : 'Nearly used up.' }} <a href="{{ route('app.billing.plans') }}">Upgrade for more</a></div>@endif
    </div>
  @endforeach
</div></div>
@endsection
