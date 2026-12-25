<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">@if ($status === 'pending')<meta http-equiv="refresh" content="6">@endif<title>Payment</title></head>
<body style="font-family:system-ui;text-align:center;padding:48px">
<p>{{ ['paid' => 'Payment received. Thank you.', 'review' => 'Your payment arrived but needs the seller to check it. Please contact them.'][$status] ?? 'Waiting for confirmation from the payment provider.' }}</p>
<p><a href="{{ route('pay.show', $token) }}">Back to the order</a></p></body></html>
