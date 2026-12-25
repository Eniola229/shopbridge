@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Support chats')
@section('content')
<div id="sp-live-stats"><x-stats :items="$stats" /></div>
<div class="card"><div class="card-body">
  <form method="GET" class="row g-2 mb-3">
    <div class="col-12 col-md-5"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name, email or subject" aria-label="Search"></div>
    <div class="col-12 col-md-3"><select class="form-select" name="status" aria-label="Status">
      @foreach (['' => 'All chats', 'open' => 'Open', 'in_progress' => 'In progress', 'closed' => 'Closed', 'mine' => 'My chats'] as $value => $label)<option value="{{ $value }}" @selected(request('status', '') === $value)>{{ $label }}</option>@endforeach
    </select></div>
    <div class="col-12 col-md-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Filter</button><a class="btn btn-outline-secondary d-inline-flex align-items-center" href="{{ route('admin.support.page') }}">Clear</a></div>
  </form>
  <div id="sp-live-table">
  @if ($tickets->isEmpty())
    <x-empty title="No chats found" text="New chats from users appear here." />
  @else
    <div class="table-responsive"><table class="table table-hover align-middle">
      <thead><tr><th>User</th><th>Subject</th><th>Agents in chat</th><th>Status</th><th>Rating</th><th>Last activity</th><th></th></tr></thead>
      <tbody>
      @foreach ($tickets as $t)
        @php
          $u = $users[$t->user_id] ?? null;
          $unread = $t->user_msg_at && (! $t->agent_read_at || $t->user_msg_at > $t->agent_read_at);
          $url = route('admin.support.chat', $t->id);
        @endphp
        <tr data-href="{{ $url }}" style="cursor:pointer">
          <td>{{ $u?->name ?? 'Deleted user' }}<div class="small text-body-secondary">{{ $u?->email }}</div></td>
          <td><a href="{{ $url }}" class="{{ $unread ? 'fw-bold' : '' }}">{{ \Illuminate\Support\Str::limit($t->subject, 50) }}</a>@if ($unread) <span class="badge bg-primary-subtle text-primary-emphasis">New</span>@endif</td>
          <td>{{ implode(', ', $agentsIn[$t->id]) ?: 'No agent yet' }}</td>
          <td>@include('support.badge', ['status' => $t->status])</td>
          <td class="text-nowrap">{{ $t->rating ? $t->rating.' of 5' : 'Not rated' }}</td>
          <td class="text-nowrap">{{ $t->updated_at->diffForHumans() }}</td>
          <td class="text-end"><a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center" href="{{ $url }}">Open</a></td>
        </tr>
      @endforeach
      </tbody>
    </table></div>
    {{ $tickets->links() }}
  @endif
  </div>
</div></div>
<script>
(function () {
  // Clicking anywhere on a row opens that chat.
  document.addEventListener('click', function (e) {
    var row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a,button') && !String(getSelection())) location.href = row.dataset.href;
  });
  // New chats and replies show up without reloading the page.
  setInterval(function () {
    if (document.hidden) return;
    fetch(location.href, { headers: { Accept: 'text/html' } }).then(function (r) { if (!r.ok || r.redirected) throw 0; return r.text(); }).then(function (html) {
      var page = new DOMParser().parseFromString(html, 'text/html');
      ['sp-live-stats', 'sp-live-table'].forEach(function (id) {
        var next = page.getElementById(id);
        if (next) document.getElementById(id).innerHTML = next.innerHTML;
      });
    }).catch(function () {});
  }, 15000);
})();
</script>
@endsection
