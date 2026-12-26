<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturnController extends Controller
{
    public function index(Request $request)
    {
        $id = $request->user()->business()->id;

        return view('app.returns.index', ['businessId' => $id, 'returns' => DB::table('return_requests as r')
            ->join('orders as o', 'o.id', '=', 'r.order_id')->where('r.business_id', $id)
            ->orderByDesc('r.created_at')->select('r.*', 'o.reference')->paginate(20)]);
    }

    public function decide(Request $request, string $return)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate(['status' => 'required|in:approved,declined', 'reply' => 'nullable|string|max:1000']);
        $changed = DB::table('return_requests')
            ->where(['id' => $return, 'business_id' => $request->user()->business()->id, 'status' => 'open'])
            ->update($data + ['decided_by' => $request->user()->id, 'updated_at' => now()]);
        abort_unless($changed, 404);

        return back()->with('success', $data['status'] === 'approved' ? 'Approved. No money has moved: refund from the order page.' : 'Declined.');
    }
}
