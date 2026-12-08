<?php

namespace App\Services\Auth;

use App\Mail\AccountMail;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * "Was this you?" for staff sign-ins (owner 2026-12-08). Every browser a staff account signs in from gets a long-
 * lived random token cookie; its hash is kept in `known_devices`. A sign-in WITHOUT a known token emails the staff
 * member (their own address) and rings their bell: when, which browser/system, and from which IP — with a link to
 * change the password. The very first browser of an account is recorded silently (nothing to compare it with yet).
 * Students are never checked. Never throws: a failed alert must not stop a sign-in.
 */
class NewDeviceAlertService
{
    public const COOKIE = 'staff_device';
    private const COOKIE_MINUTES = 60 * 24 * 365 * 5;

    public function __construct(private readonly NotificationService $notifications) {}

    public function check(User $user, Request $request): void
    {
        if (! $user->isAdmin()) {
            return;
        }

        try {
            $token = (string) $request->cookie(self::COOKIE.'_'.$user->getKey(), '');
            $known = $token !== '' ? DB::table('known_devices')->where('user_id', $user->getKey())->where('token_hash', hash('sha256', $token))->first() : null;
            $label = self::label((string) $request->userAgent());

            if ($known) {
                DB::table('known_devices')->where('id', $known->id)->update(['last_seen_at' => now(), 'ip' => $request->ip(), 'label' => $label]);

                return;
            }

            $first = ! DB::table('known_devices')->where('user_id', $user->getKey())->exists();
            $token = Str::random(48);
            DB::table('known_devices')->insert([
                'user_id' => $user->getKey(), 'token_hash' => hash('sha256', $token), 'label' => $label,
                'ip' => $request->ip(), 'first_seen_at' => now(), 'last_seen_at' => now(),
            ]);
            Cookie::queue(Cookie::make(self::COOKIE.'_'.$user->getKey(), $token, self::COOKIE_MINUTES, '/', null, $request->secure(), true, false, 'lax'));

            if (! $first) {
                $this->alert($user, $label, (string) $request->ip());
            }
        } catch (\Throwable $e) {
            Log::warning('New-device check failed', ['user_id' => $user->getKey(), 'error' => $e::class]);
        }
    }

    private function alert(User $user, string $label, string $ip): void
    {
        $when = now()->format('d/m/Y, h:i A');
        $url = route('admin.account.edit');
        $this->notifications->notify($user, 'new_device', 'নতুন ডিভাইস থেকে লগইন', $label.' · '.$when, $url);

        if (blank($user->email)) {
            return;
        }
        try {
            Mail::to($user->email)->send(new AccountMail(
                'নতুন ডিভাইস থেকে আপনার অ্যাকাউন্টে লগইন',
                'নতুন ডিভাইস থেকে লগইন হয়েছে',
                $user->name,
                [
                    'আপনার মাসউদ আলিমী অ্যাডমিন অ্যাকাউন্টে এমন একটি ব্রাউজার থেকে লগইন হয়েছে, যেটি থেকে আগে কখনো হয়নি।',
                    'এটি আপনি হলে কিছু করতে হবে না। আপনি না হলে এখনই পাসওয়ার্ড বদলান এবং ডেভেলপারকে জানান।',
                ],
                $url,
                'পাসওয়ার্ড বদলান',
                ['সময়' => $when, 'ডিভাইস' => $label, 'আইপি ঠিকানা' => $ip],
            ));
        } catch (\Throwable $e) {
            Log::warning('New-device alert mail failed', ['user_id' => $user->getKey(), 'error' => $e::class]);
        }
    }

    /** "Chrome · Windows" from a user agent (rough, for people to recognise their device). */
    public static function label(string $ua): string
    {
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS') => 'Firefox',
            str_contains($ua, 'CriOS') || str_contains($ua, 'Chrome/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'অজানা ব্রাউজার',
        };
        $os = match (true) {
            str_contains($ua, 'iPhone') => 'iPhone',
            str_contains($ua, 'iPad') => 'iPad',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'Mac',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'অজানা সিস্টেম',
        };

        return $browser.' · '.$os;
    }
}
