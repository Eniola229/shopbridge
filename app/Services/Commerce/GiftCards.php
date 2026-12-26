<?php

namespace App\Services\Commerce;

use App\Mail\ShopMail;
use App\Models\Business;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Every change to a card balance goes through here, under a row lock. */
class GiftCards
{
    public static function code(): string
    {
        return 'GC-'.Str::upper(Str::random(12));
    }

    /** Takes as much of the order as the card can cover. The rest is paid online. */
    public function apply(Order $order, string $code): void
    {
        DB::transaction(function () use ($order, $code) {
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            $fail = fn (string $why) => throw ValidationException::withMessages(['gift_card' => $why]);
            if ($row->status !== 'pending_payment' || $row->gift_card_id) {
                $fail('A gift card cannot be added to this order.');
            }
            if (DB::table('order_items')->where(['order_id' => $order->id, 'type' => 'gift_card'])->exists()) {
                $fail('A gift card cannot pay for another gift card.');
            }
            $card = Gate::allows($row->business_id, 'gift_cards')
                ? DB::table('gift_cards')->where(['business_id' => $row->business_id, 'code' => Str::upper(trim($code)), 'active' => true, 'pending' => false])->lockForUpdate()->first()
                : null;
            if (! $card || $card->currency !== $row->currency || $card->balance_minor < 1 || ($card->expires_at && now()->gt($card->expires_at))) {
                $fail('That gift card cannot be used.');
            }
            $use = min((int) $card->balance_minor, (int) $row->total_minor);
            if ($use < 1) {
                $fail('There is nothing to pay on this order.');
            }
            DB::table('gift_cards')->where('id', $card->id)->update(['balance_minor' => $card->balance_minor - $use, 'updated_at' => now()]);
            DB::table('orders')->where('id', $order->id)->update(['gift_minor' => $use, 'gift_card_id' => $card->id, 'gift_applied_at' => now()]);
        });
        $order->refresh();
    }

    /** Puts what an order took back on the card. Safe to call twice. */
    public function release(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $row = DB::table('orders')->where('id', $order->id)->lockForUpdate()->first();
            if (! $row || ! $row->gift_card_id) {
                return;
            }
            DB::table('gift_cards')->where('id', $row->gift_card_id)->increment('balance_minor', (int) $row->gift_minor, ['updated_at' => now()]);
            DB::table('orders')->where('id', $order->id)->update(['gift_minor' => 0, 'gift_card_id' => null, 'gift_applied_at' => null]);
        });
        $order->refresh();
    }

    /** A card bought online starts working once its order is paid. */
    public function activate(Order $order): void
    {
        $card = DB::table('gift_cards')->where(['purchase_order_id' => $order->id, 'pending' => true])->first();
        if ($card && DB::table('gift_cards')->where(['id' => $card->id, 'pending' => true])->update(['pending' => false, 'active' => true, 'updated_at' => now()])) {
            $this->send($card);
        }
    }

    /** The purchase was cancelled or refunded, so the card stops working. */
    public function void(Order $order): void
    {
        DB::table('gift_cards')->where('purchase_order_id', $order->id)->update(['pending' => false, 'active' => false, 'balance_minor' => 0, 'updated_at' => now()]);
    }

    public function send(object $card): void
    {
        if (! $card->recipient_email) {
            return;
        }
        $shop = Business::findOrFail($card->business_id);
        $text = ($card->recipient_name ? 'Hello '.$card->recipient_name.",\n\n" : '')
            .'You have a '.$card->currency.' '.number_format($card->initial_minor / 100, 2).' gift card for '.$shop->name.".\n"
            .'Code: '.$card->code
            .($card->expires_at ? "\nUse it before ".\Illuminate\Support\Carbon::parse($card->expires_at)->format('j M Y').'.' : '')
            .($card->message ? "\n\n\"".$card->message.'"' : '');
        Mail::to($card->recipient_email)->queue(new ShopMail($shop->name.' sent you a gift card', $text,
            $shop->web_ordering ? \App\Services\PxxlHostnames::storeUrl($shop->id) : null, 'Visit the store'));
    }
}
