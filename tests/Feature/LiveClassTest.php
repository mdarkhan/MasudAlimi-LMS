<?php

namespace Tests\Feature;

use App\Mail\ExamNotification;
use App\Models\AppNotification;
use App\Models\Course;
use App\Models\LiveClass;
use App\Models\LiveClassDelivery;
use App\Models\User;
use App\Services\Live\LiveClassNotificationService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Live classes on Google Meet / Zoom / YouTube Live (owner 2026-12-23). */
class LiveClassTest extends TestCase
{
    use RefreshDatabase;

    private const MEET = 'https://meet.google.com/abc-defg-hij';

    private const YOUTUBE = 'https://www.youtube.com/live/dQw4w9WgXcQ?feature=share';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));   // a Saturday
        Mail::fake();
    }

    private function live(array $attributes = []): LiveClass
    {
        return LiveClass::query()->create($attributes + [
            'audience' => 'students', 'title' => 'সূরা নূর ক্লাস', 'url' => self::MEET,
            'starts_at' => '2027-01-02 20:00', 'ends_at' => '2027-01-02 21:00', 'send_email' => true,
        ])->fresh();
    }

    private function form(array $changes = []): array
    {
        return $changes + ['target' => 'students', 'title' => 'সূরা নূর ক্লাস', 'url' => self::MEET, 'starts_at' => '2027-01-02T20:00', 'duration' => 60, 'send_email' => 1];
    }

    private function runAt(string $time): array
    {
        $this->travelTo(CarbonImmutable::parse($time));

        return app(LiveClassNotificationService::class)->run();
    }

    public function test_the_state_follows_the_server_clock(): void
    {
        $class = $this->live();
        foreach (['19:49' => 'upcoming', '19:50' => 'open', '20:30' => 'open', '21:30' => 'open', '21:31' => 'ended'] as $time => $state) {
            $now = CarbonImmutable::parse("2027-01-02 {$time}");
            $this->assertSame($state, $class->stateAt($now), $time);
            $this->assertSame($state === 'open', LiveClass::query()->openAt($now)->exists(), $time);
            $this->assertSame($state !== 'ended', LiveClass::query()->current($now)->exists(), $time);
        }
    }

    public function test_staff_create_a_single_class_and_a_weekly_series(): void
    {
        $admin = $this->makeAdmin();
        $course = Course::factory()->create();
        $this->actingAs($admin)->post(route('admin.live-classes.store'), $this->form(['target' => 'course:'.$course->id]))
            ->assertRedirect(route('admin.live-classes.index'))->assertSessionHasNoErrors();
        $one = LiveClass::query()->sole();
        $this->assertSame(['course', $course->id, null, '2027-01-02 21:00'], [$one->audience, $one->course_id, $one->series_id, $one->ends_at->format('Y-m-d H:i')]);

        // Saturday and Tuesday until the 12th: 2, 5, 9, 12 January.
        $this->post(route('admin.live-classes.store'), $this->form(['repeat' => 1, 'repeat_days' => [6, 2], 'repeat_until' => '2027-01-12']))->assertSessionHasNoErrors();
        $series = LiveClass::query()->whereNotNull('series_id')->orderBy('starts_at')->get();
        $this->assertSame(['01-02 20:00', '01-05 20:00', '01-09 20:00', '01-12 20:00'], $series->map(fn ($c) => $c->starts_at->format('m-d H:i'))->all());
        $this->assertCount(1, $series->pluck('series_id')->unique());

        $this->post(route('admin.live-classes.store'), $this->form(['repeat' => 1, 'repeat_days' => [0, 1, 2, 3, 4, 5, 6], 'repeat_until' => '2027-06-01']))
            ->assertSessionHasErrors('repeat_until');
        $this->post(route('admin.live-classes.store'), $this->form(['repeat' => 1]))->assertSessionHasErrors(['repeat_days', 'repeat_until']);
        $this->assertSame(5, LiveClass::query()->count());
    }

    public function test_wrong_links_times_and_audiences_are_refused(): void
    {
        $this->actingAs($this->makeAdmin());
        foreach ([
            ['url' => 'http://meet.google.com/abc-defg-hij'], ['url' => 'javascript:alert(1)'], ['url' => 'https://meet.google.com/new'],
            ['url' => 'https://www.youtube.com/@channel'], ['url' => self::MEET, 'target' => 'public'],
        ] as $bad) {
            $this->post(route('admin.live-classes.store'), $this->form($bad))->assertSessionHasErrors('url');
        }
        $this->post(route('admin.live-classes.store'), $this->form(['starts_at' => '2027-01-02T10:00']))->assertSessionHasErrors('starts_at');
        $this->post(route('admin.live-classes.store'), $this->form(['target' => 'course:999']))->assertSessionHasErrors('target');
        $this->assertSame(0, LiveClass::query()->count());

        foreach ([['url' => ''], ['url' => 'https://us05web.zoom.us/j/123?pwd=x'], ['url' => self::YOUTUBE, 'target' => 'public']] as $good) {
            $this->post(route('admin.live-classes.store'), $this->form($good))->assertSessionHasNoErrors();
        }
        $this->assertSame([null, 'zoom', 'youtube'], LiveClass::query()->orderBy('id')->get()->map->provider()->all());
        $this->assertSame('other', LiveClass::providerOf('https://evilzoom.us/j/1'));
    }

    public function test_students_cannot_reach_the_staff_pages(): void
    {
        $class = $this->live();
        $this->actingAs($this->makeStudent());
        $this->get(route('admin.live-classes.index'))->assertForbidden();
        $this->post(route('admin.live-classes.store'), $this->form())->assertForbidden();
        $this->put(route('admin.live-classes.cancel', $class))->assertForbidden();
        $this->assertNull($class->fresh()->cancelled_at);
    }

    public function test_the_link_is_given_only_by_the_join_button_and_only_while_open(): void
    {
        $class = $this->live();
        $this->get(route('student.live.join', $class))->assertRedirect(route('login'));
        $this->actingAs($this->makeStudent());

        $pages = [route('student.live.index'), route('student.live.show', $class), route('student.dashboard')];
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertSee($class->title)->assertDontSee('abc-defg-hij');
        }
        $this->get(route('student.live.join', $class))->assertRedirect(route('student.live.show', $class));

        $this->travelTo(CarbonImmutable::parse('2027-01-02 19:50'));
        foreach ($pages as $page) {
            $this->get($page)->assertOk()->assertDontSee('abc-defg-hij');
        }
        $this->get(route('student.live.show', $class))->assertSee(route('student.live.join', $class));
        $this->get(route('student.live.join', $class))->assertRedirect(self::MEET);

        $class->update(['ended_at' => now()]);
        $this->get(route('student.live.join', $class))->assertRedirect(route('student.live.show', $class));
        $class->update(['ended_at' => null, 'cancelled_at' => now()]);
        $this->get(route('student.live.join', $class))->assertRedirect(route('student.live.show', $class));
    }

    public function test_a_course_class_is_only_for_those_who_may_take_the_course(): void
    {
        $course = Course::factory()->create(['registration' => 'open']);
        $in = $this->makeStudent();
        $in->enrolledCourses()->attach($course);
        $out = $this->makeStudent();
        $class = $this->live(['audience' => 'course', 'course_id' => $course->id, 'starts_at' => '2027-01-02 12:05']);

        $this->assertSame([$in->id], $class->audienceQuery()->pluck('id')->all());
        $this->actingAs($out)->get(route('student.live.index'))->assertOk()->assertDontSee($class->title);
        $this->get(route('student.live.show', $class))->assertNotFound();
        $this->get(route('student.live.join', $class))->assertNotFound();
        $this->actingAs($in)->get(route('student.live.join', $class))->assertRedirect(self::MEET);

        $course->update(['is_published' => false]);
        $this->get(route('student.live.join', $class))->assertNotFound();
        $this->assertSame(0, $class->fresh()->audienceQuery()->count());
    }

    public function test_the_audience_query_agrees_with_the_course_access_rule(): void
    {
        $plain = Course::factory()->create();
        $gated = Course::factory()->create(['registration' => 'closed']);
        $students = [
            $this->makeStudent(), $this->makeStudent(['course_access' => User::ACCESS_ENROLLMENT]),
            tap($this->makeStudent(['course_access' => User::ACCESS_ENROLLMENT]), fn ($s) => $s->enrolledCourses()->attach([$plain->id, $gated->id])),
        ];
        foreach ([$plain, $gated] as $course) {
            $class = $this->live(['audience' => 'course', 'course_id' => $course->id]);
            $told = $class->audienceQuery()->pluck('id');
            foreach ($students as $student) {
                $may = $student->canAccessCourse($course->id);
                $this->assertSame($may, $told->contains($student->id));
                $this->assertSame($may, LiveClass::query()->visibleTo($student)->whereKey($class->id)->exists());
            }
        }
    }

    public function test_a_public_class_plays_on_our_page_and_nothing_else_is_public(): void
    {
        $class = $this->live(['audience' => 'public', 'url' => self::YOUTUBE]);
        $this->get('/')->assertOk()->assertSee(route('live.show', $class));
        $this->get(route('live.show', $class))->assertOk()->assertDontSee('dQw4w9WgXcQ');
        $this->get(route('live.show', $this->live()))->assertNotFound();

        $this->travelTo(CarbonImmutable::parse('2027-01-02 20:10'));
        $this->get(route('live.show', $class))->assertOk()->assertSee('youtube-nocookie.com/embed/dQw4w9WgXcQ', false);
        // Over: the same video is the recording.
        $this->travelTo(CarbonImmutable::parse('2027-01-03 09:00'));
        $this->get(route('live.show', $class))->assertOk()->assertSee('embed/dQw4w9WgXcQ', false);
        $this->get('/')->assertDontSee(route('live.show', $class));
        $this->actingAs($this->makeStudent())->get(route('live.show', $class))->assertRedirect(route('student.live.show', $class));
        $this->get(route('student.live.index'))->assertSee($class->title);
    }

    public function test_each_reminder_goes_out_once_with_one_email(): void
    {
        $class = $this->live();
        $mail = $this->makeStudent(['email' => 'a@example.com', 'notify_by_email' => true]);
        $noMail = $this->makeStudent(['email' => 'b@example.com', 'notify_by_email' => false]);
        $this->makeStudent(['status' => User::STATUS_SUSPENDED]);

        $this->assertSame(['notified' => 0, 'emailed' => 0], $this->runAt('2027-01-02 19:29'));
        $this->assertSame(['notified' => 2, 'emailed' => 1], $this->runAt('2027-01-02 19:30'));
        $this->assertSame(['notified' => 0, 'emailed' => 0], $this->runAt('2027-01-02 19:31'));
        $this->assertSame(['notified' => 0, 'emailed' => 0], $this->runAt('2027-01-02 19:50'));   // once is enough
        $this->assertSame(['notified' => 0, 'emailed' => 0], $this->runAt('2027-01-02 19:51'));

        Mail::assertSent(ExamNotification::class, 1);
        Mail::assertSent(ExamNotification::class, fn ($m) => $m->hasTo('a@example.com') && ! str_contains($m->render(), 'abc-defg-hij'));
        foreach ([$mail, $noMail] as $student) {
            $row = AppNotification::query()->where('user_id', $student->id)->sole();
            $this->assertSame('কিছুক্ষণ পর লাইভ ক্লাস', $row->title);
            $this->assertStringNotContainsString('meet.google', $row->body.$row->url);
        }
        $this->actingAs($mail)->get(route('student.live.show', $class));
        $this->assertNotNull(AppNotification::query()->where('user_id', $mail->id)->sole()->read_at);
    }

    private function mailTimes(string $before, bool $start = false): void
    {
        app(SettingService::class)->set(['live_mail_before' => $before, 'live_mail_start' => $start]);
    }

    public function test_emails_go_at_each_time_set_by_staff_and_when_the_class_begins(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-30 12:00'));
        $class = $this->live();
        $student = $this->makeStudent(['email' => 'a@example.com', 'notify_by_email' => true]);
        $this->mailTimes('1440,60', true);

        $sent = [];
        foreach (['01-01 19:59', '01-01 20:00', '01-01 20:01', '01-02 18:59', '01-02 19:00', '01-02 19:01', '01-02 19:49', '01-02 19:50', '01-02 20:10'] as $time) {
            $sent[$time] = $this->runAt('2027-'.$time);
        }
        $this->assertSame(['01-01 20:00', '01-02 19:00', '01-02 19:50'], array_keys(array_filter($sent, fn ($r) => $r['emailed'] === 1)));
        $this->assertSame(['01-02 19:49'], array_keys(array_filter($sent, fn ($r) => $r['notified'] === 1)));   // the bell keeps its own times
        $this->assertSame([1440, 60, 0], $class->emails()->orderBy('id')->pluck('minutes_before')->all());
        $subjects = Mail::sent(ExamNotification::class)->map(fn ($m) => $m->mailSubject)->all();
        $this->assertSame(['লাইভ ক্লাস ১ দিন পর: সূরা নূর ক্লাস', 'লাইভ ক্লাস ১ ঘণ্টা পর: সূরা নূর ক্লাস', 'লাইভ ক্লাস শুরু হচ্ছে: সূরা নূর ক্লাস'], $subjects);

        // Moved: everything is sent again for the new time.
        $this->actingAs($this->makeAdmin())->put(route('admin.live-classes.update', $class), $this->form(['starts_at' => '2027-01-05T20:00']))->assertSessionHasNoErrors();
        $this->assertSame(0, $class->emails()->count());
        $this->assertSame(1, $this->runAt('2027-01-04 20:00')['emailed']);
    }

    public function test_a_class_made_late_sends_only_the_nearest_email(): void
    {
        $this->makeStudent(['email' => 'a@example.com', 'notify_by_email' => true]);
        $this->mailTimes('10080,1440,60');
        $class = $this->live(['starts_at' => '2027-01-05 20:00', 'ends_at' => '2027-01-05 21:00']);
        $this->assertSame(0, $this->runAt('2027-01-02 12:00')['emailed']);      // three days ahead: the week-before one is not sent late
        $this->assertSame(1, $this->runAt('2027-01-05 10:00')['emailed']);      // on the day it is
        $this->assertSame([1440], $class->emails()->pluck('minutes_before')->all());

        $this->mailTimes('120,60');
        $near = $this->live(['starts_at' => '2027-01-05 11:10', 'ends_at' => null]);
        $this->assertSame(0, $this->runAt('2027-01-05 10:00')['emailed']);      // the next one is ten minutes away
        $this->assertSame(1, $this->runAt('2027-01-05 10:10')['emailed']);
        $this->assertSame([60], $near->emails()->pluck('minutes_before')->all());
    }

    public function test_no_email_without_times_or_for_a_class_without_email(): void
    {
        $this->makeStudent(['email' => 'a@example.com', 'notify_by_email' => true]);
        $class = $this->live();
        $this->mailTimes('');
        $this->assertSame(['notified' => 1, 'emailed' => 0], $this->runAt('2027-01-02 19:30'));
        $class->update(['send_email' => false]);
        $this->mailTimes('60', true);
        $this->assertSame(['notified' => 0, 'emailed' => 0], $this->runAt('2027-01-02 19:55'));
        Mail::assertNothingSent();
    }

    public function test_staff_set_the_reminder_times(): void
    {
        $page = route('admin.live-classes.reminders');
        $this->actingAs($this->makeStudent())->get($page)->assertForbidden();
        $this->put(route('admin.live-classes.reminders.update'), [])->assertForbidden();

        $this->actingAs($this->makeAdmin())->get($page)->assertOk();
        $save = fn (array $rows, array $more = []) => $this->from($page)->put(route('admin.live-classes.reminders.update'), $more + ['before' => $rows]);
        $row = fn ($value, $unit) => ['value' => $value, 'unit' => $unit];
        foreach ([[$row(5, 'minute')], [$row(8, 'day')], [$row(60, 'minute'), $row(1, 'hour')]] as $bad) {
            $save($bad)->assertSessionHasErrors('before');
        }
        $save([$row('', 'day')])->assertSessionHasErrors('before.0.value');
        $save([$row(1, 'year')])->assertSessionHasErrors('before.0.unit');
        $save(array_map(fn ($n) => $row($n, 'hour'), range(1, 6)))->assertSessionHasErrors('before');

        $schedule = app(\App\Services\Live\LiveReminderSchedule::class);
        $this->assertSame([30], $schedule->before());                            // nothing saved by the refused ones
        $save([$row(90, 'minute'), $row(2, 'day')], ['at_start' => 1])->assertSessionHasNoErrors()->assertRedirect($page);
        $this->assertSame([2880, 90], $schedule->before());
        $this->assertSame('২ দিন আগে, ১ ঘণ্টা ৩০ মিনিট আগে, ক্লাস শুরু হলে', $schedule->summary());
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.live_reminders_updated']);
        $this->get(route('admin.live-classes.create'))->assertOk()->assertSee($schedule->summary());
        $save([])->assertSessionHasNoErrors();
        $this->assertNull($schedule->summary());
    }

    public function test_without_a_link_staff_are_told_and_students_wait(): void
    {
        $class = $this->live(['url' => null, 'send_email' => false]);
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $this->runAt('2027-01-02 19:20');
        $this->assertSame(0, AppNotification::query()->where('user_id', $admin->id)->count());
        $this->runAt('2027-01-02 19:30');
        $this->runAt('2027-01-02 19:31');
        $this->assertSame(1, AppNotification::query()->where('user_id', $admin->id)->count());

        $this->assertSame(0, $this->runAt('2027-01-02 19:55')['notified']);
        $this->actingAs($student)->get(route('student.live.show', $class))->assertOk()->assertSee(__('live.link_soon'))->assertSee(__('live.state_waiting'));
        $this->assertSame(0, app(\App\Services\Live\LiveClassService::class)->openCountFor($student));
        $this->get(route('student.dashboard'))->assertOk()->assertSee(__('live.state_waiting'));
        $class->update(['url' => self::MEET]);
        $this->assertSame(1, $this->runAt('2027-01-02 20:05')['notified']);
        Mail::assertNothingSent();
    }

    public function test_moving_a_class_tells_students_and_reminds_them_again(): void
    {
        $class = $this->live();
        $student = $this->makeStudent();
        $this->runAt('2027-01-02 19:30');
        $this->assertSame(1, LiveClassDelivery::query()->count());

        app()->setLocale('en');
        $this->actingAs($this->makeAdmin(['locale' => 'en']))->put(route('admin.live-classes.update', $class), $this->form(['starts_at' => '2027-01-03T20:00']))->assertSessionHasNoErrors();
        $row = AppNotification::query()->where('user_id', $student->id)->sole();
        $this->assertSame('লাইভ ক্লাসের সময় পরিবর্তন', $row->title);
        $this->assertMatchesRegularExpression('/৩ \S+ ২০২৭, ৮:০০/u', $row->body);   // Bengali even when staff work in English
        $this->assertSame(0, LiveClassDelivery::query()->count());
        $this->assertSame(1, $this->runAt('2027-01-03 19:30')['notified']);
    }

    public function test_changing_only_the_title_tells_nobody_and_repeats_no_reminder(): void
    {
        $class = $this->live(['starts_at' => '2027-01-02 20:00:38']);
        $this->makeStudent();
        $this->runAt('2027-01-02 19:31');
        $before = AppNotification::query()->sole()->toArray();
        $this->actingAs($this->makeAdmin())->put(route('admin.live-classes.update', $class), $this->form(['title' => 'নতুন নাম']))->assertSessionHasNoErrors();
        $this->assertSame('নতুন নাম', $class->fresh()->title);
        $this->assertSame($before, AppNotification::query()->sole()->toArray());
        $this->assertSame(0, $this->runAt('2027-01-02 19:32')['notified']);
    }

    public function test_a_change_can_cover_the_rest_of_the_series(): void
    {
        $this->actingAs($this->makeAdmin())->post(route('admin.live-classes.store'), $this->form(['repeat' => 1, 'repeat_days' => [6], 'repeat_until' => '2027-01-23']));
        [$first, $second, $third, $fourth] = LiveClass::query()->orderBy('starts_at')->get()->all();

        $this->put(route('admin.live-classes.update', $second), $this->form(['title' => 'নতুন নাম', 'starts_at' => '2027-01-10T21:00', 'duration' => 90, 'following' => 1]))->assertSessionHasNoErrors();
        $this->assertSame('সূরা নূর ক্লাস', $first->fresh()->title);
        $this->assertSame(['01-10 21:00', '01-16 21:00', '01-23 21:00'], collect([$second, $third, $fourth])->map(fn ($c) => $c->fresh()->starts_at->format('m-d H:i'))->all());
        $this->assertSame(['নতুন নাম', 90], [$fourth->fresh()->title, $fourth->fresh()->durationMinutes()]);

        $this->put(route('admin.live-classes.cancel', $third), ['following' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['upcoming', 'upcoming', 'cancelled', 'cancelled'], collect([$first, $second, $third, $fourth])->map(fn ($c) => $c->fresh()->stateAt())->all());
    }

    public function test_cancel_end_and_delete(): void
    {
        $student = $this->makeStudent();
        $class = $this->live();
        $this->actingAs($this->makeAdmin());
        $this->delete(route('admin.live-classes.destroy', $class))->assertSessionHasErrors('live_class');
        $this->put(route('admin.live-classes.end', $class))->assertSessionHasErrors('live_class');
        $this->put(route('admin.live-classes.cancel', $class))->assertSessionHasNoErrors();
        $this->assertSame('লাইভ ক্লাস বাতিল', AppNotification::query()->where('user_id', $student->id)->sole()->title);
        $this->put(route('admin.live-classes.cancel', $class))->assertSessionHasErrors('live_class');
        $this->assertSame(0, $this->runAt('2027-01-02 19:55')['notified']);
        $this->delete(route('admin.live-classes.destroy', $class))->assertSessionHasNoErrors();
        $this->assertSame(0, AppNotification::query()->count());

        $other = $this->live();
        $this->put(route('admin.live-classes.end', $other))->assertSessionHasNoErrors();
        $this->assertSame('ended', $other->fresh()->stateAt());
        // A finished class still takes its recording link without a new time.
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00'));
        $this->put(route('admin.live-classes.update', $other), $this->form(['url' => self::YOUTUBE]))->assertSessionHasNoErrors();
        $this->assertTrue($other->fresh()->hasRecording());
    }

    public function test_staff_pages_render_in_both_languages_and_designs_and_offer_the_last_link(): void
    {
        $course = Course::factory()->create();
        $this->live(['audience' => 'course', 'course_id' => $course->id, 'series_id' => '7f0e4bfc-0000-4000-8000-000000000001']);
        $this->live(['starts_at' => '2027-01-02 12:00', 'url' => null]);
        $this->live(['cancelled_at' => now()]);
        $student = $this->makeStudent();
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            foreach (['bn', 'en'] as $locale) {
                $admin = $this->makeAdmin(['locale' => $locale]);
                foreach ([route('admin.live-classes.index'), route('admin.live-classes.index', ['tab' => 'past']), route('admin.live-classes.create'), route('admin.live-classes.edit', LiveClass::query()->first())] as $url) {
                    $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('live.');
                }
                $this->actingAs($admin)->get(route('admin.live-classes.create'))->assertSee('abc-defg-hij');
                $student->forceFill(['locale' => $locale])->save();
                $this->actingAs($student)->get(route('student.live.index'))->assertOk()->assertDontSee('live.state');
            }
        }
    }

    public function test_an_open_class_comes_before_a_half_done_practice_on_the_dashboard(): void
    {
        $student = $this->makeStudent();
        $quiz = \App\Models\Quiz::factory()->create();
        \App\Models\QuizAttempt::query()->create(['user_id' => $student->id, 'quiz_id' => $quiz->id, 'kind' => 'practice', 'status' => 'in_progress',
            'attempt_no' => 1, 'started_at' => now(), 'total_marks_snapshot' => 10, 'counts_toward_cumulative' => false]);
        $class = $this->live();
        $kind = fn () => $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->viewData('focus')['kind'];
        $this->assertSame('resume', $kind());
        $this->travelTo(CarbonImmutable::parse('2027-01-02 19:55'));
        $this->live(['url' => null, 'starts_at' => '2027-01-02 19:50']);   // an earlier class without a link does not hide it
        $this->assertSame('live_open', $kind());
        $class->update(['url' => null]);
        $this->assertSame('resume', $kind());
    }

    /** Design review 2026-12-24: the same words for a class wherever it is shown. */
    public function test_a_class_is_described_alike_on_the_dashboard_and_in_the_list(): void
    {
        $student = $this->makeStudent();
        $class = $this->live();
        $shows = function (string $phase, string $action) use ($student, $class) {
            $class->refresh();
            $this->assertSame([$phase, __('live.'.$action)], [$class->phase(), $class->actionLabel()]);
            $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertSee(__('nav.live_classes').' — '.__('live.state_'.$phase))->assertSee(__('live.'.$action));
            $this->get(route('student.live.index'))->assertOk()->assertSee(__('live.state_'.$phase))->assertSee(__('live.'.$action));
        };
        $shows('upcoming', 'details');
        $this->travelTo(CarbonImmutable::parse('2027-01-02 19:55'));
        $shows('open', 'join');
        $this->travelTo(CarbonImmutable::parse('2027-01-02 20:05'));
        $shows('live', 'join');
        $class->update(['url' => self::YOUTUBE]);
        $shows('live', 'watch');
        $class->update(['url' => null]);
        $shows('waiting', 'details');

        // Our own audio is open but silent until the ustaz is on air: never "you can join".
        $class->update(['mode' => 'audio']);
        $shows('ustaz', 'join');
        $this->get(route('student.live.show', $class))->assertOk()->assertDontSee(__('live.state_open'));
        $class->forceFill(['broadcast_session' => 'session-1', 'broadcast_seen_at' => now()])->save();
        $shows('live', 'listen');
    }

    public function test_staff_see_one_button_per_class_and_the_rest_in_the_menu(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-02 20:05'));
        $class = $this->live(['series_id' => '7f0e4bfc-0000-4000-8000-000000000001']);
        $html = $this->actingAs($this->makeAdmin())->get(route('admin.live-classes.index'))->assertOk()->getContent();
        // The row is drawn twice: for wide screens and, under the title, for phones.
        $this->assertSame(2, substr_count($html, 'class="row-action'));
        $this->assertSame(2, substr_count($html, 'x-data="popMenu"'));
        foreach (['live.end', 'live.cancel', 'live.cancel_all', 'ui.edit'] as $label) {
            $this->assertMatchesRegularExpression('/role="menuitem">.*?<\/svg>\s*'.preg_quote(__($label), '/').'</s', $html, $label);
        }

        $class->update(['cancelled_at' => now()]);
        $html = $this->get(route('admin.live-classes.index', ['tab' => 'past']))->assertOk()->assertSee(__('live.delete'))->getContent();
        $this->assertSame(0, substr_count($html, 'x-data="popMenu"'));
    }

    public function test_the_switch_turns_everything_off(): void
    {
        $class = $this->live(['audience' => 'public', 'url' => self::YOUTUBE]);
        app(SettingService::class)->set(['feature_live_classes' => false]);
        $this->get(route('live.show', $class))->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('/live/');
        $this->actingAs($this->makeStudent())->get(route('student.live.index'))->assertNotFound();
        $this->get(route('student.dashboard'))->assertOk()->assertDontSee($class->title);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 19:30'));
        $this->artisan('live:notify')->assertSuccessful();
        $this->assertSame(0, AppNotification::query()->count());
    }

    /** Owner 2026-12-29: a course whose first class is a coming live one must not look empty. */
    public function test_a_courses_pages_show_its_coming_live_class(): void
    {
        $course = Course::factory()->create(['is_published' => true, 'is_free' => false, 'registration' => 'open']);
        $other = Course::factory()->create(['is_published' => true]);
        $class = $this->live(['audience' => 'course', 'course_id' => $course->id, 'title' => 'প্রথম লাইভ', 'mode' => 'audio', 'url' => null]);
        $this->live(['audience' => 'course', 'course_id' => $other->id, 'title' => 'অন্য কোর্সের লাইভ']);
        $in = $this->makeStudent();
        $in->enrolledCourses()->attach($course);
        $link = route('student.live.show', $class);
        $list = route('student.courses.index', ['course' => $course->slug]);
        $page = route('courses.show', $course);

        foreach ([$list, $page] as $url) {
            $this->actingAs($in)->get($url)->assertOk()->assertSee('প্রথম লাইভ')->assertSee($link, false)
                ->assertDontSee('অন্য কোর্সের লাইভ')->assertDontSee(__('registration.no_lessons_yet'));
        }
        $this->travelTo(CarbonImmutable::parse('2027-01-02 19:55'));
        $this->get($list)->assertOk()->assertSee(__('live.join'));

        // Not on the course: its page says a live class is coming, without a way in; the list never names it.
        $out = $this->makeStudent();
        $this->actingAs($out)->get($page)->assertOk()->assertSee('প্রথম লাইভ')->assertDontSee($link, false)->assertSee('#join', false);
        $this->get(route('student.courses.index'))->assertOk()->assertDontSee('প্রথম লাইভ');
        auth()->logout();
        $this->get($page)->assertOk()->assertSee('প্রথম লাইভ')->assertDontSee($link, false);

        // A meeting link never reaches the page; over, or the switch off, and it is gone.
        $class->update(['mode' => 'link', 'url' => self::MEET]);
        $this->actingAs($in)->get($list)->assertOk()->assertSee(route('student.live.join', $class), false)->assertDontSee(self::MEET, false);
        $class->update(['ended_at' => now()]);
        $this->get($list)->assertOk()->assertDontSee('প্রথম লাইভ')->assertSee(__('registration.no_lessons_yet'));
    }

    public function test_the_ustaz_may_start_before_the_set_time(): void
    {
        app(SettingService::class)->set(['rtc_app_id' => str_repeat('a', 32), 'rtc_app_secret' => str_repeat('b', 64)]);
        $course = Course::factory()->create();
        $lesson = \App\Models\Lesson::factory()->create(['course_id' => $course->id, 'held_on' => '2027-01-03']);
        $class = $this->live(['mode' => 'audio', 'url' => null, 'lesson_id' => $lesson->id, 'course_id' => $course->id, 'starts_at' => '2027-01-03 20:00', 'ends_at' => '2027-01-03 21:00', 'send_email' => false]);
        $student = $this->makeStudent();
        $this->actingAs($student)->put(route('admin.live-classes.start-now', $class))->assertForbidden();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee(__('live.start_now'));
        $this->put(route('admin.live-classes.start-now', $class))->assertRedirect(route('admin.live-classes.studio', $class))->assertSessionHas('go_live');
        $class->refresh();
        $this->assertSame(['2027-01-02 12:00', 60, 'open'], [$class->starts_at->format('Y-m-d H:i'), $class->durationMinutes(), $class->stateAt()]);
        $this->assertSame('2027-01-02', $lesson->fresh()->held_on->format('Y-m-d'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'live_class.started_early']);
        $this->put(route('admin.live-classes.start-now', $class))->assertSessionHasErrors('live_class');

        // A link class: students hear of it at once, and only once.
        $meet = $this->live(['starts_at' => '2027-01-02 12:20', 'ends_at' => null, 'send_email' => false]);
        $this->assertSame(1, $this->runAt('2027-01-02 12:01')['notified']);
        $this->put(route('admin.live-classes.start-now', $meet))->assertSessionHas('success');
        $this->assertSame(1, $this->runAt('2027-01-02 12:02')['notified']);
        $this->assertSame(0, $this->runAt('2027-01-02 12:10')['notified']);
        $this->assertSame('লাইভ ক্লাস শুরু হচ্ছে', AppNotification::query()->where('user_id', $student->id)->where('subject_id', $meet->id)->sole()->title);
    }
}
