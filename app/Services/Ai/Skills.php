<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class Skills
{
    /** Features that read written instructions. */
    public const TASKS = [
        'setup_assistant' => 'Setup assistant', 'image_recognition' => 'Availability check (images)', 'sales_agent' => 'Sales agent', 'safety' => 'Safety rules',
        'product_descriptions' => 'Product descriptions', 'recommendations' => 'Recommendations', 'image_prompts' => 'Image prompts',
        'video_storyboard' => 'Video storyboard and scenes', 'voiceover' => 'Voiceover', 'translation' => 'Translation', 'sentiment' => 'Sentiment',
        'business_manager' => 'Business manager', 'marketing_messages' => 'Marketing messages (not used yet)',
        'newsletter_writer' => 'Newsletter writer (not used yet)', 'support_assistant' => 'Support assistant (not used yet)',
    ];

    /** Published instructions of every enabled skill on a task, built-in first. */
    public static function for(string $task): string
    {
        $text = self::rows($task)->pluck('instructions')->join("\n\n");
        if ($text === '') {
            throw new RuntimeException('This AI feature is turned off.');
        }

        return $text;
    }

    /** Extra instructions that may be switched off without stopping the feature. */
    public static function also(string ...$tasks): string
    {
        return collect($tasks)->map(fn ($t) => self::rows($t)->pluck('instructions')->join("\n\n"))->filter()->join("\n\n");
    }

    /** Which versions a call used, for the log. */
    public static function versions(string $task): ?string
    {
        $v = self::rows($task)->map(fn ($r) => $r->name.' v'.$r->number)->join(', ');

        return $v === '' ? null : mb_substr($v, 0, 190);
    }

    private static function rows(string $task)
    {
        return DB::table('ai_skills')->join('ai_skill_versions', 'ai_skill_versions.id', '=', 'ai_skills.published_version_id')
            ->where('task', $task)->where('enabled', true)->orderByDesc('is_system')->orderBy('ai_skills.created_at')->get(['ai_skills.name', 'number', 'instructions']);
    }
}
