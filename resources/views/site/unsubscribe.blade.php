@extends('layouts.site')
@section('content')
<section class="pz-section pz-wrap pz-center">
@if ($done)<h1>You are unsubscribed</h1><p>You will not get these emails again. Receipts and account messages still arrive.</p>
@else<h1>Stop these emails?</h1><form method="POST" action="{{ request()->fullUrl() }}">@csrf<button class="pz-btn pz-btn-primary">Unsubscribe</button></form>@endif
</section>
@endsection
