<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\R2Storage;
use App\Support\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class MediaController extends Controller
{
    private const TYPES = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'video/mp4' => 'mp4'];

    public function index(Request $request)
    {
        $this->authorize('media.manage');
        $page = (string) $request->query('page');
        $slots = collect(Media::slots())
            ->filter(fn ($label, $slot) => $page === '' || str_starts_with($slot, $page.'.'))
            ->filter(fn ($label, $slot) => ! $request->boolean('empty') || ! Media::has($slot))->all();

        return view('admin.media.index', ['slots' => $slots, 'pages' => Media::PAGES]);
    }

    public function presign(Request $request, R2Storage $r2)
    {
        $this->authorize('media.manage');
        $data = $request->validate([
            'slot' => ['required', Rule::in(array_keys(Media::slots()))],
            'type' => ['required', Rule::in(array_keys(self::TYPES))],
            'size' => ['required', 'integer', 'min:1', 'max:'.(config('shopbridge.uploads.max_mb') * 1048576)],
        ]);
        abort_if($data['type'] === 'video/mp4' && str_starts_with($data['slot'], 'brand.'), 422, 'This slot takes pictures only.');
        abort_unless($r2->configured(), 422, 'R2 is not set up yet.');

        $key = 'platform/marketing/'.Str::orderedUuid().'.'.self::TYPES[$data['type']];
        $request->session()->put('media_upload', ['key' => $key] + $data);

        return response()->json(['url' => $r2->presignPut($key, $data['type'])]);
    }

    public function complete(Request $request, R2Storage $r2)
    {
        $this->authorize('media.manage');
        $up = $request->session()->pull('media_upload');
        abort_unless($up, 422, 'Start the upload again.');

        $head = $r2->head($up['key']);
        $real = $head ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($r2->firstBytes($up['key'])) : null;
        if (! $head || $head['size'] > config('shopbridge.uploads.max_mb') * 1048576 || $real !== $up['type']) {
            $r2->delete($up['key']);
            abort(422, 'The file did not pass the check.');
        }
        $this->save($up['slot'], $up['key'], $r2);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, R2Storage $r2)
    {
        $this->authorize('media.manage');
        $data = $request->validate(['slot' => ['required', Rule::in(array_keys(Media::slots()))]]);
        $this->save($data['slot'], null, $r2);

        return back()->with('status', 'Removed.');
    }

    private function save(string $slot, ?string $key, R2Storage $r2): void
    {
        $slots = Setting::json('media.slots');
        $old = $slots[$slot] ?? null;
        if ($key) {
            $slots[$slot] = $key;
        } else {
            unset($slots[$slot]);
        }
        Setting::set('media.slots', $slots);
        if ($old) {
            $r2->delete($old);
        }
        AuditLogger::log('media.updated', null, [$slot => $old], [$slot => $key]);
    }
}
