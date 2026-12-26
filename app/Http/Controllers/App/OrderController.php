<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Services\DigitalDelivery;
use App\Services\OrderService;
use App\Support\Csv;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        return view('app.orders.index', ['orders' => $this->filtered($request)->paginate(20)->withQueryString()]);
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $rows = $this->filtered($request)->get()->map(fn ($o) => [$o->reference, $o->created_at->toDateTimeString(), $o->customer->name, $o->customer->email, $o->status, $o->currency, number_format($o->discount_minor / 100, 2, '.', ''), number_format($o->shipping_minor / 100, 2, '.', ''), number_format($o->tax_minor / 100, 2, '.', ''), number_format($o->total_minor / 100, 2, '.', '')]);

        return Csv::download('orders.csv', ['reference', 'date', 'customer', 'email', 'status', 'currency', 'discount', 'delivery', 'tax', 'total'], $rows);
    }

    public function paylink(Request $request, Order $order)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        if (! $order->pay_token && $order->status === 'pending_payment') {
            $order->update(['pay_token' => \Illuminate\Support\Str::random(40)]);
        }

        return back()->with('status', 'Payment link ready. Send it to your customer.');
    }

    public function create(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);

        return $this->form(null);
    }

    public function edit(Request $request, Order $order)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        abort_unless($order->status === 'pending_payment', 404);

        return $this->form($order->load('items'));
    }

    public function store(Request $request, OrderService $orders)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $this->validated($request) + $request->validate(['customer_id' => ['required', 'uuid']]);
        $order = $orders->create(Customer::findOrFail($data['customer_id']), $data['lines'], $data['note'] ?? null, $data['discount_code'] ?? null, $data['delivery_zone'] ?? null, currency: $request->validate(['currency' => ['nullable', 'string', 'size:3']])['currency'] ?? null);
        if ($request->boolean('notify')) {
            $orders->notify($order);
        }

        return redirect()->route('app.orders.show', $order)->with('status', 'Order created.');
    }

    public function update(Request $request, Order $order, OrderService $orders)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $this->validated($request);
        $orders->update($order, $data['lines'], $data['note'] ?? null, $data['discount_code'] ?? null, $data['delivery_zone'] ?? null);

        return redirect()->route('app.orders.show', $order)->with('status', 'Order updated.');
    }

    public function show(Order $order)
    {
        return view('app.orders.show', ['order' => $order->load('customer', 'items'), 'events' => DB::table('order_events')->where('order_id', $order->id)->orderBy('created_at')->orderBy('id')->get()]);
    }

    public function status(Request $request, Order $order, OrderService $orders)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $to = $request->validate(['status' => ['required', 'string']])['status'];
        // Paid and refunded move money, so only an owner or manager may set them by hand.
        abort_if(in_array($to, ['paid', 'refunded'], true) && ! $request->user()->canManageProducts(), 403);
        $orders->move($order, $to, $request->boolean('notify'));

        return back()->with('status', 'Status updated.');
    }

    public function note(Request $request, Order $order)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $order->update($request->validate(['note' => ['nullable', 'string', 'max:2000']]));

        return back()->with('status', 'Note saved.');
    }

    public function resend(Request $request, Order $order, DigitalDelivery $delivery)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        abort_unless(in_array($order->status, ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'], true), 422, 'This order is not paid.');
        $sent = $delivery->deliver($order);

        return back()->with($sent ? 'status' : 'error', $sent ? 'New download links sent.' : 'Nothing was sent. The customer needs an email address and the product needs a file.');
    }

    private function filtered(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return Order::with('customer')
            ->where(fn ($q) => $q->where('reference', 'like', $term)->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($date($request->query('from')), fn ($q, $d) => $q->whereDate('created_at', '>=', $d))
            ->when($date($request->query('to')), fn ($q, $d) => $q->whereDate('created_at', '<=', $d))
            ->latest();
    }

    private function form(?Order $order)
    {
        return view('app.orders.form', ['zones' => auth('web')->user()->business()->zones(), 'order' => $order, 'customers' => Customer::orderBy('name')->get(), 'products' => Product::where(fn ($q) => $q->where('status', 'active')
            ->when($order, fn ($q) => $q->orWhereIn('id', $order->items->pluck('product_id'))))->orderBy('name')->get()]);
    }

    /** Each row's choice is "product id" or "product id|option". */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'note' => ['nullable', 'string', 'max:2000'], 'discount_code' => ['nullable', 'string', 'max:40'], 'delivery_zone' => ['nullable', 'string', 'max:60'],
            'items' => ['required', 'array', 'max:50'], 'items.*.choice' => ['nullable', 'string', 'max:200'], 'items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        if (collect($data['items'])->contains(fn ($l) => empty($l['choice']) && ! empty($l['quantity']))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Choose a product on every line that has a quantity.']);
        }
        $data['lines'] = collect($data['items'])->filter(fn ($l) => ! empty($l['choice']) && ! empty($l['quantity']))
            ->map(function ($l) {
                [$id, $option] = array_pad(explode('|', $l['choice'], 2), 2, null);

                return ['product_id' => $id, 'variant' => $option, 'quantity' => $l['quantity']];
            })->values()->all();
        if (! $data['lines']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['items' => 'Add at least one product with a quantity.']);
        }

        return $data;
    }
}
