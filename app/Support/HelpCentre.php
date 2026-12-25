<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** The one place every screen reads help from. All of it is edited in Admin > Help, blog and careers. */
class HelpCentre
{
    /** Where a common question can be shown. */
    public const PLACES = ['home' => 'Home page', 'pricing' => 'Pricing page', 'help' => 'Help page', 'popup' => 'Support pop-up', 'billing' => 'Choose a plan page'];

    public static function live(string $type)
    {
        return DB::table('contents')->where('type', $type)->where('status', 'published')->where('published_at', '<=', now());
    }

    public static function faqs(string $place): Collection
    {
        return rescue(fn () => self::live('faq')->orderBy('sort')->orderBy('title')->get()
            ->filter(fn ($f) => in_array($place, explode(',', (string) $f->places), true))->values(), collect());
    }

    /** The article for the dashboard page being shown, for example "app.products" also covers app.products.create. */
    public static function forRoute(?string $route): ?object
    {
        if (! $route) {
            return null;
        }

        return rescue(fn () => self::live('help')->where('context', 'like', 'app.%')->orderByRaw('length(context) desc')->get(['slug', 'context'])
            ->first(fn ($a) => $route === $a->context || str_starts_with($route, $a->context.'.')), null, false);
    }

    /** Numbered steps shown on the channel cards of the help page: channel.whatsapp => article. */
    public static function channelGuides(): Collection
    {
        return rescue(fn () => self::live('help')->where('context', 'like', 'channel.%')->get()->keyBy('context'), collect());
    }

    public static function exists(string $slug): bool
    {
        return rescue(fn () => self::live('help')->where('slug', $slug)->exists(), false);
    }
}
