<?php

namespace App\Services\Ai;

use App\Contracts\AiProvider;
use App\Models\AiMedia;
use App\Models\VideoProject;
use App\Models\VideoScene;
use App\Services\Ai\Media\MediaPipeline;
use App\Services\PlanLimits;
use App\Services\R2Storage;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Storyboard, scenes, joining, voice and captions, always inside the plan's video rules. */
class Videos
{
    public const RATIOS = ['9:16' => 'video_ratio_9_16', '1:1' => 'video_ratio_1_1', '16:9' => 'video_ratio_16_9'];

    public function __construct(private PlanLimits $limits, private MediaPipeline $pipeline, private R2Storage $r2)
    {
    }

    /** What this business and the chosen models allow today. */
    public function rules(string $businessId, bool $fromImage): array
    {
        $this->limits->ensureEnabled('ai_video', 'video', $businessId);
        if (Spend::caps()['platform_month'] === null) {
            throw new AiBlocked('AI video has not been opened yet.');
        }
        $model = MediaPipeline::model($fromImage ? 'scene_image' : 'scene');
        $plan = fn (string $k) => $this->limits->limit($k, $businessId) ?? PHP_INT_MAX;
        $maxHeight = $plan('video_max_height');
        if ($model['height'] && $model['height'] > $maxHeight) {
            throw new AiBlocked('The video model makes '.$model['height'].'p and your plan allows up to '.$maxHeight.'p. Upgrade your plan to use it.');
        }
        $longest = min($plan('video_max_scene_seconds'), $plan('video_max_seconds'));
        $durations = array_values(array_filter(array_map('intval', explode(',', (string) $model['durations'])), fn ($d) => $d > 0 && $d <= $longest));
        sort($durations);
        if (! $durations) {
            throw new AiBlocked('Your plan’s longest scene is shorter than what the video model can make. Upgrade your plan.');
        }
        $scenes = min($plan('video_max_scenes'), 20);

        return ['durations' => $durations, 'scenes' => $scenes, 'max' => $plan('video_max_seconds'),
            'lengths' => self::lengths($durations, $scenes, $plan('video_max_seconds')),
            'ratios' => array_values(array_filter(array_keys(self::RATIOS), fn ($r) => $this->limits->limit(self::RATIOS[$r], $businessId) !== 0))];
    }

    /** Every total that can be built from the allowed scene lengths. */
    public static function lengths(array $durations, int $scenes, int $max): array
    {
        $totals = [0 => true];
        $all = [];
        for ($i = 0; $i < $scenes; $i++) {
            $next = [];
            foreach (array_keys($totals) as $t) {
                foreach ($durations as $d) {
                    if ($t + $d <= $max) {
                        $next[$t + $d] = $all[$t + $d] = true;
                    }
                }
            }
            $totals = $next;
        }
        ksort($all);

        return array_keys($all);
    }

    /** Fits scenes into the rules, whatever was typed or suggested. */
    public static function fit(array $scenes, array $rules): array
    {
        $out = [];
        $total = 0;
        foreach (array_slice($scenes, 0, $rules['scenes']) as $s) {
            $want = (int) ($s['seconds'] ?? 0);
            $seconds = collect($rules['durations'])->sortBy(fn ($d) => abs($d - $want))->first();
            if ($total + $seconds > $rules['max']) {
                $seconds = $rules['durations'][0];
            }
            $text = trim((string) ($s['description'] ?? ''));
            if ($text === '' || $total + $seconds > $rules['max']) {
                continue;
            }
            $total += $seconds;
            $out[] = ['description' => mb_substr($text, 0, 1500), 'seconds' => $seconds];
        }

        return $out;
    }

