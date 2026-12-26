<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\Ai\Models;
use Illuminate\Database\Seeder;

/** Adds the Gemini models and points every AI task at them. The key is typed in Admin > AI. */
class GeminiSeeder extends Seeder
{
    public function run(): void
    {
        // id => [model, kind, price in, price out, lengths]. Check prices at ai.google.dev/gemini-api/docs/pricing
        $list = [
            'gemini-lite' => ['gemini-3.1-flash-lite', 'chat', 0.25, 1.50],
            'gemini-lite-new' => ['gemini-3.5-flash-lite', 'chat', 0.30, 2.50],
            'gemini-voice-note' => ['gemini-3.1-flash-lite', 'transcription', 0.001, 0],
            'gemini-image' => ['gemini-3.1-flash-lite-image', 'image', 0.0336, 0],
            'gemini-image-edit' => ['gemini-3.1-flash-lite-image', 'image_edit', 0.0336, 0],
            'gemini-tts' => ['gemini-3.8-flash-lite-tts', 'tts', 0.02, 0], // per 1,000 characters, 2027 rate, rounded up
            'gemini-video' => ['gemini-omni-1.1-flash', 'video', 0.10, 0, '4,6,8,10'],
            'gemini-video-image' => ['gemini-omni-1.1-flash', 'image_to_video', 0.10, 0, '4,6,8,10'],
        ];
        $models = Models::all();
        foreach ($list as $id => $m) {
            $models[$id] = ['id' => $id, 'name' => 'Gemini '.str_replace(['gemini-', '-'], ['', ' '], $id), 'provider' => 'google', 'model' => $m[0], 'base_url' => null,
                'key' => null, 'kind' => $m[1], 'enabled' => true, 'price' => $m[2], 'price_out' => $m[3], 'durations' => $m[4] ?? '',
                'height' => isset($m[4]) ? 720 : null, 'image_field' => 'image_url', 'send_aspect' => true];
        }
        Models::save($models);
        Setting::set('ai.gemini_seeded', true);
        Setting::set('ai.default', 'gemini-lite');
        foreach (Models::TASKS as $task => [, $kind]) {
            $ids = array_keys(array_filter($list, fn ($m) => $m[1] === $kind));
            Setting::set("ai.task.$task.model", $ids[0] ?? null);
            Setting::set("ai.task.$task.fallback", $ids[1] ?? null);
            Setting::set("ai.task.$task.fallback2", null);
        }
    }
}
