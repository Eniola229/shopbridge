<?php

namespace App\Support;

use App\Models\Business;
use App\Models\ChannelConnection;
use App\Models\Connection;
use App\Models\Product;
use App\Services\Payments\PaymentService;
use App\Services\Shipping\Carriers;
use Illuminate\Support\Facades\DB;

/** Guided setup steps. Fields are [label, input type, max length]. */
class SetupSteps
{
    public const STEPS = [
        'welcome' => ['Welcome', []],
        'business' => ['Business details', ['name' => ['Business name', 'text', 190], 'description' => ['What you sell', 'textarea', 5000], 'phone' => ['Phone', 'text', 40], 'address' => ['Address', 'textarea', 5000]]],
        'branding' => ['Logo and category', ['category' => ['Category', 'text', 80]]],
        'item' => ['First product or booking', []],
        'payments' => ['Payments', []],
        'shipping' => ['Shipping', []],
        'policies' => ['Policies', ['return_policy' => ['Return policy', 'textarea', 5000], 'refund_policy' => ['Refund policy', 'textarea', 5000], 'shipping_policy' => ['Shipping policy', 'textarea', 5000]]],
        'assistant' => ['AI assistant', ['ai_personality' => ['How should your assistant sound?', 'textarea', 2000], 'ai_languages' => ['Languages', 'text', 190]]],
        'channels' => ['Channels', []],
        'finish' => ['Finish', []],
    ];

    public static function state(Business $b): array
    {
        return (json_decode((string) $b->setup_state, true) ?: []) + ['current' => 'welcome', 'done' => []];
    }

    /** Steps 1 to 9 that are complete. Real records count even if added outside setup. */
    public static function done(Business $b): array
    {
        $done = self::state($b)['done'];
        if (Product::exists() || DB::table('bookable_items')->where('business_id', $b->id)->exists()) {
            $done[] = 'item';
        }
        foreach (['payments' => PaymentService::NAMES, 'shipping' => Carriers::NAMES] as $step => $names) {
            if (Connection::whereIn('provider', array_keys($names))->exists()) {
                $done[] = $step;
            }
        }

        if (ChannelConnection::where('status', 'active')->where('channel', '!=', 'web')->exists()) {
            $done[] = 'channels';
        }

        return array_values(array_unique($done));
    }

    public static function remaining(Business $b): array
    {
        return array_diff(array_keys(self::STEPS), self::done($b), ['finish']);
    }
}
