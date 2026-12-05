<?php

namespace App\Services\Auth;

use App\Mail\OneTimeCode;
use App\Models\EmailCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/**
 * The only writer of email_codes. Issues a fresh 6-digit code (invalidating any earlier one for the
 * same purpose + address), mails it, and checks a typed code: wrong guesses are counted and a code
 * dies after MAX_ATTEMPTS, after it expires, or once it has been used.
 */
class EmailCodeService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    /** Minimum gap between two codes to one address, so "resend" cannot be used to flood an inbox. */
    public const RESEND_SECONDS = 60;

    /** Seconds until another code may be sent to this address (0 = now). */
    public function cooldown(string $purpose, string $email): int
    {
        $last = EmailCode::query()->where('purpose', $purpose)->where('email', $this->key($email))->latest('id')->first();
        if ($last === null) {
            return 0;
        }

        return max(0, self::RESEND_SECONDS - (int) $last->created_at->diffInSeconds(now(), true));
    }

    /**
     * Create and email a new code. Throws if the mail could not be sent — callers decide what the
     * visitor is told (never "sent" when it was not).
     */
    public function issue(string $purpose, string $email, string $recipientName, ?int $userId = null): void
    {
        $code = (string) random_int(100000, 999999);

        $row = DB::transaction(function () use ($purpose, $email, $userId, $code) {
            EmailCode::query()->where('purpose', $purpose)->where('email', $this->key($email))
                ->whereNull('consumed_at')->update(['consumed_at' => now()]);

            return EmailCode::query()->create([
                'purpose' => $purpose,
                'email' => $this->key($email),
                'user_id' => $userId,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        // A reset mail also carries a one-click link that opens the "new password" form with this code
        // already filled in (signed, same lifetime as the code; opening it does not use the code up).
        $link = $purpose === EmailCode::RESET
            ? URL::temporarySignedRoute('password.reset.link', $row->expires_at, ['emailCode' => $row->getKey(), 'token' => $code])
            : null;

        try {
            Mail::to($email)->send(new OneTimeCode($purpose, $recipientName, $code, self::TTL_MINUTES, $link));
        } catch (\Throwable $e) {
            // A code nobody received must not start the resend wait.
            $row->delete();

            throw $e;
        }
    }

    /**
     * Check a typed code. Returns 'ok' (and consumes it), 'wrong', or 'expired' (expired, used up,
     * too many wrong guesses, or none issued).
     */
    public function verify(string $purpose, string $email, string $typed): string
    {
        return $this->attempt($purpose, $email, $typed, consume: true);
    }

    /**
     * Same check as verify() — a wrong guess still counts toward MAX_ATTEMPTS — but a right code is
     * NOT used up. For two-step flows (check the code first, then ask for the new password; the final
     * step calls verify() and consumes it).
     */
    public function check(string $purpose, string $email, string $typed): string
    {
        return $this->attempt($purpose, $email, $typed, consume: false);
    }

    private function attempt(string $purpose, string $email, string $typed, bool $consume): string
    {
        $typed = preg_replace('/\D/', '', strtr(trim($typed), [
            '০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4',
            '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9',
        ]));

        return DB::transaction(function () use ($purpose, $email, $typed, $consume) {
            $row = EmailCode::query()->where('purpose', $purpose)->where('email', $this->key($email))
                ->whereNull('consumed_at')->latest('id')->lockForUpdate()->first();

            if ($row === null || $row->expires_at->isPast() || $row->attempts >= self::MAX_ATTEMPTS) {
                return 'expired';
            }

            if (strlen($typed) !== 6 || ! Hash::check($typed, $row->code_hash)) {
                $row->increment('attempts');

                return $row->attempts >= self::MAX_ATTEMPTS ? 'expired' : 'wrong';
            }

            if ($consume) {
                $row->forceFill(['consumed_at' => now()])->save();
            }

            return 'ok';
        });
    }

    /**
     * Is this exact code still usable (right purpose, not used, not expired, not burnt by wrong
     * guesses)? Read-only — it neither consumes the code nor counts an attempt; verify() does that.
     */
    public function peek(EmailCode $row, string $purpose, string $code): bool
    {
        return $row->purpose === $purpose
            && $row->consumed_at === null
            && $row->expires_at->isFuture()
            && $row->attempts < self::MAX_ATTEMPTS
            && preg_match('/^\d{6}$/', $code) === 1
            && Hash::check($code, $row->code_hash);
    }

    /** Delete rows that can never be used again (run from the scheduler). */
    public function prune(): int
    {
        return EmailCode::query()->where('expires_at', '<', now()->subDay())->delete();
    }

    private function key(string $email): string
    {
        return mb_strtolower(trim($email));
    }
}
