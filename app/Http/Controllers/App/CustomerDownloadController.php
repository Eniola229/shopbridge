<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Download;
use App\Models\Order;
use App\Services\AuditLogger;
use App\Services\DigitalDelivery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CustomerDownloadController extends Controller
{
    public function index(Customer $customer)
    {
        $downloads = Download::query()
            ->join('orders', 'orders.id', '=', 'downloads.order_id')
            ->join('product_files', 'product_files.id', '=', 'downloads.product_file_id')
            ->join('products', 'products.id', '=', 'product_files.product_id')
            ->where('orders.customer_id', $customer->id)
            ->orderByDesc('downloads.created_at')
            ->select('downloads.*', 'orders.reference', 'orders.status as order_status', 'orders.id as order_key', 'products.name as product_name', 'product_files.name as file_name')
            ->paginate(20);

        return view('app.customers.downloads', ['customer' => $customer, 'downloads' => $downloads]);
    }

    public function resend(Request $request, Download $download, DigitalDelivery $delivery)
    {
        $this->guard($request, $download);
        $sent = $delivery->resend($download);
        if ($sent) {
            AuditLogger::log('download.resent', null, [], ['download_id' => $download->id]);
        }

        return back()->with($sent ? 'status' : 'error', $sent ? 'A new link was emailed. The old one no longer works.' : 'Nothing was sent. Check the customer has an email address and the link has not expired or been used up (reset it first).');
    }

    public function reset(Request $request, Download $download)
    {
        $this->guard($request, $download);
        $download->update(['count' => 0, 'expires_at' => now()->addDays(config('shopbridge.digital.expiry_days'))]);
        AuditLogger::log('download.reset', null, [], ['download_id' => $download->id]);

        return back()->with('status', 'Link reset. The customer can use the link they already have.');
    }

    /** A revoked link stays revoked, and only a paid order gives access. */
    private function guard(Request $request, Download $download): void
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $status = Order::whereKey($download->order_id)->value('status');
        abort_if($download->revoked_at || ! in_array($status, DigitalDelivery::PAID, true), 422, 'This link can no longer be changed.');
    }
}
