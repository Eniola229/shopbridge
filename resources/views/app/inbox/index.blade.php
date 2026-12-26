@extends('layouts.dashboard', ['area' => 'app'])
@section('title', 'Inbox')
@section('content')
@if ($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
@unless ($connected)
  <div class="alert alert-info">No channel is connected. @if (auth('web')->user()->isBusinessOwner())<a href="{{ route('app.channels.index') }}">Connect a channel</a> to receive messages here.@else Ask the business owner to connect one.@endif</div>
@endunless
<div id="inbox" class="card"
  data-list="{{ route('app.inbox.conversations') }}" data-base="{{ url('app/inbox') }}" data-customers="{{ route('app.inbox.customers') }}"
  data-presign="{{ route('app.uploads.presign') }}" data-complete="{{ route('app.uploads.complete') }}" data-me="{{ auth('web')->id() }}"
  data-reply="{{ $canReply ? 1 : 0 }}" data-lead="{{ $isLead ? 1 : 0 }}" data-team="{{ json_encode($team) }}" data-open="{{ request('c') }}"
  @if (\App\Services\Channels\Realtime::enabled())
  data-ws="wss://{{ config('channels.realtime.ws_host') }}/app/{{ config('channels.realtime.key') }}?protocol=7&client=shopbridge&version=1"
  data-auth="{{ route('app.inbox.realtime') }}" data-channel="{{ \App\Services\Channels\Realtime::channel(auth('web')->user()->business()->id) }}"
  @endif>
  <p class="alert alert-warning m-2" id="ib-offline" role="status" hidden>Connection lost. Trying again.</p>
  <div class="ib">
    <section class="ib-list" aria-label="Conversations">
      <div class="ib-top">
        <h2>Messages</h2>
        <input class="form-control mb-2" id="ib-search" placeholder="Search messages" aria-label="Search conversations">
        <select class="form-select" id="ib-filter" aria-label="Filter"><option value="all">All conversations</option><option value="unread">Unread</option><option value="mine">Assigned to me</option><option value="unassigned">Unassigned</option></select>
        <div class="ib-channels" id="ib-channels" role="group" aria-label="Filter by channel">
          @foreach (['' => 'All', 'whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'messenger' => 'Messenger', 'x' => 'X', 'web' => 'Website'] as $key => $label)<button type="button" data-channel="{{ $key }}" aria-pressed="{{ $key === '' ? 'true' : 'false' }}">{{ $label }}</button>@endforeach
        </div>
      </div>
      <div class="ib-scrolllist">
      <div id="ib-rows"></div>
      <button type="button" class="btn btn-link w-100" id="ib-more" hidden>Show more</button>
      </div>
    </section>
    <section class="ib-thread" aria-label="Conversation">
      <p class="m-auto text-body-secondary" id="ib-empty">Choose a conversation.</p>
      <div id="ib-open" hidden>
        <header class="ib-head">
          <button type="button" class="btn btn-sm btn-outline-secondary ib-back" id="ib-back">Back</button>
          <span class="ib-av" id="ib-avatar" aria-hidden="true"></span>
          <div class="flex-grow-1"><strong id="ib-name"></strong><div class="small text-body-secondary" id="ib-sub"></div></div>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="ib-details" aria-expanded="false" aria-controls="ib-side">Details</button>
        </header>
        <div id="ib-scroll" tabindex="0"><p class="text-center small" id="ib-older" hidden>Loading older messages</p><div id="ib-messages" role="log" aria-live="polite"></div></div>
        <p class="small text-body-secondary px-2 mb-0" id="ib-typing"></p>
        <p class="alert alert-warning m-2" id="ib-closed" hidden>The reply window has closed. You can write again after the customer sends a message.</p>
        @if ($canReply)
        <div class="px-2" id="ib-tpl-bar" hidden><button type="button" class="btn btn-sm btn-outline-primary" id="ib-tpl-open" aria-expanded="false" aria-controls="ib-tpl">Send a template</button></div>
        <div id="ib-tpl" class="p-2 border-top" hidden>
          <p class="small text-danger mb-1" id="ib-tpl-error" role="alert"></p>
          <select class="form-select mb-2" id="ib-tpl-list" aria-label="Template"></select>
          <p class="small border rounded p-2 mb-2" id="ib-tpl-preview" style="white-space:pre-wrap" hidden></p>
          <div id="ib-tpl-fields"></div>
          <p class="small text-body-secondary mb-2">WhatsApp may charge for template messages.</p>
          <button type="button" class="btn btn-primary btn-sm" id="ib-tpl-send" disabled>Send template</button>
        </div>
        <form id="ib-form" class="ib-compose">
          <p class="small text-danger mb-1" id="ib-error" role="alert"></p>
          <div id="ib-attached" class="small mb-1" hidden><span></span> <button type="button" class="btn btn-sm btn-link">Remove</button></div>
          <div id="ib-emojis" class="mb-2" hidden></div>
          <div class="ib-pill">
            @if ($storageReady)<label class="st-btn ib-icon" tabindex="0" title="Attach a file" onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();this.click()}"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m21 11-8.6 8.6a5 5 0 0 1-7-7l9-9a3.3 3.3 0 0 1 4.700 4.700l-9 9a1.7 1.7 0 0 1-2.400-2.400L15 7"/></svg><input type="file" class="visually-hidden" id="ib-file" data-library="chat" accept="image/jpeg,image/png,image/webp,video/mp4,application/pdf" aria-label="Attach a file"></label>@endif
            <button type="button" class="ib-icon" id="ib-emoji" aria-expanded="false" aria-label="Emoji" title="Emoji"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8.500 14.500a4.500 4.500 0 0 0 7 0M9 9.500h.01M15 9.500h.01"/></svg></button>
            <textarea id="ib-text" rows="1" placeholder="Start a message" aria-label="Reply"></textarea>
            <button class="ib-icon" id="ib-send" aria-label="Send" title="Send"><svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 20.500 22 12 3 3.500v6.600L15 12 3 13.900z"/></svg></button>
          </div>
        </form>
        @endif
      </div>
    </section>
    <aside class="ib-side" id="ib-side" aria-label="Details" hidden>
      <div class="p-3">
        <h2 class="h6">Handled by</h2>
        <p class="small" id="ib-mode"></p>
        @if ($canReply)<button type="button" class="btn btn-sm btn-outline-primary mb-2" id="ib-takeover"></button>@endif
        <select class="form-select mb-3" id="ib-assign" aria-label="Assigned to" @disabled(! $canReply)></select>
        <h2 class="h6">Customer</h2>
        <div id="ib-customer" class="small mb-2"></div>
        @if ($canReply)
        <div id="ib-link" class="mb-3">
          <input class="form-control mb-1" id="ib-find" placeholder="Find an existing customer" aria-label="Find an existing customer">
          <div id="ib-found"></div>
          <button type="button" class="btn btn-sm btn-outline-secondary" id="ib-create">Save as a new customer</button>
        </div>
        @endif
        <h2 class="h6">Bookings from this chat</h2>
        <div id="ib-bookings" class="small mb-2"></div>
        @if ($canReply && $items->isNotEmpty())
        <details><summary>New booking</summary>
          <form method="POST" action="{{ route('app.bookings.store') }}" class="row g-2 mt-1">@csrf
            <input type="hidden" name="conversation_id" id="ib-bk-conversation">
            <div class="col-12"><select class="form-select" name="bookable_item_id" aria-label="Item">@foreach ($items as $i)<option value="{{ $i->id }}">{{ $i->name }} ({{ $i->timezone }})</option>@endforeach</select></div>
            <div class="col-6"><input class="form-control" type="date" name="date" required aria-label="Date"></div>
            <div class="col-6"><input class="form-control" type="time" name="time" required aria-label="Start time"></div>
            <div class="col-6"><input class="form-control" type="number" min="1" name="quantity" value="1" aria-label="Quantity"></div>
            <div class="col-6"><input class="form-control" type="number" min="1" name="units" placeholder="Nights (rooms)" aria-label="Nights, rooms only"></div>
            <div class="col-12"><input class="form-control" name="customer_name" id="ib-bk-name" required placeholder="Customer name" aria-label="Customer name"></div>
            <div class="col-12"><input class="form-control" type="email" name="customer_email" id="ib-bk-email" placeholder="Email" aria-label="Email"></div>
            <div class="col-12"><input class="form-control" name="customer_phone" id="ib-bk-phone" placeholder="Phone" aria-label="Phone"></div>
            <div class="col-12"><button class="btn btn-primary btn-sm">Book and send receipt</button></div>
          </form>
        </details>
        @endif
      </div>
    </aside>
  </div>
</div>
@endsection
@push('scripts')
<link rel="stylesheet" href="{{ asset('css/inbox.css') }}?v=1">
<script src="{{ asset('js/uploader.js') }}"></script>
<script src="{{ asset('js/inbox.js') }}?v=4"></script>
@endpush
