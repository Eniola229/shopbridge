<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    public function edit(Request $request)
    {
        return view('app.business', ['business' => $request->user()->business()]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $business = $request->user()->business();
        $text = ['nullable', 'string', 'max:5000'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'description' => $text, 'category' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'], 'address' => $text, 'return_policy' => $text, 'refund_policy' => $text,
            'logo_key' => ['nullable', 'string', Rule::in(Upload::where('purpose', 'product')->whereNotNull('verified_at')->pluck('r2_key')->push($business->logo_key)->filter())],
        ]);
        $request->validate(['tax_rates' => ['nullable', 'string', 'max:3000']]);
        if ($request->has('tax_rates')) {
            $rates = [];
            foreach (preg_split('/\R/', trim((string) $request->input('tax_rates'))) as $line) {
                if (trim($line) === '') {
                    continue;
                }
                if (! preg_match('/^\s*([A-Za-z]{2}|\*)\s*=\s*(\d{1,2}(\.\d{1,2})?)\s*%?\s*$/', $line, $m)) {
                    throw ValidationException::withMessages(['tax_rates' => 'Write each tax line like NG=7.5 or *=0.']);
                }
                $rates[strtoupper($m[1])] = (float) $m[2];
            }
            $data['tax_rates'] = $rates ? json_encode($rates) : null;
        }
        $business->update($data);
        AuditLogger::log('business.updated', $business);

        return back()->with('status', 'Business profile saved.');
    }
}
