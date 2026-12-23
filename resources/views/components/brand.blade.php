@props(['on' => 'auto'])
@php
  $light = \App\Support\Brand::logo('light');
  $dark = \App\Support\Brand::logo('dark');
  $name = \App\Support\Brand::name();
@endphp
@if ($light || $dark)
  @if ($on === 'dark')<img class="pz-logo" src="{{ $dark ?: $light }}" alt="{{ $name }}">
  @elseif ($on === 'light')<img class="pz-logo" src="{{ $light ?: $dark }}" alt="{{ $name }}">
  @else
    <img class="pz-logo pz-logo--light" src="{{ $light ?: $dark }}" alt="{{ $name }}">
    @if ($dark && $light)<img class="pz-logo pz-logo--dark" src="{{ $dark }}" alt="" aria-hidden="true">@endif
  @endif
@else
  <span class="fw-bold pz-wordmark">{{ $name }}</span>
@endif
