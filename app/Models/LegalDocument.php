<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Each save creates a new version, so we always know what a person accepted. */
class LegalDocument extends Model
{
    use HasUuids;

    protected $guarded = [];

    public static function slugs(): array
    {
        return array_keys(self::defaults());
    }

    public static function defaults(): array
    {
        return require resource_path('content/legal.php');
    }

    public static function current(string $slug): ?self
    {
        return self::where('slug', $slug)->orderByDesc('version')->first();
    }

    /** @return array<int, array{0: string, 1: string}> [heading, text] pairs. A line starting "## " is a heading. */
    public static function sectionsFrom(string $body): array
    {
        $sections = [];
        $heading = '';
        $text = [];
        foreach (preg_split('/\R/', $body) as $line) {
            if (str_starts_with($line, '## ')) {
                if ($heading !== '' || trim(implode('', $text)) !== '') {
                    $sections[] = [$heading, trim(implode("\n", $text))];
                }
                $heading = trim(substr($line, 3));
                $text = [];
            } else {
                $text[] = $line;
            }
        }
        $sections[] = [$heading, trim(implode("\n", $text))];

        return $sections;
    }

    public static function bodyFrom(array $sections): string
    {
        return implode("\n\n", array_map(fn ($s) => '## '.$s[0]."\n\n".$s[1], $sections));
    }
}
