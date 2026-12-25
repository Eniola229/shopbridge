<?php

namespace App\Services\Ai;

use App\Models\Business;

/** What the owner lets the assistant do. Checked in server code before any action; skills never grant anything. */
class Permissions
{
    /** action => [label, help, allowed choices]. The first choice is the default. */
    public const ACTIONS = [
        'create_orders' => ['Create orders', 'Stock is set aside as soon as an order is made.', ['ask', 'auto', 'off']],
        'payment_links' => ['Send payment links', 'For orders the assistant creates.', ['off', 'auto']],
        'cancel_orders' => ['Cancel unpaid orders', 'Only the customer’s own orders that are not paid.', ['off', 'ask', 'auto']],
        'discounts' => ['Discount requests', 'You pick the code when you approve.', ['off', 'ask']],
        'refunds' => ['Refund requests', 'Approving marks the order refunded. You send the money back in your payment account.', ['off', 'ask']],
    ];

    public const CHOICES = ['off' => 'Not allowed', 'ask' => 'Ask me first', 'auto' => 'Allowed'];

    public static function settings(Business $b): array
    {
        return (json_decode((string) $b->ai_settings, true) ?: []) + ['agent' => false, 'permissions' => []];
    }

    /** Turns the assistant on with the first channel, or when the owner has never chosen. */
    public static function switchOn(string $businessId, bool $firstChannel): void
    {
        $b = Business::find($businessId);
        if (! $b || ! app(\App\Services\Features::class)->for('ai_sales_agent', $businessId)['enabled']) {
            return;
        }
        $saved = json_decode((string) $b->ai_settings, true) ?: [];
        if ($firstChannel || ! array_key_exists('agent', $saved)) {
            $b->forceFill(['ai_settings' => json_encode(['agent' => true] + $saved + ['permissions' => []])])->save();
        }
    }

    public static function mode(Business $b, string $action): string
    {
        $choices = self::ACTIONS[$action][2] ?? ['off'];
        $set = self::settings($b)['permissions'][$action] ?? null;

        return in_array($set, $choices, true) ? $set : $choices[0];
    }
}
