<?php

namespace Tests\Feature;

use App\Mail\AccountMail;
use App\Models\Announcement;
use App\Models\AnnouncementRecipient;
use App\Models\Course;
use App\Models\User;
use App\Services\Announcements\AnnouncementService;
use App\Services\Monitoring\ErrorAlertService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Error alerts, announcements to students, and the statistics page (owner 2026-12-08). */
class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    // ── Error alerts ────────────────────────────────────────────────────────────

    public function test_an_error_is_mailed_once_per_hour_and_only_in_production(): void
    {
        Mail::fake();
        app(SettingService::class)->set(['admin_notify_emails' => 'staff@example.test']);
        $super = $this->makeSuperAdmin();
        $service = app(ErrorAlertService::class);
        $error = new \RuntimeException('boom');

        $service->report($error);   // testing environment: nothing
        Mail::assertNothingSent();

        $this->app['env'] = 'production';
        $service->report($error);
        $service->report($error);   // same error within the hour
        Mail::assertSent(AccountMail::class, 1);
        $this->assertSame(1, DB::table('app_notifications')->where('user_id', $super->id)->where('type', 'error_alert')->count());

        $service->report(new \LogicException('other'));   // a different error does alert
        Mail::assertSent(AccountMail::class, 2);
    }

    public function test_an_error_alert_names_the_route_pattern_never_a_secret_in_the_path(): void
    {
        $request = \Illuminate\Http\Request::create('/cron/super-secret-token-123');
        $request->setRouteResolver(fn () => app('router')->getRoutes()->match($request));

        $where = ErrorAlertService::pagePath($request);
        $this->assertSame('GET /cron/{token}', $where);
        $this->assertStringNotContainsString('super-secret-token-123', $where);
        $this->assertSame('console / scheduler', ErrorAlertService::pagePath(null));
    }

    public function test_the_health_check_reports_up(): void
    {
        $this->get('/up')->assertOk();
    }

    // ── Announcements ───────────────────────────────────────────────────────────

    public function test_an_announcement_reaches_every_active_student_by_bell_and_those_with_email_by_mail(): void
    {
        Mail::fake();
        $withMail = $this->makeStudent(['email' => 'a@example.test']);
        $noMail = $this->makeStudent(['email' => null]);
        $optedOut = $this->makeStudent(['email' => 'b@example.test', 'notify_by_email' => false]);
        $suspended = $this->makeStudent(['email' => 'c@example.test', 'status' => User::STATUS_SUSPENDED]);
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => 'ক্লাস বাতিল', 'body' => "আগামীকালের ক্লাস হবে না।\n\nপরের সপ্তাহে দেখা হবে।",
            'audience' => 'all', 'send_email' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $a = Announcement::query()->sole();
        $this->assertSame(3, $a->recipients_count);
        foreach ([$withMail, $noMail, $optedOut] as $s) {
            $this->assertSame(1, DB::table('app_notifications')->where('user_id', $s->id)->where('type', 'announcement')->count());
        }
        $this->assertSame(0, DB::table('app_notifications')->where('user_id', $suspended->id)->count());
        Mail::assertSent(AccountMail::class, fn ($m) => $m->hasTo('a@example.test'));
        Mail::assertSentCount(1);
        $this->assertSame(['pending' => 0, 'sent' => 1, 'failed' => 0], app(AnnouncementService::class)->emailCounts($a));

        // The student sees it; another student's id cannot be addressed (no id in the route).
        $this->actingAs($noMail)->get(route('student.announcements.index'))->assertOk()->assertSee('ক্লাস বাতিল')->assertSee('পরের সপ্তাহে দেখা হবে।');
        $this->actingAs($this->makeStudent())->get(route('student.announcements.index'))->assertOk()->assertDontSee('ক্লাস বাতিল');
    }

    public function test_a_course_announcement_reaches_only_that_courses_students_and_big_lists_are_batched(): void
    {
        Mail::fake();
        $course = Course::query()->create(['slug' => 'c1', 'title' => 'সীরাত', 'is_published' => true]);
        $enrolled = collect(range(1, 25))->map(fn () => $this->makeStudent(['email' => fake()->unique()->safeEmail()]));
        $course->students()->attach($enrolled->pluck('id'));
        $outside = $this->makeStudent(['email' => 'out@example.test']);

        $a = app(AnnouncementService::class)->send(['title' => 'কোর্স', 'body' => 'বার্তা', 'audience' => 'course', 'course_id' => $course->id, 'send_email' => true], $this->makeAdmin());

        $this->assertSame(25, $a->recipients_count);
        Mail::assertSentCount(AnnouncementService::FIRST_BATCH);   // the rest wait for the scheduler
        $this->artisan('announcements:send-emails')->assertSuccessful();
        Mail::assertSentCount(25);
        Mail::assertNotSent(AccountMail::class, fn ($m) => $m->hasTo('out@example.test'));
        $this->assertSame(0, AnnouncementRecipient::query()->where('email_status', 'pending')->count());
    }

    public function test_an_except_course_announcement_skips_students_already_registered_on_that_course(): void
    {
        Mail::fake();
        $course = Course::query()->create(['slug' => 'nur', 'title' => 'সূরা নূর', 'is_published' => true]);
        $other = Course::query()->create(['slug' => 'c2', 'title' => 'তাফসির', 'is_published' => true]);
        $enrolled = $this->makeStudent(['email' => 'enrolled@example.test']);
        $course->students()->attach($enrolled->id);
        $pending = $this->makeStudent(['email' => 'pending@example.test']);
        $waiting = $this->makeStudent(['email' => 'waiting@example.test']);
        $rejected = $this->makeStudent(['email' => 'rejected@example.test']);
        $onOther = $this->makeStudent(['email' => 'other@example.test']);
        $other->students()->attach($onOther->id);
        $nobody = $this->makeStudent(['email' => 'nobody@example.test']);
        $suspended = $this->makeStudent(['email' => 'off@example.test', 'status' => User::STATUS_SUSPENDED]);
        foreach ([[$pending, 'pending'], [$waiting, 'waitlisted'], [$rejected, 'rejected']] as [$s, $status]) {
            DB::table('course_enrollment_requests')->insert(['course_id' => $course->id, 'user_id' => $s->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
        }

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertOk()
            ->assertSee('কোর্সে রেজিস্ট্রেশন না করা সব শিক্ষার্থী')->assertSee('except_course_'.$course->id.'\\u0022:3', false);

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => 'সময় বাড়ানো হয়েছে', 'body' => 'দ্রুত রেজিস্ট্রেশন করুন।', 'audience' => 'except_course', 'course_id' => $course->id, 'send_email' => '1',
        ])->assertRedirect();

        $a = Announcement::query()->latest('id')->firstOrFail();
        $this->assertSame('except_course', $a->audience);
        $this->assertSame($course->id, $a->course_id);
        $this->assertEqualsCanonicalizing([$rejected->id, $onOther->id, $nobody->id], $a->recipients()->pluck('user_id')->all());
        foreach (['rejected', 'other', 'nobody'] as $m) {
            Mail::assertSent(AccountMail::class, fn ($mail) => $mail->hasTo($m.'@example.test'));
        }
        foreach (['enrolled', 'pending', 'waiting', 'off'] as $m) {
            Mail::assertNotSent(AccountMail::class, fn ($mail) => $mail->hasTo($m.'@example.test'));
        }
        $this->actingAs($admin)->get(route('admin.announcements.index'))->assertSee('সূরা নূর — রেজিস্ট্রেশন না করা শিক্ষার্থী');
        $this->actingAs($admin)->post(route('admin.announcements.store'), ['title' => 'x', 'body' => 'y', 'audience' => 'except_course'])
            ->assertSessionHasErrors('course_id');
    }

    public function test_students_cannot_send_announcements(): void
    {
        $this->actingAs($this->makeStudent())->post(route('admin.announcements.store'), ['title' => 'x', 'body' => 'y', 'audience' => 'all'])->assertForbidden();
    }

    // ── Statistics ──────────────────────────────────────────────────────────────

    public function test_the_statistics_page_counts_active_students_and_leaves_staff_out(): void
    {
        $student = $this->makeStudent();
        $admin = $this->makeAdmin();
        DB::table('quran_visitor_days')->insert([
            ['date' => now()->toDateString(), 'visitor' => str_repeat('a', 32), 'user_id' => $student->id, 'read_seconds' => 60, 'listen_seconds' => 0],
            ['date' => now()->toDateString(), 'visitor' => str_repeat('b', 32), 'user_id' => $admin->id, 'read_seconds' => 60, 'listen_seconds' => 0],
        ]);

        $this->actingAs($admin)->get(route('admin.stats.index', ['range' => '7']))->assertOk()
            ->assertViewHas('report', fn ($r) => $r['active_in_period'] === 1 && $r['months']->count() === 12)
            ->assertSee(__('site_stats.exam_participation'));
        $this->actingAs($student)->get(route('admin.stats.index'))->assertForbidden();
    }
}
