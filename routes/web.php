<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\AskUstazController;
use App\Http\Controllers\Auth\GoogleAuthController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordChangeController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\BookController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\FeedbackShareController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\PublicFeedbackController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\ManifestController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\Student;
use App\Http\Controllers\QuranController;
use App\Http\Controllers\QuranUsageController;
use App\Http\Controllers\ZakatController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicController::class, 'home'])->name('home');

// External scheduler trigger (no cron on the host). 404 unless CRON_TOKEN matches.
Route::get('cron/{token}', CronController::class)->name('cron.run')->middleware('throttle:120,1');

// An uploaded picture missing from this server's disk (after a deploy): brought back from its lasting copy. No session,
// so the picture can be cached like one the web server sends.
Route::get('storage/{path}', \App\Http\Controllers\UploadController::class)->where('path', '[A-Za-z0-9_/-]+\.(?:webp|png|jpe?g|gif)')->withoutMiddleware('web')->middleware('throttle:300,1')->name('uploads.show');

// Interface language toggle (available to everyone, including guests).
Route::post('locale', [LocaleController::class, 'update'])->middleware('throttle:60,1')->name('locale.update');

/*
 * Public knowledge platform (Phase 9) — no login required.
 */
// A live class open to everyone: YouTube, or our own live audio (owner 2026-12-23 / 24).
Route::get('live/{liveClass}', [\App\Http\Controllers\LiveClassController::class, 'show'])->whereNumber('liveClass')->middleware('feature:live_classes')->name('live.show');
// Hearing live audio: guests on a public class, students on theirs (LiveListenController checks). Generous limits,
// because a whole class may sit behind one internet connection.
Route::middleware('feature:live_classes')->controller(\App\Http\Controllers\LiveListenController::class)->group(function () {
    Route::get('live/{liveClass}/status', 'status')->whereNumber('liveClass')->middleware('throttle:1200,1')->name('live.status');
    Route::delete('live/{liveClass}/status', 'leave')->whereNumber('liveClass')->middleware('throttle:300,1')->name('live.leave');
    Route::post('live/{liveClass}/listen', 'listen')->whereNumber('liveClass')->middleware('throttle:300,1')->name('live.listen');
    Route::put('live/{liveClass}/listen', 'answer')->whereNumber('liveClass')->middleware('throttle:300,1')->name('live.answer');
});

// Comments beside a live class (owner 2026-12-27). Reading follows the class itself; writing needs an account. Each limit has its
// own counter (third part), so reading often never uses up the right to write.
Route::middleware(['feature:live_classes', 'feature:live_comments'])->controller(\App\Http\Controllers\LiveCommentController::class)->group(function () {
    Route::get('live/{liveClass}/comments', 'index')->whereNumber('liveClass')->middleware('throttle:2400,1,live-comments')->name('live.comments.index');
    Route::middleware(['auth', 'account.active', 'password.changed'])->group(function () {
        Route::post('live/{liveClass}/comments', 'store')->whereNumber('liveClass')->middleware('throttle:15,1,live-comments-write')->name('live.comments.store');
        Route::put('live/{liveClass}/comments/switch', 'switch')->whereNumber('liveClass')->middleware('throttle:30,1,live-comments-switch')->name('live.comments.switch');
        Route::put('live-comments/{liveComment}/like', 'like')->whereNumber('liveComment')->middleware('throttle:90,1,live-comments-like')->name('live.comments.like');
        Route::put('live-comments/{liveComment}/answered', 'answered')->whereNumber('liveComment')->middleware('throttle:90,1,live-comments-staff')->name('live.comments.answered');
        Route::delete('live-comments/{liveComment}', 'destroy')->whereNumber('liveComment')->middleware('throttle:60,1,live-comments-staff')->name('live.comments.destroy');
    });
});

Route::get('articles', [BlogController::class, 'index'])->name('blog.index');
Route::get('articles/{post:slug}', [BlogController::class, 'show'])->name('blog.show');

Route::get('books/{book:slug}', [BookController::class, 'show'])->name('books.show');

// Public course pages (owner 2026-12-19): the first `free_lessons` classes of each course are open to anyone;
// the rest ask the visitor to register. Students who may take the course are sent to their full lesson page.
Route::get('course/{course:slug}', [\App\Http\Controllers\CourseController::class, 'show'])->name('courses.show');
// Course registration (owner 2026-12-20): declared before the lesson route so "register" is never read as a lesson.
Route::get('course/{course:slug}/register', [\App\Http\Controllers\CourseRegistrationController::class, 'show'])->name('courses.register');
Route::get('course/{course:slug}/join', [\App\Http\Controllers\CourseController::class, 'join'])->name('courses.join');
Route::get('course/{course:slug}/{lesson:slug}', [\App\Http\Controllers\CourseController::class, 'lesson'])->scopeBindings()->name('courses.lesson');

Route::get('search', [SearchController::class, 'index'])->name('search.index');

Route::get('zakat-calculator', [ZakatController::class, 'index'])->name('zakat.index');
// Anyone can check a certificate (stays on even if the certificates feature is hidden — issued ones must verify).
Route::get('verify/{code?}', [\App\Http\Controllers\CertificateVerifyController::class, 'show'])->middleware('throttle:60,1')->name('certificates.verify');
// The link in the congratulation mail: the certificate itself, signed, no login needed.
Route::get('certificate/{code}', [Student\CertificateController::class, 'show'])->middleware(['signed', 'feature:certificates', 'throttle:60,1'])->name('certificates.open');
// Hadith (owner 2026-12-08): eight collections in Arabic + Bengali. Like the Quran reader, the browser fetches every
// hadith from the public-domain fawazahmed0/hadith-api on jsDelivr; the server only knows names and counts (HadithMeta).
Route::middleware('feature:hadith')->group(function () {
    Route::get('hadith', [\App\Http\Controllers\HadithController::class, 'index'])->name('hadith.index');
    Route::get('hadith/{book}', [\App\Http\Controllers\HadithController::class, 'book'])->where('book', '[a-z]+')->name('hadith.book');
    Route::get('hadith/{book}/{chapter}', [\App\Http\Controllers\HadithController::class, 'chapter'])->where('book', '[a-z]+')->whereNumber('chapter')->name('hadith.chapter');
});
// Al-Quran: read and listen. Text, translation and audio stream straight from Al Quran Cloud to the browser —
// nothing is stored or proxied here (owner 2026-12-07).
Route::get('quran', [QuranController::class, 'index'])->name('quran.index');
Route::get('quran/{surah}', [QuranController::class, 'show'])->whereNumber('surah')->name('quran.show');
// A verse's short link (owner 2026-12-08): /quran/2/282 opens surah 2 at verse 282.
Route::get('quran/{surah}/{ayah}', [QuranController::class, 'show'])->whereNumber(['surah', 'ayah'])->name('quran.verse');
// A signed-in reader's bookmarks and hifz progress (owner 2026-12-08).
Route::middleware(['auth', 'feature:quran_bookmarks'])->group(function () {
    Route::get('quran/mine', [\App\Http\Controllers\QuranPersonalController::class, 'index'])->name('quran.mine');
    Route::post('quran/bookmarks', [\App\Http\Controllers\QuranPersonalController::class, 'bookmark'])->middleware('throttle:60,1')->name('quran.bookmark');
    Route::post('quran/hifz', [\App\Http\Controllers\QuranPersonalController::class, 'hifz'])->middleware('throttle:60,1')->name('quran.hifz');
    Route::post('quran/hifz/surah', [\App\Http\Controllers\QuranPersonalController::class, 'hifzSurah'])->middleware('throttle:30,1')->name('quran.hifz.surah');
});
// Time-spent heartbeat (counters only) — two a minute per reader at most.
Route::post('quran/usage', [QuranUsageController::class, 'store'])->middleware('throttle:12,1')->name('quran.usage');
// Word by word (owner 2026-12-25): the Quran Foundation API needs a server-held key, so the words of one surah come through
// here for the reader page only — nothing stored. 404 without keys; the reader then uses the old api.quran.com.
Route::get('quran/words/{surah}', \App\Http\Controllers\QuranWordsController::class)->whereNumber('surah')
    ->middleware(['feature:quran_words', 'throttle:30,1'])->name('quran.words');

