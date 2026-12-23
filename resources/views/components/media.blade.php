@props(['slot_key', 'class' => '', 'tint' => 1, 'label' => ''])
@php $m = \App\Support\Media::get($slot_key); @endphp
@if ($m && $m['kind'] === 'video')
  <video class="pz-media {{ $class }}" muted loop playsinline preload="none" @if($m['poster']) poster="{{ $m['poster'] }}" @endif data-src="{{ $m['url'] }}" aria-label="{{ $label }}"></video>
@elseif ($m)
  <img class="pz-media {{ $class }}" src="{{ $m['url'] }}" alt="{{ $m['alt'] }}" loading="lazy" decoding="async">
@else
  <div class="pz-media pz-ph pz-ph-{{ $tint }} {{ $class }}" role="img" aria-label="{{ $label }}">
    <svg viewBox="0 0 400 260" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false">
      <rect x="48" y="40" width="180" height="120" rx="22" fill="var(--pz-ph-a)"/>
      <circle cx="300" cy="96" r="62" fill="var(--pz-ph-b)"/>
      <rect x="96" y="120" width="220" height="104" rx="26" fill="var(--pz-ph-c)" opacity=".9"/>
      <circle cx="128" cy="172" r="18" fill="var(--pz-ph-a)"/>
    </svg>
  </div>
@endif
