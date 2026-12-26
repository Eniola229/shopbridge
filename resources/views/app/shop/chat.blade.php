@php
  $chatOn = \App\Models\ChannelConnection::where(['channel' => 'web', 'status' => 'active'])->exists();
  $agentOn = \App\Services\Ai\SalesAgent::active($shop->id);
@endphp
<div class="card"><div class="card-body">
  <h2 class="h5">AI chat assistant for your website</h2>
  <p>A chat button for your website and store page. Messages arrive in your Inbox, where you can take over at any time.</p>
  @if ($chatOn && ! $agentOn)<div class="alert alert-warning">The AI is not answering yet. <a href="{{ route('app.assistant.index') }}">Switch on the AI assistant</a> and check that your plan includes it. You can still reply from the Inbox.</div>@endif
  <form method="POST" action="{{ route('app.webchat.update') }}">@csrf
    <label class="form-label" for="greeting">Greeting</label>
    <input class="form-control mb-2" id="greeting" name="greeting" maxlength="200" value="{{ $shop->web_chat_greeting }}" placeholder="Hello, how can we help?">
    <button class="btn btn-primary" name="enabled" value="1">{{ $chatOn ? 'Save' : 'Turn chat on' }}</button>
    @if ($chatOn)<button class="btn btn-outline-secondary" name="enabled" value="0">Turn chat off</button>@endif
  </form>
  @if ($chatOn)
    <p class="mt-3 mb-1">Add this to your website:</p>
    <pre><code>&lt;script src="{{ asset('js/chat-button.js') }}" data-chat="{{ route('chat.frame', $shop->id) }}"&gt;&lt;/script&gt;</code></pre>
  @endif
</div></div>
