<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use RuntimeException;

class Skills
{
    /** AI features in the project. Add a line here when a new one is built. */
    public const TASKS = ['setup_assistant' => 'Setup assistant', 'image_recognition' => 'Availability check (images)'];

    /** What each feature does, in the words shown in Admin > AI. */
    public const DESCRIPTIONS = [
        'setup_assistant' => 'Answers shop owners’ questions and suggests wording while they set up their business.',
        'image_recognition' => 'Looks at a customer’s photo or page to find the matching product. Needs a model that can read images.',
    ];

    /** Published instructions of every enabled skill on a task, built-in first. */
    public static function for(string $task): string
    {
        $text = DB::table('ai_skills')->join('ai_skill_versions', 'ai_skill_versions.id', '=', 'ai_skills.published_version_id')
            ->where('task', $task)->where('enabled', true)->orderByDesc('is_system')->orderBy('ai_skills.created_at')->pluck('instructions')->join("\n\n");
        if ($text === '') {
            throw new RuntimeException('This AI feature is turned off.');
        }

        return $text;
    }
}
