<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\Commerce\GiftCards;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GiftCardController extends Controller
{
    public function index(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $shop = $request->user()->business();

        return view('app.giftcards.index', ['shop' => $shop, 'cards' => DB::table('gift_cards')->where('business_id', $shop->id)->orderByDesc('created_at')->paginate(30)]);
    }

    /** The owner takes the money for a card made here outside this screen. */
    public function store(Request $request, GiftCards $cards)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $shop = $request->user()->business();
        $data = $request->validate(['amount' => 'required|numeric|min:1|max:100000000', 'recipient_email' => 'nullable|email|max:190',
            'recipient_name' => 'nullable|string|max:190', 'message' => 'nullable|string|max:500', 'expires_at' => 'nullable|date|after:today']);
        $minor = (int) round($data['amount'] * 100);
        $id = (string) Str::orderedUuid();
        DB::table('gift_cards')->insert(['id' => $id, 'business_id' => $shop->id, 'code' => GiftCards::code(), 'currency' => $shop->currency,
            'initial_minor' => $minor, 'balance_minor' => $minor, 'recipient_email' => $data['recipient_email'] ?? null,
            'recipient_name' => $data['recipient_name'] ?? null, 'message' => $data['message'] ?? null,
            'expires_at' => empty($data['expires_at']) ? null : \Illuminate\Support\Carbon::parse($data['expires_at'])->endOfDay(),
            'created_at' => now(), 'updated_at' => now()]);
        $cards->send(DB::table('gift_cards')->where('id', $id)->first());

        return back()->with('success', empty($data['recipient_email']) ? 'Gift card created.' : 'Gift card created and emailed.');
    }

    public function sales(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $request->user()->business()->forceFill(['gift_card_sales' => $request->boolean('gift_card_sales')])->save();

        return back()->with('success', 'Saved.');
    }

    public function toggle(Request $request, string $card)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $where = ['id' => $card, 'business_id' => $request->user()->business()->id, 'pending' => false];
        abort_unless($row = DB::table('gift_cards')->where($where)->first(), 404);
        DB::table('gift_cards')->where($where)->update(['active' => ! $row->active, 'updated_at' => now()]);

        return back()->with('success', 'Saved.');
    }
}