// খেলাঘর — daily games (owner 2026-12-11). Open to all; a game that needs an identity asks guests to sign in.
Route::middleware('feature:games')->group(function () {
    Route::get('games', [\App\Http\Controllers\GameController::class, 'index'])->name('games.index');
    Route::get('games/{game}', [\App\Http\Controllers\GameController::class, 'show'])->where('game', '[a-z_]+')->name('games.show');
    Route::post('games/{game}/answer', [\App\Http\Controllers\GameController::class, 'answer'])->where('game', '[a-z_]+')->middleware('throttle:60,1')->name('games.answer');
});
Route::post('zakat-calculator', [ZakatController::class, 'calculate'])->middleware('throttle:60,1')->name('zakat.calculate');
// Zakat day (owner 2026-12-10): anyone may look a date up; signed-in users keep it and get reminders.
Route::get('zakat-calculator/day', [\App\Http\Controllers\ZakatDayController::class, 'info'])->middleware(['feature:zakat_reminders', 'throttle:60,1'])->name('zakat.day.info');
Route::middleware(['auth', 'account.active', 'feature:zakat_reminders'])->group(function () {
    Route::post('zakat-day', [\App\Http\Controllers\ZakatDayController::class, 'save'])->middleware('throttle:20,1')->name('zakat.day.save');
    Route::delete('zakat-day', [\App\Http\Controllers\ZakatDayController::class, 'destroy'])->name('zakat.day.destroy');
});

Route::get('ask-ustaz', [AskUstazController::class, 'show'])->name('ask-ustaz.show');
// Email-only; rate-limited per IP. The question is never persisted.
Route::post('ask-ustaz', [AskUstazController::class, 'store'])->name('ask-ustaz.store')->middleware('throttle:5,10');

Route::view('privacy', 'public.privacy')->name('privacy');
Route::get('about', \App\Http\Controllers\AboutController::class)->name('about');
Route::get('contact', [ContactController::class, 'show'])->name('contact.show');
// Email-only; rate-limited per IP. The message is never persisted.
Route::post('contact', [ContactController::class, 'store'])->name('contact.store')->middleware('throttle:5,10');

// THE feedback share link: GET /f/{slug} (FeedbackShareController decides login vs no-login form).
// The same path also still opens links sent earlier with the old random token (/f/{token}).
// Answers post to the token URL (anyone may answer while open; name/phone/email first unless anonymous; rate-limited per IP).
Route::get('f/{key}', FeedbackShareController::class)->name('feedback.share')->where('key', '[^/]+');
Route::post('f/{token}', [PublicFeedbackController::class, 'store'])->name('feedback.public.store')->where('token', '[A-Za-z0-9]{10,32}')->middleware('throttle:10,10');
Route::get('f/{token}/thanks', [PublicFeedbackController::class, 'thanks'])->name('feedback.public.thanks')->where('token', '[A-Za-z0-9]{10,32}');

// The share link used to be /form/{slug}; links already sent keep working.
Route::get('form/{slug}', fn (string $slug) => redirect()->route('feedback.share', $slug, 301))->where('slug', '[^/]+');

Route::get('sitemap.xml', [SitemapController::class, 'sitemap'])->name('sitemap');
Route::get('robots.txt', [SitemapController::class, 'robots'])->name('robots');
Route::get('llms.txt', [SitemapController::class, 'llms'])->name('llms');
Route::get('manifest.webmanifest', ManifestController::class)->name('manifest'); // app icons follow the chosen logo

/*
 * Authentication
 */
Route::middleware('guest')->group(function () {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])->name('login.store');
    // Second step of an optional two-step login (authenticator code or a recovery code).
    Route::get('login/two-factor', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'show'])->name('two-factor.challenge');
    Route::post('login/two-factor', [\App\Http\Controllers\Auth\TwoFactorChallengeController::class, 'store'])->middleware('throttle:10,1')->name('two-factor.verify');

    // Self-service reset with a 6-digit code mailed to the account's own address. Same response
    // whatever the account.
    Route::get('password/forgot', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('password/forgot', [PasswordResetController::class, 'sendCode'])->middleware('throttle:6,1')->name('password.email');
    Route::get('password/reset', [PasswordResetController::class, 'form'])->name('password.reset');
    Route::get('password/reset/link/{emailCode}', [PasswordResetController::class, 'link'])->middleware(['signed', 'throttle:20,1'])->name('password.reset.link');
    Route::get('password/reset/new/{user}', [PasswordResetController::class, 'tempLink'])->middleware(['signed', 'throttle:20,1'])->name('password.reset.temp');
    Route::post('password/reset/verify', [PasswordResetController::class, 'verifyCode'])->middleware('throttle:10,1')->name('password.reset.verify');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.update');

    // Student self sign-up: email + 6-digit code, or Google. Nothing is stored until verified.
    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:6,10')->name('register.store');
    Route::get('register/verify', [RegisterController::class, 'verifyForm'])->name('register.verify');
    Route::post('register/verify', [RegisterController::class, 'verify'])->middleware('throttle:10,1')->name('register.verify.check');
    Route::post('register/resend', [RegisterController::class, 'resend'])->middleware('throttle:4,10')->name('register.resend');

    Route::get('auth/google', [GoogleAuthController::class, 'redirect'])->middleware('throttle:20,1')->name('auth.google');
    Route::get('auth/google/callback', [GoogleAuthController::class, 'callback'])->middleware('throttle:20,1')->name('auth.google.callback');
    Route::get('register/google', [GoogleAuthController::class, 'form'])->name('register.google.form');
    Route::post('register/google', [GoogleAuthController::class, 'store'])->middleware('throttle:6,10')->name('register.google.store');
});

Route::middleware(['auth', 'account.active'])->group(function () {
    Route::post('logout', [LoginController::class, 'destroy'])->name('logout');

    // Staff leaving a student's panel (Admin\StudentActingController, ActingAsStudent middleware).
    Route::post('acting/stop', [Admin\StudentActingController::class, 'stop'])->name('acting.stop');

    // Forced/temporary password change — exempt from the password.changed guard.
    Route::get('password/change', [PasswordChangeController::class, 'show'])->name('password.change');
    Route::put('password/change', [PasswordChangeController::class, 'update'])->name('password.change.update');
});

/*
 * Notifications — the bell icon. Shared by both roles: a notification always belongs
 * to the authenticated user, never a role-scoped id, so one route set serves both.
 */