    /** Asks the storyboard model for scenes. Nothing is generated or charged in video seconds here. */
    public function storyboard(VideoProject $p, AiProvider $ai): void
    {
        $rules = $this->rules($p->business_id, (bool) $p->source_key);
        $reply = $ai->complete(
            Skills::for('video_storyboard').' '.Skills::also('voiceover', 'safety')
            ."\nReply with JSON only: {\"concept\":\"...\",\"voiceover\":\"...\",\"scenes\":[{\"description\":\"...\",\"seconds\":5}]}. At most {$rules['scenes']} scenes, each ".implode(' or ', $rules['durations'])." seconds, about {$p->length} seconds in total.",
            json_encode(['objective' => $p->objective, 'shape' => $p->aspect, 'seconds' => $p->length]),
            'video_storyboard',
        );
        $data = preg_match('/\{.*\}/s', $reply, $m) ? json_decode($m[0], true) : null;
        $scenes = self::fit((array) ($data['scenes'] ?? []), $rules);
        if (! $scenes) {
            throw new RuntimeException('The AI did not return a usable storyboard. Try again or reword your aim.');
        }
        DB::transaction(function () use ($p, $data, $scenes) {
            $p->scenes()->delete();
            foreach ($scenes as $i => $s) {
                VideoScene::create($s + ['project_id' => $p->id, 'position' => $i + 1])->forceFill(['business_id' => $p->business_id])->save();
            }
            $p->update(['concept' => mb_substr((string) ($data['concept'] ?? ''), 0, 2000), 'voice_text' => mb_substr((string) ($data['voiceover'] ?? ''), 0, 1500) ?: null, 'status' => 'storyboard', 'final_key' => null]);
        });
    }

    /** Reserves seconds and money for the chosen scenes and queues them. All or nothing. */
    public function generate(VideoProject $p, array $sceneIds, string $userId): void
    {
        $rules = $this->rules($p->business_id, (bool) $p->source_key);
        $jobs = DB::transaction(function () use ($p, $sceneIds, $userId, $rules) {
            $p = VideoProject::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if (in_array($p->status, ['generating', 'combining'], true)) {
                throw new AiBlocked('This video is already being made.');
            }
            $all = $p->scenes()->get();
            if ($all->count() > $rules['scenes'] || $all->sum('seconds') > $rules['max']) {
                throw new AiBlocked('This video is longer than your plan allows ('.$rules['max'].' seconds, '.$rules['scenes'].' scenes). Shorten it or upgrade.');
            }
            if (! in_array($p->aspect, $rules['ratios'], true)) {
                throw new AiBlocked('Your plan does not include the '.$p->aspect.' shape.');
            }
            // Every scene that has no video yet is needed; finished ones only when picked again.
            $todo = $all->filter(fn ($s) => $s->status !== 'ready' || in_array($s->id, $sceneIds, true));
            if ($todo->isEmpty()) {
                throw new AiBlocked('Choose a scene to make again.');
            }
            if (! $p->counted) {
                $this->limits->take($p->business_id, 'videos_per_day', 1);
            }
            $kind = $p->source_key ? 'scene_image' : 'scene';
            $model = MediaPipeline::model($kind);
            $jobs = [];
            foreach ($todo as $scene) {
                if (! in_array($scene->seconds, $rules['durations'], true)) {
                    throw new AiBlocked('Scene '.$scene->position.' has a length that is not allowed. Change it to '.implode(' or ', $rules['durations']).' seconds.');
                }
                $input = ['prompt' => mb_substr(trim($p->concept."\n".$scene->description), 0, 2400), 'duration' => (string) $scene->seconds];
                if ($model['send_aspect']) {
                    $input['aspect_ratio'] = $p->aspect;
                }
                if ($p->source_key) {
                    $input[$model['image_field']] = MediaPipeline::url($p->source_key);
                }
                // Sound from the model is turned off where our own voiceover replaces it.
                if (str_contains($model['model'], 'kling-video/v2.6')) {
                    $input['generate_audio'] = false;
                }
                $jobs[] = $this->pipeline->create($p->business_id, $userId, $kind, $input, $scene->seconds, 'video_seconds_per_month', $p->id, $scene->id);
                $scene->update(['status' => 'running', 'error' => null, 'video_key' => null]);
            }
            $p->update(['status' => 'generating', 'counted' => true, 'final_key' => null, 'error' => null]);

            return $jobs;
        });
        foreach ($jobs as $job) {
            $this->pipeline->dispatch($job);
        }
    }

    /** Joining, voice and captions again, from scenes that are already made. */
    public function combine(VideoProject $p): void
    {
        $this->limits->ensureEnabled('ai_video', 'video', $p->business_id);
        $job = DB::transaction(function () use ($p) {
            $p = VideoProject::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $scenes = $p->scenes()->get();
            if (in_array($p->status, ['generating', 'combining'], true) || $scenes->isEmpty() || $scenes->contains(fn ($s) => $s->status !== 'ready')) {
                throw new AiBlocked('Every scene has to be made first.');
            }

            return $this->next($p, $scenes, null);
        });
        if ($job) {
            $this->pipeline->dispatch($job);
        } elseif ($p->refresh()->status === 'failed') {
            throw new AiBlocked($p->error);
        }
    }

