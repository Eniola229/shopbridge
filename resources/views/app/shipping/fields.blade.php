@foreach (['name' => 'Name', 'email' => 'Email', 'phone' => 'Phone', 'line' => 'Street address', 'city' => 'City', 'state' => 'State', 'postal' => 'Postal code', 'country' => 'Country code (NG, GB, US)'] as $f => $label)
  <div class="col-md-3"><input class="form-control" name="{{ $p }}[{{ $f }}]" value="{{ old("$p.$f", $values[$f] ?? '') }}" placeholder="{{ $label }}" aria-label="{{ $label }}" @required(! in_array($f, ['state', 'postal']))></div>
@endforeach
