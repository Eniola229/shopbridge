<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CallLog
{
    public static function write(?string $businessId, string $task, array $model, int $cost, int $ms, ?string $error = null, int $in = 0, int $out = 0, int $units = 0): void
    {
        rescue(fn () => DB::table('ai_generations')->insert([
            'id' => (string) Str::orderedUuid(), 'business_id' => $businessId, 'task' => $task, 'model_name' => mb_substr($model['name'].' ('.$model['model'].')', 0, 190),
            'provider' => $model['provider'], 'input_tokens' => $in, 'output_tokens' => $out, 'units' => $units, 'cost_micros' => $cost, 'ms' => $ms,
            'ok' => $error === null, 'error' => $error === null ? null : mb_substr($error, 0, 300),
            'skill_version' => Skills::versions(['image_generation' => 'image_prompts', 'image_editing' => 'image_prompts'][$task] ?? $task), 'created_at' => now(),
        ]));
    }
}
