<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\CompleteUploadRequest;
use App\Http\Requests\App\PresignUploadRequest;
use App\Models\Upload;
use App\Services\R2Storage;
use Illuminate\Support\Str;

/**
 * Pictures go from the browser straight to R2; we check the stored object before using it.
 * Large files are sent in parts (multipart upload).
 */
class UploadController extends Controller
{
    public function presign(PresignUploadRequest $request, R2Storage $r2)
    {
        abort_unless($r2->configured(), 503, 'Picture storage is not set up yet.');

        $type = $request->validated('type');
        $size = (int) $request->validated('size');
        $purpose = $request->validated('purpose');
        $user = $request->user();
        $folder = $purpose === 'avatar' ? 'users/'.$user->id.'/avatar' : 'businesses/'.$user->business()->id.'/'.['product' => 'products', 'bookable' => 'bookings', 'availability' => 'checks', 'chat' => 'chat'][$purpose];
        $key = $folder.'/'.Str::uuid7().'.'.(config('shopbridge.uploads.types') + \App\Services\Channels\ChatMedia::TYPES)[$type];
        if ($purpose === 'chat') {
            // Chat files are private.
            abort_unless(config('r2.private_bucket'), 503, 'File storage is not set up yet.');
            $r2 = $r2->private();
        }

        if ($purpose !== 'avatar') {
            app(\App\Services\PlanLimits::class)->ensureStorage($user->business()->id, $size);
        }

        $large = $size > config('shopbridge.uploads.multipart_over_mb') * 1048576;
        $multipartId = $large ? $r2->createMultipart($key, $type) : null;

        $upload = new Upload(['r2_key' => $key, 'mime' => $type, 'size' => $size, 'user_id' => $user->id, 'purpose' => $purpose, 'multipart_id' => $multipartId]);
        $upload->forceFill(['name' => Str::limit((string) $request->input('name'), 180, '') ?: null]);
        $upload->save();

        if (! $large) {
            return response()->json(['id' => $upload->id, 'url' => $r2->presignPut($key, $type)]);
        }

        $partSize = config('shopbridge.uploads.part_mb') * 1048576;
        $parts = [];
        for ($n = 1; $n <= (int) ceil($size / $partSize); $n++) {
            $parts[] = $r2->presignPart($key, $multipartId, $n);
        }

        return response()->json(['id' => $upload->id, 'part_size' => $partSize, 'parts' => $parts]);
    }

    public function complete(CompleteUploadRequest $request, R2Storage $r2)
    {
        $user = $request->user();
        $upload = Upload::where('user_id', $user->id)->whereNull('verified_at')->findOrFail($request->validated('id'));
        abort_if($upload->purpose === 'chat' ? $user->businessRole() === 'viewer' : $upload->purpose !== 'avatar' && ! $user->canManageProducts(), 403);
        if ($upload->purpose === 'chat') {
            $r2 = $r2->private();
        }

        if ($upload->multipart_id) {
            $r2->completeMultipart($upload->r2_key, $upload->multipart_id);
            $upload->update(['multipart_id' => null]);
        }

        $head = $r2->head($upload->r2_key);
        $real = $head && $head['size'] <= config('shopbridge.uploads.max_mb') * 1048576
            ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($r2->firstBytes($upload->r2_key)) : null;

        if ($real !== $upload->mime) {
            if ($head) {
                $r2->delete($upload->r2_key);
            }
            $upload->delete();
            abort(422, $upload->purpose === 'chat' ? 'That file does not match its type. Choose a JPG, PNG, WebP, MP4 or PDF.' : 'That file is not a valid picture. Choose a JPG, PNG or WebP.');
        }

        $upload->update(['verified_at' => now(), 'size' => $head['size']]);

        if ($upload->purpose === 'avatar') {
            $old = $user->avatar_key;
            $user->forceFill(['avatar_key' => $upload->r2_key])->save();
            if ($old && $old !== $upload->r2_key) {
                $r2->delete($old);
                Upload::withoutGlobalScope('business')->where('r2_key', $old)->delete();
            }
        }

        return response()->json(['key' => $upload->r2_key, 'url' => $upload->purpose === 'chat' ? null : rtrim((string) config('r2.public_url'), '/').'/'.$upload->r2_key]);
    }
}
