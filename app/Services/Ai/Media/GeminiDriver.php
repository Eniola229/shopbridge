<?php

namespace App\Services\Ai\Media;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Gemini API: pictures, voiceover and video. Video runs in the background; the rest runs at the check step. */
class GeminiDriver implements MediaDriver
{
    private const BASE = 'https://generativelanguage.googleapis.com/v1beta';

    public function submit(array $model, string $key, array $input): array
    {
        if (! in_array($model['kind'], ['video', 'image_to_video'], true)) {
            return ['model' => $model['model'], 'kind' => $model['kind'], 'input' => $input];
        }
        $parts = [];
        if ($url = $input[$model['image_field']] ?? null) {
            $parts[] = ['type' => 'image'] + $this->picture($url);
        }
        $parts[] = ['type' => 'text', 'text' => $input['prompt']."\nOne continuous shot."];
        $format = ['type' => 'video', 'resolution' => '720p', 'duration' => $input['duration'].'s'];
        if (isset($input['aspect_ratio'])) {
            $format['aspect_ratio'] = $input['aspect_ratio'];
        }
        $r = $this->http($key)->post(self::BASE.'/interactions', ['model' => $model['model'], 'input' => $parts, 'response_format' => $format, 'background' => true]);
        $this->ensure($r);

        return ['kind' => 'video', 'id' => (string) $r->json('id')];
    }

    public function check(string $key, array $remote): array
    {
        if ($remote['kind'] === 'video') {
            $r = $this->http($key)->get(self::BASE.'/interactions/'.rawurlencode($remote['id']));
            if ($r->serverError() || $r->status() === 429 || $r->json('status') === 'in_progress') {
                return ['state' => 'pending', 'url' => null, 'error' => null];
            }
            $data = collect($r->json('steps'))->where('type', 'model_output')->flatMap(fn ($s) => $s['content'] ?? [])->firstWhere('type', 'video')['data'] ?? null;

            return $this->result($data ? base64_decode($data) : null);
        }
        $input = $remote['input'];
        if ($remote['kind'] === 'tts') {
            $body = ['contents' => [['parts' => [['text' => $input['text']]]]], 'generationConfig' => ['responseModalities' => ['AUDIO'],
                'speechConfig' => ['voiceConfig' => ['prebuiltVoiceConfig' => ['voiceName' => 'Kore']]]]];
        } else {
            $parts = [['text' => $input['prompt']]];
            foreach ($input['image_urls'] ?? array_filter([$input['image_url'] ?? null]) as $url) {
                $p = $this->picture($url);
                $parts[] = ['inlineData' => ['mimeType' => $p['mime_type'], 'data' => $p['data']]];
            }
            $body = ['contents' => [['parts' => $parts]], 'generationConfig' => ['responseModalities' => ['IMAGE']]];
        }
        $r = $this->http($key)->post(self::BASE.'/models/'.$remote['model'].':generateContent', $body);
        $this->ensure($r);
        $data = collect($r->json('candidates.0.content.parts'))->pluck('inlineData.data')->filter()->first();
        $bytes = $data ? base64_decode($data) : null;
        if ($bytes && $remote['kind'] === 'tts') {
            // Raw 24 kHz 16-bit mono sound; add a WAV header.
            $bytes = 'RIFF'.pack('V', 36 + strlen($bytes)).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 24000, 48000, 2, 16).'data'.pack('V', strlen($bytes)).$bytes;
        }

        return $this->result($bytes);
    }

    private function result(?string $bytes): array
    {
        return $bytes ? ['state' => 'done', 'url' => null, 'bytes' => $bytes, 'error' => null]
            : ['state' => 'failed', 'url' => null, 'error' => 'Gemini could not make this. Try different wording.'];
    }

    private function picture(string $url): array
    {
        // Only our own storage addresses are read.
        if (! str_starts_with($url, rtrim((string) config('r2.public_url'), '/').'/')) {
            throw new RuntimeException('Unexpected picture address.');
        }
        $bytes = Http::timeout(60)->get($url)->throw()->body();

        return ['mime_type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes), 'data' => base64_encode($bytes)];
    }

    private function http(string $key)
    {
        return Http::timeout(120)->withOptions(['allow_redirects' => false])->acceptJson()->withHeaders(['x-goog-api-key' => $key]);
    }

    private function ensure($r): void
    {
        if (! $r->successful()) {
            throw new RuntimeException('Gemini refused the request (HTTP '.$r->status().'). '.mb_substr((string) $r->json('error.message'), 0, 180));
        }
    }
}