Route::middleware(['auth', 'account.active', 'password.changed'])->group(function () {
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/poll', [NotificationController::class, 'poll'])->name('notifications.poll');
    Route::put('notifications/read-all', [NotificationController::class, 'markAllRead'])->name('notifications.read-all');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    // Push notifications for this browser, and the student's prayer-time reminder switch.
    Route::middleware('feature:push')->group(function () {
        Route::post('push/subscribe', [\App\Http\Controllers\PushController::class, 'subscribe'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::post('push/unsubscribe', [\App\Http\Controllers\PushController::class, 'unsubscribe'])->middleware('throttle:20,1')->name('push.unsubscribe');
        Route::post('push/prayer-reminders', [\App\Http\Controllers\PushController::class, 'prayerReminders'])->middleware(['feature:prayer_reminders', 'throttle:20,1'])->name('push.prayer');
    });
    Route::delete('notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
});

/*
 * Student area
 */
Route::middleware(['auth', 'account.active', 'password.changed', 'role:student'])->group(function () {
    Route::get('dashboard', [Student\DashboardController::class, 'index'])->name('student.dashboard');
    // Live classes on Google Meet / Zoom / YouTube (owner 2026-12-23). `join` checks access and time, then opens the real link.
    Route::middleware('feature:live_classes')->group(function () {
        Route::get('live-classes', [Student\LiveClassController::class, 'index'])->name('student.live.index');
        Route::get('live-classes/{liveClass}', [Student\LiveClassController::class, 'show'])->whereNumber('liveClass')->name('student.live.show');
        Route::get('live-classes/{liveClass}/join', [Student\LiveClassController::class, 'join'])->whereNumber('liveClass')->name('student.live.join');
        Route::put('live-classes/{liveClass}/presence', [Student\PresenceController::class, 'liveAnswer'])->whereNumber('liveClass')->middleware(['feature:presence', 'throttle:20,1'])->name('student.live.presence');
    });
    Route::get('announcements', [Student\AnnouncementController::class, 'index'])->middleware('feature:announcements')->name('student.announcements.index');
    // Add / change the email: a code to the new address, saved only when typed back.
    Route::post('email/send', [Student\EmailController::class, 'send'])->middleware('throttle:6,10')->name('student.email.send');
    Route::post('email/verify', [Student\EmailController::class, 'verify'])->middleware('throttle:15,10')->name('student.email.verify');
    Route::post('email/cancel', [Student\EmailController::class, 'cancel'])->name('student.email.cancel');

    Route::get('courses', [Student\CourseController::class, 'index'])->name('student.courses.index');
    Route::get('classes', [Student\CourseController::class, 'lessons'])->name('student.lessons.index');
    Route::get('courses/{lesson:slug}', [Student\CourseController::class, 'show'])->name('student.courses.show');
    Route::post('courses/{course}/register', [\App\Http\Controllers\CourseRegistrationController::class, 'store'])->middleware('throttle:10,10')->name('student.courses.register');
    Route::post('courses/{course}/pay', [\App\Http\Controllers\CourseRegistrationController::class, 'pay'])->middleware('throttle:10,10')->name('student.courses.pay');
    // Free courses (owner 2026-12-22): join and leave with one click, no approval.
    Route::post('courses/{course}/join', [Student\CourseController::class, 'join'])->middleware('throttle:30,10')->name('student.courses.join');
    Route::delete('courses/{course}/join', [Student\CourseController::class, 'leave'])->middleware('throttle:30,10')->name('student.courses.leave');
    Route::post('courses/{course}/apply', [Student\CourseController::class, 'apply'])->middleware('throttle:10,10')->name('student.courses.apply');
    Route::get('review', [Student\ReviewController::class, 'index'])->middleware('feature:review')->name('student.review.index');
    Route::post('review/answer', [Student\ReviewController::class, 'answer'])->middleware(['feature:review', 'throttle:120,1'])->name('student.review.answer');
    // Help & FAQ (owner 2026-12-08): the student-facing answers, grouped by section, with search and "was this helpful?".
    Route::get('zakat-day', [\App\Http\Controllers\ZakatDayController::class, 'student'])->middleware('feature:zakat_reminders')->name('student.zakat-day');
    Route::get('help', [Student\HelpController::class, 'index'])->middleware('feature:help')->name('student.help.index');
    Route::post('help/{faq}/vote', [Student\HelpController::class, 'vote'])->middleware(['feature:help', 'throttle:60,1'])->name('student.help.vote');
    Route::get('certificates', [Student\CertificateController::class, 'index'])->middleware('feature:certificates')->name('student.certificates.index');
    Route::get('certificates/{code}', [Student\CertificateController::class, 'show'])->middleware('feature:certificates')->name('student.certificates.show');
    Route::post('lessons/{lesson:slug}/done', [Student\CourseController::class, 'done'])->middleware(['feature:lesson_progress', 'throttle:60,1'])->name('student.lessons.done');
    // হাজিরা (owner 2027-01-01): what the player played, "হাজিরা দিন", and each course's record.
    Route::middleware('feature:presence')->group(function () {
        Route::post('lessons/{lesson:slug}/listen', [Student\PresenceController::class, 'listen'])->middleware('throttle:40,1')->name('student.lessons.listen');
        Route::post('lessons/{lesson:slug}/presence', [Student\PresenceController::class, 'selfMark'])->middleware('throttle:20,1')->name('student.lessons.presence');
        Route::get('attendance', [Student\PresenceController::class, 'index'])->name('student.presence.index');
        Route::get('attendance/{course:slug}', [Student\PresenceController::class, 'show'])->name('student.presence.show');
    });

    Route::get('exams', [Student\ExamController::class, 'index'])->name('student.exams.index');

    // Live official exam (Phase 7). Start/resume is idempotent in the service; the
    // attempt id — not a client-supplied user id — identifies every later request.
    Route::post('exams/{quiz}/start', [Student\ExamAttemptController::class, 'start'])->name('student.exams.start');
    Route::get('exam-attempts/{attempt}', [Student\ExamAttemptController::class, 'show'])->name('student.attempts.show');
    Route::get('exam-attempts/{attempt}/status', [Student\ExamAttemptController::class, 'status'])->name('student.attempts.status');
    Route::put('exam-attempts/{attempt}/answers/{question}', [Student\ExamAttemptController::class, 'saveAnswer'])->name('student.attempts.answer');
    Route::post('exam-attempts/{attempt}/submit', [Student\ExamAttemptController::class, 'submit'])->name('student.attempts.submit');
    Route::get('exam-attempts/{attempt}/result', [Student\ExamAttemptController::class, 'result'])->name('student.attempts.result');

    // Results & detailed answer sheets (Phase 8). Release is enforced in the controller.
    Route::get('results', [Student\ResultController::class, 'index'])->name('student.results.index');
    Route::get('results/{attempt}', [Student\ResultController::class, 'show'])->name('student.results.show');

    // Practice Mode (Phase 8). Availability (the official key being safe to reveal) is
    // enforced on start; practice is free, untimed and unranked.
    Route::get('practice', [Student\PracticeController::class, 'index'])->name('student.practice.index');
    Route::post('practice/{quiz}/start', [Student\PracticeController::class, 'start'])->name('student.practice.start');
    Route::get('practice-attempts/{attempt}', [Student\PracticeController::class, 'show'])->name('student.practice.show');
    Route::get('practice-attempts/{attempt}/status', [Student\PracticeController::class, 'status'])->name('student.practice.status');
    Route::put('practice-attempts/{attempt}/answers/{question}', [Student\PracticeController::class, 'saveAnswer'])->name('student.practice.answer');
    Route::post('practice-attempts/{attempt}/submit', [Student\PracticeController::class, 'submit'])->name('student.practice.submit');
    Route::get('practice-attempts/{attempt}/result', [Student\PracticeController::class, 'result'])->name('student.practice.result');

    // Leaderboards (Phase 8). Per-quiz visibility is gated server-side.
    Route::get('leaderboards', [Student\LeaderboardController::class, 'overall'])->name('student.leaderboards.overall');
    Route::get('leaderboards/{quiz}', [Student\LeaderboardController::class, 'quiz'])->name('student.leaderboards.quiz');

    Route::get('points', [Student\PointController::class, 'index'])->name('student.points');
    Route::post('rewards/seen', [Student\RewardController::class, 'seen'])->name('student.rewards.seen');

    // Messaging with the ustaz. The thread is always resolved from the authenticated
    // student, so there is no conversation id a student could tamper with.
    Route::get('messages', [Student\MessageController::class, 'index'])->name('student.messages.index');
    Route::get('messages/poll', [Student\MessageController::class, 'poll'])->name('student.messages.poll');
    Route::post('messages', [Student\MessageController::class, 'store'])->name('student.messages.store')->middleware('throttle:30,1');

    // Daily amol tracker. No amol/entry id in the URL — always the caller's own day,
    // and a checkmark can only ever be written for today (AmolService enforces this).
    Route::get('amol', [Student\AmolController::class, 'index'])->name('student.amol.index');
    Route::put('amol/{amol}/toggle', [Student\AmolController::class, 'toggle'])->name('student.amol.toggle')->middleware('throttle:120,1');

    // Feedback forms from the ustaz. Drafts 404; one response per form, only while open
    // (FeedbackResponseService enforces both).
    Route::get('feedback', [Student\FeedbackController::class, 'index'])->name('student.feedback.index');
    Route::get('feedback/{feedbackForm}', [Student\FeedbackController::class, 'show'])->name('student.feedback.show');
    Route::post('feedback/{feedbackForm}', [Student\FeedbackController::class, 'store'])->name('student.feedback.store')->middleware('throttle:20,1');

    Route::get('profile', [Student\ProfileController::class, 'edit'])->name('student.profile.edit');
    Route::put('profile', [Student\ProfileController::class, 'update'])->name('student.profile.update');
    Route::put('profile/password', [Student\ProfileController::class, 'updatePassword'])->name('student.profile.password');
    Route::post('profile/change-request', [Student\ProfileChangeRequestController::class, 'store'])->name('student.profile.request')->middleware('throttle:10,60');
    Route::delete('profile/change-request/{changeRequest}', [Student\ProfileChangeRequestController::class, 'destroy'])->name('student.profile.request.cancel');
});

/*
 * Admin area
 */
Route::prefix('admin')->name('admin.')->middleware(['auth', 'account.active', 'password.changed', 'role:'.implode(',', \App\Models\Role::STAFF)])->group(function () {
    Route::get('/', [Admin\DashboardController::class, 'index'])->name('dashboard');

    // The signed-in admin's own account (password). No perm: — everyone may manage their own.
    Route::get('account', [Admin\AccountController::class, 'edit'])->name('account.edit');
    Route::put('account/password', [Admin\AccountController::class, 'updatePassword'])->name('account.password');
    Route::put('account/gender', [Admin\AccountController::class, 'updateGender'])->name('account.gender');
    // Password-recovery address for staff (owner 2026-12-21): saved only after a code mailed to it is typed back.
    Route::post('account/recovery-email', [Admin\RecoveryEmailController::class, 'send'])->middleware('throttle:6,10')->name('account.recovery.send');
    Route::post('account/recovery-email/verify', [Admin\RecoveryEmailController::class, 'verify'])->middleware('throttle:10,10')->name('account.recovery.verify');
    Route::delete('account/recovery-email', [Admin\RecoveryEmailController::class, 'remove'])->name('account.recovery.remove');
    Route::middleware('feature:two_factor')->group(function () {
        Route::post('account/two-factor', [Admin\TwoFactorController::class, 'start'])->name('two-factor.start');
        Route::post('account/two-factor/confirm', [Admin\TwoFactorController::class, 'confirm'])->middleware('throttle:10,1')->name('two-factor.confirm');
        Route::post('account/two-factor/recovery', [Admin\TwoFactorController::class, 'recovery'])->middleware('throttle:5,1')->name('two-factor.recovery');
        Route::delete('account/two-factor', [Admin\TwoFactorController::class, 'disable'])->middleware('throttle:5,1')->name('two-factor.disable');
        Route::post('account/two-factor/cancel', [Admin\TwoFactorController::class, 'cancel'])->name('two-factor.cancel');
    });
    Route::get('search', [Admin\SearchController::class, 'index'])->name('search.index');

    // Students — literal routes are declared before the {student} wildcard so
    // /students/create and /students/import are never captured as an id.
    Route::get('enrollment-requests', [Admin\EnrollmentRequestController::class, 'index'])->name('enrollment-requests.index')->middleware('perm:courses.manage');
    Route::get('enrollment-requests/export', [Admin\EnrollmentRequestController::class, 'export'])->name('enrollment-requests.export')->middleware('perm:courses.manage');
    // Payment ledger (owner 2026-12-21): every registration payment by date, course, account and app; charts; CSV.
    Route::get('payments', [Admin\PaymentLedgerController::class, 'index'])->name('payments.index')->middleware('perm:courses.manage');
    Route::get('payments/export', [Admin\PaymentLedgerController::class, 'export'])->name('payments.export')->middleware('perm:courses.manage');
    Route::post('enrollment-requests/{enrollmentRequest}/approve', [Admin\EnrollmentRequestController::class, 'approve'])->name('enrollment-requests.approve')->middleware('perm:courses.manage');
    Route::post('enrollment-requests/{enrollmentRequest}/reject', [Admin\EnrollmentRequestController::class, 'reject'])->name('enrollment-requests.reject')->middleware('perm:courses.manage');
    Route::get('profile-requests', [Admin\ProfileRequestController::class, 'index'])->name('profile-requests.index')->middleware('perm:students.update');
    Route::post('profile-requests/{changeRequest}/approve', [Admin\ProfileRequestController::class, 'approve'])->name('profile-requests.approve')->middleware('perm:students.update');
    Route::post('profile-requests/{changeRequest}/reject', [Admin\ProfileRequestController::class, 'reject'])->name('profile-requests.reject')->middleware('perm:students.update');
    Route::get('students', [Admin\StudentController::class, 'index'])->name('students.index')->middleware('perm:students.view');
    Route::get('students/export', [Admin\StudentController::class, 'export'])->name('students.export')->middleware('perm:students.view');
    Route::put('students/bulk-status', [Admin\StudentController::class, 'bulkStatus'])->name('students.bulk-status')->middleware('perm:students.suspend');
    Route::put('students/bulk-gender', [Admin\StudentController::class, 'bulkGender'])->name('students.bulk-gender')->middleware('perm:students.update');
    Route::get('students/create', [Admin\StudentController::class, 'create'])->name('students.create')->middleware('perm:students.create');
    Route::post('students', [Admin\StudentController::class, 'store'])->name('students.store')->middleware('perm:students.create');
    Route::get('students/roll-check', [Admin\StudentController::class, 'rollCheck'])->name('students.roll-check')->middleware('perm:students.create');
    // The printable admission form (owner 2026-12-25); a filled-in one is typed on students/create.
    Route::get('students/admission/paper', [Admin\PaperAdmissionController::class, 'paper'])->name('students.admission.paper')
        ->middleware(['feature:paper_admission', 'perm:students.create', 'perm:courses.manage']);
    Route::redirect('students/admission', '/admin/students/create');   // the entry page's address for one day
    Route::get('students/import', [Admin\StudentImportController::class, 'form'])->name('students.import.form')->middleware('perm:students.create');
    Route::post('students/import/preview', [Admin\StudentImportController::class, 'preview'])->name('students.import.preview')->middleware('perm:students.create');
    Route::get('students/import/credentials/{token}', [Admin\StudentImportController::class, 'downloadCredentials'])->name('students.import.credentials')->middleware('perm:students.create');
    Route::post('students/import', [Admin\StudentImportController::class, 'confirm'])->name('students.import.confirm')->middleware('perm:students.create');
    Route::get('students/{student}', [Admin\StudentController::class, 'show'])->name('students.show')->middleware('perm:students.view');
    Route::get('students/{student}/edit', [Admin\StudentController::class, 'edit'])->name('students.edit')->middleware('perm:students.update');
    Route::put('students/{student}', [Admin\StudentController::class, 'update'])->name('students.update')->middleware('perm:students.update');
    // An existing student put on a course from the office, with the fee or a scholarship (owner 2026-12-26).
    Route::get('course-admission', [Admin\CourseAdmissionController::class, 'create'])->name('course-admission.create')
        ->middleware(['feature:paper_admission', 'perm:students.view', 'perm:courses.manage']);
    Route::post('students/{student}/course-admission', [Admin\CourseAdmissionController::class, 'store'])->name('course-admission.store')
        ->middleware(['feature:paper_admission', 'perm:students.view', 'perm:courses.manage']);
    Route::put('students/{student}/status', [Admin\StudentController::class, 'updateStatus'])->name('students.status')->middleware('perm:students.suspend');
    Route::put('students/{student}/gender', [Admin\StudentController::class, 'setGender'])->name('students.gender')->middleware('perm:students.update');
    // Into the student's panel, view only or as the student; each mode has its own permission (StudentActing::PERMISSIONS).
    Route::post('students/{student}/as/{mode}', [Admin\StudentActingController::class, 'start'])->whereIn('mode', array_keys(\App\Services\Students\StudentActing::PERMISSIONS))->middleware('feature:student_view')->name('students.as');
    Route::post('students/{student}/reset-password', [Admin\StudentController::class, 'resetPassword'])->name('students.reset-password')->middleware('perm:students.reset_password');

    // Points
    Route::get('points', [Admin\PointController::class, 'index'])->name('points.index')->middleware('perm:points.view');
    Route::get('points/export', [Admin\PointController::class, 'export'])->name('points.export')->middleware('perm:points.view');
    Route::get('points/bulk', [Admin\PointController::class, 'bulkForm'])->name('points.bulk.form')->middleware('perm:points.grant');
    Route::post('points/bulk', [Admin\PointController::class, 'bulkStore'])->name('points.bulk.store')->middleware('perm:points.grant');
    Route::get('points/{student}', [Admin\PointController::class, 'show'])->name('points.show')->middleware('perm:points.view');
    Route::post('points/{student}', [Admin\PointController::class, 'store'])->name('points.store')->middleware('perm:points.grant');

    // Courses — reorder is declared before the resource so PUT courses/reorder is
    // not captured by the {course} update route.
    Route::middleware('perm:courses.manage')->group(function () {
        Route::put('courses/{course}/move/{direction}', [Admin\CourseController::class, 'move'])->name('courses.move')->whereIn('direction', ['up', 'down']);
        Route::put('courses/{course}/publish', [Admin\CourseController::class, 'togglePublish'])->name('courses.publish');
        Route::post('courses/{course}/award-toppers', [Admin\CourseController::class, 'awardToppers'])->name('courses.award-toppers');
        // Enrolment (who takes the course) — used to send things to one course's students.
        Route::get('courses/{course}/students', [Admin\CourseStudentController::class, 'index'])->name('courses.students.index');
        Route::middleware('feature:certificates')->group(function () {
            Route::get('courses/{course}/certificates', [Admin\CertificateController::class, 'index'])->name('courses.certificates.index');
            Route::post('courses/{course}/certificates', [Admin\CertificateController::class, 'issue'])->name('courses.certificates.issue');
            Route::post('certificates/{certificate}/revoke', [Admin\CertificateController::class, 'revoke'])->name('certificates.revoke');
        });
        Route::post('courses/{course}/students', [Admin\CourseStudentController::class, 'store'])->name('courses.students.store');
        Route::post('courses/{course}/students/from-exams', [Admin\CourseStudentController::class, 'fromExams'])->name('courses.students.from-exams');
        Route::get('courses/{course}/students/export', [Admin\CourseStudentController::class, 'export'])->name('courses.students.export');
        Route::put('courses/{course}/students/{student}/attendance', [Admin\CourseStudentController::class, 'attendance'])->name('courses.students.attendance');
        Route::delete('courses/{course}/students/{student}', [Admin\CourseStudentController::class, 'destroy'])->name('courses.students.destroy');
        Route::resource('courses', Admin\CourseController::class)->except(['show']);
    });

    // হাজিরা (owner 2027-01-01): the roll call is its own permission, so a teacher can take it without editing courses.
    Route::middleware(['feature:presence', 'perm:presence.manage'])->group(function () {
        Route::get('attendance', Admin\PresenceController::class)->name('presence.index');
        Route::get('courses/{course}/attendance', [Admin\CoursePresenceController::class, 'index'])->name('courses.presence.index');
        Route::put('courses/{course}/attendance', [Admin\CoursePresenceController::class, 'settings'])->middleware('perm:courses.manage')->name('courses.presence.settings');
        Route::get('courses/{course}/attendance/export', [Admin\CoursePresenceController::class, 'export'])->name('courses.presence.export');
        Route::get('courses/{course}/attendance/classes/{lesson}', [Admin\CoursePresenceController::class, 'lesson'])->name('courses.presence.lesson');
        Route::put('courses/{course}/attendance/classes/{lesson}', [Admin\CoursePresenceController::class, 'roll'])->name('courses.presence.roll');
        Route::put('courses/{course}/attendance/classes/{lesson}/students/{student}', [Admin\CoursePresenceController::class, 'mark'])->name('courses.presence.mark');
        Route::get('courses/{course}/attendance/students/{student}', [Admin\CoursePresenceController::class, 'student'])->name('courses.presence.student');
    });

    // Lessons
    Route::middleware('perm:lessons.manage')->group(function () {
        // Many classes at once (declared before the resource). Each finished recording is saved as one class.
        Route::get('lessons/bulk', [Admin\BulkLessonController::class, 'create'])->name('lessons.bulk');
        Route::post('lessons/bulk', [Admin\BulkLessonController::class, 'store'])->middleware('throttle:120,1')->name('lessons.bulk.store');
        Route::post('lessons/bulk/youtube', [Admin\BulkLessonController::class, 'youtube'])->middleware('throttle:10,1')->name('lessons.bulk.youtube');
        Route::post('lessons/bulk/publish', [Admin\BulkLessonController::class, 'publish'])->name('lessons.bulk.publish');
        Route::put('lessons/{lesson}/publish', [Admin\LessonController::class, 'togglePublish'])->name('lessons.publish');
        Route::resource('lessons', Admin\LessonController::class)->except(['show']);
        // Live classes on Google Meet / Zoom / YouTube (owner 2026-12-23).
        Route::middleware('feature:live_classes')->group(function () {
            Route::get('live-classes/reminders', [Admin\LiveReminderController::class, 'edit'])->name('live-classes.reminders');
            Route::put('live-classes/reminders', [Admin\LiveReminderController::class, 'update'])->name('live-classes.reminders.update');
            Route::put('live-classes/anonymous-comments', [Admin\LiveClassController::class, 'anonymousComments'])->middleware('feature:live_comments')->name('live-classes.anonymous');
            Route::put('live-classes/keep-comments', [Admin\LiveClassController::class, 'keepComments'])->middleware('feature:live_comments')->name('live-classes.keep-comments');
            Route::put('live-classes/{live_class}/cancel', [Admin\LiveClassController::class, 'cancel'])->name('live-classes.cancel');
            Route::put('live-classes/{live_class}/end', [Admin\LiveClassController::class, 'end'])->name('live-classes.end');
            Route::get('live-classes/{live_class}/comments', [Admin\LiveClassController::class, 'comments'])->middleware('feature:live_comments')->name('live-classes.comments');
            Route::delete('live-classes/{live_class}/comments', [Admin\LiveClassController::class, 'clearComments'])->name('live-classes.comments.clear');
            Route::get('live-classes/{live_class}/studio', [Admin\LiveStudioController::class, 'show'])->name('live-classes.studio');
            Route::post('live-classes/{live_class}/studio', [Admin\LiveStudioController::class, 'start'])->middleware('throttle:30,1')->name('live-classes.studio.start');
            Route::put('live-classes/{live_class}/start-now', [Admin\LiveStudioController::class, 'startNow'])->name('live-classes.start-now');
            Route::post('live-classes/{live_class}/studio/beat', [Admin\LiveStudioController::class, 'beat'])->middleware('throttle:60,1')->name('live-classes.studio.beat');
            Route::get('live-classes/{live_class}/listeners', [Admin\LiveListenerController::class, 'index'])->name('live-classes.listeners');
            Route::put('live-classes/{live_class}/listeners/{listener}', [Admin\LiveListenerController::class, 'update'])->middleware('throttle:60,1')->name('live-classes.listeners.update');
            Route::put('live-classes/{live_class}/studio/extend', [Admin\LiveStudioController::class, 'extend'])->name('live-classes.studio.extend');
            Route::post('live-classes/{live_class}/presence-call', [Admin\CoursePresenceController::class, 'liveCall'])->middleware(['feature:presence', 'throttle:20,1'])->name('live-classes.presence-call');
            Route::post('live-classes/{live_class}/recordings', [Admin\LiveRecordingController::class, 'store'])->middleware('throttle:30,1')->name('live-recordings.store');
            Route::put('live-recordings/{media}/publish', [Admin\LiveRecordingController::class, 'publish'])->name('live-recordings.publish');
            Route::delete('live-recordings/{media}', [Admin\LiveRecordingController::class, 'destroy'])->name('live-recordings.destroy');
            Route::resource('live-classes', Admin\LiveClassController::class)->except(['show']);
        });
        // Lesson audio → Cloudflare R2 (the browser uploads straight to the bucket; these reserve/confirm/cancel).
        Route::post('audio-uploads', [Admin\AudioUploadController::class, 'store'])->middleware('throttle:120,1')->name('audio-uploads.store');
        Route::post('audio-uploads/{media}/complete', [Admin\AudioUploadController::class, 'complete'])->name('audio-uploads.complete');
        Route::delete('audio-uploads/{media}', [Admin\AudioUploadController::class, 'destroy'])->name('audio-uploads.destroy');
    });

    // Books
    Route::middleware('perm:books.manage')->group(function () {
        Route::put('books/{book}/move/{direction}', [Admin\BookController::class, 'move'])->name('books.move')->whereIn('direction', ['up', 'down']);
        Route::put('books/{book}/publish', [Admin\BookController::class, 'togglePublish'])->name('books.publish');
        Route::resource('books', Admin\BookController::class)->except(['show']);
    });

    // Quizzes — literal routes (create, import) are declared before the {quiz}
    // wildcard so they are never captured as an id.
    Route::get('quizzes', [Admin\QuizController::class, 'index'])->name('quizzes.index')->middleware('perm:quizzes.view');
    Route::get('quizzes/create', [Admin\QuizController::class, 'create'])->name('quizzes.create')->middleware('perm:quizzes.create');
    Route::post('quizzes', [Admin\QuizController::class, 'store'])->name('quizzes.store')->middleware('perm:quizzes.create');

    Route::get('quizzes/import', [Admin\QuizImportController::class, 'form'])->name('quizzes.import.form')->middleware('perm:quizzes.import');
    Route::post('quizzes/import/upload', [Admin\QuizImportController::class, 'upload'])->name('quizzes.import.upload')->middleware('perm:quizzes.import');
    Route::post('quizzes/import/preview', [Admin\QuizImportController::class, 'preview'])->name('quizzes.import.preview')->middleware('perm:quizzes.import');
    Route::post('quizzes/import/confirm', [Admin\QuizImportController::class, 'confirm'])->name('quizzes.import.confirm')->middleware('perm:quizzes.import');

    Route::get('quizzes/{quiz}/edit', [Admin\QuizController::class, 'edit'])->name('quizzes.edit')->middleware('perm:quizzes.update');
    Route::put('quizzes/{quiz}', [Admin\QuizController::class, 'update'])->name('quizzes.update')->middleware('perm:quizzes.update');
    Route::delete('quizzes/{quiz}', [Admin\QuizController::class, 'destroy'])->name('quizzes.destroy')->middleware('perm:quizzes.update');
    Route::get('quizzes/{quiz}/preview', [Admin\QuizController::class, 'preview'])->name('quizzes.preview')->middleware('perm:quizzes.view');
    Route::post('quizzes/{quiz}/duplicate', [Admin\QuizController::class, 'duplicate'])->name('quizzes.duplicate')->middleware('perm:quizzes.create');
    Route::put('quizzes/{quiz}/status', [Admin\QuizController::class, 'updateStatus'])->name('quizzes.status')->middleware('perm:quizzes.publish');
    Route::put('quizzes/{quiz}/release', [Admin\QuizController::class, 'releaseNow'])->name('quizzes.release')->middleware('perm:results.release');

    // Questions (nested). reorder is declared before the {question} wildcard.
    Route::middleware('perm:quizzes.update')->group(function () {
        Route::get('quizzes/{quiz}/questions/create', [Admin\QuizQuestionController::class, 'create'])->name('quizzes.questions.create');
        Route::post('quizzes/{quiz}/questions', [Admin\QuizQuestionController::class, 'store'])->name('quizzes.questions.store');
        Route::put('quizzes/{quiz}/questions/reorder', [Admin\QuizQuestionController::class, 'reorder'])->name('quizzes.questions.reorder');
        Route::get('quizzes/{quiz}/questions/{question}/edit', [Admin\QuizQuestionController::class, 'edit'])->name('quizzes.questions.edit');
        Route::put('quizzes/{quiz}/questions/{question}', [Admin\QuizQuestionController::class, 'update'])->name('quizzes.questions.update');
        Route::delete('quizzes/{quiz}/questions/{question}', [Admin\QuizQuestionController::class, 'destroy'])->name('quizzes.questions.destroy');
        Route::post('quizzes/{quiz}/questions/{question}/duplicate', [Admin\QuizQuestionController::class, 'duplicate'])->name('quizzes.questions.duplicate');
    });

    // Results management (Phase 8). export is declared before the {attempt} wildcard.
    Route::get('results', [Admin\ResultController::class, 'index'])->name('results.index')->middleware('perm:results.view');
    Route::get('results/export', [Admin\ResultController::class, 'export'])->name('results.export')->middleware('perm:results.view');
    Route::get('leaderboards', [Admin\LeaderboardController::class, 'index'])->name('leaderboards.index')->middleware('perm:results.view');
    Route::get('leaderboards/export', [Admin\LeaderboardController::class, 'export'])->name('leaderboards.export')->middleware('perm:results.view');
    Route::get('results/{attempt}', [Admin\ResultController::class, 'show'])->name('results.show')->middleware('perm:results.view');
    Route::get('quizzes/{quiz}/analysis', [Admin\QuizAnalysisController::class, 'show'])->name('quizzes.analysis')->middleware('perm:results.view');
    Route::post('results/{attempt}/adjust', [Admin\ResultController::class, 'adjust'])->name('results.adjust')->middleware('perm:results.adjust');

    // Answer-key correction / regrade (the only sanctioned way to change a locked key).
    Route::get('quizzes/{quiz}/regrade', [Admin\RegradeController::class, 'create'])->name('quizzes.regrade.create')->middleware('perm:results.regrade');
    Route::post('quizzes/{quiz}/regrade/preview', [Admin\RegradeController::class, 'preview'])->name('quizzes.regrade.preview')->middleware('perm:results.regrade');
    Route::post('quizzes/{quiz}/regrade', [Admin\RegradeController::class, 'apply'])->name('quizzes.regrade.apply')->middleware('perm:results.regrade');

    // Content CMS (Phase 9). Categories + create are declared before the {post} wildcard.
    Route::middleware('perm:posts.manage')->group(function () {
        Route::get('posts', [Admin\PostController::class, 'index'])->name('posts.index');
        Route::get('posts/create', [Admin\PostController::class, 'create'])->name('posts.create');
        Route::post('posts', [Admin\PostController::class, 'store'])->name('posts.store');

        Route::get('posts/categories', [Admin\PostCategoryController::class, 'index'])->name('posts.categories.index');
        Route::post('posts/categories', [Admin\PostCategoryController::class, 'store'])->name('posts.categories.store');
        Route::put('posts/categories/{category}', [Admin\PostCategoryController::class, 'update'])->name('posts.categories.update');
        Route::delete('posts/categories/{category}', [Admin\PostCategoryController::class, 'destroy'])->name('posts.categories.destroy');

        Route::get('posts/{post}/edit', [Admin\PostController::class, 'edit'])->name('posts.edit');
        Route::put('posts/{post}', [Admin\PostController::class, 'update'])->name('posts.update');
        Route::get('posts/{post}/preview', [Admin\PostController::class, 'preview'])->name('posts.preview');
        Route::post('posts/{post}/publish', [Admin\PostController::class, 'publish'])->name('posts.publish');
        Route::post('posts/{post}/archive', [Admin\PostController::class, 'archive'])->name('posts.archive');
        Route::delete('posts/{post}', [Admin\PostController::class, 'destroy'])->name('posts.destroy');
    });

    // Notices
    Route::middleware('perm:notices.manage')->group(function () {
        Route::get('notices', [Admin\NoticeController::class, 'index'])->name('notices.index');
        Route::post('notices', [Admin\NoticeController::class, 'store'])->name('notices.store');
        Route::put('notices/ticker-speed', [Admin\NoticeController::class, 'tickerSpeed'])->name('notices.ticker-speed');
        Route::put('notices/{notice}', [Admin\NoticeController::class, 'update'])->name('notices.update');
        Route::put('notices/{notice}/toggle', [Admin\NoticeController::class, 'toggle'])->name('notices.toggle');
        Route::delete('notices/{notice}', [Admin\NoticeController::class, 'destroy'])->name('notices.destroy');
        Route::get('announcements', [Admin\AnnouncementController::class, 'index'])->middleware('feature:announcements')->name('announcements.index');
        Route::post('announcements', [Admin\AnnouncementController::class, 'store'])->middleware(['feature:announcements', 'throttle:10,10'])->name('announcements.store');
    });

    // FAQ
    Route::middleware('perm:faqs.manage')->group(function () {
        Route::get('faqs', [Admin\FaqController::class, 'index'])->name('faqs.index');
        Route::post('faqs', [Admin\FaqController::class, 'store'])->name('faqs.store');
        Route::put('faqs/{faq}', [Admin\FaqController::class, 'update'])->name('faqs.update');
        Route::put('faqs/{faq}/toggle', [Admin\FaqController::class, 'togglePublish'])->name('faqs.toggle');
        Route::delete('faqs/{faq}', [Admin\FaqController::class, 'destroy'])->name('faqs.destroy');
        Route::put('faqs/{faq}/move', [Admin\FaqController::class, 'move'])->name('faqs.move');
        Route::post('faqs/starter', [Admin\FaqController::class, 'importStarter'])->name('faqs.starter');
        Route::post('faqs/publish-drafts', [Admin\FaqController::class, 'publishDrafts'])->name('faqs.publish-drafts');
        Route::post('faq-sections', [Admin\FaqController::class, 'storeSection'])->name('faqs.sections.store');
        Route::put('faq-sections/{section}', [Admin\FaqController::class, 'updateSection'])->name('faqs.sections.update');
        Route::put('faq-sections/{section}/move', [Admin\FaqController::class, 'moveSection'])->name('faqs.sections.move');
        Route::delete('faq-sections/{section}', [Admin\FaqController::class, 'destroySection'])->name('faqs.sections.destroy');
    });

    // Messaging — the ustaz-side shared inbox. `start` is declared before the
    // {conversation} wildcard so it is never captured as an id.
    Route::middleware('perm:messages.view')->group(function () {
        Route::get('messages', [Admin\MessageController::class, 'index'])->name('messages.index');
        Route::post('messages/start', [Admin\MessageController::class, 'start'])->name('messages.start');
        Route::get('messages/{conversation}', [Admin\MessageController::class, 'show'])->name('messages.show');
        Route::get('messages/{conversation}/poll', [Admin\MessageController::class, 'poll'])->name('messages.poll');
        Route::post('messages/{conversation}', [Admin\MessageController::class, 'store'])->name('messages.store')->middleware('throttle:60,1');
        Route::put('messages/{conversation}/{message}', [Admin\MessageController::class, 'update'])->name('messages.update')->middleware('throttle:60,1');
        Route::delete('messages/{conversation}/{message}', [Admin\MessageController::class, 'destroyMessage'])->name('messages.message.destroy')->middleware('throttle:60,1');
        Route::delete('messages/{conversation}', [Admin\MessageController::class, 'destroy'])->name('messages.destroy');
    });

    // Al-Quran page usage (time read / listened) — counters only, any admin may look.
    Route::get('quran-stats', [Admin\QuranStatsController::class, 'index'])->name('quran-stats.index');
    Route::get('stats', [Admin\SiteStatsController::class, 'index'])->name('stats.index');
    Route::get('games', [Admin\GameStatsController::class, 'index'])->middleware('feature:games')->name('games.index');

    // Daily amol tracker — read-only checklists plus a per-day comment.
    Route::middleware('perm:amol.view')->group(function () {
        Route::get('amol', [Admin\AmolController::class, 'index'])->name('amol.index');
        Route::get('amol/{student}', [Admin\AmolController::class, 'show'])->name('amol.show');
        Route::post('amol/{student}/note', [Admin\AmolController::class, 'saveNote'])->name('amol.note');
        Route::delete('amol/{student}/note', [Admin\AmolController::class, 'destroyNote'])->name('amol.note.destroy');
    });

    // Feedback forms (Google-Forms-style surveys). create is declared before the {feedbackForm} wildcard.
    Route::middleware('perm:feedback.manage')->group(function () {
        Route::get('feedback', [Admin\FeedbackController::class, 'index'])->name('feedback.index');
        Route::get('feedback/create', [Admin\FeedbackController::class, 'create'])->name('feedback.create');
        Route::post('feedback', [Admin\FeedbackController::class, 'store'])->name('feedback.store');
        Route::get('feedback/{feedbackForm}/edit', [Admin\FeedbackController::class, 'edit'])->name('feedback.edit');
        Route::put('feedback/{feedbackForm}', [Admin\FeedbackController::class, 'update'])->name('feedback.update');
        Route::put('feedback/{feedbackForm}/status', [Admin\FeedbackController::class, 'updateStatus'])->name('feedback.status');
        Route::delete('feedback/templates/{template}', [Admin\FeedbackController::class, 'destroyTemplate'])->name('feedback.templates.destroy');
        Route::post('feedback/{feedbackForm}/save-template', [Admin\FeedbackController::class, 'saveTemplate'])->name('feedback.save-template');
        Route::put('feedback/{feedbackForm}/slug', [Admin\FeedbackController::class, 'updateSlug'])->name('feedback.slug');
        Route::post('feedback/{feedbackForm}/regenerate-link', [Admin\FeedbackController::class, 'regenerateLink'])->name('feedback.regenerate-link');
        Route::post('feedback/{feedbackForm}/remind', [Admin\FeedbackController::class, 'remind'])->name('feedback.remind');
        Route::post('feedback/{feedbackForm}/duplicate', [Admin\FeedbackController::class, 'duplicate'])->name('feedback.duplicate');
        Route::delete('feedback/{feedbackForm}', [Admin\FeedbackController::class, 'destroy'])->name('feedback.destroy');
        Route::get('feedback/{feedbackForm}/results', [Admin\FeedbackController::class, 'results'])->name('feedback.results');
        Route::get('feedback/{feedbackForm}/export', [Admin\FeedbackController::class, 'export'])->name('feedback.export');
    });

    // Settings (general / zakat / calendar). Secrets are never editable here.
    Route::middleware('perm:settings.manage')->group(function () {
        Route::get('settings', [Admin\SettingController::class, 'edit'])->name('settings.edit');
        Route::put('settings/general', [Admin\SettingController::class, 'updateGeneral'])->name('settings.general');
        // Zakat control panel (owner 2026-12-20): prices, Nisab karat, selling %, the printed statement.
        Route::get('zakat', [Admin\ZakatSettingController::class, 'edit'])->name('zakat.edit');
        Route::put('zakat/prices', [Admin\ZakatSettingController::class, 'updatePrices'])->name('zakat.prices');
        Route::post('zakat/sync', [Admin\ZakatSettingController::class, 'sync'])->middleware('throttle:6,1')->name('zakat.sync');
        Route::put('zakat/print', [Admin\ZakatSettingController::class, 'updatePrint'])->name('zakat.print');
        Route::put('settings/calendar', [Admin\SettingController::class, 'updateCalendar'])->name('settings.calendar');
        Route::put('settings/about', [Admin\SettingController::class, 'updateAbout'])->name('settings.about');
    });

    // Audit
    Route::get('audit', [Admin\AuditController::class, 'index'])->name('audit.index')->middleware('perm:audit.view');

    // Site management: the super admin and, since 2026-12-28, the ustaz (Role::USTAZ). Ordinary admins do not hold these permissions.
    Route::middleware('perm:payments.setup')->group(function () {
        // Payment setup (owner 2026-12-21): where course fees are paid (Bangla QR merchant, bKash number, …).
        Route::get('payment-accounts', [Admin\PaymentAccountController::class, 'index'])->name('payment-accounts.index');
        Route::post('payment-accounts', [Admin\PaymentAccountController::class, 'store'])->name('payment-accounts.store');
        Route::put('payment-accounts/{paymentAccount}', [Admin\PaymentAccountController::class, 'update'])->name('payment-accounts.update');
        Route::delete('payment-accounts/{paymentAccount}', [Admin\PaymentAccountController::class, 'destroy'])->name('payment-accounts.destroy');
    });

    Route::middleware('perm:enrollments.correct')->group(function () {
        // A registration's payment details corrected, or a decision changed (rejected ↔ approved).
        Route::put('enrollment-requests/{enrollmentRequest}', [Admin\EnrollmentRequestController::class, 'correct'])->name('enrollment-requests.correct');
        Route::post('enrollment-requests/{enrollmentRequest}/decision', [Admin\EnrollmentRequestController::class, 'changeDecision'])->name('enrollment-requests.decision');
    });

    Route::middleware('perm:appearance.manage')->group(function () {
        // Appearance: the site's design and colour palette (presentation only — features never change).
        Route::get('appearance', [Admin\AppearanceController::class, 'edit'])->name('appearance.edit');
        Route::put('appearance', [Admin\AppearanceController::class, 'update'])->name('appearance.update');
    });

    Route::middleware('perm:features.manage')->group(function () {
        // Feature switches: turn each optional feature on/off site-wide (App\Support\Features).
        Route::get('features', [Admin\FeatureController::class, 'edit'])->name('features.edit');
        Route::put('features', [Admin\FeatureController::class, 'update'])->name('features.update');
    });

    Route::middleware('perm:audio_storage.manage')->group(function () {
        // Audio storage: the Cloudflare R2 bucket for lesson audio (secret stored encrypted) + usage dashboard.
        Route::get('audio-storage', [Admin\AudioStorageController::class, 'index'])->name('audio-storage.index');
        Route::put('audio-storage', [Admin\AudioStorageController::class, 'update'])->name('audio-storage.update');
        Route::post('audio-storage/test', [Admin\AudioStorageController::class, 'test'])->middleware('throttle:10,1')->name('audio-storage.test');
        Route::post('audio-storage/recount', [Admin\AudioStorageController::class, 'recount'])->middleware('throttle:10,1')->name('audio-storage.recount');
        Route::delete('audio-storage/files/{media}', [Admin\AudioStorageController::class, 'destroyFile'])->name('audio-storage.files.destroy');

        // Live audio: the Cloudflare Realtime app (secret stored encrypted), shown on the audio storage page.
        Route::get('live-audio', [Admin\LiveAudioSettingController::class, 'edit'])->name('live-audio.edit');
        Route::put('live-audio/recording', [Admin\LiveAudioSettingController::class, 'recording'])->name('live-audio.recording');
        Route::put('live-audio', [Admin\LiveAudioSettingController::class, 'update'])->middleware('throttle:20,1')->name('live-audio.update');
    });

    Route::middleware('perm:mail_templates.manage')->group(function () {
        // Mail templates (owner 2026-12-21): edit the wording of the registration mails, with a live preview.
        Route::get('mail-templates', [Admin\MailTemplateController::class, 'index'])->name('mail-templates.index');
        Route::put('mail-templates/{key}', [Admin\MailTemplateController::class, 'update'])->where('key', '[a-z_.]+')->name('mail-templates.update');
        Route::delete('mail-templates/{key}', [Admin\MailTemplateController::class, 'reset'])->where('key', '[a-z_.]+')->name('mail-templates.reset');
    });

    Route::middleware('perm:staff.manage')->group(function () {
        Route::get('staff', [Admin\StaffController::class, 'index'])->name('staff.index');
        Route::get('staff/create', [Admin\StaffController::class, 'create'])->name('staff.create');
        Route::post('staff', [Admin\StaffController::class, 'store'])->name('staff.store');
        Route::get('staff/{staff}/edit', [Admin\StaffController::class, 'edit'])->name('staff.edit');
        Route::put('staff/{staff}', [Admin\StaffController::class, 'update'])->name('staff.update');
        Route::put('staff/{staff}/status', [Admin\StaffController::class, 'updateStatus'])->name('staff.status');
        Route::post('staff/{staff}/reset-password', [Admin\StaffController::class, 'resetPassword'])->name('staff.reset-password');
    });

    // Super admin only, gated by role: rather than perm:, so it can never be handed out: what a role may do, permanent
    // deletion, email setup, developer settings and backups.
    Route::middleware('role:super_admin')->group(function () {
        // removing a quiz WITH its attempts and results — never delegable, like staff management
        Route::delete('quizzes/{quiz}/purge', [Admin\QuizController::class, 'purge'])->name('quizzes.purge');
        // deleting a student account for good (test/demo/mistaken accounts) — roll typed back
        Route::delete('students/{student}/purge', [Admin\StudentController::class, 'purge'])->name('students.purge');

        // Developer settings: code for the header / footer of the public and student pages (GTM, GA4, Meta Pixel …).
        Route::get('developer', [Admin\DeveloperSettingController::class, 'edit'])->name('developer.edit');
        Route::put('developer', [Admin\DeveloperSettingController::class, 'update'])->name('developer.update');
        Route::put('developer/quran-api', [Admin\QuranApiController::class, 'update'])->middleware('throttle:10,1')->name('developer.quran-api');

        // Database backups to R2 (list, back up now, download a decrypted copy).
        Route::get('backups', [Admin\BackupController::class, 'index'])->name('backups.index');
        Route::post('backups', [Admin\BackupController::class, 'store'])->middleware('throttle:5,10')->name('backups.store');
        Route::get('backups/download', [Admin\BackupController::class, 'download'])->middleware('throttle:10,10')->name('backups.download');

        // Email setup: SMTP server, sender, staff notice recipients (password stored encrypted).
        Route::get('mail-settings', [Admin\MailSettingController::class, 'edit'])->name('mail-settings.edit');
        Route::put('mail-settings', [Admin\MailSettingController::class, 'update'])->name('mail-settings.update');
        Route::post('mail-settings/test', [Admin\MailSettingController::class, 'test'])->middleware('throttle:10,10')->name('mail-settings.test');

        Route::get('roles', [Admin\RoleController::class, 'index'])->name('roles.index');
        Route::get('roles/create', [Admin\RoleController::class, 'create'])->name('roles.create');
        Route::post('roles', [Admin\RoleController::class, 'store'])->name('roles.store');
        Route::get('roles/{role}/edit', [Admin\RoleController::class, 'edit'])->name('roles.edit');
        Route::put('roles/{role}', [Admin\RoleController::class, 'update'])->name('roles.update');
        Route::delete('roles/{role}', [Admin\RoleController::class, 'destroy'])->name('roles.destroy');
    });
});

// An address that matches nothing still passes through the web middleware, so the 404 page knows who is signed in
// (their dashboard, not the homepage) and speaks their language. Pages only: anything else sent to an unknown address
// stays a plain 404. Keep this last.
Route::fallback(fn () => abort(404));
