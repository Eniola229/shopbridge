<div class="row">
@foreach ($plans as $p)
  <div class="col-md-4"><div class="card h-100"><div class="card-body d-flex flex-column">
    <h2 class="h5">{{ $p->name }} @if ($p->badge)<span class="badge text-bg-primary">{{ $p->badge }}</span>@endif</h2>
    <p>{{ $p->description }}</p>
    <div class="fs-4">@if ($pricing->price($p, 'month') < $p->monthly_minor)<s class="fs-6 text-body-secondary">${{ number_format($p->monthly_minor / 100, 2) }}</s> @endif${{ number_format($pricing->price($p, 'month') / 100, 2) }} <small>a month</small></div>
    <div class="small mb-2">or ${{ number_format($pricing->price($p, 'year') / 100, 2) }} a year (save {{ $p->yearly_discount }}%)</div>
    @if ($p->trial_days && ! $trialUsed)<p class="small">{{ $p->trial_days }} days free. Your card is saved now and charged when the trial ends.</p>@endif
    <ul>@foreach ($p->items ?? [] as $line)<li>{{ $line }}</li>@endforeach</ul>
    @if ($owner && ! $current)
    <form method="POST" action="{{ route('app.billing.checkout') }}" class="mt-auto">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}">
      <select class="form-select mb-2" name="interval" aria-label="Billing period"><option value="month">Pay monthly</option><option value="year">Pay yearly</option></select>
      <input class="form-control mb-2" name="coupon" maxlength="40" placeholder="Coupon code" aria-label="Coupon code">
      <button class="btn btn-primary w-100" @disabled(! $ready && $p->monthly_minor)>Choose {{ $p->name }}</button>
    </form>
    @elseif ($owner && $sub && in_array($sub->status, ['active', 'trialing']) && $p->monthly_minor)
    <form method="POST" action="{{ route('app.billing.change') }}" class="mt-auto" onsubmit="return confirm('Change your plan? An upgrade is charged now.')">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}">
      <select class="form-select mb-2" name="interval" aria-label="Billing period"><option value="month" @selected($sub->interval === 'month')>Monthly</option><option value="year" @selected($sub->interval === 'year')>Yearly</option></select>
      <button class="btn btn-outline-primary w-100">Switch to {{ $p->name }}</button>
    </form>
    @endif
  </div></div></div>
@endforeach
</div>
