{{-- What the assistant may do. Used by setup (no Bootstrap) and the assistant page, so it brings its own styles. --}}
<link rel="stylesheet" href="{{ asset('css/ai-permissions.css') }}?v=1">
<div class="aip">
  <h3>What your assistant may do</h3>
  <p class="aip-intro">You can change these at any time. It can never change prices or stock.</p>
  @foreach (\App\Services\Ai\Permissions::ACTIONS as $key => [$label, $help, $choices])
    <div class="aip-row">
      <div class="aip-text"><strong id="aip-{{ $key }}">{{ $label }}</strong><span>{{ $help }}</span></div>
      <div class="aip-choices" role="radiogroup" aria-labelledby="aip-{{ $key }}">
        {{-- Always in the same order, from least to most freedom. --}}
        @foreach (array_intersect(['off', 'ask', 'auto'], $choices) as $c)
          <label><input type="radio" name="permissions[{{ $key }}]" value="{{ $c }}" @checked(\App\Services\Ai\Permissions::mode($business, $key) === $c)><span>{{ \App\Services\Ai\Permissions::CHOICES[$c] }}</span></label>
        @endforeach
      </div>
    </div>
  @endforeach
</div>
