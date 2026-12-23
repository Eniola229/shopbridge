<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\AuditLogger;
use App\Support\Csv;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    /** Statuses in which the customer's money has been taken and kept. */
    private const PAID = ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'];

    public function index(Request $request)
    {
        return view('app.customers.index', ['customers' => $this->filtered($request)->paginate(20)->withQueryString()]);
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $rows = $this->filtered($request)->get()->map(fn ($c) => [$c->name, $c->email, $c->phone, $c->country, $c->tags, $c->orders_count]);

        return Csv::download('customers.csv', ['name', 'email', 'phone', 'country', 'tags', 'orders'], $rows);
    }

    public function show(Customer $customer)
    {
        $orders = $customer->orders()->latest()->get();

        return view('app.customers.show', ['customer' => $customer, 'orders' => $orders, 'spent' => $orders->whereIn('status', self::PAID)->groupBy('currency')->map->sum('total_minor')]);
    }

    public function store(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        Customer::create($this->data($request));

        return back()->with('status', 'Customer saved.');
    }

    public function update(Request $request, Customer $customer)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $customer->update($this->data($request));

        return back()->with('status', 'Customer saved.');
    }

    /** Deletion request. Order records are kept, so a customer with orders has their details wiped instead. */
    public function destroy(Request $request, Customer $customer)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        AuditLogger::log('customer.deleted', null, [], ['customer_id' => $customer->id]);
        if ($customer->orders()->exists()) {
            $customer->update(['name' => 'Deleted customer', 'email' => null, 'phone' => null, 'notes' => null, 'tags' => null]);
        } else {
            $customer->delete();
        }

        return redirect()->route('app.customers.index')->with('status', 'Customer details removed.');
    }

    private function filtered(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return Customer::withCount('orders')->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)->orWhere('tags', 'like', $term))->latest();
    }

    private function data(Request $request): array
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:190'], 'email' => ['nullable', 'email', 'max:190'], 'phone' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:2000'], 'country' => ['nullable', 'alpha', 'size:2'], 'tags' => ['nullable', 'string', 'max:255']]);
        if (! empty($data['country'])) {
            $data['country'] = strtoupper($data['country']);
        }

        return $data;
    }
}
