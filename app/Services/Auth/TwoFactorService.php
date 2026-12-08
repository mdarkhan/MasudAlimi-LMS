<?php

namespace App\Services\Auth;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;

/**
 * Optional two-step login for staff (owner 2026-12-08) — authenticator-app codes (RFC 6238 TOTP: 6 digits, 30 s,
 * SHA-1; what Google/Microsoft Authenticator and Authy use) plus one-time recovery codes.
 *
 * - The secret is stored encrypted with APP_KEY; recovery codes only as hashes, each usable once.
 * - A code is accepted for the current 30-second step ±1 (clock drift), and never twice (`two_factor_last_step`).
 * - Turning it on needs one correct code from the app (proves the scan worked); turning it off needs the password.
 * The only writer of users.two_factor_*.
 */
class TwoFactorService
{
    public const RECOVERY_CODES = 8;
    private const PERIOD = 30;
    private const DIGITS = 6;
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function enabled(User $user): bool
    {
        return $user->two_factor_confirmed_at !== null && filled($user->two_factor_secret);
    }

    public function newSecret(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $b) {
            $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 5) as $chunk) {
            $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        }

        return $out;
    }

    public function otpauthUri(User $user, string $secret): string
    {
        $issuer = 'MasudAlimi';
        $label = rawurlencode($issuer.':'.($user->email ?: $user->roll ?: 'admin-'.$user->getKey()));

        return "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";
    }

    public function qrSvg(string $uri): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd));

        return $writer->writeString($uri);
    }

    /** Is $code right for $secret now (±1 step)? Returns the matched step, or null. */
    public function check(string $secret, string $code, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', \App\Services\Import\BengaliText::toLatinDigits($code)) ?? '';
        if (strlen($code) !== self::DIGITS) {
            return null;
        }
        $step = intdiv($now ?? time(), self::PERIOD);
        foreach ([0, -1, 1] as $offset) {
            if (hash_equals($this->code($secret, $step + $offset), $code)) {
                return $step + $offset;
            }
        }

        return null;
    }

    public function code(string $secret, int $step): string
    {
        $key = $this->base32Decode($secret);
        $hash = hash_hmac('sha1', pack('N*', 0, $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;
        $value = ((ord($hash[$offset]) & 0x7F) << 24) | ((ord($hash[$offset + 1]) & 0xFF) << 16)
            | ((ord($hash[$offset + 2]) & 0xFF) << 8) | (ord($hash[$offset + 3]) & 0xFF);

        return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
    }

    /** Turn it on after the first correct code. @return list<string> the recovery codes, shown once */
    public function enable(User $user, string $secret): array
    {
        $codes = $this->makeRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => json_encode(array_map(fn ($c) => Hash::make($c), $codes)),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_step' => null,
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null, 'two_factor_last_step' => null])->save();
    }

    /** @return list<string> new recovery codes (old ones stop working) */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = $this->makeRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => json_encode(array_map(fn ($c) => Hash::make($c), $codes))])->save();

        return $codes;
    }

    public function remainingRecoveryCodes(User $user): int
    {
        return count(json_decode((string) $user->two_factor_recovery_codes, true) ?: []);
    }

    /** Verify a sign-in: an app code (not reused) or an unused recovery code (then spent). */
    public function verifyLogin(User $user, string $input): bool
    {
        if (! $this->enabled($user)) {
            return false;
        }
        $secret = Crypt::decryptString($user->two_factor_secret);
        $step = $this->check($secret, $input);
        if ($step !== null) {
            if ($user->two_factor_last_step !== null && $step <= (int) $user->two_factor_last_step) {
                return false;   // the same code (or an older one) cannot be used twice
            }
            $user->forceFill(['two_factor_last_step' => $step])->save();

            return true;
        }

        $typed = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $input) ?? '');
        if (strlen($typed) !== 10) {
            return false;
        }
        $hashes = json_decode((string) $user->two_factor_recovery_codes, true) ?: [];
        foreach ($hashes as $i => $hash) {
            if (Hash::check($typed, $hash)) {
                unset($hashes[$i]);
                $user->forceFill(['two_factor_recovery_codes' => json_encode(array_values($hashes))])->save();

                return true;
            }
        }

        return false;
    }

    /** @return list<string> like "K7Q2M-9XW4P" (shown with a dash; checked without) */
    private function makeRecoveryCodes(): array
    {
        // No look-alike characters (0/O, 1/I/L): codes are copied by hand from paper.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

        return array_map(function () use ($alphabet) {
            $code = '';
            for ($i = 0; $i < 10; $i++) {
                $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }

            return $code;
        }, range(1, self::RECOVERY_CODES));
    }

    private function base32Decode(string $s): string
    {
        $s = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $s) ?? '');
        $bits = '';
        foreach (str_split($s) as $c) {
            $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $out = '';
        foreach (str_split($bits, 8) as $byte) {
            if (strlen($byte) === 8) {
                $out .= chr(bindec($byte));
            }
        }

        return $out;
    }
}
