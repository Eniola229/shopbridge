@props(['size' => 96, 'mood' => 'happy', 'class' => ''])
@php $gid = 'pzm'.substr(md5(uniqid('', true)), 0, 8); @endphp
{{-- Pip, the helper. Eyes follow the pointer (pz-delight.js). Moods: happy, wave, sad. --}}
<svg class="pz-mascot pz-m-{{ $mood }} {{ $class }}" data-pz-mascot width="{{ $size }}" height="{{ $size }}" viewBox="0 0 120 120" xmlns="http://www.w3.org/2000/svg" role="img" aria-label="Pip, the {{ \App\Support\Brand::name() }} helper">
  <defs>
    <linearGradient id="{{ $gid }}b" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#FF9F90"/><stop offset="1" stop-color="#FF6B5B"/></linearGradient>
    <radialGradient id="{{ $gid }}s" cx=".5" cy=".5" r=".5"><stop offset="0" stop-color="#FFE9A8"/><stop offset="1" stop-color="#FFC93C"/></radialGradient>
  </defs>
  <ellipse class="pz-m-shadow" cx="60" cy="113" rx="30" ry="5" fill="#0F172A" opacity=".14"/>
  <g class="pz-m-body">
    <g class="pz-m-ant">
      <path d="M60 28C60 18 64 13 69 9" stroke="#0F172A" stroke-width="3.2" fill="none" stroke-linecap="round"/>
      <circle class="pz-m-bulb" cx="70" cy="8" r="6.5" fill="url(#{{ $gid }}s)" stroke="#0F172A" stroke-width="2.2"/>
    </g>
    <ellipse class="pz-m-armL" cx="13" cy="74" rx="9" ry="13" fill="#F2574A" transform="rotate(18 13 74)"/>
    <g class="pz-m-armR"><ellipse cx="107" cy="74" rx="9" ry="13" fill="#F2574A" transform="rotate(-18 107 74)"/></g>
    <path d="M60 25C93 25 109 47 109 71C109 97 89 109 60 109C31 109 11 97 11 71C11 47 27 25 60 25Z" fill="url(#{{ $gid }}b)" stroke="#0F172A" stroke-width="3"/>
    <ellipse cx="37" cy="44" rx="12" ry="6.5" fill="#fff" opacity=".32" transform="rotate(-30 37 44)"/>
    <ellipse cx="33" cy="79" rx="8" ry="5" fill="#FF3D6E" opacity=".28"/>
    <ellipse cx="87" cy="79" rx="8" ry="5" fill="#FF3D6E" opacity=".28"/>
    <g class="pz-m-eyes">
      <circle cx="44" cy="62" r="11.5" fill="#fff" stroke="#0F172A" stroke-width="2.2"/>
      <circle cx="76" cy="62" r="11.5" fill="#fff" stroke="#0F172A" stroke-width="2.2"/>
      <g class="pz-m-pupil"><circle cx="44" cy="62" r="5.6" fill="#0F172A"/><circle cx="46.2" cy="59.8" r="1.9" fill="#fff"/></g>
      <g class="pz-m-pupil"><circle cx="76" cy="62" r="5.6" fill="#0F172A"/><circle cx="78.2" cy="59.8" r="1.9" fill="#fff"/></g>
    </g>
    <path class="pz-m-grin" d="M48 80Q60 98 72 80Z" fill="#7A1D12" stroke="#0F172A" stroke-width="2.4" stroke-linejoin="round"/>
    <path class="pz-m-mouth" d="M49 80Q60 90 71 80" stroke="#0F172A" stroke-width="3.2" fill="none" stroke-linecap="round"/>
    <g class="pz-m-hands">
      <ellipse cx="44" cy="62" rx="15" ry="13" fill="#F2574A" stroke="#0F172A" stroke-width="2.4"/>
      <ellipse cx="76" cy="62" rx="15" ry="13" fill="#F2574A" stroke="#0F172A" stroke-width="2.4"/>
      <path d="M36 58v8M44 56v10M52 58v8M68 58v8M76 56v10M84 58v8" stroke="#0F172A" stroke-width="1.6" stroke-linecap="round" opacity=".35"/>
    </g>
  </g>
</svg>
