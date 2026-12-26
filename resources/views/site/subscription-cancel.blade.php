<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex, nofollow"><title>Cancel subscription</title></head>
<body style="font-family:system-ui;text-align:center;padding:48px">
<h1>{{ $shop->name }}</h1>
@if ($cancelled)<p>This subscription is cancelled. You will not get more orders.</p>
@else<p>Cancel your subscription to {{ $product }}?</p><form method="POST" action="{{ url()->full() }}">@csrf<button style="font:inherit;padding:10px 20px">Yes, cancel it</button></form>@endif
</body></html>
