@php(app()->setLocale(request()->query('lang') ?: request()->getPreferredLanguage(['en','fr','es','pt','sw','ar'])))
@php(app()->setLocale(in_array(app()->getLocale(), ['en','fr','es','pt','sw','ar'], true) ? app()->getLocale() : 'en'))
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">@if ($status === 'pending')<meta http-equiv="refresh" content="6">@endif<title>{{ __('Payment') }}</title></head>
<body style="font-family:system-ui;text-align:center;padding:48px">
<p>{{ ['paid' => __('Payment received. Thank you.'), 'review' => __('Your payment arrived but needs the seller to check it. Please contact them.')][$status] ?? __('Waiting for confirmation from the payment provider.') }}</p>
<p><a href="{{ route('pay.show', $token) }}">{{ __('Back to the order') }}</a></p></body></html>
