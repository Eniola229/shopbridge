<?php

namespace App\Support;

use App\Models\Setting;

/** Name, contact address and social links. Editable in Admin > Settings. */
class Brand
{
    public static function name(): string
    {
        return (string) Setting::get('brand.name', config('shopbridge.name'));
    }

    public static function supportEmail(): ?string
    {
        return Setting::get('brand.support_email') ?: config('mail.from.address');
    }

    public static function footerText(): ?string
    {
        return Setting::get('brand.footer_text', 'AI-powered conversational commerce. Sell where your customers chat.');
    }

    public static function socials(): array
    {
        return array_filter(array_merge(config('shopbridge.socials'), array_filter(Setting::json('brand.socials'))));
    }

    public static function logo(string $kind = 'light'): ?string
    {
        return Media::get('brand.logo_'.$kind)['url'] ?? null;
    }

    public static function favicon(): ?string
    {
        return Media::get('brand.favicon')['url'] ?? null;
    }

    public static function shareImage(): ?string
    {
        return Media::get('brand.share')['url'] ?? null;
    }

    public static function banner(): ?array
    {
        return null;
    }
}
