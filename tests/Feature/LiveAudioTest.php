<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\Setting;
use App\Services\Live\LiveClassNotificationService;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** A course's class held live, and the site's own live audio over Cloudflare Realtime (owner 2026-12-24). */
class LiveAudioTest extends TestCase
{
    use RefreshDatabase;

    private const YOUTUBE = 'https://www.youtube.com/live/dQw4w9WgXcQ';

    private const SECRET = 'app-secret-value';

    private int $sessions = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
        Mail::fake();
        Http::preventStrayRequests();
    }

    /** Cloudflare, as documented: a session, then an answer to our offer (publisher) or an offer (listener). */
    private function cloudflare(bool $configured = true): void
    {
        if ($configured) {
            app(SettingService::class)->set(['rtc_app_id' => str_repeat('a', 32), 'rtc_app_secret' => self::SECRET]);
        }
        Http::fake(['rtc.live.cloudflare.com/*' => fn (Request $r) => match (true) {
            str_ends_with($r->url(), '/sessions/new') => Http::response(['sessionId' => 'session-number-'.++$this->sessions], 201),
            str_ends_with($r->url(), '/tracks/new') => Http::response(['tracks' => [['mid' => '0']], 'sessionDescription' => ['type' => 'x', 'sdp' => 'cloudflare-sdp']]),
            str_ends_with($r->url(), '/renegotiate') => Http::response([]),
            default => Http::response([], 404),
        }]);
    }

    private function audio(array $attributes = []): LiveClass
    {
        return LiveClass::query()->create($attributes + [
            'audience' => 'students', 'title' => 'অডিও ক্লাস', 'mode' => 'audio', 'starts_at' => '2027-01-02 12:00', 'ends_at' => '2027-01-02 13:00', 'send_email' => false,
        ])->fresh();
    }

    private function goLive(LiveClass $class): string
    {
        $this->actingAs($this->makeAdmin());
        $key = $this->postJson(route('admin.live-classes.studio.start', $class), ['sdp' => "offer\r\n", 'mid' => '0'])->assertOk()->json('key');
        Http::assertSent(fn (Request $r) => ($r['sessionDescription']['sdp'] ?? null) === "offer\r\n");   // the input middleware trims it
        $this->postJson(route('admin.live-classes.studio.beat', $class), ['key' => $key])->assertOk();

        return $key;
    }

    private function lessonForm(Course $course, array $changes = []): array
    {
        return $changes + ['course_id' => $course->id, 'title' => 'সীরাত ৫', 'media_provider' => 'r2', 'audio_file_id' => '', 'is_published' => 1, 'class_type' => 'live',
            'live_mode' => 'audio', 'live_audience' => 'course', 'live_starts_at' => '2027-01-02T20:00', 'live_duration' => 60, 'live_send_email' => 1];
    }

    public function test_a_course_class_can_be_live_audio_or_video(): void
    {
        $this->cloudflare();
        $course = Course::factory()->create();
        $this->actingAs($this->makeAdmin())->get(route('admin.lessons.create'))->assertOk()->assertSee('class_type');
        $this->post(route('admin.lessons.store'), $this->lessonForm($course))->assertSessionHasNoErrors();
        $lesson = Lesson::query()->sole();
        $live = $lesson->liveClass;
        $this->assertSame(['audio', null, 'course', $course->id, 'সীরাত ৫', '2027-01-02 21:00'], [$live->mode, $live->url, $live->audience, $live->course_id, $live->title, $live->ends_at->format('Y-m-d H:i')]);
        $this->assertSame(['none', '2027-01-02', 60, '৬০ মিনিট'], [$lesson->media_provider, $lesson->held_on->format('Y-m-d'), $lesson->duration_minutes, $lesson->duration_label]);

        // Saving again changes the same live class, here to video for everyone.
        $this->put(route('admin.lessons.update', $lesson), $this->lessonForm($course, ['title' => 'নতুন নাম', 'live_mode' => 'link', 'live_url' => self::YOUTUBE, 'live_audience' => 'public']))->assertSessionHasNoErrors();
        $live = LiveClass::query()->sole();
        $this->assertSame(['link', self::YOUTUBE, 'public', $course->id, 'নতুন নাম'], [$live->mode, $live->url, $live->audience, $live->course_id, $live->title]);
        $this->get(route('admin.lessons.edit', $lesson))->assertOk()->assertSee(route('live.show', $live));
        $this->get(route('admin.live-classes.edit', $live))->assertRedirect(route('admin.lessons.edit', $lesson));
        $this->get(route('admin.lessons.index'))->assertOk()->assertSee(__('live.state_upcoming'));
    }

    public function test_wrong_live_details_are_refused_and_recorded_classes_are_as_before(): void
    {
        $course = Course::factory()->create();
        $this->actingAs($this->makeAdmin());
        foreach ([
            'live_mode' => [],   // live audio is not set up yet
            'live_url' => ['live_mode' => 'link', 'live_url' => 'https://meet.google.com/abc-defg-hij', 'live_audience' => 'public'],
            'live_starts_at' => ['live_mode' => 'link', 'live_starts_at' => '2027-01-01T10:00'],
            'live_duration' => ['live_mode' => 'link', 'live_duration' => 5],
        ] as $field => $bad) {
            $this->post(route('admin.lessons.store'), $this->lessonForm($course, $bad))->assertSessionHasErrors($field);
        }
        $this->assertSame([0, 0], [Lesson::query()->count(), LiveClass::query()->count()]);

        $this->post(route('admin.lessons.store'), ['class_type' => 'recorded', 'media_provider' => 'none'] + $this->lessonForm($course))->assertSessionHasNoErrors();
        $this->assertSame([1, 0], [Lesson::query()->count(), LiveClass::query()->count()]);
        app(SettingService::class)->set(['feature_live_classes' => false]);
        $this->get(route('admin.lessons.create'))->assertOk()->assertDontSee('class_type');
        $this->post(route('admin.lessons.store'), ['media_provider' => 'none'] + $this->lessonForm($course))->assertSessionHasNoErrors();
        $this->assertSame(0, LiveClass::query()->count());
    }

    public function test_switching_to_recorded_cancels_and_tells_students_and_an_old_page_changes_nothing(): void
    {
        $this->cloudflare();
        $course = Course::factory()->create();
        $student = $this->makeStudent();
        $this->actingAs($this->makeAdmin())->post(route('admin.lessons.store'), $this->lessonForm($course));
        $lesson = Lesson::query()->sole();

        $old = $this->lessonForm($course, ['media_provider' => 'none']);
        unset($old['class_type']);
        $this->put(route('admin.lessons.update', $lesson), $old)->assertSessionHasNoErrors();
        $this->assertSame('upcoming', LiveClass::query()->sole()->stateAt());

        $this->put(route('admin.lessons.update', $lesson), $this->lessonForm($course, ['class_type' => 'recorded', 'media_provider' => 'none', 'video_url' => self::YOUTUBE]))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', LiveClass::query()->sole()->stateAt());
        $this->assertSame('লাইভ ক্লাস বাতিল', AppNotification::query()->where('user_id', $student->id)->sole()->title);
        $this->actingAs($student)->get(route('student.courses.show', $lesson->fresh()->slug))->assertOk()->assertSee('embed/dQw4w9WgXcQ', false)->assertDontSee('liveCountdown');
    }

    public function test_going_live_with_a_recording_on_the_class_keeps_the_recording(): void
    {
        $this->cloudflare();
        $lesson = Lesson::factory()->create(['media_provider' => 'external', 'media_url' => 'https://example.com/a.mp3', 'is_published' => true]);
        $this->actingAs($this->makeAdmin())->put(route('admin.lessons.update', $lesson), $this->lessonForm($lesson->course))->assertSessionHasNoErrors();
        $this->assertSame(['external', 'https://example.com/a.mp3'], [$lesson->fresh()->media_provider, $lesson->fresh()->media_url]);
    }

    public function test_deleting_the_class_tells_students_and_removes_its_live_class(): void
    {
        $this->cloudflare();
        $student = $this->makeStudent();
        $this->actingAs($this->makeAdmin())->post(route('admin.lessons.store'), $this->lessonForm(Course::factory()->create()));
        $this->delete(route('admin.lessons.destroy', Lesson::query()->sole()))->assertSessionHasNoErrors();
        $this->assertSame(0, LiveClass::query()->count());
        $row = AppNotification::query()->where('user_id', $student->id)->sole();
        $this->assertSame(route('student.live.index'), $row->url);
    }

    public function test_students_and_guests_see_the_live_class_where_they_should(): void
    {
        $course = Course::factory()->create(['registration' => 'open', 'free_lessons' => 1]);
        $lesson = Lesson::factory()->create(['course_id' => $course->id, 'is_published' => true, 'media_provider' => 'none', 'media_url' => null]);
        $live = $this->audio(['audience' => 'course', 'course_id' => $course->id, 'lesson_id' => $lesson->id]);
        $in = $this->makeStudent();
        $in->enrolledCourses()->attach($course);
        $out = $this->makeStudent();

        // A free class whose live session is for the course: visitors see that it exists, not the session.
        $this->get(route('courses.lesson', [$course, $lesson]))->assertOk()->assertSee(__('live.students_only'))->assertDontSee(route('live.listen', $live));
        $this->get(route('live.show', $live))->assertNotFound();
        $this->getJson(route('live.status', $live))->assertNotFound();
        $this->actingAs($out)->getJson(route('live.status', $live))->assertNotFound();
        $this->actingAs($in)->get(route('student.courses.show', $lesson->slug))->assertOk()->assertSee('liveAudio(', false)->assertSee(__('live.listen_waiting'));
        $this->getJson(route('live.status', $live))->assertOk()->assertExactJson(['state' => 'open', 'on_air' => false, 'rev' => null]);

        // Open to everyone: a page without any account, linked from the course page; only the course's students are reminded.
        $live->update(['audience' => 'public']);
        auth()->logout();
        $this->get(route('live.show', $live))->assertOk()->assertSee('liveAudio(', false);
        $this->get(route('courses.show', $course))->assertOk()->assertSee(route('live.show', $live));
        $this->getJson(route('live.status', $live))->assertOk();
        $this->assertSame([$in->id], $live->fresh()->audienceQuery()->pluck('id')->all());

        // A draft is nowhere, whatever its live class says.
        $lesson->update(['is_published' => false]);
        $this->get(route('live.show', $live))->assertNotFound();
        $this->getJson(route('live.status', $live))->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee(route('live.show', $live));
        $this->actingAs($in)->get(route('student.live.show', $live))->assertNotFound();
        $this->assertSame(0, $live->fresh()->audienceQuery()->count());
    }

    public function test_a_youtube_live_becomes_the_recording_of_its_class(): void
    {
        $lesson = Lesson::factory()->create(['is_published' => true, 'media_provider' => 'none', 'media_url' => null, 'video_url' => null]);
        $this->audio(['mode' => 'link', 'url' => self::YOUTUBE, 'audience' => 'course', 'course_id' => $lesson->course_id, 'lesson_id' => $lesson->id]);
        $this->actingAs($this->makeStudent());
        $this->get(route('student.courses.show', $lesson->slug))->assertOk()->assertSee('embed/dQw4w9WgXcQ', false);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 09:00'));
        $this->get(route('student.courses.show', $lesson->slug))->assertOk()->assertSee('embed/dQw4w9WgXcQ', false)->assertDontSee('liveCountdown');
    }

    public function test_the_ustaz_goes_live_and_a_guest_listens(): void
    {
        $this->cloudflare();
        $class = $this->audio(['audience' => 'public']);
        $this->postJson(route('live.listen', $class))->assertStatus(409)->assertJson(['reason' => 'off_air']);

        $this->goLive($class);
        $page = $this->get(route('admin.live-classes.studio', $class))->assertOk();
        $this->assertStringContainsString('microphone=(self)', $page->headers->get('Permissions-Policy'));
        $this->assertStringNotContainsString(self::SECRET, $page->getContent());
        auth()->logout();
        $this->assertStringContainsString('microphone=()', $this->get(route('live.show', $class))->assertOk()->headers->get('Permissions-Policy'));

        $offer = $this->postJson(route('live.listen', $class))->assertOk()->json();
        $this->assertSame(['sdp', 'ticket', 'rev'], array_keys($offer));
        $this->assertStringNotContainsString('session-number', json_encode($offer));
        $this->putJson(route('live.answer', $class), ['ticket' => $offer['ticket'], 'sdp' => 'answer'])->assertOk();
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/sessions/session-number-2/tracks/new') && $r['tracks'][0] === ['location' => 'remote', 'sessionId' => 'session-number-1', 'trackName' => 'class-audio']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/sessions/session-number-2/renegotiate') && $r['sessionDescription'] === ['type' => 'answer', 'sdp' => "answer\r\n"] && $r->hasHeader('Authorization', 'Bearer '.self::SECRET));

        // A ticket is only good for its own class, and cannot be made up.
        $other = $this->audio(['audience' => 'public']);
        $this->putJson(route('live.answer', $other), ['ticket' => $offer['ticket'], 'sdp' => 'x'])->assertStatus(422);
        $this->putJson(route('live.answer', $class), ['ticket' => 'forged', 'sdp' => 'x'])->assertStatus(422);
    }

    public function test_only_one_device_is_on_air_and_another_takes_over_on_purpose(): void
    {
        $this->cloudflare();
        $class = $this->audio();
        $key = $this->goLive($class);
        $rev = $this->getJson(route('live.status', $class))->json('rev');
        $start = fn (array $more = []) => $this->postJson(route('admin.live-classes.studio.start', $class), $more + ['sdp' => 'offer', 'mid' => '0']);
        $start()->assertStatus(409)->assertJson(['reason' => 'busy']);
        $key = $start(['key' => $key])->assertOk()->json('key');   // the same tab after its internet dropped
        $this->postJson(route('admin.live-classes.studio.beat', $class), ['key' => $key])->assertOk();
        $this->assertNotSame($rev, $this->getJson(route('live.status', $class))->json('rev'));
        $start(['take_over' => true])->assertOk();
        $this->postJson(route('admin.live-classes.studio.beat', $class), ['key' => $key])->assertStatus(409)->assertJson(['reason' => 'taken']);
    }

    public function test_on_air_ends_with_silence_from_the_page_or_the_end_of_the_class(): void
    {
        $this->cloudflare();
        $class = $this->audio();
        $key = $this->goLive($class);
        $beat = fn (array $more = []) => $this->postJson(route('admin.live-classes.studio.beat', $class), $more + ['key' => $key]);
        $this->assertTrue($class->fresh()->onAir());
        $this->travel(71)->seconds();
        $this->assertFalse($class->fresh()->onAir());
        $beat()->assertOk();
        $beat(['off' => true])->assertOk();
        $this->assertFalse($class->fresh()->onAir());

        // Running over: open while the ustaz is on air, in PHP and in SQL alike; never without end.
        $beat()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 13:29:30'));
        $beat()->assertOk();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 13:30:20'));
        $this->assertSame(['open', 1, 1], [$class->fresh()->stateAt(), LiveClass::query()->current()->count(), LiveClass::query()->joinableAt()->count()]);
        $class->forceFill(['broadcast_seen_at' => '2027-01-02 16:00:30'])->save();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 16:01'));
        $beat()->assertStatus(409);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 16:05'));
        $this->assertSame(['ended', 0], [$class->fresh()->stateAt(), LiveClass::query()->current()->count()]);

        $second = $this->audio(['starts_at' => '2027-01-02 16:05', 'ends_at' => '2027-01-02 17:00']);
        $key = $this->goLive($second);
        $this->put(route('admin.live-classes.end', $second), ['to' => 'list'])->assertRedirect(route('admin.live-classes.index'));
        $this->postJson(route('admin.live-classes.studio.beat', $second), ['key' => $key])->assertStatus(409)->assertJson(['reason' => 'closed']);
        $this->postJson(route('live.listen', $second))->assertStatus(409);
    }

    public function test_only_staff_broadcast_and_only_while_the_class_is_open(): void
    {
        $this->cloudflare();
        $class = $this->audio(['starts_at' => '2027-01-02 20:00', 'ends_at' => '2027-01-02 21:00']);
        $body = ['sdp' => 'offer', 'mid' => '0'];
        $this->postJson(route('admin.live-classes.studio.start', $class), $body)->assertUnauthorized();
        $this->actingAs($this->makeStudent())->postJson(route('admin.live-classes.studio.start', $class), $body)->assertForbidden();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.live-classes.studio.start', $class), $body)->assertStatus(409)->assertJson(['reason' => 'closed']);
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertDontSee('liveStudio(', false);
        Http::assertNothingSent();
    }

    public function test_students_are_called_when_the_ustaz_is_really_on_air(): void
    {
        $this->cloudflare();
        $class = $this->audio();
        $student = $this->makeStudent();
        $run = fn () => app(LiveClassNotificationService::class)->run()['notified'];
        $this->assertSame(0, $run());
        $this->goLive($class);
        $this->assertSame(1, $run());
        $this->assertSame(0, $run());
        $this->assertSame('লাইভ ক্লাস শুরু হচ্ছে', AppNotification::query()->where('user_id', $student->id)->sole()->title);
        $this->assertSame(1, app(\App\Services\Live\LiveClassService::class)->openCountFor($student));
        $this->actingAs($student)->get(route('student.live.join', $class))->assertRedirect(route('student.live.show', $class));
    }

    public function test_cloudflare_errors_are_told_plainly_and_put_nobody_on_air(): void
    {
        app(SettingService::class)->set(['rtc_app_id' => str_repeat('a', 32), 'rtc_app_secret' => self::SECRET]);
        Http::fake(['*/sessions/new' => Http::response(['sessionId' => 'session-number-1'], 201), '*/tracks/new' => Http::response(['tracks' => [['errorCode' => 'not_found_track_error']]])]);
        $class = $this->audio();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.live-classes.studio.start', $class), ['sdp' => 'offer', 'mid' => '0'])->assertStatus(502)->assertExactJson(['reason' => 'service']);
        $this->assertNull($class->fresh()->broadcast_session);
    }

    public function test_the_super_admin_sets_the_keys_and_the_secret_is_never_shown(): void
    {
        $this->cloudflare(false);
        $this->actingAs($this->makeAdmin())->get(route('admin.live-audio.edit'))->assertForbidden();
        $this->actingAs($this->makeAdmin())->get(route('admin.audio-storage.index'))->assertForbidden();
        $setup = route('admin.audio-storage.index').'#live-audio';
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.live-audio.edit'))->assertRedirect($setup);
        $this->get(route('admin.audio-storage.index'))->assertOk()->assertSee('id="live-audio"', false)->assertSee('name="rtc_app_id"', false)->assertSee('name="rtc_record_kbps"', false);
        $this->put(route('admin.live-audio.update'), ['rtc_app_id' => 'short', 'rtc_app_secret' => self::SECRET])->assertRedirect($setup)->assertSessionHasErrors('rtc_app_id');
        $this->put(route('admin.live-audio.update'), ['rtc_app_id' => ' '.str_repeat('B', 32).' ', 'rtc_app_secret' => self::SECRET])->assertSessionHas('success', __('live.setup_connected'));
        $stored = Setting::query()->where('key', 'rtc_app_secret')->value('value');
        $this->assertNotSame(self::SECRET, $stored);
        $this->assertSame(self::SECRET, Crypt::decryptString($stored));
        $this->put(route('admin.live-audio.update'), ['rtc_app_id' => str_repeat('b', 32), 'rtc_app_secret' => ''])->assertSessionHas('success');
        $this->assertSame(self::SECRET, app(SettingService::class)->get('rtc_app_secret'));
        $this->get(route('admin.audio-storage.index'))->assertOk()->assertDontSee(self::SECRET);
        $this->assertStringNotContainsString(self::SECRET, AuditLog::query()->get()->toJson());
    }

    public function test_the_new_pages_render_in_both_languages_and_designs(): void
    {
        $this->cloudflare();
        $lesson = Lesson::factory()->create(['is_published' => true]);
        $live = $this->audio(['audience' => 'public', 'course_id' => $lesson->course_id, 'lesson_id' => $lesson->id]);
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            foreach (['bn', 'en'] as $locale) {
                $this->actingAs($this->makeSuperAdmin(['locale' => $locale]));
                foreach ([route('admin.audio-storage.index'), route('admin.live-classes.studio', $live), route('admin.live-classes.create'), route('admin.lessons.edit', $lesson), route('admin.lessons.create'), route('live.show', $live)] as $url) {
                    // A missing translation would show as its key, e.g. "live.mode_audio".
                    $this->assertDoesNotMatchRegularExpression('/[>\s"]live\.[a-z]+_[a-z_]+/', strip_tags($this->get($url)->assertOk()->getContent()), $url);
                }
            }
        }
    }
}
