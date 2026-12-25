@php
  // [name, card text, what you need to connect, icon]
  $channels = [
    ['WhatsApp', 'Answer chats, share products and send payment links on WhatsApp', ['A Meta business account', 'A phone number for WhatsApp Business'], '<path d="M12 2a10 10 0 0 0-8.6 15L2 22l5.1-1.3A10 10 0 1 0 12 2zm0 2a8 8 0 1 1-4.2 14.8l-.4-.2-2.5.6.7-2.4-.3-.4A8 8 0 0 1 12 4zM8.8 7.5c-.5 0-1.3.7-1.3 2s1 2.8 1.3 3.2c.9 1.4 2.4 2.9 4.6 3.7 1.9.7 2.6.4 3.1-.2.4-.5.6-1.2.4-1.4l-2.3-1.1-1 1.2c-1.7-.7-2.9-2-3.5-3l.9-1.2-1-2.5c-.2-.6-.6-.7-1.2-.7z"/>'],
    ['Instagram', 'Reply to direct messages and turn product questions into orders', ['An Instagram business or creator account', 'Permission for Shopbridge to manage its messages'], '<path d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3H7zm5 3.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9zm0 2a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5z"/><circle cx="17.3" cy="6.8" r="1.2"/>'],
    ['Facebook Messenger', 'Help customers from your Facebook Page and take their orders', ['A Facebook Page for your business', 'Admin access to that Page'], '<path d="M12 2C6.4 2 2 6.1 2 11.7c0 2.9 1.2 5.4 3.1 7.1V22l3-1.6c1.2.3 2.5.5 3.9.5 5.6 0 10-4.1 10-9.7S17.6 2 12 2zm1 12.8-2.5-2.7-4.9 2.7L11 9l2.6 2.7L18.4 9z"/>'],
    ['X', 'Respond to customer messages and point them to your products', ['An X account for your business', 'Permission for Shopbridge to read and reply to messages'], '<path d="M17.5 3h3.3l-7.2 8.2L22 21h-6.6l-5.2-6.3L4.4 21H1.1l7.7-8.8L1 3h6.8l4.7 5.8zm-1.2 16h1.8L7 4.9H5.1z"/>'],
  ];
  // A channel loses "Coming soon" only after a real message has gone both ways on this installation.
  $live = \App\Services\Channels\Channels::live();
  $keys = ['WhatsApp' => 'whatsapp', 'Instagram' => 'instagram', 'Facebook Messenger' => 'messenger', 'X' => 'x'];
@endphp
@if (! empty($iconsOnly))
<ul class="pz-channel-row">
  @foreach ($channels as [$name, , , $icon])<li title="{{ $name }}"><svg viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd" role="img" aria-label="{{ $name }}">{!! $icon !!}</svg></li>@endforeach
</ul>
@else
<section class="pz-section pz-wrap">
  <h2 class="pz-center">{{ empty($guide) ? 'Sell on the channels your customers use' : 'Connecting your channels' }}</h2>
  <div class="pz-channels">
    @foreach ($channels as [$name, $text, $needs, $icon])
    <article class="pz-channel">
      <svg viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd" aria-hidden="true">{!! $icon !!}</svg>
      <h3>{{ $name }}</h3><p>{{ $text }}</p>
      @if (! empty($guide))<p><strong>What to get ready</strong></p><ol>@foreach ($needs as $need)<li>{{ $need }}</li>@endforeach</ol>@endif
      @unless (in_array($keys[$name], $live, true))<span class="pz-chip">Coming soon</span>@endunless
    </article>
    @endforeach
  </div>
</section>
@endif
