<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Time-based one-time passwords (Google Authenticator, 1Password, Authy and similar). */
class TwoFactor
{
    private Google2FA $engine;

    public function __construct()
    {
        $this->engine = new Google2FA();
        $this->engine->setWindow(1);
    }

    public function newSecret(): string
    {
        return $this->engine->generateSecretKey(32);
    }

    public function qrSvg(string $email, string $secret, string $issuer): string
    {
        $url = $this->engine->getQRCodeUrl($issuer, $email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd()));

        return $writer->writeString($url);
    }

    public function verify(string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        return (bool) $this->engine->verifyKey($secret, $code);
    }

    /** @return array{0: array<int,string>, 1: array<int,string>} [plain codes to show once, hashed codes to store] */
    public function recoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < 8; $i++) {
            $plain[] = Str::lower(Str::random(5).'-'.Str::random(5));
        }

        return [$plain, array_map(fn ($c) => Hash::make($c), $plain)];
    }

    /** Uses up one recovery code if it matches. Returns true when it did. */
    public function useRecoveryCode(Model $account, string $code): bool
    {
        $code = Str::lower(trim($code));
        $hashes = $account->two_factor_recovery_codes ?? [];

        foreach ($hashes as $i => $hash) {
            if (Hash::check($code, $hash)) {
                unset($hashes[$i]);
                $account->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }
}
