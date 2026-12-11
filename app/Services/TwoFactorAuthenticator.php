<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/** Time-based one-time codes (RFC 6238) for the authenticator-app second factor, plus the one-use recovery codes. */
class TwoFactorAuthenticator
{
    public const RECOVERY_CODE_COUNT = 8;

    /** A code is valid for its 30 second slot and one slot either side, to forgive a slightly wrong phone clock. */
    private const WINDOW = 1;

    public function __construct(private readonly Google2FA $google2fa, private readonly QrCodeRenderer $qr) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The otpauth:// URI that authenticator apps read from the QR code. */
    public function provisioningUri(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl(config('app.name'), $user->email ?? $user->name, $secret);
    }

    public function qrCode(User $user, string $secret): string
    {
        return $this->qr->dataUri($this->provisioningUri($user, $secret), 300);
    }

    /**
     * Accepts a code once. Without the cache entry, someone who watched a code being typed could replay it
     * within the same 90 seconds.
     */
    public function verify(User $user, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if ($user->two_factor_secret === null || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        if (! $this->google2fa->verifyKey($user->two_factor_secret, $code, self::WINDOW)) {
            return false;
        }

        return Cache::add("two-factor-used:{$user->getKey()}:{$code}", true, 120);
    }

    /** @return list<string> */
    public function generateRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODE_COUNT))
            ->map(fn () => Str::lower(Str::random(5).'-'.Str::random(5)))
            ->all();
    }

    /** Uses up a recovery code if the user has it. Returns whether it was valid. */
    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $code = Str::lower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $stored) {
            if (hash_equals($stored, $code)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
