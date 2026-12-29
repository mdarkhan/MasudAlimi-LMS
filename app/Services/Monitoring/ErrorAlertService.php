<?php

namespace App\Services\Monitoring;

use App\Mail\AccountMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Settings\MailSettings;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * "Something broke" alerts (owner 2026-12-08). Called for every exception Laravel REPORTS — so never for a 404,
 * a validation error, a login failure or an expired form (Laravel does not report those). Production only.
 *
 * - One email per distinct error (class + file + line) per hour, and at most DAILY_CAP alerts a day in total, so a
 *   broken page hit by hundreds of visitors still sends one mail, not hundreds.
 * - Goes to the staff notice list (super admin → Email setup) plus one refreshed bell row for super admins.
 * - Holds what is needed to find the bug — error type, short message, file:line, the page's ROUTE PATTERN (e.g.
 *   `cron/{token}`, never the real path, which can carry a secret like the cron token; no query string,
 *   no form data) and the signed-in account id — never passwords, form contents or cookies.
 * - Never throws: an alert that fails (mail down, database down) is logged and dropped.
 */
class ErrorAlertService
{
    public const DAILY_CAP = 20;

    private static bool $sending = false;

    public function __construct(
        private readonly MailSettings $mail,
        private readonly NotificationService $notifications,
    ) {}

    public function report(Throwable $e): void
    {
        if (self::$sending || ! app()->isProduction()) {
            return;
        }
        self::$sending = true;

        try {
            $key = 'error-alert:'.sha1($e::class.'|'.$e->getFile().'|'.$e->getLine());
            $count = Cache::increment($key.':count');
            if (! Cache::add($key, true, now()->addHour())) {
                return;   // this error was already reported within the hour
            }
            $dayKey = 'error-alert:day:'.now()->format('Y-m-d');
            Cache::add($dayKey, 0, now()->addDay());
            if (Cache::increment($dayKey) > self::DAILY_CAP) {
                return;
            }
            $this->send($e, (int) $count);
        } catch (Throwable $inner) {
            Log::warning('Error alert could not be sent', ['error' => $inner::class]);
        } finally {
            self::$sending = false;
        }
    }

    /**
     * Where the error happened, safe to email: the matched route's pattern (`GET /cron/{token}`), never the real path —
     * a path parameter can be a secret (the cron token, a feedback link token, a certificate code). An unmatched request
     * gives only its method; the console gives "console / scheduler".
     */
    public static function pagePath(?\Illuminate\Http\Request $request): string
    {
        if ($request === null) {
            return 'console / scheduler';
        }
        $uri = $request->route()?->uri();

        return $request->method().' /'.($uri !== null ? ltrim($uri, '/') : '(no matching route)');
    }

    private function send(Throwable $e, int $count): void
    {
        $request = app()->runningInConsole() ? null : request();
        $where = self::pagePath($request);
        $file = Str::after($e->getFile(), base_path().DIRECTORY_SEPARATOR);
        $message = Str::limit(trim(preg_replace('/\s+/', ' ', $e->getMessage()) ?? ''), 300);

        $facts = [
            'ধরন' => class_basename($e),
            'মেসেজ' => $message !== '' ? $message : '—',
            'কোডের জায়গা' => $file.':'.$e->getLine(),
            'পাতা' => $where,
            'অ্যাকাউন্ট আইডি' => Auth::id() ? (string) Auth::id() : 'লগইন নেই',
            'সময়' => now()->format('d/m/Y H:i:s'),
        ];

        foreach ($this->mail->adminRecipients() as $address) {
            try {
                Mail::to($address)->send(new AccountMail(
                    'সাইটে এরর: '.class_basename($e),
                    'সাইটে একটি এরর হয়েছে',
                    null,
                    [
                        'masudalimi.com-এ একটি অপ্রত্যাশিত এরর ধরা পড়েছে। কোনো ভিজিটর সম্ভবত একটি এরর পাতা দেখেছেন।',
                        'একই এরর এক ঘণ্টার মধ্যে আবার হলে নতুন মেইল আসবে না। ঠিক করতে নিচের তথ্যটুকু ডেভেলপারকে পাঠান।',
                    ],
                    null, null, $facts, lookKey: 'alert',
                ));
            } catch (Throwable $mailError) {
                Log::warning('Error alert mail failed', ['error' => $mailError::class]);
            }
        }

        $supers = User::query()
            ->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))
            ->where('status', User::STATUS_ACTIVE)
            ->get();
        foreach ($supers as $admin) {
            $this->notifications->notify($admin, 'error_alert', 'সাইটে এরর: '.class_basename($e), $where.' — '.$message, route('admin.dashboard'), 'error_alert', 1);
        }
    }
}
