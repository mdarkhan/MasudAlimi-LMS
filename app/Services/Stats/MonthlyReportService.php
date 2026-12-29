<?php

namespace App\Services\Stats;

use App\Mail\AccountMail;
use App\Models\Role;
use App\Models\User;
use App\Services\Notifications\NotificationService;
use App\Services\Quran\QuranUsageService;
use App\Services\Settings\MailSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Monthly report for the ustaz (owner 2026-12-08): on the 1st, last month's figures — active and new students,
 * exams and participation, amol, Quran reading/listening — by email to the staff notice list and a bell for super
 * admins. Read-only; built from SiteStatsService / QuranUsageService. Sent once per month (cache guard).
 */
class MonthlyReportService
{
    public function __construct(
        private readonly SiteStatsService $stats,
        private readonly QuranUsageService $quran,
        private readonly MailSettings $mail,
        private readonly NotificationService $notifications,
    ) {}

    /** @return array<string, string> label => value for one month */
    public function figures(CarbonImmutable $month): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $r = $this->stats->report($from, $to);
        $q = $this->quran->report($from, $to);
        $amolActive = (int) DB::table('amol_entries')->where('is_done', true)->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->whereIn('user_id', User::query()->students()->select('users.id'))->distinct()->count('user_id');
        $amolTicks = (int) DB::table('amol_entries')->where('is_done', true)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->count();
        $hours = fn (int $s) => bn(intdiv($s, 3600)).' ঘণ্টা '.bn(intdiv($s % 3600, 60)).' মিনিট';

        $top = $r['courses']->first();

        return [
            'সক্রিয় শিক্ষার্থী' => bn($r['active_in_period']).' জন (মোট '.bn($r['active_students']).' জনের মধ্যে)',
            'নতুন শিক্ষার্থী' => bn($r['new_in_period']).' জন',
            'জমা দেওয়া পরীক্ষা' => bn($r['attempts_in_period']).' টি উত্তরপত্র',
            'গড় অংশগ্রহণ' => $r['avg_participation'] === null ? 'এই মাসে পরীক্ষা হয়নি' : bn($r['avg_participation']).'%',
            'সবচেয়ে সক্রিয় কোর্স' => $top && $top->active > 0 ? $top->title.' ('.bn($top->active).' জন)' : '—',
            'আমলনামা' => bn($amolActive).' জন শিক্ষার্থী, মোট '.bn($amolTicks).' টি আমল',
            'আল-কুরআন পাঠক' => bn($q['visitors']).' জন',
            'কুরআন শোনা / পড়া' => $hours($q['listen_seconds']).' / '.$hours($q['read_seconds']),
        ];
    }

    /** Send last month's report (once). @return bool sent */
    public function sendFor(CarbonImmutable $month, bool $force = false): bool
    {
        $key = 'monthly-report:'.$month->format('Y-m');
        if (! $force && ! \Illuminate\Support\Facades\Cache::add($key, true, now()->addDays(40))) {
            return false;
        }
        $bnMonths = [1 => 'জানুয়ারি', 'ফেব্রুয়ারি', 'মার্চ', 'এপ্রিল', 'মে', 'জুন', 'জুলাই', 'আগস্ট', 'সেপ্টেম্বর', 'অক্টোবর', 'নভেম্বর', 'ডিসেম্বর'];
        $label = $bnMonths[$month->month].' '.bn($month->format('Y'));
        $facts = $this->figures($month);
        $url = route('admin.stats.index', ['from' => $month->startOfMonth()->toDateString(), 'to' => $month->endOfMonth()->toDateString()]);

        foreach ($this->mail->adminRecipients() as $address) {
            try {
                Mail::to($address)->send(new AccountMail(
                    'মাসিক রিপোর্ট — '.$label, $label.' মাসের হিসাব', null,
                    ['মাসউদ আলিমী সাইটে গত মাসে শিক্ষার্থীদের কার্যক্রমের সংক্ষিপ্ত হিসাব নিচে দেওয়া হলো।', 'পুরো পরিসংখ্যান (চার্ট, কোর্স ও পরীক্ষাভিত্তিক) দেখতে নিচের বাটনে চাপুন।'],
                    $url, 'পুরো পরিসংখ্যান দেখুন', $facts, lookKey: 'report',
                ));
            } catch (\Throwable $e) {
                Log::warning('Monthly report mail failed', ['error' => $e::class]);
            }
        }
        $supers = User::query()->whereHas('roles', fn ($q) => $q->where('name', Role::SUPER_ADMIN))->where('status', User::STATUS_ACTIVE)->get();
        foreach ($supers as $admin) {
            $this->notifications->notify($admin, 'monthly_report', 'মাসিক রিপোর্ট — '.$label, $facts['সক্রিয় শিক্ষার্থী'], $url);
        }

        return true;
    }
}
