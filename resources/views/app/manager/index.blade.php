@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Business manager')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@if ($blocked)<div class="alert alert-warning">{{ $blocked }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>
@elseif (! auth('web')->user()->canManageProducts())<div class="alert alert-info">Only owners and managers can ask about the shop’s figures.</div>
@else
<div class="card"><div class="card-body">
  @forelse ($messages as $m)
    <div class="mb-3"><div class="text-body-secondary small">{{ $m->role === 'user' ? 'You' : 'Manager' }}</div><div>{!! nl2br(e($m->body)) !!}</div>
    @if ($m->action && $m->action_state === 'pending')@php $a = json_decode($m->action, true); @endphp
      <div class="alert alert-info mt-2">Create discount code <strong>{{ $a['code'] }}</strong> for {{ $a['percent'] }} percent off?
        @foreach (['confirm' => 'Yes, create it', 'drop' => 'No'] as $d => $label)<form class="d-inline" method="POST" action="{{ route('app.manager.decide', [$m->id, $d]) }}">@csrf<button class="btn btn-sm {{ $d === 'confirm' ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $label }}</button></form> @endforeach
      </div>
    @endif</div>
  @empty
    <p>Ask about your sales, stock, unpaid orders or customers.</p>
  @endforelse
  <form method="POST" action="{{ route('app.manager.ask') }}">@csrf
    <label class="form-label" for="q">Your question</label><textarea class="form-control mb-2" id="q" name="question" rows="2" maxlength="500" required>{{ old('question') }}</textarea>
    <button class="btn btn-primary">Ask</button>
  </form>
  <p class="small text-body-secondary mt-2 mb-0">Try: How were sales this week? What is low in stock? What should I promote?</p>
</div></div>
@endif
@endsection
