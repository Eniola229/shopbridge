@props(['title', 'text' => null])
<div class="text-center py-5">
    <div class="h5 mb-1">{{ $title }}</div>
    @if ($text)<p class="text-body-secondary mb-3">{{ $text }}</p>@endif
    {{ $slot }}
</div>
