<?php

namespace App\Http\Controllers;

use App\Support\Consent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ConsentController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['analytics' => ['boolean'], 'marketing' => ['boolean']]);
        $a = (bool) ($data['analytics'] ?? false);
        $m = (bool) ($data['marketing'] ?? false);

        $visitor = $request->cookie('pz_vid') ?: Str::random(40);

        DB::table('cookie_consents')->insert([
            'id' => (string) Str::uuid(), 'visitor_id' => $visitor, 'analytics' => $a, 'marketing' => $m,
            'ip' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 255), 'created_at' => now(),
        ]);

        Cookie::queue(Cookie::make(Consent::COOKIE, json_encode(['a' => $a ? 1 : 0, 'm' => $m ? 1 : 0]), 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax'));
        Cookie::queue(Cookie::make('pz_vid', $visitor, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'Lax'));

        if (! $m) {
            foreach (['pz_ttclid', 'pz_twclid'] as $name) {
                Cookie::queue(Cookie::forget($name));
            }
        }

        if ($request->user('web')) {
            $request->user('web')->forceFill(['tracking_consent' => $m])->save();
        }

        return response()->json(['ok' => true]);
    }
}
