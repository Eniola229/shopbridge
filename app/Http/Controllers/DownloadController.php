<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Download;
use App\Models\ProductFile;
use App\Services\R2Storage;
use Illuminate\Support\Facades\DB;

/** A buyer's download link. A signed-in shop owner must not change what a buyer sees, so scopes are off. */
class DownloadController extends Controller
{
    public function show(string $token)
    {
        [$download, $file] = $this->find($token);

        return view('download', ['download' => $download, 'file' => $file, 'token' => $token, 'shop' => Business::find($download->business_id)?->name, 'url' => null]);
    }

    /** Counting happens on the button press, so email scanners that open the link do not use it up. */
    public function fetch(string $token, R2Storage $r2)
    {
        [$found, $file] = $this->find($token);
        abort_unless($r2->configured() && config('r2.private_bucket'), 503, 'Downloads are not available right now.');
        $download = DB::transaction(function () use ($found) {
            $locked = Download::withoutGlobalScope('business')->lockForUpdate()->findOrFail($found->id);
            abort_unless($locked->usable(), 410, 'This download link has expired.');
            $locked->forceFill(['count' => $locked->count + 1, 'last_downloaded_at' => now()])->save();

            return $locked;
        });

        return view('download', ['download' => $download, 'file' => $file, 'token' => $token, 'shop' => Business::find($download->business_id)?->name, 'url' => $r2->private()->presignDownload($file->r2_key, $file->name)]);
    }

    private function find(string $token): array
    {
        $download = Download::withoutGlobalScope('business')->where('token_hash', hash('sha256', $token))->firstOrFail();
        // A file the shop removed is no longer offered.
        $file = ProductFile::withoutGlobalScope('business')->findOrFail($download->product_file_id);

        return [$download, $file];
    }
}
