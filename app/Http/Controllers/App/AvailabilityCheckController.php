<?php

namespace App\Http\Controllers\App;

use App\Contracts\AiProvider;
use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\AvailabilityChecker;
use App\Services\PlanLimits;
use App\Services\R2Storage;
use Illuminate\Http\Request;

class AvailabilityCheckController extends Controller
{
    public function index(AiProvider $ai)
    {
        return view('app.availability.index', ['ready' => $ai->configured(), 'result' => session('result')]);
    }

    public function store(Request $request, AvailabilityChecker $checker, PlanLimits $limits, R2Storage $r2, AiProvider $ai)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $data = $request->validate(['link' => ['nullable', 'required_without:image', 'url', 'max:2000'], 'image' => ['nullable', 'string', 'max:255']]);
        if (! $ai->configured()) {
            return back()->with('error', 'The AI is not set up yet. Ask your administrator.');
        }
        $business = $request->user()->business()->id;
        // Tenant scoped: only a check picture this business uploaded.
        $upload = empty($data['image']) ? null : Upload::where('purpose', 'availability')->whereNotNull('verified_at')->where('r2_key', $data['image'])->firstOrFail();
        $limits->reserve($business, 'availability_checks');
        try {
            $input = $upload ? $checker->image($r2->get($upload->r2_key)) : $checker->inputFromLink($data['link']);
            $result = $checker->check($input);
        } catch (\Throwable $e) {
            $limits->refund($business, 'availability_checks');
            report($e);

            return back()->withInput()->with('error', $e instanceof \RuntimeException ? $e->getMessage() : 'The check failed. Try again.');
        } finally {
            // The picture was only needed for this one question.
            if ($upload) {
                rescue(fn () => $r2->delete($upload->r2_key));
                $upload->delete();
            }
        }

        return redirect()->route('app.availability.index')->with('result', $result);
    }
}
