<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\BookableItem;
use App\Models\Upload;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BookableItemController extends Controller
{
    public function index()
    {
        return view('app.bookable.index', ['items' => BookableItem::latest()->paginate(20)]);
    }

    public function create(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);

        return $this->form(new BookableItem());
    }

    public function edit(Request $request, BookableItem $item)
    {
        abort_unless($request->user()->canManageProducts(), 403);

        return $this->form($item);
    }

    public function store(Request $request, PlanLimits $limits)
    {
        abort_unless($request->user()->canManageProducts(), 403);

        return DB::transaction(function () use ($request, $limits) {
            // Lock the paying business so two requests, from any shop, cannot both pass the limit.
            DB::table('businesses')->where('id', PlanLimits::root($request->user()->business()->id))->lockForUpdate()->first();
            $limits->ensureRoom('bookable_items', PlanLimits::count(BookableItem::class), 'name');

            return $this->save($request, new BookableItem());
        });
    }

    public function update(Request $request, BookableItem $item)
    {
        abort_unless($request->user()->canManageProducts(), 403);

        return $this->save($request, $item);
    }

    public function destroy(Request $request, BookableItem $item)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        if ($item->bookings()->whereIn('status', ['pending', 'confirmed'])->where('ends_at', '>', now())->exists()) {
            return back()->with('error', 'This item has upcoming bookings. Cancel them first.');
        }
        $item->delete();
        AuditLogger::log('bookable.deleted', null, [], ['id' => $item->id]);

        return back()->with('status', 'Deleted.');
    }

    private function form(BookableItem $item)
    {
        return view('app.bookable.form', ['item' => $item, 'rules' => $item->exists ? $item->availability : collect()]);
    }

    private function save(Request $request, BookableItem $item)
    {
        $money = ['numeric', 'min:0', 'max:100000000'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'type' => ['required', Rule::in(array_keys(BookableItem::TYPES))],
            'category' => ['nullable', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:5000'],
            'images' => ['nullable', 'array', 'max:8'], 'images.*' => ['string', Rule::in(Upload::where('purpose', 'bookable')->whereNotNull('verified_at')->pluck('r2_key'))],
            'location' => ['nullable', 'string', 'max:255'], 'price' => ['nullable', ...$money], 'deposit' => ['nullable', ...$money],
            'capacity' => ['required', 'integer', 'min:1', 'max:100000'], 'duration_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
            'timezone' => ['required', 'timezone:all'], 'rules' => ['nullable', 'string', 'max:3000'], 'cancellation_policy' => ['nullable', 'string', 'max:3000'],
            'status' => ['required', Rule::in(['draft', 'active'])],
            'weekly' => ['nullable', 'array'], 'weekly.*.on' => ['nullable'], 'weekly.*.starts' => ['nullable', 'date_format:H:i'], 'weekly.*.ends' => ['nullable', 'date_format:H:i'],
            'dates' => ['nullable', 'array', 'max:200'], 'dates.*.date' => ['nullable', 'date_format:Y-m-d'], 'dates.*.starts' => ['nullable', 'date_format:H:i'], 'dates.*.ends' => ['nullable', 'date_format:H:i'],
        ]);

        $room = $data['type'] === 'room';
        $slots = [];
        $add = function (array $row, array $when) use (&$slots, $room) {
            $starts = $row['starts'] ?? null;
            $ends = $room ? ($row['ends'] ?? $starts) : ($row['ends'] ?? null);
            if (! $starts || (! $room && (! $ends || $ends <= $starts))) {
                throw ValidationException::withMessages(['weekly' => 'Each open day needs a start time and a later end time.']);
            }
            $slots[] = $when + ['starts' => $starts, 'ends' => $ends];
        };
        foreach ($data['weekly'] ?? [] as $weekday => $row) {
            if (! empty($row['on']) && in_array((int) $weekday, range(0, 6), true)) {
                $add($row, ['weekday' => (int) $weekday]);
            }
        }
        foreach ($data['dates'] ?? [] as $row) {
            if (! empty($row['date'])) {
                $add($row, ['on_date' => $row['date']]);
            }
        }
        // A draft may be saved before its hours are chosen.
        if (! $slots && $data['status'] === 'active') {
            throw ValidationException::withMessages(['weekly' => 'Choose at least one day or date when this can be booked.']);
        }

        $minor = fn ($v) => (int) round((float) $v * 100);
        if ($minor($data['deposit'] ?? 0) > $minor($data['price'] ?? 0)) {
            throw ValidationException::withMessages(['deposit' => 'The deposit cannot be more than the price.']);
        }

        DB::transaction(function () use ($item, $data, $slots, $minor, $room, $request) {
            $item->fill([
                'name' => $data['name'], 'type' => $data['type'], 'category' => $data['category'] ?? null, 'description' => $data['description'] ?? null,
                'images' => array_values($data['images'] ?? []), 'location' => $data['location'] ?? null,
                'price_minor' => $minor($data['price'] ?? 0), 'deposit_minor' => $minor($data['deposit'] ?? 0),
                'capacity' => $data['capacity'], 'duration_minutes' => $room ? 1440 : $data['duration_minutes'], 'timezone' => $data['timezone'],
                'rules' => $data['rules'] ?? null, 'cancellation_policy' => $data['cancellation_policy'] ?? null, 'status' => $data['status'],
                'currency' => $item->currency ?: $request->user()->business()->currency,
            ])->save();
            $item->availability()->delete();
            foreach ($slots as $slot) {
                $item->availability()->create($slot);
            }
        });
        AuditLogger::log('bookable.saved', null, [], ['id' => $item->id]);

        return redirect()->route('app.bookable.index')->with('status', $item->name.' is saved.');
    }
}
