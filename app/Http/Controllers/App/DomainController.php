<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\PxxlHostnames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DomainController extends Controller
{
    public function __construct(private PxxlHostnames $pxxl)
    {
    }

    public function index(Request $request)
    {
        return view('app.domains.index', ['domain' => $this->mine($request), 'ready' => PxxlHostnames::configured()]);
    }

    public function store(Request $request)
    {
        $business = $this->guard($request);
        abort_if($this->mine($request), 409);
        $host = strtolower(trim(preg_replace('#^https?://|/.*$#i', '', trim((string) $request->input('hostname')))));
        $request->merge(['hostname' => $host]);
        $own = (string) parse_url(config('app.url'), PHP_URL_HOST);
        $request->validate(['hostname' => ['required', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', Rule::unique('custom_domains', 'hostname'),
            function ($attr, $value, $fail) use ($own) {
                if ($value === $own || str_ends_with($value, '.'.$own) || str_ends_with($value, '.pxxl.app') || (config('shopbridge.store_domain') && ($value === config('shopbridge.store_domain') || str_ends_with($value, '.'.config('shopbridge.store_domain'))))) {
                    $fail('Use a domain you own.');
                }
            }]]);
        $added = $this->pxxl->add($host, $business);
        DB::table('custom_domains')->insert(['id' => (string) Str::orderedUuid(), 'business_id' => $business, 'hostname' => $host, 'provider_id' => $added['id'],
            'status' => $added['status'] ?? 'pending_dns', 'records' => json_encode($added['records'] ?? []), 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Domain added. Now create the DNS records shown.');
    }

    public function check(Request $request)
    {
        $business = $this->guard($request);
        abort_unless($d = $this->mine($request), 404);
        $now = $this->pxxl->check($d->provider_id);
        DB::table('custom_domains')->where('business_id', $business)->update(['status' => $now['status'] ?? $d->status,
            'records' => isset($now['records']) ? json_encode($now['records']) : $d->records, 'reason' => Str::limit((string) ($now['reason'] ?? ''), 490), 'updated_at' => now()]);

        return back()->with('success', 'Checked.');
    }

    /** Allowed even after a downgrade, so the slot on PXXL can be freed. */
    public function destroy(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        if ($d = $this->mine($request)) {
            $this->pxxl->remove($d->provider_id);
            DB::table('custom_domains')->where('id', $d->id)->delete();
        }

        return back()->with('success', 'Domain removed.');
    }

    private function guard(Request $request): string
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        abort_unless(PxxlHostnames::configured(), 503);

        return $request->user()->business()->id;
    }

    private function mine(Request $request): ?object
    {
        return DB::table('custom_domains')->where('business_id', $request->user()->business()->id)->first();
    }
}
