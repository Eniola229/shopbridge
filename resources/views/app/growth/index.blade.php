@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Marketing')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
<p class="text-body-secondary">Offers reach only customers who agreed to marketing. Chat messages go only while the platform’s reply window is open. @if (\App\Support\HelpCentre::exists('automations'))<a href="{{ route('help.article', 'automations') }}">Help with this page</a>@endif</p>

<h2 class="h5">Automations</h2>
@if ($blocked['automation'])<div class="alert alert-warning">{{ $blocked['automation'] }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>@else
<div class="row">@foreach ($types as $key => [$name, $about, $wait, $unit])
<div class="col-lg-6"><div class="card"><div class="card-body"><form method="POST" action="{{ route('app.growth.automation', $key) }}">@csrf
  <h3 class="h6">{{ $name }}</h3><p class="text-body-secondary">{{ $about }} Sent so far: {{ $sentCounts[$key] ?? 0 }}.</p>
  <label class="form-check mb-2"><input type="checkbox" class="form-check-input" name="enabled" value="1" @checked($settings[$key]['enabled']) @disabled(! $manage)> On</label>
  @if ($unit)<label class="form-label">Wait ({{ $unit }})<input type="number" class="form-control" name="wait" min="1" max="365" value="{{ $settings[$key]['wait'] }}" @disabled(! $manage)></label>@endif
  <textarea class="form-control mb-2" name="message" rows="3" maxlength="900" aria-label="Message" required @disabled(! $manage)>{{ $settings[$key]['message'] }}</textarea>
  @if ($manage)<button class="btn btn-sm btn-primary">Save</button>@endif
</form></div></div></div>
@endforeach</div>
@endif

<h2 class="h5">Campaigns</h2>
@if ($blocked['campaigns'])<div class="alert alert-warning">{{ $blocked['campaigns'] }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>@elseif ($manage)
<div class="card"><div class="card-body"><form method="POST" action="{{ route('app.growth.campaign') }}" class="row g-3">@csrf
  <div class="col-md-4"><label class="form-label" for="c-name">Name</label><input class="form-control" id="c-name" name="name" maxlength="120" value="{{ old('name') }}" required></div>
  <div class="col-md-4"><label class="form-label" for="c-seg">Who</label><select class="form-select" id="c-seg" name="segment">@foreach ($segments as $k => $n)<option value="{{ $k }}">{{ $n }} ({{ $counts[$k] }})</option>@endforeach</select></div>
  <div class="col-md-4"><label class="form-label" for="c-ch">Send by</label><select class="form-select" id="c-ch" name="channel"><option value="auto">Chat, else email</option><option value="email">Email only</option><option value="chat">Chat only</option></select></div>
  <div class="col-md-6"><label class="form-label" for="c-sub">Email subject</label><input class="form-control" id="c-sub" name="subject" maxlength="190" value="{{ old('subject') }}"></div>
  <div class="col-md-3"><label class="form-label" for="c-code">Discount code</label><select class="form-select" id="c-code" name="discount_code"><option value="">None</option>@foreach ($codes as $code)<option>{{ $code }}</option>@endforeach</select></div>
  <div class="col-md-3"><label class="form-label" for="c-when">Send at (empty: now)</label><input type="datetime-local" class="form-control" id="c-when" name="scheduled_at"></div>
  <div class="col-12"><label class="form-label" for="c-body">Message</label><textarea class="form-control" id="c-body" name="body" rows="4" maxlength="900" required>{{ old('body', 'Hi {name}, ') }}</textarea><div class="form-text">You can use {name}, {shop}, {code} and {picks} (best sellers they have not bought).</div></div>
  <div><button class="btn btn-primary">Schedule campaign</button></div>
</form></div></div>
@endif
@if (count($campaigns))<div class="card"><div class="card-body table-responsive"><table class="table align-middle"><thead><tr><th>Campaign</th><th>Status</th><th>Sent</th><th>Not sent</th><th>Email opened</th><th>Paid orders with code</th><th></th></tr></thead><tbody>
@foreach ($campaigns as $c)<tr><td>{{ $c->name }}</td><td>{{ ucfirst($c->status) }}</td><td>{{ $c->sent }}</td><td>{{ $c->skipped }}</td><td>{{ $c->opened }}</td><td>{{ $c->discount_code ? $c->orders : 'No code' }}</td>
<td class="text-end">@if ($manage && in_array($c->status, ['scheduled', 'sending']))<form method="POST" action="{{ route('app.growth.cancel', $c->id) }}">@csrf<button class="btn btn-sm btn-outline-danger">Cancel</button></form>@endif</td></tr>@endforeach
</tbody></table></div></div>@endif

<h2 class="h5">Loyalty and referrals</h2>
@if ($blocked['loyalty_referrals'])<div class="alert alert-warning">{{ $blocked['loyalty_referrals'] }} <a href="{{ route('app.billing.plans') }}">See plans</a></div>@else
<div class="card"><div class="card-body"><form method="POST" action="{{ route('app.growth.loyalty') }}" class="row g-3">@csrf
  <label class="form-check col-12 ms-2"><input type="checkbox" class="form-check-input" name="enabled" value="1" @checked($loyalty['enabled']) @disabled(! $manage)> On</label>
  <div class="col-md-4"><label class="form-label">Paid orders for a reward<input type="number" class="form-control" name="orders" min="2" max="50" value="{{ $loyalty['orders'] }}" required></label></div>
  <div class="col-md-4"><label class="form-label">Reward, percent off<input type="number" class="form-control" name="reward" min="1" max="90" value="{{ $loyalty['reward'] }}" required></label></div>
  <div class="col-md-4"><label class="form-label">Friend’s discount, percent<input type="number" class="form-control" name="friend" min="1" max="90" value="{{ $loyalty['friend'] }}" required></label></div>
  @if ($manage)<div><button class="btn btn-sm btn-primary">Save</button></div>@endif
</form></div></div>
@endif

@if (auth('web')->user()->isBusinessOwner())
<h2 class="h5">Your Brevo account</h2>
<div class="card"><div class="card-body">
<p class="text-body-secondary">Copies up to 200 of your newest customers who agreed to marketing into a Brevo list, each time you press the button.</p>
@if ($blocked['newsletters'])<p>{{ $blocked['newsletters'] }}</p>@else
<form method="POST" action="{{ route('app.growth.brevo') }}" class="row g-2">@csrf
  <div class="col-md-6"><input type="password" class="form-control" name="api_key" autocomplete="off" aria-label="Brevo API key" placeholder="{{ $business->brevo_key ? 'Key saved. Leave empty to keep it' : 'Brevo API key' }}"></div>
  <div class="col-md-3"><input type="number" class="form-control" name="list_id" min="1" aria-label="List ID" placeholder="List ID" value="{{ $business->brevo_list_id }}" required></div>
  <div class="col-md-3 d-grid"><button class="btn btn-primary">{{ $business->brevo_key ? 'Copy again' : 'Connect and copy' }}</button></div>
</form>@endif
@if ($business->brevo_key)<form method="POST" action="{{ route('app.growth.brevo') }}" class="mt-2">@csrf<input type="hidden" name="disconnect" value="1"><button class="btn btn-sm btn-outline-danger">Disconnect</button></form>@endif
</div></div>
@endif
@endsection
