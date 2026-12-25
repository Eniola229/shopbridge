@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Subscription')
@section('content')
<div class="card mb-3"><div class="card-body"><dl class="row mb-0">
  @foreach (['Customer' => trim($sub->user_name.' '.$sub->user_email) ?: 'Deleted user', 'Business' => $sub->business_name, 'Plan' => $sub->plan?->name ?? 'Deleted plan', 'Price' => '$'.number_format($sub->amount_minor / 100, 2).' / '.$sub->interval, 'Status' => ucfirst(str_replace('_', ' ', $sub->status)), 'Started' => $sub->created_at->format('j M Y'), 'Trial ends' => $sub->trial_ends_at?->format('j M Y') ?? 'No trial', 'Current period' => $sub->current_period_end ? $sub->current_period_start?->format('j M Y').' to '.$sub->current_period_end->format('j M Y') : 'Not started', 'Next payment' => $sub->nextPaymentAt()?->format('j M Y') ?? 'None', 'Cancels at period end' => $sub->cancel_at_period_end ? 'Yes' : 'No', 'Bachs subscription' => $sub->bachs_subscription_id ?? 'Not set', 'Bachs customer' => $sub->bachs_customer_id ?? 'Not set'] as $k => $v)
    <dt class="col-sm-3">{{ $k }}</dt><dd class="col-sm-9 text-break">{{ $v }}</dd>
  @endforeach
</dl></div></div>
<div class="card"><div class="card-body"><h2 class="h6">Invoices</h2>@include('admin.subscriptions.invoices')</div></div>
@endsection
