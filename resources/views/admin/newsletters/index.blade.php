@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Newsletters')
@section('content')
<p><a class="btn btn-success btn-sm" href="{{ route('admin.newsletters.create') }}">New newsletter</a> <span class="ms-2 text-body-secondary">{{ $suppressed }} addresses on the suppression list.</span></p>
<div class="card"><div class="card-body table-responsive"><table class="table align-middle"><thead><tr><th>Subject</th><th>Status</th><th>Blog</th><th>Results (version: state, count)</th><th></th></tr></thead><tbody>
@forelse ($items as $n)<tr><td><a href="{{ route($n->status === 'draft' || $n->status === 'scheduled' ? 'admin.newsletters.edit' : 'admin.newsletters.create', $n->status === 'draft' || $n->status === 'scheduled' ? $n->id : ['from' => $n->id]) }}">{{ $n->subject }}</a>@if ($n->is_template) <span class="badge bg-secondary">Template</span>@endif</td><td>{{ ucfirst($n->status) }} {{ $n->scheduled_at }}</td>
<td><form method="POST" action="{{ route('admin.newsletters.blog', $n->id) }}">@csrf<input type="hidden" name="on" value="{{ $n->on_blog ? 0 : 1 }}">@if ($n->on_blog)<span class="badge bg-success me-1">On blog</span><button class="btn btn-sm btn-outline-secondary">Remove</button>@else<button class="btn btn-sm btn-outline-primary">Add to blog</button>@endif</form></td>
<td>@foreach ($n->report as $r)<span class="me-3">{{ strtoupper($r->variant) }}: {{ str_replace('_', ' ', $r->state) }} {{ $r->total }}</span>@endforeach</td>
<td class="text-end"><form method="POST" action="{{ route('admin.newsletters.destroy', $n->id) }}" onsubmit="return confirm('Delete this newsletter?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
@empty<tr><td colspan="5">No newsletters yet.</td></tr>@endforelse</tbody></table>{{ $items->links() }}</div></div>
@endsection
