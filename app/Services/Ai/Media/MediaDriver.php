<?php

namespace App\Services\Ai\Media;

/** One driver per provider of pictures, video and voice. All work is queued at the provider. */
interface MediaDriver
{
    /** @return array what check() needs later */
    public function submit(array $model, string $key, array $input): array;

    /** @return array{state: string, url: ?string, error: ?string} state is pending, done or failed */
    public function check(string $key, array $remote): array;
}
