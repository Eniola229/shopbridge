{{-- Support pop-up for pages that do not use the dashboard layout. --}}
<meta name="csrf-token" content="{{ csrf_token() }}">
@include('support.widget')
<script src="{{ asset('js/asset-picker.js') }}?v=3" data-url="{{ route('app.assets') }}" defer></script>
