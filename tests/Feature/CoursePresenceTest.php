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
}
