@props(['name', 'class' => ''])
@php
    static $cache = [];
    $file = resource_path('icons/'.preg_replace('/[^a-z0-9-]/', '', $name).'.svg');
    if (! isset($cache[$name])) {
        $svg = is_file($file) ? file_get_contents($file) : '';
        $cache[$name] = preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $m) ? trim($m[1]) : '';
    }
@endphp
<svg class="pz-icon {{ $class }}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $cache[$name] !!}</svg>
