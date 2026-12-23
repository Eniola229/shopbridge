@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Profile')
@section('content')
<div class="row">
  <div class="col-lg-7">
    <div class="card"><div class="card-header"><h2 class="card-title mb-0 h5">Your picture</h2></div><div class="card-body">
      <div class="d-flex flex-wrap align-items-center gap-3">
        @if ($user->avatarUrl())<img id="avatar-preview" src="{{ $user->avatarUrl() }}" alt="Your picture" class="rounded-circle border" style="width:80px;height:80px;object-fit:cover">
        @else<span class="rounded-circle border bg-body-tertiary d-flex align-items-center justify-content-center" style="width:80px;height:80px"><x-icon name="user" /></span>@endif
        <div class="flex-grow-1">
          <label class="form-label" for="avatar-file">Choose a JPG, PNG or WebP</label>
          <input class="form-control" type="file" id="avatar-file" accept="image/jpeg,image/png,image/webp" data-presign="{{ route('app.uploads.presign') }}" data-complete="{{ route('app.uploads.complete') }}">
          <div class="small mt-1" id="avatar-status" role="status"></div>
        </div>
        @if ($user->avatar_key)<form method="POST" action="{{ route('app.profile.avatar.remove') }}">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm" type="submit">Remove</button></form>@endif
      </div>
    </div></div>

    <div class="card"><div class="card-header"><h2 class="card-title mb-0 h5">Your details</h2></div><div class="card-body">
      <form method="POST" action="{{ route('app.profile.update') }}" novalidate>@csrf @method('PUT')
        <x-field name="name" label="Name" :value="$user->name" autocomplete="name" required />
        <x-field name="email" label="Email" type="email" :value="$user->email" autocomplete="email" :hint="$user->pending_email ? 'Waiting for you to confirm '.$user->pending_email.'.' : null" required />
        @if ($user->password)
          <div class="mb-3"><label class="form-label" for="email-password">Password (only if you change your email)</label>
            <input class="form-control form-control-lg @error('current_password') is-invalid @enderror" type="password" id="email-password" name="current_password" autocomplete="current-password">
            @error('current_password')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
        @endif
        <div class="mb-3"><label class="form-label" for="country">Country</label>
          <select class="form-select form-select-lg" id="country" name="country"><option value="">Choose your country</option>
            @foreach ($countries as $code => $label)<option value="{{ $code }}" @selected(old('country', $user->country) === $code)>{{ $label }}</option>@endforeach
          </select></div>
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

    <div class="card"><div class="card-header"><h2 class="card-title mb-0 h5">Two-factor sign-in</h2></div><div class="card-body">
      @if ($user->hasTwoFactor())
        <p><span class="badge bg-success">On</span> A code from your authenticator app is asked for when you log in.</p>
        <form method="POST" action="{{ route('app.two-factor.destroy') }}" novalidate>@csrf @method('DELETE')
          @php $need = $user->password ? 'current_password' : 'code'; @endphp
          <label class="form-label" for="off-{{ $need }}">{{ $user->password ? 'Password' : '6-digit code' }}</label>
          <input class="form-control mb-2 @error($need) is-invalid @enderror" id="off-{{ $need }}" name="{{ $need }}" type="{{ $user->password ? 'password' : 'text' }}" required>
          @error($need)<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
          <button class="btn btn-outline-danger" type="submit">Turn off</button>
        </form>
      @else
        <p class="text-body-secondary">Optional. Adds a code from your phone on top of your password.</p>
        <form method="POST" action="{{ route('app.two-factor.start') }}" novalidate>@csrf
          @if ($user->password)
            <label class="form-label" for="on-password">Password</label>
            <input class="form-control mb-2 @error('current_password') is-invalid @enderror" id="on-password" name="current_password" type="password" autocomplete="current-password" required>
            @error('current_password')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
          @endif
          <button class="btn btn-primary" type="submit">Set up two-factor</button>
        </form>
      @endif
    </div></div>
  </div>
</div>
@endsection
@push('scripts')
<script src="{{ asset('js/uploader.js') }}" defer></script>
<script src="{{ asset('js/avatar.js') }}" defer></script>
@endpush
