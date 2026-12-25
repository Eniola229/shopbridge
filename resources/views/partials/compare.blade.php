{{-- Everything is read from the database, so admin changes show at once. The plan names stay on screen while you scroll. --}}
@php
  $cFeatures = \Illuminate\Support\Facades\DB::table('features')->where('status', '!=', 'retired')->orderBy('sort')->get();
  $cRows = \Illuminate\Support\Facades\DB::table('plan_features')->whereIn('plan_id', $plans->pluck('id')->filter())->get()->keyBy(fn ($r) => $r->plan_id.'|'.$r->feature_key);
  $pricing = app(\App\Services\Billing\Pricing::class);
  // The US amount travels with each price, so pricing.js can show it in the visitor's currency.
  $money = fn (int $minor) => new \Illuminate\Support\HtmlString('<span data-usd="'.$minor.'">'.\App\Services\Billing\Pricing::money($minor).'</span>');
  $mineId = $mode === 'billing' ? $current?->id : null;
  $tint = fn ($p) => $mineId ? $mineId === $p->id : (bool) $p->badge;
@endphp
@if ($cRows->isNotEmpty())
<div class="sp-compare" id="compare">
  {{-- Closed by default on the billing page; always open on the public pricing page. --}}
  @if ($mode === 'billing')
  <details class="sp-toggle">
    <summary><h2>Compare plans</h2><p class="sp-sub">Every feature, side by side.</p></summary>
  @else
  <h2>Compare plans</h2>
  <p class="sp-sub">Every feature, side by side.</p>
  @endif
  <table class="sp-table" style="--sp-cols:{{ $plans->count() }}">
    <thead>
      <tr>
        <th scope="col" class="sp-corner">
          <span class="sp-mini" role="group" aria-label="Billing period">
            <a href="{{ request()->fullUrlWithQuery(['interval' => 'month']) }}" data-set-interval="month" @if ($interval === 'month') aria-current="true" @endif>Monthly</a>
            <a href="{{ request()->fullUrlWithQuery(['interval' => 'year']) }}" data-set-interval="year" @if ($interval === 'year') aria-current="true" @endif>Yearly</a>
          </span>
        </th>
        @foreach ($plans as $p)
          @php $d = $pricing->display($p); @endphp
          <th scope="col" @class(['is-tint' => $tint($p)])>
            <span class="sp-th-name">{{ $p->name }}</span>
            @if ($mineId === $p->id)<span class="sp-th-tag">Your plan</span>@endif
            @if (! $p->monthly_minor)
              <span class="sp-th-price"><b>Free</b></span>
            @else
              <span class="sp-th-price sp-m">@if ($d['month']['price'] < $d['month']['was'])<s>{{ $money($d['month']['was']) }}</s> @endif<b>{{ $money($d['month']['price']) }}</b><small>/mo</small></span>
              <span class="sp-th-price sp-y">@if ($d['year']['save'])<s>{{ $money($d['year']['was']) }}</s> @endif<b>{{ $money($d['year']['price']) }}</b><small>/yr</small></span>
              @if ($d['year']['save'])<span class="sp-th-save sp-y">Save {{ $money($d['year']['save']) }}</span>@endif
            @endif
            @if ($mode === 'site')<a class="sp-th-btn" href="{{ route('register') }}">Get started</a>
            @else<a class="sp-th-btn" href="#plan-{{ $p->id }}">View</a>@endif
          </th>
        @endforeach
      </tr>
    </thead>
    @foreach ($cFeatures->groupBy('area') as $area => $features)
      <tbody>
        <tr class="sp-area"><th scope="colgroup" colspan="{{ $plans->count() + 1 }}">{{ \Illuminate\Support\Str::ucfirst($area) }}</th></tr>
        @foreach ($features as $f)
          <tr>
            <th scope="row">{{ $f->name }}</th>
            @foreach ($plans as $p)
              @php $r = $cRows->get($p->id.'|'.$f->key); @endphp
              <td @class(['is-tint' => $tint($p)])>
                @if (! $r || ! $r->enabled)<span class="sp-no" aria-hidden="true">&ndash;</span><span class="sp-sr">Not included</span>
                @elseif ($f->unit === 'p' && $r->quota !== null)<b>{{ $r->quota }}p</b>
                @elseif ($f->unit)<b>{{ $r->quota === null ? 'No limit' : number_format($r->quota) }}</b> @if ($r->quota !== null)<small>{{ (int) $r->quota === 1 ? \Illuminate\Support\Str::singular($f->unit) : $f->unit }}</small>@endif
                @else<span class="sp-yes"><x-icon name="check" /></span><span class="sp-sr">Included</span>@endif
              </td>
            @endforeach
          </tr>
        @endforeach
      </tbody>
    @endforeach
  </table>
  @if ($mode === 'billing')
  </details>
  @endif
</div>
@endif
