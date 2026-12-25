@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Help, blog and careers')
@section('content')
<div class="d-flex flex-wrap gap-2 mb-3">@foreach ($types as $k => $l)<a class="btn btn-sm {{ $k === $type ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ route('admin.content.index', ['type' => $k]) }}">{{ $l }}s</a>@endforeach
<a class="btn btn-sm btn-success ms-auto" href="{{ route('admin.content.create', ['type' => $type]) }}">New {{ strtolower($types[$type]) }}</a></div>
<div class="card"><div class="card-body table-responsive"><table class="table align-middle"><thead><tr><th>Title</th><th>Group</th><th>Status</th><th>Date</th><th></th></tr></thead><tbody>
@forelse ($items as $i)<tr><td><a href="{{ route('admin.content.edit', $i->id) }}">{{ $i->title }}</a></td><td>{{ $i->category }}</td><td>{{ $i->status === 'published' && $i->published_at > now() ? 'Scheduled' : ucfirst($i->status) }}</td><td>{{ $i->published_at }}</td>
<td class="text-end"><form method="POST" action="{{ route('admin.content.destroy', $i->id) }}" onsubmit="return confirm('Delete this?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
@empty<tr><td colspan="5">Nothing yet.</td></tr>@endforelse</tbody></table>{{ $items->links() }}</div></div>
@if ($type === 'job')<div class="card"><div class="card-body table-responsive"><h2 class="h6">Applications</h2><table class="table"><thead><tr><th>Job</th><th>Name</th><th>Email</th><th>Message</th><th>CV</th></tr></thead><tbody>
@forelse ($applications as $a)<tr><td>{{ $a->title }}</td><td>{{ $a->name }}</td><td><a href="mailto:{{ $a->email }}">{{ $a->email }}</a></td><td>{{ $a->message }}</td><td><a href="{{ route('admin.content.cv', $a->id) }}">Download</a></td></tr>
@empty<tr><td colspan="5">No applications yet.</td></tr>@endforelse</tbody></table></div></div>@endif
@endsection
