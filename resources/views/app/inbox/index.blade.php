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
      <div class="p-2 border-bottom">
        <input class="form-control mb-2" id="ib-search" placeholder="Search" aria-label="Search conversations">
        <select class="form-select" id="ib-filter" aria-label="Filter"><option value="all">All conversations</option><option value="unread">Unread</option><option value="mine">Assigned to me</option><option value="unassigned">Unassigned</option></select>
      </div>
      <div id="ib-rows"></div>
      <button type="button" class="btn btn-link w-100" id="ib-more" hidden>Show more</button>
    </section>
    <section class="ib-thread" aria-label="Conversation">
      <p class="m-auto text-body-secondary" id="ib-empty">Choose a conversation.</p>
      <div id="ib-open" hidden>
        <header class="p-2 border-bottom d-flex gap-2 align-items-center">
          <button type="button" class="btn btn-sm btn-outline-secondary ib-back" id="ib-back">Back</button>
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
        <form id="ib-form" class="p-2 border-top">
          <p class="small text-danger mb-1" id="ib-error" role="alert"></p>
          <div id="ib-attached" class="small mb-1" hidden><span></span> <button type="button" class="btn btn-sm btn-link">Remove</button></div>
          <textarea class="form-control mb-2" id="ib-text" rows="2" placeholder="Write a reply" aria-label="Reply"></textarea>
          <div class="d-flex gap-2 align-items-start flex-wrap">
            @if ($storageReady)<div><input type="file" class="form-control" id="ib-file" data-library="chat" accept="image/jpeg,image/png,image/webp,video/mp4,application/pdf" aria-label="Attach a file"></div>@endif
            <button type="button" class="btn btn-outline-secondary" id="ib-emoji" aria-expanded="false">Emoji</button>
            <button class="btn btn-primary ms-auto" id="ib-send">Send</button>
          </div>
          <div id="ib-emojis" class="mt-2" hidden></div>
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
<style>
  .ib{display:flex;height:calc(100vh - 240px);min-height:460px}
  .ib [hidden]{display:none!important}
  .ib-list{width:300px;border-right:1px solid var(--bs-border-color,#e4e7ee);overflow-y:auto;flex-shrink:0}
  .ib-thread{flex:1;display:flex;flex-direction:column;min-width:0}
  #ib-open{display:flex;flex-direction:column;height:100%;min-height:0}
  #ib-scroll{flex:1;overflow-y:auto;padding:.75rem}
  .ib-side{width:300px;border-left:1px solid var(--bs-border-color,#e4e7ee);overflow-y:auto;flex-shrink:0}
  .ib-row{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid var(--bs-border-color,#e4e7ee);background:none;padding:.6rem .75rem;color:inherit}
  .ib-row.active{background:rgba(255,107,91,.14)}
  .ib-msg{max-width:78%;margin:0 0 .6rem;padding:.5rem .75rem;border-radius:14px;border:1px solid var(--bs-border-color,#e4e7ee);white-space:pre-wrap;overflow-wrap:anywhere}
  .ib-msg.out{margin-left:auto;background:rgba(255,107,91,.14)}
  .ib-msg.system{margin-inline:auto;border-style:dashed;text-align:center;font-size:.85rem}
  .ib-msg img,.ib-msg video{display:block;max-width:100%;max-height:260px;border-radius:8px}
  .ib-meta{font-size:.72rem;opacity:.75;margin-top:.2rem}
  #ib-emojis button{border:0;background:none;font-size:1.25rem;padding:.15rem .3rem}
  .ib-back{display:none}
  @media (max-width:991px){
    .ib{position:relative}
    .ib-list{width:100%}
    .ib-thread{display:none}
    .ib.open .ib-list{display:none}
    .ib.open .ib-thread{display:flex}
    .ib-side{position:absolute;inset:56px 0 0 0;width:auto;background:var(--bs-body-bg,#fff);z-index:5}
    .ib-back{display:inline-block}
  }
</style>
<script src="{{ asset('js/uploader.js') }}"></script>
<script src="{{ asset('js/inbox.js') }}?v=3"></script>
@endpush
