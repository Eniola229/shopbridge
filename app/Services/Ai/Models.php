<?php

namespace App\Services\Ai;

use App\Models\Setting;

/** The AI models an admin has added, and which feature uses which. Keys are stored encrypted. */
class Models
{
    /** key => [name shown, address, kind of API]. "custom" takes its address from the admin. */
    public const PROVIDERS = [
        'anthropic' => ['Anthropic (Claude)', 'https://api.anthropic.com/v1', 'anthropic'],
        'openai' => ['OpenAI (GPT)', 'https://api.openai.com/v1', 'openai'],
        'google' => ['Google (Gemini)', 'https://generativelanguage.googleapis.com/v1beta/openai', 'openai'],
        'openrouter' => ['OpenRouter (many models, one key)', 'https://openrouter.ai/api/v1', 'openai'],
        'groq' => ['Groq', 'https://api.groq.com/openai/v1', 'openai'],
        'mistral' => ['Mistral', 'https://api.mistral.ai/v1', 'openai'],
        'deepseek' => ['DeepSeek', 'https://api.deepseek.com/v1', 'openai'],
        'xai' => ['xAI (Grok)', 'https://api.x.ai/v1', 'openai'],
        'custom' => ['Other (OpenAI-compatible)', null, 'openai'],
        'fal' => ['fal.ai (pictures, video, voice)', 'https://queue.fal.run', 'fal'],
    ];

    /** What a model does => [label, what its price is per]. */
    public const KINDS = [
        'chat' => ['Chat (text, may read pictures)', 'token'],
        'transcription' => ['Voice note to text', 'minute'],
        'image' => ['Makes pictures', 'picture'],
        'image_edit' => ['Edits pictures', 'picture'],
        'video' => ['Video from text', 'second'],
        'image_to_video' => ['Video from a picture', 'second'],
        'tts' => ['Voiceover', '1,000 characters'],
        'video_merge' => ['Joins scenes', 'second'],
        'video_audio' => ['Adds voice to video', 'second'],
        'video_captions' => ['Adds captions', 'second'],
    ];

    /** task => [label, kind of model it needs, what it does]. */
    public const TASKS = [
        'setup_assistant' => ['Setup assistant', 'chat', 'Helps shop owners set up their business.'],
        'business_manager' => ['Business manager', 'chat', 'Answers the owner’s questions from the shop’s figures.'],
        'image_recognition' => ['Availability check (images)', 'chat', 'Matches a customer’s photo or page to a product. Needs a model that reads pictures.'],
        'sales_agent' => ['Sales conversations', 'chat', 'Answers customers in the inbox.'],
        'product_descriptions' => ['Product descriptions', 'chat', 'Writes descriptions from product facts.'],
        'video_storyboard' => ['Video storyboards', 'chat', 'Plans the scenes of a video.'],
        'voice_transcription' => ['Voice transcription', 'transcription', 'Turns customers’ voice notes into text.'],
        'image_generation' => ['Image generation', 'image', 'New pictures from words.'],
        'image_editing' => ['Image editing', 'image_edit', 'Changes a product picture.'],
        'video_generation' => ['Video from text', 'video', 'Scenes without a starting picture.'],
        'video_from_image' => ['Video from a picture', 'image_to_video', 'Scenes that start from a product picture.'],
        'voiceover' => ['Voiceover', 'tts', 'Speaks the script.'],
        'video_merge' => ['Joining scenes', 'video_merge', 'On fal.ai use fal-ai/ffmpeg-api/merge-videos.'],
        'video_audio' => ['Adding the voice', 'video_audio', 'On fal.ai use fal-ai/ffmpeg-api/merge-audio-video.'],
        'video_captions' => ['Captions', 'video_captions', 'On fal.ai use fal-ai/workflow-utilities/auto-subtitle.'],
    ];

    /** @return array<string, array> every saved model, with the newer fields filled in */
    public static function all(): array
    {
        return collect(Setting::json('ai.models'))->map(fn ($m) => $m + ['kind' => 'chat', 'enabled' => true, 'price' => 0, 'price_out' => 0, 'durations' => '', 'height' => null, 'image_field' => 'image_url', 'send_aspect' => true])->keyBy('id')->all();
    }

    public static function save(array $models): void
    {
        Setting::set('ai.models', array_values($models));
    }

    /** A model's own key when it has one, else the one key saved for its company. Null when neither. */
    public static function key(array $m): ?string
    {
        $stored = ($m['key'] ?? null) ?: ($m['provider'] === 'custom' ? null : Setting::get('ai.provider_key.'.$m['provider']));

        return $stored ? \Illuminate\Support\Facades\Crypt::decryptString($stored) : null;
    }

    public static function providersOff(): array
    {
        return Setting::json('ai.providers_off');
    }

    public static function usable(array $m): bool
    {
        return $m['enabled'] && (! empty($m['key']) || Setting::get('ai.provider_key.'.$m['provider'])) && ! in_array($m['provider'], self::providersOff(), true);
    }

    public static function defaultId(): ?string
    {
        $all = array_filter(self::all(), fn ($m) => $m['kind'] === 'chat');
        $id = Setting::get('ai.default');

        return isset($all[$id]) ? $id : array_key_first($all);
    }

    /** The model a task uses, then its backups, leaving out switched-off models and providers. */
    public static function forTask(?string $task): array
    {
        $kind = self::TASKS[$task][1] ?? 'chat';
        $all = array_filter(self::all(), fn ($m) => $m['kind'] === $kind);
        $picked = [];
        foreach (['model', 'fallback', 'fallback2'] as $field) {
            $picked[] = $task ? $all[Setting::get("ai.task.$task.$field")] ?? null : null;
        }
        // Nothing chosen: the default chat model, or the first model of the right kind.
        $picked[0] ??= $kind === 'chat' ? ($all[self::defaultId()] ?? null) : (reset($all) ?: null);

        return array_values(array_filter(array_unique(array_filter($picked), SORT_REGULAR), [self::class, 'usable']));
    }

    /** @return array{temperature: ?float, max_tokens: ?int, timeout: int} */
    public static function options(string $task): array
    {
        $n = fn (string $k) => Setting::get("ai.task.$task.$k");

        return ['temperature' => $n('temperature') === null ? null : (float) $n('temperature'), 'max_tokens' => $n('max_tokens') ? (int) $n('max_tokens') : null, 'timeout' => (int) ($n('timeout') ?: 40)];
    }

    /** US dollars => millionths of a dollar. */
    public static function micros(float $dollars): int
    {
        return (int) ceil($dollars * 1_000_000);
    }
}
