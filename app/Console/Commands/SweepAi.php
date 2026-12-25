<?php

namespace App\Console\Commands;

use App\Models\AiMedia;
use App\Services\Ai\Media\MediaPipeline;
use App\Services\Ai\Spend;
use App\Services\Ai\Videos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Gives back allowances and money held by jobs that died without finishing. */
class SweepAi extends Command
{
    protected $signature = 'shopbridge:ai-sweep';

    protected $description = 'Close stuck AI jobs and release their reservations';

    public function handle(MediaPipeline $pipeline, Videos $videos, Spend $spend): int
    {
        foreach (AiMedia::withoutGlobalScope('business')->whereNotIn('status', ['ready', 'failed'])->where('updated_at', '<', now()->subHours(2))->get() as $m) {
            app()->instance('tenancy.business', $m->business_id);
            $pipeline->fail($m, 'The job did not finish. Nothing was charged.');
            if ($m->project_id) {
                $videos->finished($m);
            }
            app()->forgetInstance('tenancy.business');
        }
        // Chat calls settle within seconds; anything older was cut off.
        $open = DB::table('ai_reservations')->where('status', 'reserved')->where('created_at', '<', now()->subHours(3))
            ->whereNotIn('id', DB::table('ai_media')->whereNotIn('status', ['ready', 'failed'])->whereNotNull('reservation_id')->select('reservation_id'))->pluck('id');
        $open->each(fn ($id) => $spend->release($id));

        return self::SUCCESS;
    }
}
