<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonPresence;
use App\Models\LiveClass;
use App\Models\MediaProgress;
use App\Models\User;
use App\Services\Attendance\PresenceService;
use App\Services\Progress\LessonProgressService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Course হাজিরা (owner 2027-01-01): what counts as heard, the window, the live call, corrections, completion, and who sees what. */
class CoursePresenceTest extends TestCase
{
    use RefreshDatabase;

    private Course $course;

    private Lesson $lesson;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00'));
        $this->course = Course::factory()->create();
        $this->course->forceFill(['presence_on' => true, 'presence_percent' => 80, 'presence_hours' => 168, 'presence_from' => '2027-01-01'])->save();
        $this->lesson = $this->audioLesson();
        $this->student = $this->enrol();
    }

    private function audioLesson(array $attributes = []): Lesson
    {
        return Lesson::factory()->create($attributes + [
            'course_id' => $this->course->id, 'media_provider' => 'external', 'media_url' => 'https://cdn.example.com/class.mp3', 'held_on' => '2027-01-02',
        ]);
    }

    private function enrol(string $attendance = 'online', array $attributes = []): User
    {
        $student = $this->makeStudent($attributes);
        $this->course->students()->attach($student->id, ['enrolled_at' => '2026-12-01 00:00:00', 'attendance' => $attendance]);

        return $student;
    }

    private function listen(array $segments, float $duration = 600, ?Lesson $lesson = null): array
    {
        return $this->actingAs($this->student)->postJson(route('student.lessons.listen', $lesson ?? $this->lesson), [
            'kind' => 'audio', 'duration' => $duration, 'segments' => $segments,
        ])->assertOk()->json();
    }

    /** Plays $seconds of the class from the start, reporting every 15 s like the page does. */
    private function play(int $seconds, ?Lesson $lesson = null): array
    {
        $json = [];
        for ($at = 0; $at < $seconds; $at += 15) {
            $json = $this->listen([[$at, min($seconds, $at + 15)]], 600, $lesson);
            $this->travel(15)->seconds();
        }

        return $json;
    }

    private function state(?Lesson $lesson = null): array
    {
        return app(PresenceService::class)->forLesson(($lesson ?? $this->lesson)->fresh(), $this->student);
    }

    public function test_a_report_cannot_claim_more_than_the_clock_allows(): void
    {
        $this->listen([[0, 600]]);
        $row = MediaProgress::query()->sole();
        $this->assertSame(40, $row->heard_seconds);   // a first report is worth at most 40 s
        $this->assertSame(600, $row->duration_seconds);
    }

    public function test_the_same_part_played_twice_counts_once(): void
    {
        $this->listen([[0, 15]]);
        $this->travel(15)->seconds();
        $this->listen([[0, 15]]);
        $row = MediaProgress::query()->sole();
        $this->assertSame(15, $row->heard_seconds);
        $this->assertSame(30, $row->played_seconds);
        $this->assertSame(1, $row->sessions);
    }

    public function test_listening_in_time_makes_the_student_present_and_ticks_the_class_done(): void
    {
        $json = $this->play(555);   // 92.5 %
        $this->assertTrue($json['done']);
        $this->assertSame('present', $json['status']);
        $state = $this->state();
        $this->assertSame(['present', 'online', 'auto'], [$state['status'], $state['mode'], $state['source']]);
        $this->assertTrue(app(LessonProgressService::class)->isCompleted($this->student, $this->lesson));
    }

    public function test_listening_after_the_window_still_completes_the_class_but_is_not_presence(): void
    {
        $this->course->forceFill(['presence_hours' => 24])->save();
        $this->travelTo(CarbonImmutable::parse('2027-01-03 09:00'));
        $this->play(600);
        $state = $this->state();
        $this->assertSame('absent', $state['status']);
        $this->assertSame(100, $state['heard']);
        $this->assertSame(0, $state['percent']);
        $this->assertTrue(app(LessonProgressService::class)->isCompleted($this->student, $this->lesson));
    }

    public function test_the_window_runs_in_hours_from_the_live_class_start(): void
    {
        $this->course->forceFill(['presence_hours' => 3])->save();
        LiveClass::query()->create([
            'lesson_id' => $this->lesson->id, 'course_id' => $this->course->id, 'audience' => 'students', 'title' => 'লাইভ', 'mode' => 'audio',
            'starts_at' => '2027-01-02 20:00', 'ends_at' => '2027-01-02 21:00', 'send_email' => false,
        ]);
        $service = app(PresenceService::class);
        $lesson = $this->lesson->fresh();
        $this->assertSame('2027-01-02 20:00', $service->opensAt($lesson)->format('Y-m-d H:i'));
        $this->assertSame('2027-01-02 23:00', $service->deadline($this->course, $lesson)->format('Y-m-d H:i'));
        $this->assertSame('৩ ঘণ্টা', PresenceService::windowLabel(3));
        $this->assertSame('৭ দিন', PresenceService::windowLabel(168));
    }

    public function test_a_live_class_with_a_call_counts_only_for_those_who_answered(): void
    {
        $this->course->forceFill(['presence_live_call' => true])->save();
        $class = LiveClass::query()->create([
            'lesson_id' => $this->lesson->id, 'course_id' => $this->course->id, 'audience' => 'students', 'title' => 'লাইভ', 'mode' => 'audio',
            'starts_at' => '2027-01-02 09:30', 'ends_at' => '2027-01-02 11:00', 'send_email' => false,
        ]);
        $class->forceFill(['broadcast_session' => 'ustaz', 'broadcast_seen_at' => now(), 'aired_seconds' => 1800])->save();
        $other = $this->enrol();
        foreach ([$this->student, $other] as $s) {
            MediaProgress::query()->create(['user_id' => $s->id, 'lesson_id' => $this->lesson->id, 'kind' => 'live',
                'duration_seconds' => 1800, 'heard_seconds' => 1800, 'in_time_seconds' => 1800]);
        }
        $this->assertSame('present', $this->state()['status']);   // no call yet: being there is enough

        $this->actingAs($this->makeAdmin())->postJson(route('admin.live-classes.presence-call', $class))->assertOk();
        $this->assertSame(1, AuditLog::query()->where('action', 'live_class.presence_call')->count());
        $this->actingAs($this->student)->putJson(route('student.live.presence', $class))->assertOk()->assertJson(['answered' => true]);

        $this->assertSame('present', $this->state()['status']);
        $this->student = $other;
        $this->assertSame('pending', $this->state()['status']);

        $this->travel(4)->minutes();   // the call is over
        $this->actingAs($other)->putJson(route('student.live.presence', $class))->assertStatus(409);
    }

    public function test_a_correction_is_logged_with_its_reason_and_the_student_sees_the_reason(): void
    {
        $admin = $this->makeAdmin();
        $url = route('admin.courses.presence.mark', [$this->course, $this->lesson, $this->student]);
        $this->actingAs($admin)->putJson($url, ['status' => 'absent'])->assertOk();
        $this->assertSame(0, AuditLog::query()->where('action', 'lesson.presence_corrected')->count());   // a first mark is on the row

        $this->actingAs($admin)->put($url, ['status' => 'present', 'mode' => 'offline', 'note' => 'দেরিতে এসেছিল'])->assertRedirect();
        $log = AuditLog::query()->where('action', 'lesson.presence_corrected')->sole();
        $this->assertSame('absent', $log->before['status']);
        $this->assertSame('দেরিতে এসেছিল', $log->after['note']);
        $this->assertSame('present', LessonPresence::query()->sole()->status);
        $this->assertTrue(app(LessonProgressService::class)->isCompleted($this->student, $this->lesson));

        $this->actingAs($this->student)->get(route('student.presence.show', $this->course->slug))->assertOk()->assertSee('দেরিতে এসেছিল');
    }

    public function test_settings_take_the_window_in_days_or_hours(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->put(route('admin.courses.presence.settings', $this->course), [
            'presence_on' => '1', 'presence_public' => '1', 'presence_percent' => 70, 'presence_window' => 2, 'presence_unit' => 'days',
            'presence_from' => '2027-01-01',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(48, $this->course->fresh()->presence_hours);
        $this->actingAs($admin)->put(route('admin.courses.presence.settings', $this->course), [
            'presence_on' => '1', 'presence_percent' => 70, 'presence_window' => 6, 'presence_unit' => 'hours', 'presence_from' => '2027-01-01',
        ])->assertSessionHasNoErrors();
        $this->assertSame(6, $this->course->fresh()->presence_hours);
        $this->assertFalse($this->course->fresh()->presence_public);
        $this->assertSame(2, AuditLog::query()->where('action', 'course.presence_settings')->count());
    }

    public function test_a_class_the_site_cannot_measure_takes_the_button_only_inside_the_window(): void
    {
        $this->course->forceFill(['presence_hours' => 24])->save();
        $drive = Lesson::factory()->create(['course_id' => $this->course->id, 'held_on' => '2027-01-02']);
        $old = Lesson::factory()->create(['course_id' => $this->course->id, 'held_on' => '2027-01-01']);
        $old->forceFill(['published_at' => '2027-01-01 09:00'])->save();

        $this->actingAs($this->student)->post(route('student.lessons.presence', $old))->assertSessionHas('error');
        $this->actingAs($this->student)->post(route('student.lessons.presence', $drive))->assertSessionHas('success');
        $this->assertSame(['present', 'self'], [$this->state($drive)['status'], $this->state($drive)['source']]);
        $this->assertSame('absent', $this->state($old)['status']);
    }

    public function test_everyone_sees_the_board_only_when_the_course_shows_it(): void
    {
        $this->enrol('online', ['name' => 'হাবিবা সুলতানা']);
        $page = route('student.presence.show', $this->course->slug);
        $this->actingAs($this->student)->get($page)->assertOk()->assertDontSee('হাবিবা সুলতানা')->assertDontSee(__('presence.everyone_title'));
        $this->course->forceFill(['presence_public' => true])->save();
        $this->actingAs($this->student)->get($page)->assertOk()->assertSee('হাবিবা সুলতানা')->assertSee(__('presence.everyone_title'));
    }

    public function test_the_pages_render_and_the_sheet_downloads(): void
    {
        $this->play(120);
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.courses.presence.index', $this->course))->assertOk()->assertSee($this->student->display_name);
        $this->actingAs($admin)->get(route('admin.courses.presence.lesson', [$this->course, $this->lesson]))->assertOk();
        $this->actingAs($admin)->get(route('admin.courses.presence.student', [$this->course, $this->student]))->assertOk()->assertSee(__('presence.correct'));
        $csv = $this->actingAs($admin)->get(route('admin.courses.presence.export', $this->course))->assertOk()->streamedContent();
        $this->assertStringContainsString((string) $this->student->roll, $csv);

        $this->actingAs($this->student)->get(route('student.courses.show', $this->lesson->slug))->assertOk()
            ->assertSee(__('presence.title'))->assertViewHas('listenUrl', route('student.lessons.listen', $this->lesson));
        $this->actingAs($this->student)->get(route('student.presence.index'))->assertRedirect(route('student.presence.show', $this->course->slug));
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee(__('presence.pending_title'));
    }

    public function test_switched_off_it_is_gone(): void
    {
        app(SettingService::class)->set(['feature_presence' => false]);
        $this->actingAs($this->makeAdmin())->get(route('admin.courses.presence.index', $this->course))->assertNotFound();
        $this->actingAs($this->student)->postJson(route('student.lessons.listen', $this->lesson), ['kind' => 'audio', 'segments' => []])->assertNotFound();
        $this->actingAs($this->student)->get(route('student.courses.show', $this->lesson->slug))->assertOk()
            ->assertViewHas('listenUrl', null)->assertViewHas('presence', null);
    }

    private function cellOf(User $student, ?Lesson $lesson = null): array
    {
        $this->actingAs($student);

        return app(PresenceService::class)->forLesson(($lesson ?? $this->lesson)->fresh(), $student);
    }

    public function test_it_is_on_from_the_start_and_one_class_can_be_switched_off(): void
    {
        $course = Course::factory()->create()->fresh();
        $this->assertSame([true, '2027-01-02'], [$course->presence_on, $course->presence_from->format('Y-m-d')]);
        $this->assertTrue($this->lesson->fresh()->presence_on);

        $admin = $this->makeAdmin();
        $form = ['course_id' => $this->course->id, 'title' => 'নতুন', 'held_on' => '2027-01-02', 'is_published' => 1, 'media_provider' => 'none'];
        $this->actingAs($admin)->get(route('admin.lessons.create'))->assertOk()->assertSee(__('presence.class_on'));
        $this->post(route('admin.lessons.store'), $form)->assertSessionHasNoErrors();
        $this->post(route('admin.lessons.store'), ['title' => 'বাদ', 'presence_on' => 0] + $form)->assertSessionHasNoErrors();
        $this->assertTrue(Lesson::query()->where('title', 'নতুন')->sole()->presence_on);
        $off = Lesson::query()->where('title', 'বাদ')->sole();
        $this->assertFalse($off->presence_on);
        $this->assertNull(app(PresenceService::class)->forLesson($off, $this->student));
        $this->assertNotContains($off->id, app(PresenceService::class)->countedLessons($this->course->fresh())->pluck('id')->all());
    }

    public function test_the_roll_is_saved_in_one_go_and_a_second_look_can_take_it_back(): void
    {
        $admin = $this->makeAdmin();
        $offline = $this->enrol('offline');
        $late = $this->makeStudent();
        $this->course->students()->attach($late->id, ['enrolled_at' => '2027-01-09 00:00:00']);
        $stranger = $this->makeStudent();
        $url = route('admin.courses.presence.roll', [$this->course, $this->lesson]);

        $this->actingAs($this->student)->putJson($url, ['marks' => [$offline->id => ['status' => 'present']]])->assertForbidden();
        $this->actingAs($admin)->putJson($url, ['marks' => [$offline->id => ['status' => 'here']]])->assertStatus(422);
        $this->putJson($url, ['marks' => [
            $offline->id => ['status' => 'present', 'mode' => 'offline'], $this->student->id => ['status' => 'absent'],
            $late->id => ['status' => 'present'], $stranger->id => ['status' => 'present'],
        ]])->assertOk()->assertJson(['saved' => 2]);
        $this->assertSame(['present', 'offline', 'staff'], [$this->cellOf($offline)['status'], $this->cellOf($offline)['mode'], $this->cellOf($offline)['source']]);
        $this->assertSame(2, \App\Models\LessonPresence::query()->count());
        $done = fn () => app(\App\Services\Progress\LessonProgressService::class)->isCompleted($offline, $this->lesson);
        $this->assertTrue($done());

        // Marked by mistake: the tick it made goes with it.
        $this->actingAs($admin)->putJson($url, ['marks' => [$offline->id => ['status' => 'absent']]])->assertOk();
        $this->assertFalse($done());
        $this->putJson($url, ['marks' => [$offline->id => ['status' => null]]])->assertOk();
        $this->assertSame('pending', $this->cellOf($offline)['status']);
    }

    public function test_absent_from_the_room_can_be_made_up_online_unless_staff_knew(): void
    {
        $admin = $this->makeAdmin();
        $roll = fn () => $this->actingAs($admin)->putJson(route('admin.courses.presence.roll', [$this->course, $this->lesson]), ['marks' => [$this->student->id => ['status' => 'absent']]])->assertOk();
        $roll();
        $this->assertTrue($this->state()['can_make_up']);
        $this->play(510);
        $this->assertSame(['present', 'online', 'auto'], [$this->state()['status'], $this->state()['mode'], $this->state()['source']]);

        $roll();   // now they say so although the page showed "present"
        $this->assertSame(['absent', false], [$this->state()['status'], $this->state()['can_make_up']]);
    }

    public function test_a_class_published_late_gives_its_whole_window_and_a_cancelled_live_class_does_not_count(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-01-20 15:00'));
        $late = $this->audioLesson(['held_on' => '2027-01-03']);
        $this->assertSame('pending', $this->state($late)['status']);
        $this->assertSame('2027-01-27 15:00', $this->state($late)['deadline']->format('Y-m-d H:i'));

        $lesson = Lesson::factory()->create(['course_id' => $this->course->id, 'held_on' => '2027-01-20', 'media_provider' => 'none', 'media_url' => null]);
        $live = LiveClass::query()->create(['title' => 'x', 'audience' => 'course', 'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'mode' => 'audio', 'starts_at' => '2027-01-20 20:00']);
        $this->assertNotNull(app(PresenceService::class)->forLesson($lesson->fresh(), $this->student));
        $live->forceFill(['cancelled_at' => now()])->save();
        $this->assertNull(app(PresenceService::class)->forLesson($lesson->fresh(), $this->student));
    }

    public function test_a_youtube_class_held_live_can_be_reported_afterwards(): void
    {
        $lesson = Lesson::factory()->create(['course_id' => $this->course->id, 'held_on' => '2027-01-02', 'media_provider' => 'none', 'media_url' => null]);
        LiveClass::query()->create(['title' => 'x', 'audience' => 'course', 'course_id' => $this->course->id, 'lesson_id' => $lesson->id, 'mode' => 'link',
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'starts_at' => '2027-01-02 06:00', 'ends_at' => '2027-01-02 07:00', 'ended_at' => '2027-01-02 07:00']);
        $this->actingAs($this->student)->postJson(route('student.lessons.listen', $lesson), ['kind' => 'video', 'duration' => 600, 'segments' => [[0, 15]]])->assertOk();
    }

    public function test_everything_is_in_reach_from_the_menu_the_dashboard_and_the_student_page(): void
    {
        $this->play(60);
        $student = $this->student;
        $teacher = $this->makeAdmin();
        foreach ([$this->lesson, $this->audioLesson()] as $missed) {   // two classes missed: falling behind
            app(PresenceService::class)->mark($missed, $student, 'absent', null, $teacher);
        }
        foreach (['glass', 'manuscript'] as $design) {
            app(\App\Services\Settings\SettingService::class)->set(['ui_design' => $design]);
            foreach (['bn', 'en'] as $locale) {
                $admin = $this->makeAdmin(['locale' => $locale]);
                $this->actingAs($admin)->get(route('admin.presence.index'))->assertOk()->assertSee($this->course->title)->assertSee($student->name)->assertDontSee('presence.');
                $this->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.presence.index'))->assertSee(__('presence.behind_title'))->assertSee(route('admin.courses.presence.student', [$this->course, $student]));
                $this->get(route('admin.students.show', $student))->assertOk()->assertSee(route('admin.courses.presence.student', [$this->course, $student]));
                $this->get(route('admin.courses.presence.index', [$this->course, 'view' => 'classes']))->assertOk()->assertSee($this->lesson->title)->assertDontSee('presence.view');
                $this->get(route('admin.courses.presence.lesson', [$this->course, $this->lesson]))->assertOk()->assertSee(__('presence.roll_save'));
            }
        }
        $this->actingAs($student)->get(route('admin.presence.index'))->assertForbidden();
    }

    public function test_online_students_are_reminded_once_before_it_closes(): void
    {
        $this->enrol('offline');
        $heard = $this->enrol('online');
        app(PresenceService::class)->mark($this->lesson, $heard, 'present', 'online', $this->makeAdmin());
        $run = function (string $at) {
            $this->travelTo(CarbonImmutable::parse($at));

            return app(\App\Services\Attendance\PresenceReminderService::class)->run();
        };
        $this->assertSame(0, $run('2027-01-07 12:00'));
        $this->assertSame(0, $run('2027-01-08 03:00'));   // never at night
        $this->assertSame(1, $run('2027-01-08 09:00'));
        $this->assertSame(0, $run('2027-01-08 10:00'));
        $row = \App\Models\AppNotification::query()->where('user_id', $this->student->id)->sole();
        $this->assertStringContainsString('১১:৫৯', $row->body);
    }

    public function test_a_new_class_rings_once_for_its_students_without_an_email(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $run = fn () => app(\App\Services\Courses\LessonNoticeService::class)->run();
        $outsider = $this->makeStudent();
        $this->assertSame(0, $run());                       // the ustaz may still be adding classes
        $this->travel(6)->minutes();
        $this->assertSame(1, $run());
        $this->assertSame(0, $run());
        $this->lesson->update(['is_published' => false]);
        $this->lesson->update(['is_published' => true]);
        $this->travel(6)->minutes();
        $this->assertSame(0, $run());                       // published again: not news

        $this->audioLesson();
        $this->audioLesson();
        Lesson::factory()->create(['course_id' => $this->course->id, 'is_published' => false]);
        $coming = Lesson::factory()->create(['course_id' => $this->course->id]);
        LiveClass::query()->create(['title' => 'x', 'audience' => 'course', 'course_id' => $this->course->id, 'lesson_id' => $coming->id, 'mode' => 'audio', 'starts_at' => '2027-01-05 20:00']);
        $this->travel(6)->minutes();
        $this->assertSame(1, $run());                       // two classes, one notification; the live one has its own reminder
        $rows = \App\Models\AppNotification::query()->orderBy('id')->get();
        $this->assertSame([$this->student->id, $this->student->id], $rows->pluck('user_id')->all());
        $this->assertSame(['নতুন ক্লাস', '২টি নতুন ক্লাস'], $rows->pluck('title')->all());
        \Illuminate\Support\Facades\Mail::assertNothingSent();
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $outsider->id]);
    }

    public function test_the_menu_shows_before_any_class_counts_and_for_a_student_without_a_course(): void
    {
        $this->lesson->update(['held_on' => '2026-12-31']);   // held before the course began counting
        $link = 'href="'.route('student.presence.index').'"';
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee($link, false);
        $this->get(route('student.presence.show', $this->course->slug))->assertOk()->assertSee(__('presence.no_classes'));
        // a class from before they joined is no empty box either
        $this->lesson->update(['held_on' => '2027-01-02']);
        $this->course->students()->updateExistingPivot($this->student->id, ['enrolled_at' => '2027-01-03 00:00:00']);
        $this->get(route('student.presence.show', $this->course->slug))->assertOk()->assertSee(__('presence.no_classes'));
        $this->actingAs($this->makeStudent())->get(route('student.dashboard'))->assertOk()->assertSee($link, false);
        $this->get(route('student.presence.index'))->assertOk()->assertSee(__('presence.index_empty'));
        app(\App\Services\Settings\SettingService::class)->set(['feature_presence' => false]);
        $this->get(route('student.dashboard'))->assertOk()->assertDontSee($link, false);
    }
}
