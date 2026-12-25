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
    ];

    /** @return array<string, array{id: string, name: string, provider: string, model: string, base_url: ?string, key: string}> */
    public static function all(): array
    {
        return collect(Setting::json('ai.models'))->keyBy('id')->all();
    }

    public static function save(array $models): void
    {
        Setting::set('ai.models', array_values($models));
    }

    public static function defaultId(): ?string
    {
        $all = self::all();
        $id = Setting::get('ai.default');

        return isset($all[$id]) ? $id : array_key_first($all);
    }

    /** The model a feature uses, then its backup if one is set. */
    public static function forTask(?string $task): array
    {
        $all = self::all();
        $main = ($task ? $all[Setting::get("ai.task.$task.model")] ?? null : null) ?? $all[self::defaultId()] ?? null;
        $backup = $task ? $all[Setting::get("ai.task.$task.fallback")] ?? null : null;

        return array_values(array_filter([$main, $backup && $backup !== $main ? $backup : null]));
    }
}
