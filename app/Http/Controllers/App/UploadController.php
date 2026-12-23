<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\R2Storage;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Pictures go from the browser straight to R2; we check the stored object before using it. */
class UploadController extends Controller
{
    public function presign(Request $request, R2Storage $r2)
    {
        $types = config('shopbridge.uploads.types');
        $max = config('shopbridge.uploads.max_mb') * 1048576;
        $data = $request->validate(['type' => ['required', Rule::in(array_keys($types))], 'size' => ['required', 'integer', 'min:1', 'max:'.$max]]);

        abort_unless($r2->configured(), 503, 'Picture storage is not set up yet.');

        $business = $request->user()->business();
        $upload = Upload::create([
            'r2_key' => 'businesses/'.$business->id.'/products/'.Str::uuid7().'.'.$types[$data['type']],
            'mime' => $data['type'],
            'size' => $data['size'],
        ]);

        return response()->json(['id' => $upload->id, 'url' => $r2->presignPut($upload->r2_key, $data['type'])]);
    }

    public function complete(Request $request, R2Storage $r2)
    {
        $upload = Upload::findOrFail($request->validate(['id' => ['required', 'uuid']])['id']);
        $head = $r2->head($upload->r2_key);

        $real = $head && $head['size'] <= config('shopbridge.uploads.max_mb') * 1048576
            ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($r2->get($upload->r2_key)) : null;

        if ($real !== $upload->mime) {
            if ($head) {
                $r2->delete($upload->r2_key);
            }
            $upload->delete();
            abort(422, 'That file is not a valid picture. Choose a JPG, PNG or WebP.');
        }

        $upload->update(['verified_at' => now(), 'size' => $head['size']]);

        return response()->json(['key' => $upload->r2_key, 'url' => rtrim((string) config('r2.public_url'), '/').'/'.$upload->r2_key]);
    }
}
