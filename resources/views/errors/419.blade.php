@extends('layouts.error')
@section('code', 'SESSION ENDED')
@section('title', 'That took a while')
@section('message', 'Your session expired. Go back, refresh the page and try again.')
@section('actions')<a class="pz-btn pz-btn-primary pz-btn-lg" href="javascript:history.back()">Go back</a><a class="pz-btn pz-btn-ghost pz-btn-lg" href="{{ url('/') }}">Home</a>@endsection
