@extends('layouts.dashboard', ['area' => 'admin'])
@section('title', 'Legal pages')
@section('content')
<div class="card"><div class="card-body"><div class="table-responsive"><table class="table align-middle mb-0"><thead><tr><th>Page</th><th>Live version</th><th></th></tr></thead><tbody>
@foreach ($docs as $slug => $d)
  <tr><td>{{ $d['title'] }}</td><td>{{ $d['current'] ? 'Version '.$d['current']->version.', '.$d['current']->created_at->format('j M Y') : 'Not published yet (default text is shown)' }}</td>
    <td class="text-end text-nowrap"><a class="btn btn-sm btn-outline-secondary" href="{{ route('legal', $slug) }}" target="_blank" rel="noopener">View</a>
      <a class="btn btn-sm btn-outline-primary" href="{{ route('admin.legal.edit', $slug) }}">Open</a></td></tr>
@endforeach
</tbody></table></div></div></div>
@endsection
