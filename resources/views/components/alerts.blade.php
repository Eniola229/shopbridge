@if (session('status'))
    <div class="alert alert-success d-flex align-items-start gap-2" role="status"><x-icon name="circle-check" class="mt-1" /><div>{{ session('status') }}</div><button type="button" class="pz-alert-x" aria-label="Close" onclick="this.parentNode.remove()">&times;</button></div>
@endif
@if (session('error'))
    <div class="alert alert-danger d-flex align-items-start gap-2" role="alert"><x-icon name="triangle-alert" class="mt-1" /><div>{{ session('error') }}</div><button type="button" class="pz-alert-x" aria-label="Close" onclick="this.parentNode.remove()">&times;</button></div>
@endif
@isset($errors)
    @if ($errors->any() && ! $errors->hasAny(['email','password','code','recovery_code','name','reason','role_id','token','terms','current_password','timezone','display_currency','theme','description','coupon','percent_off','amount_off','duration_cycles','monthly_price','slug','body','message']))
        <div class="alert alert-danger" role="alert">Something needs your attention. Check the form and try again.</div>
    @endif
@endisset
