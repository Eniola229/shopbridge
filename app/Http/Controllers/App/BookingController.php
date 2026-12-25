<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\BookableItem;
use App\Models\Booking;
use App\Services\AuditLogger;
use App\Services\BookingService;
use App\Support\Csv;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function index(Request $request)
    {
        return view('app.bookings.index', [
            'bookings' => $this->filtered($request)->paginate(20)->withQueryString(),
            'items' => BookableItem::orderBy('name')->get(),
        ]);
    }

    public function calendar(Request $request)
    {
        $m = (string) $request->query('month');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m) ? CarbonImmutable::parse($m.'-01') : CarbonImmutable::now()->startOfMonth();
        // A day of slack each side covers every time zone; each booking is then placed on its venue's date.
        $byDay = Booking::with('item')->where('status', '!=', 'cancelled')
            ->whereBetween('starts_at', [$month->subDay(), $month->endOfMonth()->addDay()])
            ->orderBy('starts_at')->get()->groupBy(fn ($b) => $b->localStart()->format('Y-m-d'));

        return view('app.bookings.calendar', ['month' => $month, 'byDay' => $byDay]);
    }

    public function store(Request $request, BookingService $bookings)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        // Only what is needed to hold the place. No free-text field, so health details are never collected.
        $data = $request->validate([
            'bookable_item_id' => ['required', 'uuid'], 'customer_name' => ['required', 'string', 'max:190'],
            'customer_email' => ['nullable', 'email', 'max:190'], 'customer_phone' => ['nullable', 'string', 'max:40'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'],
            'quantity' => ['required', 'integer', 'min:1'], 'units' => ['nullable', 'integer', 'min:1', 'max:60'],
        ]);
        $booking = $bookings->create(BookableItem::findOrFail($data['bookable_item_id']), $data);
        AuditLogger::log('booking.created', null, [], ['reference' => $booking->reference]);

        return redirect()->route('app.bookings.index')->with('status', 'Booking '.$booking->reference.' saved.');
    }

    public function status(Request $request, Booking $booking, BookingService $bookings)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $bookings->move($booking, $request->validate(['status' => ['required', 'string']])['status']);
        AuditLogger::log('booking.status', null, [], ['reference' => $booking->reference, 'status' => $booking->status]);

        return back()->with('status', 'Booking updated.');
    }

    public function export(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $rows = $this->filtered($request)->get()->map(fn ($b) => [$b->reference, $b->item->name, $b->localStart()->format('Y-m-d H:i'), $b->item->timezone, $b->quantity, $b->customer_name, $b->customer_email, $b->customer_phone, $b->status, $b->currency, number_format($b->amount_minor / 100, 2, '.', ''), $b->payment_status]);

        return Csv::download('bookings.csv', ['reference', 'item', 'start', 'timezone', 'quantity', 'name', 'email', 'phone', 'status', 'currency', 'amount', 'payment'], $rows);
    }

    private function filtered(Request $request)
    {
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return Booking::with('item')
            ->where(fn ($q) => $q->where('reference', 'like', $term)->orWhere('customer_name', 'like', $term)->orWhere('customer_email', 'like', $term)->orWhere('customer_phone', 'like', $term))
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('item'), fn ($q, $id) => $q->where('bookable_item_id', $id))
            ->when($date($request->query('from')), fn ($q, $d) => $q->whereDate('starts_at', '>=', $d))
            ->when($date($request->query('to')), fn ($q, $d) => $q->whereDate('starts_at', '<=', $d))
            ->orderByDesc('starts_at');
    }
}
