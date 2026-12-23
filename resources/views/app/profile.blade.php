@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Profile')
@section('content')
<div class="row">
  <div class="col-lg-7">
    <div class="card"><div class="card-header"><h2 class="card-title mb-0 h5">Your details</h2></div><div class="card-body">
      <form method="POST" action="{{ route('app.profile.update') }}" novalidate>@csrf @method('PUT')
        <x-field name="name" label="Name" :value="$user->name" autocomplete="name" required />
        <div class="mb-3"><label class="form-label">Email</label><input class="form-control form-control-lg" value="{{ $user->email }}" disabled></div>
        <div class="mb-3"><label class="form-label" for="timezone">Time zone</label>
          <select class="form-select form-select-lg @error('timezone') is-invalid @enderror" id="timezone" name="timezone">
            @foreach ($timezones as $tz)<option value="{{ $tz }}" @selected(old('timezone', $user->timezone) === $tz)>{{ $tz }}</option>@endforeach
          </select>@error('timezone')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        <div class="mb-3"><label class="form-label" for="display_currency">Display currency</label>
          <select class="form-select form-select-lg @error('display_currency') is-invalid @enderror" id="display_currency" name="display_currency">
            @foreach ($currencies as $code)<option value="{{ $code }}" @selected(old('display_currency', $user->display_currency) === $code)>{{ $code }}</option>@endforeach
          </select></div>
        <div class="mb-3"><label class="form-label" for="theme">Theme</label>
          <select class="form-select form-select-lg" id="theme" name="theme">
            @foreach (['system' => 'Match my device', 'light' => 'Light', 'dark' => 'Dark'] as $v => $l)<option value="{{ $v }}" @selected(old('theme', $user->theme) === $v)>{{ $l }}</option>@endforeach
          </select></div>
        <div class="form-check mb-3"><input type="checkbox" class="form-check-input" id="mk" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in', $user->marketing_opt_in))><label class="form-check-label" for="mk">Send me news and tips by email. Receipts and security emails are always sent.</label></div>
        <button class="btn btn-primary" type="submit">Save profile</button>
      </form>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card"><div class="card-header"><h2 class="card-title mb-0 h5">{{ $user->password ? 'Change password' : 'Add a password' }}</h2></div><div class="card-body">
      <form method="POST" action="{{ route('app.profile.password') }}" novalidate>@csrf @method('PUT')
        @if ($user->password)<x-field name="current_password" label="Current password" type="password" autocomplete="current-password" required />@endif
        <x-field name="password" label="New password" type="password" autocomplete="new-password" required />
        <x-field name="password_confirmation" label="Repeat the new password" type="password" autocomplete="new-password" required />
        <button class="btn btn-primary" type="submit">Save password</button>
      </form>
    </div></div>
  </div>
</div>
@endsection