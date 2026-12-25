{{-- One card per plan for every pricing page. $mode is home, site or billing. Both periods are in the page; the switch picks one. --}}
@php
  $pricing = app(\App\Services\Billing\Pricing::class);
  // The US amount travels with each price, so pricing.js can show it in the visitor's currency.
  $money = fn (int $minor) => new \Illuminate\Support\HtmlString('<span data-usd="'.$minor.'">'.\App\Services\Billing\Pricing::money($minor).'</span>');
  $icons = ['store', 'sparkles', 'layers'];
@endphp
<div class="sp-cards">
  @foreach ($plans as $p)
    @php
      $d = $pricing->display($p);
      $mine = $mode === 'billing' && $current && $current->id === $p->id;
      $paid = $p->monthly_minor > 0;
    @endphp
    <article class="sp-card {{ $p->badge ? 'is-popular' : '' }} {{ $mine ? 'is-mine' : '' }}" id="plan-{{ $p->id ?? $loop->iteration }}">
      @if ($mine)<span class="sp-flag">Your plan</span>@elseif ($p->badge)<span class="sp-flag">{{ $p->badge }}</span>@endif
      <header class="sp-card-head">
        <span class="sp-icon t{{ $loop->index % 3 + 1 }}"><x-icon :name="$icons[$loop->index % 3]" /></span>
        <h3>{{ $p->name }}</h3>
      </header>
      <p class="sp-desc">{{ $p->description }}</p>

      @if (! $paid)
        <div class="sp-amount"><strong>Free</strong></div>
      @else
        <div class="sp-m">
          @if ($d['month']['price'] < $d['month']['was'])<div class="sp-was"><s>{{ $money($d['month']['was']) }}</s> <span class="sp-pill">Offer price</span></div>@else<div class="sp-was">Billed every month</div>@endif
          <div class="sp-amount"><strong>{{ $money($d['month']['price']) }}</strong><span>/ month</span></div>
          @if ($d['year']['save'])
            <a class="sp-note sp-nudge" href="{{ request()->fullUrlWithQuery(['interval' => 'year']) }}" data-set-interval="year">Pay yearly: <s>{{ $money($d['year']['was']) }}</s> <b>{{ $money($d['year']['price']) }}</b>. You save {{ $money($d['year']['save']) }}.</a>
          @endif
        </div>
        <div class="sp-y">
          @if ($d['year']['save'])<div class="sp-was"><span class="sp-sr">Normal price </span><s>{{ $money($d['year']['was']) }}</s> <span class="sp-pill">{{ $d['year']['percent'] }}% off</span></div>@else<div class="sp-was">Billed once a year</div>@endif
          <div class="sp-amount"><strong>{{ $money($d['year']['price']) }}</strong><span>/ year</span></div>
          <div class="sp-note">
            @if ($d['year']['save'])<b>You save {{ $money($d['year']['save']) }}.</b> At the normal monthly price a year is {{ $money($d['year']['was']) }}.@endif
            That is about {{ $money($d['year']['monthly']) }} a month.
          </div>
        </div>
      @endif

      @if ($paid)
        <p class="sp-usd sp-m" data-usd-line hidden>You pay {{ \App\Services\Billing\Pricing::money($d['month']['price']) }} USD a month</p>
        <p class="sp-usd sp-y" data-usd-line hidden>You pay {{ \App\Services\Billing\Pricing::money($d['year']['price']) }} USD a year</p>
      @endif

      <div class="sp-action">
        @if ($mode === 'home')
          <a class="sp-btn {{ $p->badge ? 'sp-btn-main' : '' }}" href="{{ route('pricing') }}" data-keep-interval>See what is included</a>
        @elseif ($mode === 'site')
          <a class="sp-btn {{ $p->badge ? 'sp-btn-main' : '' }}" href="{{ route('register') }}">Get started <x-icon name="arrow-right" /></a>
        @else
          @if ($p->trial_days && ! $trialUsed)<p class="sp-trial"><x-icon name="sparkles" /> {{ $p->trial_days }} days free. Your card is saved now and charged when the trial ends.</p>@endif
          @if ($owner && ! $current)
            <form method="POST" action="{{ route('app.billing.checkout') }}">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><input type="hidden" name="interval" value="{{ $interval }}" data-interval-input>
              @if ($paid)<input class="sp-input" name="coupon" maxlength="40" placeholder="Coupon code (optional)" aria-label="Coupon code">@endif
              <button class="sp-btn {{ $p->badge ? 'sp-btn-main' : '' }}" @disabled(! $ready && $paid)>Choose {{ $p->name }} <x-icon name="arrow-right" /></button>
              @if (! $ready && $paid)<p class="sp-trial">Online payment is not set up yet.</p>@endif
            </form>
          @elseif ($owner && $sub && in_array($sub->status, ['active', 'trialing']) && $paid)
            <form method="POST" action="{{ route('app.billing.change') }}" onsubmit="return confirm('Change your plan? An upgrade is charged now.')">@csrf<input type="hidden" name="plan_id" value="{{ $p->id }}"><input type="hidden" name="interval" value="{{ $interval }}" data-interval-input>
              @foreach (['month' => ['sp-m', 'monthly'], 'year' => ['sp-y', 'yearly']] as $period => [$class, $word])
                <div class="{{ $class }}">
                  @if ($mine && $sub->interval === $period)<button class="sp-btn" disabled><x-icon name="check" /> Your current plan</button>
                  @else<button class="sp-btn sp-btn-main">{{ $mine ? 'Switch to '.$word.' billing' : 'Switch to '.$p->name }}</button>@endif
                </div>
              @endforeach
            </form>
          @elseif ($mine)
            <button class="sp-btn" disabled><x-icon name="check" /> Your current plan</button>
          @endif
        @endif
      </div>

      @if ($mode !== 'home' && $p->items)
        <div class="sp-inc">What's included</div>
        <ul>@foreach ($p->items as $line)<li>{{ $line }}</li>@endforeach</ul>
      @endif
    </article>
  @endforeach
</div>
