<?php

namespace App\Console\Commands;

use App\Models\BookableItem;
use App\Models\Business;
use App\Models\Message;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\Upload;
use App\Models\User;
use App\Services\R2Storage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Removes uploads that were never finished, and pictures nothing uses any more. */
class CleanUploads extends Command
{
    protected $signature = 'shopbridge:clean-uploads';

    protected $description = 'Delete incomplete and unused uploads from R2';

    public function handle(R2Storage $r2): int
    {
        if (! $r2->configured()) {
            $this->info('R2 is not set up; nothing to do.');

            return self::SUCCESS;
        }

        $removed = 0;

        Upload::whereNull('verified_at')->where('created_at', '<', now()->subDay())->chunkById(100, function ($uploads) use ($r2, &$removed) {
            foreach ($uploads as $upload) {
                $removed += $this->remove($upload->purpose === 'chat' ? $r2->private() : $r2, $upload);
            }
        });

        Upload::whereNotNull('verified_at')->where('created_at', '<', now()->subDays(7))->chunkById(100, function ($uploads) use ($r2, &$removed) {
            foreach ($uploads as $upload) {
                $used = $upload->purpose === 'avatar'
                    ? User::withTrashed()->where('avatar_key', $upload->r2_key)->exists()
                    : Product::withoutGlobalScopes()->where('business_id', $upload->business_id)->whereJsonContains('images', $upload->r2_key)->exists()
                        || BookableItem::withoutGlobalScopes()->where('business_id', $upload->business_id)->whereJsonContains('images', $upload->r2_key)->exists()
                        || Business::whereKey($upload->business_id)->where('logo_key', $upload->r2_key)->exists()
                        || Message::withoutGlobalScopes()->where('media_key', $upload->r2_key)->exists()
                        // Made in AI Studio, or the starting picture of a video.
                        || DB::table('ai_media')->where('result_key', $upload->r2_key)->exists()
                        || DB::table('video_projects')->where('source_key', $upload->r2_key)->exists();
                if (! $used) {
                    // Chat files live in the private bucket.
                    $removed += $this->remove($upload->purpose === 'chat' ? $r2->private() : $r2, $upload);
                }
            }
        });

        if (config('r2.private_bucket')) {
            foreach (ProductFile::withoutGlobalScope('business')->whereNull('verified_at')->where('created_at', '<', now()->subDay())->get() as $file) {
                try {
                    $r2->private()->delete($file->r2_key);
                    $file->forceDelete();
                    $removed++;
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $this->info("Removed {$removed} upload(s).");

        return self::SUCCESS;
    }

    private function remove(R2Storage $r2, Upload $upload): int
    {
        try {
            if ($upload->multipart_id) {
                $r2->abortMultipart($upload->r2_key, $upload->multipart_id);
            }
            $r2->delete($upload->r2_key);
        } catch (\Throwable $e) {
            report($e); // keep the row so the next run tries again

            return 0;
        }
        $upload->delete();

        return 1;
    }
}
