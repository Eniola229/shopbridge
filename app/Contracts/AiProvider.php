<?php

namespace App\Contracts;

/** One driver per AI provider. */
interface AiProvider
{
    public function configured(): bool;

    /**
     * Describes what a customer sent. The result is only a search hint; answers come from the database.
     *
     * @param  array{image?: ?string, mime?: ?string, text?: ?string}  $input
     * @param  list<string>  $categories
     * @return array{kind: string, category: ?string, keywords: list<string>, confidence: float}
     */
    public function identify(array $input, array $categories): array;

    /** One text reply to a system instruction and a user message. */
    public function complete(string $system, string $message, string $task = 'setup_assistant'): string;

    /** Returns null when the key and model work, else a plain message. */
    public function test(): ?string;
}
