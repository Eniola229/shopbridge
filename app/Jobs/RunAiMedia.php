<?php

namespace App\Jobs;

use App\Models\AiMedia;
use App\Services\Ai\Media\MediaPipeline;
use App\Services\Ai\Videos;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** Submits a media job, then queues itself again until the provider has finished. */
class RunAiMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public string $mediaId)
    {
    }

    public function handle(MediaPipeline $pipeline, Videos $videos): void
    {
        $m = AiMedia::withoutGlobalScope('business')->find($this->mediaId);
        if (! $m || in_array($m->status, ['ready', 'failed'], true)) {
            return;
        }
        app()->instance('tenancy.business', $m->business_id);
        try {
            $wait = $pipeline->step($m);
            if ($wait !== null) {
                self::dispatch($m->id)->delay(now()->addSeconds($wait));
            } elseif ($m->project_id && in_array($m->status, ['ready', 'failed'], true)) {
                $videos->finished($m);
            }
        } finally {
            app()->forgetInstance('tenancy.business');
        }
    }

    public function failed(\Throwable $e): void
    {
        // Handed out a second time while the first run is still working: leave it. The sweep closes real orphans.
        if ($e instanceof \Illuminate\Queue\MaxAttemptsExceededException) {
            return;
        }
        $m = AiMedia::withoutGlobalScope('business')->find($this->mediaId);
        if ($m && ! in_array($m->status, ['ready', 'failed'], true)) {
            app()->instance('tenancy.business', $m->business_id);
            app(MediaPipeline::class)->fail($m, 'The job stopped unexpectedly. Nothing was charged.');
            if ($m->project_id) {
                app(Videos::class)->finished($m);
            }
            app()->forgetInstance('tenancy.business');
        }
    }
}
