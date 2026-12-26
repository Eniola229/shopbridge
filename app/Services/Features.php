<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** The one answer to "may this business use this, and how much". */
class Features
{
    /** Features whose checks are in the code today. The rest are stored ready for later stages. */
    public const ENFORCED = ['team_members', 'products', 'digital_products', 'bundles', 'related_products', 'discount_codes', 'import_export', 'bookings', 'bookable_items', 'storage_gb', 'max_file_mb', 'availability_checks', 'merchant_payments', 'shipping', 'channels', 'channel_whatsapp', 'channel_instagram', 'channel_messenger', 'channel_x', 'ai_setup', 'ai_sales_agent', 'ai_conversations', 'ai_descriptions', 'voice', 'translation', 'sentiment', 'ai_images', 'ai_video', 'video_seconds_per_month', 'video_max_seconds', 'video_max_scene_seconds', 'video_max_scenes', 'videos_per_day', 'video_max_height', 'video_ratio_9_16', 'video_ratio_1_1', 'video_ratio_16_9', 'crm', 'automation', 'campaigns', 'newsletters', 'loyalty_referrals', 'business_manager', 'order_tracking', 'returns', 'qr_ordering', 'affiliates', 'custom_domain', 'insights', 'gift_cards', 'wholesale', 'product_subscriptions', 'multi_location', 'multi_currency', 'multi_language', 'web_chat'];

    /** @return array{enabled: bool, limit: ?int, message: ?string} */
    public function for(string $key, ?string $businessId): array
    {
        $off = fn (?string $message = null) => ['enabled' => false, 'limit' => 0, 'message' => $message];
        $feature = DB::table('features')->where('key', $key)->first();
        // A global pause or retirement beats every plan and override.
        if ($feature && $feature->status !== 'active' && ! ($feature->status === 'paused' && $feature->resume_at && now()->gte($feature->resume_at))) {
            return $off($feature->message ?: $feature->name.' is not available at the moment.');
        }

        if ($businessId) {
            $o = DB::table('feature_overrides')->where(['business_id' => $businessId, 'feature_key' => $key])
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->first();
            if ($o) {
                return $o->enabled ? ['enabled' => true, 'limit' => $o->quota === null ? null : (int) $o->quota, 'message' => null] : $off();
            }
        }

        $planId = $businessId ? DB::table('businesses')->where('id', $businessId)->value('plan_id') : null;
        // No plan, or the catalogue has not been seeded for it yet: the defaults apply, so nobody is locked out by a missed step.
        if (! $planId || ! DB::table('plan_features')->where('plan_id', $planId)->exists()) {
            $default = config('shopbridge.limits.'.$key);

            return ['enabled' => true, 'limit' => $default === null ? null : (int) $default, 'message' => null];
        }
        $row = DB::table('plan_features')->where(['plan_id' => $planId, 'feature_key' => $key])->first();

        return $row && $row->enabled ? ['enabled' => true, 'limit' => $row->quota === null ? null : (int) $row->quota, 'message' => null] : $off();
    }

    /** @return array<string, string> readable limits of a plan, for emails */
    public function summary(string $planId): array
    {
        return DB::table('plan_features')->join('features', 'features.key', '=', 'plan_features.feature_key')
            ->where('plan_id', $planId)->where('enabled', true)->whereNotNull('unit')->whereIn('features.key', self::ENFORCED)->orderBy('sort')
            ->get(['name', 'unit', 'quota'])->mapWithKeys(fn ($r) => [$r->name => $r->quota === null ? 'No limit' : number_format($r->quota).' '.$r->unit])->all();
    }
}