    /** Called by the queue when any job of a project ends. Moves the project to its next step. */
    public function finished(AiMedia $m): void
    {
        $job = DB::transaction(function () use ($m) {
            $p = VideoProject::withoutGlobalScope('business')->whereKey($m->project_id)->lockForUpdate()->first();
            if (! $p) {
                return null;
            }
            if ($m->scene_id) {
                VideoScene::withoutGlobalScope('business')->whereKey($m->scene_id)->update($m->status === 'ready'
                    ? ['status' => 'ready', 'video_key' => $m->result_key, 'video_seconds' => $m->seconds, 'error' => null]
                    : ['status' => 'failed', 'error' => $m->error]);
                $scenes = $p->scenes()->withoutGlobalScope('business')->get();
                if ($p->status !== 'generating' || $scenes->contains('status', 'running')) {
                    return null;
                }
                if ($scenes->contains(fn ($s) => $s->status !== 'ready')) {
                    $p->update(['status' => 'failed', 'error' => 'A scene could not be made. You were not charged for it. Make it again.']);

                    return null;
                }

                return $this->next($p, $scenes, null);
            }
            if ($p->status !== 'combining') {
                return null;
            }
            if ($m->status !== 'ready') {
                $p->update(['status' => 'failed', 'error' => mb_substr('Putting the video together failed. Your scenes are kept. '.$m->error, 0, 300)]);

                return null;
            }

            return $this->next($p, $p->scenes()->withoutGlobalScope('business')->get(), $m);
        });
        if ($job) {
            $this->pipeline->dispatch($job);
        }
    }

    /** Joining -> voice -> adding the voice -> captions. Steps that are not needed are skipped. */
    private function next(VideoProject $p, $scenes, ?AiMedia $done): ?AiMedia
    {
        $seconds = max(1, (int) $scenes->sum('seconds'));
        $make = function (string $kind, array $input, int $units) use ($p) {
            $p->update(['status' => 'combining']);

            return $this->pipeline->create($p->business_id, $p->user_id, $kind, $input, $units, null, $p->id);
        };
        $voice = $p->voice_text && $this->limits->limit('voice', $p->business_id) !== 0 && Models::forTask('voiceover') && Models::forTask('video_audio');
        try {
            if (! $done && $scenes->count() > 1) {
                return $make('merge', ['video_urls' => $scenes->map(fn ($s) => MediaPipeline::url($s->video_key))->values()->all()], $seconds);
            }
            $video = $done && in_array($done->kind, ['merge', 'mux', 'captions'], true) ? $done->result_key : null;
            $video ??= $done?->kind === 'voice' ? ($done->payload['input']['_video'] ?? null) : $scenes->first()->video_key;
            if ($voice && (! $done || $done->kind === 'merge')) {
                // "_video" is remembered for the next step and is ignored by the voice model.
                return $make('voice', ['text' => $p->voice_text, '_video' => $video], mb_strlen($p->voice_text));
            }
            if ($done?->kind === 'voice') {
                return $make('mux', ['video_url' => MediaPipeline::url($video), 'audio_url' => MediaPipeline::url($done->result_key)], $seconds);
            }
            if ($done?->kind === 'mux' && $p->captions) {
                return $make('captions', ['video_url' => MediaPipeline::url($video)], $seconds);
            }
            $p->update(['status' => 'ready', 'final_key' => $video, 'error' => null]);
        } catch (\Throwable $e) {
            report($e);
            $p->update(['status' => 'failed', 'error' => mb_substr('Putting the video together failed. Your scenes are kept. '.($e instanceof RuntimeException ? $e->getMessage() : ''), 0, 300)]);
        }

        return null;
    }

    /** The plan shape closest to a picture, since video made from a picture follows its shape. */
    public function shapeOf(string $key): string
    {
        $size = getimagesizefromstring($this->r2->get($key));
        $r = $size ? $size[0] / max(1, $size[1]) : 1;

        return $r < 0.8 ? '9:16' : ($r > 1.3 ? '16:9' : '1:1');
    }
}
