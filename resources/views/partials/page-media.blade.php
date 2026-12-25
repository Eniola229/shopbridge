{{-- Shows the admin's picture for this page. Nothing is drawn until one is uploaded. --}}
@if (\App\Support\Media::get($key))
<div class="pz-wrap"><div class="pz-hero-media"><x-media :slot_key="$key" tint="1" :label="$label" /></div></div>
@endif
