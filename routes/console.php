<?php

use App\Services\Auth\EmailCodeService;
use App\Services\Media\AudioStorageService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Hourly sweep of abandoned import uploads and expired credential exports.
// Requires the cPanel cron entry documented in DEPLOYMENT.md:
//   * * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('imports:cleanup')->hourly();

// Safety net for live exams: finalise attempts whose deadline has passed but which
// were never submitted (closed tab, lost connection). The screen, autosave and
// resume already finalise opportunistically; this catches the abandoned ones.
Schedule::command('attempts:finalize-expired')->everyMinute()->withoutOverlapping();

// Grant achievement bonus points once a bonus quiz's results are released. Idempotent,
// so a few-minute cadence simply catches newly-released quizzes; the student sees the
// congratulations on their next login.
Schedule::command('rewards:award-quiz-bonuses')->everyFiveMinutes()->withoutOverlapping();

// Exam reminders (a day before, an hour before, closing soon) and "results published" notices, in the
// bell feed and by email. Once-only per student+quiz+kind and capped per run, so a few
// minutes' cadence is safe for shared-hosting SMTP limits.
Schedule::command('exams:send-notifications')->everyFiveMinutes()->withoutOverlapping();

// Feedback forms closing within 24 hours: one "last chance" bell reminder per deadline to the
// students who have not answered. Once-only (closing_reminder_sent_at), so the cadence is safe.
Schedule::command('feedback:send-reminders')->everyTenMinutes()->withoutOverlapping();

// Used / expired sign-up and password-reset codes (only hashes are stored) — nothing to keep.
Schedule::call(fn () => app(EmailCodeService::class)->prune())->name('email-codes:prune')->daily();

// Lesson audio uploads that were started but never finished (tab closed mid-upload): drop the row and
// any partial object after a day so they stop counting against the R2 storage allowance.
Schedule::call(fn () => app(AudioStorageService::class)->sweepAbandoned())->name('audio:sweep-abandoned')->daily();

// Comments of live classes that ended longer ago than staff keep them (admin → লাইভ ক্লাস, owner 2026-12-28).
Schedule::call(fn () => app(\App\Services\Live\LiveCommentService::class)->prune())->name('live-comments:prune')->dailyAt('04:10');
// Who was in a live class, a day after it (owner 2026-12-29).
Schedule::call(fn () => app(\App\Services\Live\LiveListenerService::class)->prune())->name('live-listeners:prune')->dailyAt('04:15');

// Daily security check (owner 2026-12-08): installed PHP packages vs Packagist's public advisory list.
// One small request; a NEW advisory rings the super admins' bell and emails the staff notice list once.
// Reports only — never updates or deploys anything.
Schedule::command('security:check-advisories')->dailyAt('09:00')->withoutOverlapping();

// Zakat calculator prices (owner 2026-12-08): gold and silver from the official BAJUS rate page, wanted twice a day
// (after 10:00 and after 18:00). Checked every 30 minutes but the page is read only when the current slot has no good
// read yet, at most once an hour — an exact-minute twiceDaily() run could be missed and leave a whole half-day stale
// (2026-12-09). Sanity-checked; a failed read keeps the previous prices. Off when staff switch to hand-typed prices.
// Zakat day reminders (owner 2026-12-10): hourly, sends from 08:00 Dhaka, once per reminder per year.
Schedule::command('zakat:send-day-reminders')->hourly()->withoutOverlapping();
Schedule::command('zakat:sync-metal-prices')->everyThirtyMinutes()->withoutOverlapping();

// Announcements (owner 2026-12-08): waiting emails go out a small batch per minute — no queue worker,
// gentle on the mail server. Each email is attempted once.
Schedule::command('announcements:send-emails')->everyMinute()->withoutOverlapping();

// Daily encrypted database backup to R2, 30 days kept (owner 2026-12-08). A failure alerts super admins once.
Schedule::command('backup:run')->dailyAt('03:30')->withoutOverlapping();

// Phone/computer push notifications (owner 2026-12-08): prayer-time reminders are queued first, then every waiting
// push is delivered — both every minute on the existing scheduler, no queue worker.
Schedule::command('prayers:remind')->everyMinute()->withoutOverlapping();
// Live class reminders (owner 2027-01-02): once, half an hour before; queued before the push run below.
Schedule::command('live:notify')->everyMinute()->withoutOverlapping();
Schedule::command('push:send')->everyMinute()->withoutOverlapping();

// Course certificates (owner 2026-12-22): those owed since the ustaz switched the option on, and the mails of certificates
// staff issued by hand — a small batch each run.
Schedule::command('certificates:issue-completed')->everyFiveMinutes()->withoutOverlapping();

// New classes (owner 2027-01-02): one bell + push to the course's students, never an email.
Schedule::command('lessons:announce')->everyFiveMinutes()->withoutOverlapping();
// Online হাজিরা about to close: one bell + push per class to those who have not given it.
Schedule::command('presence:remind')->everyTenMinutes()->withoutOverlapping();

// Monthly report for the ustaz (owner 2026-12-08): last month's figures on the 1st at 08:00, once.
Schedule::command('reports:monthly')->monthlyOn(1, '08:00')->withoutOverlapping();

// Uploaded pictures without a lasting copy yet (the copy failed at upload time, or they predate it). Hourly, not every
// 10 minutes (2026-12-27): each upload is copied when it is made, so this only catches failures, and the bucket listing
// it needs made those cron minutes slow. UploadMirror::sync skips the listing when no local file changed.
Schedule::command('uploads:sync')->hourly()->withoutOverlapping();
