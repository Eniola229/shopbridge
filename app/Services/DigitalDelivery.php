<?php

namespace App\Services;

use App\Mail\DownloadMail;
use App\Models\Business;
use App\Models\Download;
use App\Models\Order;
use App\Models\ProductFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Gives the buyer a private link for every file of every digital product in a paid order. */
class DigitalDelivery
{
    public const PAID = ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'];

    /** Only hashes are stored, so sending one link again means giving it a new token. Its use count stays. */
    public function resend(Download $download): bool
    {
        $order = Order::find($download->order_id);
        $file = ProductFile::whereKey($download->product_file_id)->whereNotNull('verified_at')->first();
        $email = $order?->customer?->email;
        if (! $email || ! $file || ! $download->usable()) {
            return false;
        }
        $token = Str::random(48);
        $download->update(['token_hash' => hash('sha256', $token)]);
        $days = max(1, (int) ceil(now()->diffInDays($download->expires_at ?? now()->addDay())));
        Mail::to($email)->queue(new DownloadMail(Business::find($order->business_id)->name, $order->reference, [['name' => $file->name, 'url' => route('downloads.show', $token)]], $days, $download->max_downloads - $download->count));

        return true;
    }

    /** Issuing again replaces the old links, because only their hashes are kept. */
    public function deliver(Order $order): int
    {
        $email = $order->customer?->email;
        $items = $order->items()->get()->flatMap(fn ($i) => $i->components
            ? collect($i->components)->where('type', 'digital')->pluck('product_id')
            : ($i->type === 'digital' ? [$i->product_id] : []))->unique();
        if (! $email || $items->isEmpty()) {
            return 0;
        }
        $this->revoke($order);
        $links = [];
        foreach (ProductFile::whereIn('product_id', $items)->whereNotNull('verified_at')->get() as $file) {
            $token = Str::random(48);
            Download::forceCreate(['business_id' => $order->business_id, 'order_id' => $order->id, 'product_file_id' => $file->id, 'token_hash' => hash('sha256', $token), 'max_downloads' => config('shopbridge.digital.max_downloads'), 'expires_at' => now()->addDays(config('shopbridge.digital.expiry_days'))]);
            $links[] = ['name' => $file->name, 'url' => route('downloads.show', $token)];
        }
        if ($links) {
            Mail::to($email)->queue(new DownloadMail(Business::find($order->business_id)->name, $order->reference, $links, config('shopbridge.digital.expiry_days'), config('shopbridge.digital.max_downloads')));
        }

        return count($links);
    }

    public function revoke(Order $order): void
    {
        Download::where('order_id', $order->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
    }
}
