<?php

namespace App\Services\Ai\Media;

use App\Jobs\RunAiMedia;
use App\Models\AiMedia;
use App\Models\Upload;
use App\Services\Ai\AiBlocked;
use App\Services\Ai\CallLog;
use App\Services\Ai\Models;
use App\Services\Ai\Spend;
use App\Services\PlanLimits;
use App\Services\R2Storage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/** Every picture, scene, voice and joining step: reserve, queue, poll, copy to R2, settle. */
class MediaPipeline
{
    public const TASK = ['image' => 'image_generation', 'edit' => 'image_editing', 'scene' => 'video_generation', 'scene_image' => 'video_from_image',
        'voice' => 'voiceover', 'merge' => 'video_merge', 'mux' => 'video_audio', 'captions' => 'video_captions'];

    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'video/mp4' => 'mp4', 'audio/mpeg' => 'mp3', 'audio/x-wav' => 'wav', 'audio/wav' => 'wav'];

    private const MAX_BYTES = 200 * 1048576;

    public function __construct(private Spend $spend, private R2Storage $r2, private PlanLimits $limits)
    {
    }

    public function driver(string $provider): MediaDriver
    {
        return match ($provider) {
            'fal' => app(FalDriver::class),
            'google' => app(GeminiDriver::class),
            default => throw new RuntimeException('That provider cannot make pictures or video yet.'),
        };
    }

    public static function model(string $kind): array
    {
        $model = Models::forTask(self::TASK[$kind])[0] ?? null;
        if (! $model) {
            throw new AiBlocked(Models::TASKS[self::TASK[$kind]][0].' is not available at the moment.');
        }
        if ($model['price'] <= 0) {
            // Without a price the spending caps could not hold.
            throw new AiBlocked('This model has no price set yet. Ask the administrator to add it.');
        }

        return $model;
    }

    /**
     * Reserves and creates one job. Call dispatch() once everything it belongs to is saved.
     *
     * @param  int  $units  what the price is per: pictures, seconds or characters
     * @param  ?string  $feature  plan allowance it uses
     */
    public function create(string $businessId, ?string $userId, string $kind, array $input, int $units, ?string $feature = null, ?string $projectId = null, ?string $sceneId = null): AiMedia
    {
        abort_unless($this->r2->configured(), 503, 'File storage is not set up yet.');
        $model = self::model($kind);
        $per = Models::KINDS[$model['kind']][1] === '1,000 characters' ? $units / 1000 : $units;
        $reservation = $this->spend->reserve($businessId, $feature, $feature ? $units : 0, Models::micros($per * $model['price']));
        $m = new AiMedia();
        $m->forceFill(['business_id' => $businessId, 'user_id' => $userId, 'project_id' => $projectId, 'scene_id' => $sceneId, 'kind' => $kind, 'status' => 'queued',
            'payload' => ['input' => $input, 'units' => $units], 'reservation_id' => $reservation, 'model_id' => $model['id']])->save();

        return $m;
    }

    public function dispatch(AiMedia $m): void
    {
        RunAiMedia::dispatch($m->id)->afterCommit();
    }

    /** One step of the job's life. Returns seconds to wait before the next step, or null when finished. */
    public function step(AiMedia $m): ?int
    {
        $model = Models::all()[$m->model_id] ?? null;
        if (! $model || ! Models::usable($model)) {
            return $this->fail($m, 'The AI model was removed or switched off.');
        }
        $key = (string) Models::key($model);
        if ($m->status === 'queued') {
            // Claim it, so two workers cannot pay for the same job.
            if (! $this->claim($m, 'queued', 'submitting')) {
                return null;
            }
            try {
                $remote = $this->driver($model['provider'])->submit($model, $key,
                    // Keys starting with "_" are our own notes, not part of the request.
                    array_filter($m->payload['input'], fn ($k) => ! str_starts_with($k, '_'), ARRAY_FILTER_USE_KEY));
            } catch (\Throwable $e) {
                report($e);

                return $this->fail($m, $e instanceof RuntimeException ? $e->getMessage() : 'The provider could not be reached.', $model);
            }
            $m->forceFill(['remote' => $remote, 'status' => 'running'])->save();

            return 10;
        }
        if ($m->status !== 'running') {
            return null;
        }
        try {
            $result = $this->driver($model['provider'])->check($key, $m->remote);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            $result = ['state' => 'pending'];
        } catch (RuntimeException $e) {
            $result = ['state' => 'failed', 'error' => $e->getMessage()];
        }
        if ($result['state'] === 'pending') {
            $m->increment('polls');

            return $m->polls > 180 ? $this->fail($m, 'This took too long and was stopped.', $model) : 10;
        }
        if ($result['state'] === 'failed') {
            return $this->fail($m, $result['error'], $model);
        }
        if (! $this->claim($m, 'running', 'saving')) {
            return null;
        }
        try {
            $this->save($m, $model, $result['url'], $result['bytes'] ?? null);
        } catch (\Throwable $e) {
            report($e);

            return $this->fail($m, 'The finished file could not be saved. '.($e instanceof RuntimeException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $e->getMessage() : ''), $model);
        }

        return null;
    }

    public function fail(AiMedia $m, string $why, ?array $model = null): null
    {
        $this->spend->release($m->reservation_id);
        $m->forceFill(['status' => 'failed', 'error' => mb_substr($why, 0, 300)])->save();
        if ($model) {
            CallLog::write($m->business_id, self::TASK[$m->kind], $model, 0, 0, $why);
        }

        return null;
    }

    private function claim(AiMedia $m, string $from, string $to): bool
    {
        $won = (bool) DB::table('ai_media')->where(['id' => $m->id, 'status' => $from])->update(['status' => $to, 'updated_at' => now()]);
        if ($won) {
            $m->status = $to;
            $m->syncOriginalAttribute('status');
        }

        return $won;
    }

    /** Copies the provider's file into our own storage; its address is temporary. */
    private function save(AiMedia $m, array $model, ?string $url, ?string $bytes = null): void
    {
        if ($bytes === null) {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || ! preg_match('/(^|\.)(fal\.media|fal\.run|fal\.ai)$|^storage\.googleapis\.com$/', $host)) {
            throw new RuntimeException('The file came from an unexpected address.');
        }
        $r = Http::timeout(180)->withOptions(['allow_redirects' => false, 'progress' => function ($total, $got) {
            if ($got > self::MAX_BYTES) {
                throw new RuntimeException('The file is too large.');
            }
        }])->get($url);
        if (! $r->successful()) {
            throw new RuntimeException('The file could not be downloaded.');
        }
        $bytes = $r->body();
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! isset(self::TYPES[$mime])) {
            throw new RuntimeException('The provider sent a type of file that is not accepted.');
        }
        $this->limits->ensureStorage($m->business_id, strlen($bytes));
        $key = 'businesses/'.$m->business_id.'/studio/'.Str::uuid7().'.'.self::TYPES[$mime];
        $this->r2->put($key, $bytes, $mime);
        $upload = new Upload();
        // "product" keeps finished pictures and videos choosable in the asset pop-up.
        $upload->forceFill(['business_id' => $m->business_id, 'user_id' => $m->user_id, 'r2_key' => $key, 'mime' => $mime, 'size' => strlen($bytes),
            'purpose' => 'product', 'verified_at' => now(), 'name' => 'AI '.str_replace('_', ' ', $m->kind).' '.now()->format('j M H.i')])->save();

        $seconds = $mime === 'video/mp4' ? Mp4::seconds($bytes) : null;
        $units = (int) $m->payload['units'];
        // Video is billed on the length actually returned.
        $real = in_array($m->kind, ['scene', 'scene_image'], true) && $seconds ? (int) ceil($seconds - 0.1) : $units;
        $per = Models::KINDS[$model['kind']][1] === '1,000 characters' ? $real / 1000 : $real;
        $cost = Models::micros($per * $model['price']);
        $allowance = DB::table('ai_reservations')->where('id', $m->reservation_id)->value('feature') ? $real : 0;
        $this->spend->settle($m->reservation_id, $allowance, $cost);
        CallLog::write($m->business_id, self::TASK[$m->kind], $model, $cost, (int) ($m->created_at->diffInMilliseconds(now(), true)), null, 0, 0, $real);
        $m->forceFill(['status' => 'ready', 'result_key' => $key, 'seconds' => $seconds, 'error' => null])->save();
    }

    public static function url(?string $key): ?string
    {
        return $key ? rtrim((string) config('r2.public_url'), '/').'/'.$key : null;
    }
}
