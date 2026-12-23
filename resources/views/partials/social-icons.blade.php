@php
  $glyphs = [
    'facebook'  => '<path d="M14 8h3V4h-3c-2.8 0-5 2.2-5 5v2H6v4h3v7h4v-7h3l1-4h-4V9a1 1 0 0 1 1-1z"/>',
    'instagram' => '<path d="M7 2h10a5 5 0 0 1 5 5v10a5 5 0 0 1-5 5H7a5 5 0 0 1-5-5V7a5 5 0 0 1 5-5zm0 2a3 3 0 0 0-3 3v10a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3V7a3 3 0 0 0-3-3H7zm5 3.5a4.5 4.5 0 1 1 0 9 4.5 4.5 0 0 1 0-9zm0 2a2.5 2.5 0 1 0 0 5 2.5 2.5 0 0 0 0-5zM17.3 5.6a1.2 1.2 0 1 1 0 2.4 1.2 1.2 0 0 1 0-2.4z"/>',
    'x'         => '<path d="M17.5 3h3.3l-7.2 8.2L22 21h-6.6l-5.2-6.3L4.4 21H1.1l7.7-8.8L1 3h6.8l4.7 5.8L17.5 3zm-1.2 16h1.8L7 4.9H5.1L16.3 19z"/>',
    'tiktok'    => '<path d="M16 2c.4 3 2.1 4.8 5 5v3.4a8.6 8.6 0 0 1-5-1.6v6.7a6.5 6.5 0 1 1-6.5-6.5c.3 0 .7 0 1 .1v3.5a3 3 0 1 0 2 2.9V2H16z"/>',
    'linkedin'  => '<path d="M4 3a2.2 2.2 0 1 1 0 4.4A2.2 2.2 0 0 1 4 3zM2.2 9h3.7v12H2.2V9zm6 0h3.5v1.7c.6-1 1.9-2 3.9-2 3.7 0 4.4 2.3 4.4 5.4V21h-3.7v-6.1c0-1.5 0-3.3-2-3.3s-2.4 1.5-2.4 3.2V21H8.2V9z"/>',
    'youtube'   => '<path d="M23 8.2a3.6 3.6 0 0 0-2.5-2.6C18.3 5 12 5 12 5s-6.3 0-8.5.6A3.6 3.6 0 0 0 1 8.2 38 38 0 0 0 1 15.8a3.6 3.6 0 0 0 2.5 2.6c2.2.6 8.5.6 8.5.6s6.3 0 8.5-.6a3.6 3.6 0 0 0 2.5-2.6 38 38 0 0 0 0-7.6zM10 15V9l5.5 3L10 15z"/>',
  ];
@endphp
<span class="pz-socials">
  @foreach (\App\Support\Brand::socials() as $network => $link)
    @isset($glyphs[$network])
      <a href="{{ $link }}" rel="noopener me" target="_blank" aria-label="{{ ucfirst($network) }}" title="{{ ucfirst($network) }}">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" fill-rule="evenodd" aria-hidden="true" focusable="false">{!! $glyphs[$network] !!}</svg>
      </a>
    @endisset
  @endforeach
</span>
