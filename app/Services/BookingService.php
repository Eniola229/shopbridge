<?php

namespace App\Services;

use App\Models\BookableItem;
use App\Models\Booking;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Bookings are only created and moved here. Times come in as the venue's local time and are stored in UTC. */
class BookingService
{
    /** @param array{date: string, time: string, quantity: int, units?: int, customer_name: string, customer_email?: ?string, customer_phone?: ?string} $data */
    public function create(BookableItem $item, array $data): Booking
    {
        return DB::transaction(function () use ($item, $data) {
            // Every booking for this item queues on this row, so two cannot both take the last place.
            $item = BookableItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            if ($item->status !== 'active') {
                $this->fail('date', 'This item is not open for bookings.');
            }
            $units = $item->type === 'room' ? max(1, (int) ($data['units'] ?? 1)) : 1;
            $local = CarbonImmutable::createFromFormat('!Y-m-d H:i', $data['date'].' '.$data['time'], $item->timezone);
            // A clock time skipped by daylight saving would silently move, so refuse it.
            if (! $local || $local->format('Y-m-d H:i') !== $data['date'].' '.$data['time']) {
                $this->fail('time', 'That time does not exist on that date.');
            }
            for ($n = 0; $n < $units; $n++) {
                if (! in_array($data['time'], $this->startTimes($item, $local->addDays($n)->format('Y-m-d')), true)) {
                    $this->fail('time', 'That date and time is not on offer.');
                }
            }
            if ($local->isPast()) {
                $this->fail('date', 'That time has passed.');
            }
            $start = $local->utc();
            $end = $item->type === 'room' ? $local->addDays($units)->utc() : $start->addMinutes($item->duration_minutes);
            $qty = (int) $data['quantity'];
            $left = $this->remaining($item, $start, $end, lock: true);
            if ($qty < 1 || $qty > $left) {
                $this->fail('quantity', $left ? 'Only '.$left.' left for that time.' : 'That time is fully booked.');
            }
            $amount = $item->price_minor * $qty * $units;

            return Booking::create([
                'bookable_item_id' => $item->id, 'reference' => 'BK-'.Str::upper(Str::random(10)),
                'customer_name' => $data['customer_name'], 'customer_email' => $data['customer_email'] ?? null, 'customer_phone' => $data['customer_phone'] ?? null,
                'starts_at' => $start, 'ends_at' => $end, 'quantity' => $qty, 'status' => 'pending',
                'payment_status' => $amount > 0 ? 'unpaid' : 'not_required', 'amount_minor' => $amount,
                'deposit_minor' => min($amount, $item->deposit_minor * $qty), 'currency' => $item->currency,
            ]);
        }, 3); // retried if the database reports a deadlock
    }

    public function move(Booking $booking, string $to): void
    {
        DB::transaction(function () use ($booking, $to) {
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
            if (! in_array($to, Booking::FLOW[$locked->status] ?? [], true)) {
                $this->fail('status', 'That status change is not allowed.');
            }
            $locked->update(['status' => $to]);
        });
        $booking->refresh();
    }

    /** Start times offered on a local date. A dated rule replaces the weekly ones for that day. */
    public function startTimes(BookableItem $item, string $date): array
    {
        $rules = $item->availability;
        $day = $rules->filter(fn ($r) => $r->on_date && substr($r->on_date, 0, 10) === $date);
        if ($day->isEmpty()) {
            $weekday = CarbonImmutable::parse($date)->dayOfWeek;
            $day = $rules->filter(fn ($r) => ! $r->on_date && $r->weekday !== null && (int) $r->weekday === $weekday);
        }
        if ($item->type === 'room') {
            return $day->pluck('starts')->unique()->values()->all();
        }
        $minutes = fn (string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
        $times = [];
        foreach ($day as $rule) {
            for ($m = $minutes($rule->starts); $m + $item->duration_minutes <= $minutes($rule->ends); $m += $item->duration_minutes) {
                $times[] = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
            }
        }
        sort($times);

        return array_values(array_unique($times));
    }

    /** Capacity minus the busiest moment between the two instants. */
    public function remaining(BookableItem $item, $start, $end, bool $lock = false): int
    {
        $busy = Booking::where('bookable_item_id', $item->id)->where('status', '!=', 'cancelled')
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            // A locking read always sees what other requests committed; a plain read may show an older snapshot.
            ->when($lock, fn ($q) => $q->lockForUpdate())->get(['starts_at', 'ends_at', 'quantity']);
        $peak = 0;
        foreach ($busy->pluck('starts_at')->push($start) as $moment) {
            if ($moment < $start) {
                continue;
            }
            $peak = max($peak, $busy->filter(fn ($b) => $b->starts_at <= $moment && $b->ends_at > $moment)->sum('quantity'));
        }
        // A booking already running when this one starts is counted by the moment $start.
        return max(0, $item->capacity - $peak);
    }

    /** The next start with a free place, in the venue's time, or null. */
    public function nextOpen(BookableItem $item, int $days = 30): ?CarbonImmutable
    {
        $today = CarbonImmutable::now($item->timezone)->startOfDay();
        for ($d = 0; $d < $days; $d++) {
            $date = $today->addDays($d)->format('Y-m-d');
            foreach ($this->startTimes($item, $date) as $time) {
                $start = CarbonImmutable::parse("$date $time", $item->timezone);
                $end = $item->type === 'room' ? $start->addDay() : $start->addMinutes($item->duration_minutes);
                if ($start->isFuture() && $this->remaining($item, $start->utc(), $end->utc()) > 0) {
                    return $start;
                }
            }
        }

        return null;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
