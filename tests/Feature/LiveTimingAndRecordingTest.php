<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LiveClass;
use App\Models\MediaFile;
use App\Services\Live\LiveClassNotificationService;
use App\Services\Live\LiveRecordingService;
use App\Services\Media\AudioBucket;
use App\Services\Settings\SettingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Support\FakeAudioBucket;
use Tests\TestCase;

/** How long a live class goes on, and the recording of an audio class (owner 2026-12-24). */
class LiveTimingAndRecordingTest extends TestCase
{
    use RefreshDatabase;

    private FakeAudioBucket $bucket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake(['*/sessions/new' => Http::response(['sessionId' => 'session-number-1'], 201),
            '*/tracks/new' => Http::response(['tracks' => [['mid' => '0']], 'sessionDescription' => ['type' => 'answer', 'sdp' => 'sdp']])]);
        $this->bucket = new FakeAudioBucket;
        $this->app->instance(AudioBucket::class, $this->bucket);
        app(SettingService::class)->set(['rtc_app_id' => str_repeat('a', 32), 'rtc_app_secret' => 'secret']);
    }

    private function storage(): void
    {
        app(SettingService::class)->set(['r2_account_id' => 'a', 'r2_access_key_id' => 'b', 'r2_secret_access_key' => 'c', 'r2_bucket' => 'd']);
    }

    private function audio(array $attributes = []): LiveClass
    {
        return LiveClass::query()->create($attributes + ['audience' => 'students', 'title' => 'অডিও ক্লাস', 'mode' => 'audio',
            'starts_at' => '2027-01-02 12:00', 'ends_at' => '2027-01-02 13:00', 'send_email' => false])->fresh();
    }

    private function recorded(array $lesson = []): LiveClass
    {
        $lesson = Lesson::factory()->create($lesson + ['is_published' => true, 'media_provider' => 'none', 'media_url' => null, 'audio_file_id' => null]);

        return $this->audio(['audience' => 'course', 'course_id' => $lesson->course_id, 'lesson_id' => $lesson->id, 'record' => true]);
    }

    private function goLive(LiveClass $class): \Closure
    {
        $this->actingAs($this->makeAdmin());
        $key = $this->postJson(route('admin.live-classes.studio.start', $class), ['sdp' => 'offer', 'mid' => '0'])->assertOk()->json('key');
        $beat = fn (string $time) => tap($this)->travelTo(CarbonImmutable::parse("2027-01-02 {$time}"))
            ->postJson(route('admin.live-classes.studio.beat', $class), ['key' => $key]);
        $beat('12:01')->assertOk();

        return $beat;
    }

    /** PHP and SQL must agree. */
    private function assertOpen(bool $open, LiveClass $class): void
    {
        $this->assertSame([$open, $open], [$class->fresh()->isOpen(), LiveClass::query()->current()->whereKey($class)->exists()], now()->toTimeString());
    }

    public function test_a_class_that_may_run_over_is_never_cut_while_the_ustaz_talks(): void
    {
        $class = $this->audio();
        $beat = $this->goLive($class);
        foreach (['12:59', '13:20', '13:49', '14:15', '14:44', '15:10', '15:39', '16:05', '16:34', '17:00'] as $time) {
            $beat($time)->assertOk()->assertJson(['sharp' => false]);
        }
        // His internet is away for ten minutes, four hours over time: he can still come back.
        $this->travelTo(CarbonImmutable::parse('2027-01-02 17:10'));
        $this->assertOpen(true, $class);
        $this->postJson(route('admin.live-classes.studio.start', $class), ['sdp' => 'offer', 'mid' => '0'])->assertOk();
        // Half an hour without him and it is over.
        $this->travelTo(CarbonImmutable::parse('2027-01-02 17:31'));
        $this->assertOpen(false, $class);
    }

    public function test_a_class_set_to_end_on_time_ends_at_that_minute(): void
    {
        $class = $this->audio(['may_run_over' => false]);
        $beat = $this->goLive($class);
        $beat('12:59')->assertOk()->assertJson(['sharp' => true, 'ends' => CarbonImmutable::parse('2027-01-02 13:00')->getTimestampMs()]);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 13:00:01'));
        $this->assertOpen(false, $class);
        $beat('13:01')->assertStatus(409)->assertJson(['reason' => 'closed']);
    }

    public function test_the_ustaz_may_let_it_go_on_during_the_class(): void
    {
        $class = $this->audio(['may_run_over' => false]);
        $beat = $this->goLive($class);
        $beat('12:58')->assertOk();
        $this->putJson(route('admin.live-classes.studio.extend', $class))->assertOk()->assertJson(['sharp' => false]);
        $beat('13:05')->assertOk();
        $this->assertOpen(true, $class);
        $this->put(route('admin.live-classes.end', $class));
        $this->putJson(route('admin.live-classes.studio.extend', $class))->assertStatus(422);
        $this->actingAs($this->makeStudent())->putJson(route('admin.live-classes.studio.extend', $class))->assertForbidden();
    }

    public function test_a_class_without_a_length_goes_on_until_it_is_ended(): void
    {
        $form = ['target' => 'students', 'title' => 'খোলা ক্লাস', 'mode' => 'audio', 'starts_at' => '2027-01-02T12:00', 'duration' => '', 'send_email' => 0];
        $this->actingAs($this->makeAdmin())->post(route('admin.live-classes.store'), $form)->assertSessionHasNoErrors();
        $class = LiveClass::query()->sole();
        $this->assertNull($class->ends_at);
        $student = $this->makeStudent();
        $beat = $this->goLive($class);
        $this->assertSame(1, app(LiveClassNotificationService::class)->run()['notified']);
        for ($at = CarbonImmutable::parse('2027-01-02 12:25'); $at->hour < 17; $at = $at->addMinutes(25)) {
            $beat($at->format('H:i'))->assertOk()->assertJson(['ends' => null, 'sharp' => false]);
        }
        $this->actingAs($student)->get(route('student.live.show', $class))->assertOk()->assertSee(__('live.no_limit'));
        $this->actingAs($this->makeAdmin())->get(route('admin.live-classes.index'))->assertOk()->assertSee(__('live.no_limit'));
        $this->get(route('admin.live-classes.edit', $class))->assertOk();
        $this->put(route('admin.live-classes.end', $class))->assertSessionHasNoErrors();
        $this->assertOpen(false, $class);
        $this->post(route('admin.live-classes.store'), ['duration' => 301] + $form)->assertSessionHasErrors('duration');

        // One nobody ended closes by itself, and a page forgotten open does not last for ever.
        $this->travelTo(CarbonImmutable::parse('2027-01-02 12:00'));
        $forgotten = $this->audio(['ends_at' => null]);
        $this->travelTo(CarbonImmutable::parse('2027-01-02 17:01'));
        $this->assertOpen(false, $forgotten);
        $class->forceFill(['ended_at' => null, 'closes_at' => '2027-01-02 18:00'])->save();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 17:01'));
        $this->postJson(route('admin.live-classes.studio.beat', $class), ['key' => $class->fresh()->broadcast_key])->assertStatus(409)->assertJson(['reason' => 'closed']);
        $this->assertOpen(false, $class);
    }

    public function test_the_lesson_form_keeps_length_overrun_and_recording(): void
    {
        $this->storage();
        $form = fn (array $more) => $more + ['course_id' => Course::query()->value('id') ?? Course::factory()->create()->id, 'title' => 'সীরাত ৫', 'media_provider' => 'none', 'is_published' => 1,
            'class_type' => 'live', 'live_mode' => 'audio', 'live_audience' => 'course', 'live_starts_at' => '2027-01-02T20:00', 'live_duration' => 60];
        $this->actingAs($this->makeAdmin())->post(route('admin.lessons.store'), $form(['live_may_run_over' => 0, 'live_record' => 1]))->assertSessionHasNoErrors();
        $lesson = Lesson::query()->sole();
        $live = $lesson->liveClass;
        $this->assertSame([false, true, '2027-01-02 21:00'], [$live->may_run_over, $live->record, $live->closes_at->format('Y-m-d H:i')]);
        $this->put(route('admin.lessons.update', $lesson), $form(['live_duration' => '', 'live_may_run_over' => 1]))->assertSessionHasNoErrors();
        $live->refresh();
        $this->assertSame([null, true, false], [$live->ends_at, $live->may_run_over, $live->record]);
        $this->assertSame([null, null], [$lesson->fresh()->duration_minutes, $lesson->fresh()->duration_label]);
        $this->get(route('admin.lessons.edit', $lesson))->assertOk()->assertSee(__('live.record'));

        // A video class is not recorded here, whatever is ticked.
        $this->put(route('admin.lessons.update', $lesson), $form(['live_mode' => 'link', 'live_url' => 'https://meet.google.com/abc-defg-hij', 'live_record' => 1]));
        $this->assertFalse($live->fresh()->record);
    }

    public function test_a_recording_is_heard_by_staff_first_and_by_students_once_published(): void
    {
        $this->storage();
        $class = $this->recorded();
        $lesson = $class->lesson;
        $this->goLive($class);
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee('\u0022record\u0022:true', false);
        $this->put(route('admin.live-classes.end', $class), ['to' => 'list'])->assertRedirect(route('admin.live-classes.studio', $class));
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee('liveRecording(', false)->assertSee(__('live.rec_upload'))->assertSee(__('live.rec_discard'))->assertSee(__('live.rec_none'));

        $started = CarbonImmutable::parse('2027-01-02 12:00:30')->getTimestampMs();
        $made = $this->postJson(route('admin.live-recordings.store', $class), ['type' => 'm4a', 'size' => 1000, 'seconds' => 3541.6, 'started' => $started])->assertOk()->json();
        $file = MediaFile::query()->sole();
        $this->assertSame([$made['id'], $class->id, 'audio/mp4', 3542, '2027-01-02 12:00'], [$file->id, $file->live_class_id, $file->mime, $file->duration_seconds, $file->recorded_at->format('Y-m-d H:i')]);
        // Not arrived yet: nothing to publish.
        $this->put(route('admin.live-recordings.publish', $file))->assertNotFound();
        $this->bucket->objects[$file->object_key] = 990;
        $this->postJson(route('admin.audio-uploads.complete', $file))->assertOk();

        foreach ([route('admin.live-classes.studio', $class), route('admin.lessons.edit', $lesson)] as $page) {
            $this->get($page)->assertOk()->assertSee(__('live.rec_publish'))->assertSee('fake-r2.test', false);
        }
        $this->get(route('admin.live-classes.index', ['tab' => 'past']))->assertOk()->assertSee(__('live.rec_heading'));
        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('student.courses.show', $lesson->slug))->assertOk()->assertDontSee('audioPlayer(', false);
        $this->put(route('admin.live-recordings.publish', $file))->assertForbidden();

        $this->actingAs($this->makeAdmin())->put(route('admin.live-recordings.publish', $file))->assertSessionHas('success', __('live.rec_published'));
        $lesson->refresh();
        $this->assertSame(['r2', $file->id, 59, '৫৯ মিনিট'], [$lesson->media_provider, $lesson->audio_file_id, $lesson->duration_minutes, $lesson->duration_label]);
        $this->actingAs($student)->get(route('student.courses.show', $lesson->slug))->assertOk()->assertSee('audioPlayer(', false);
        // A published one is part of the class and cannot be deleted from here.
        $this->actingAs($this->makeAdmin())->delete(route('admin.live-recordings.destroy', $file))->assertSessionHasErrors('recording');
        $this->assertNotNull($file->fresh());
    }

    public function test_publishing_replaces_an_uploaded_file_but_keeps_other_recordings(): void
    {
        $this->storage();
        $file = fn (string $key, ?LiveClass $class = null) => tap(MediaFile::query()->create(['object_key' => $key, 'original_name' => $key, 'mime' => 'audio/mp4', 'size_bytes' => 5,
            'status' => 'ready', 'completed_at' => now(), 'live_class_id' => $class?->id, 'recorded_at' => now()]), fn () => $this->bucket->objects[$key] = 5);
        $upload = $file('upload');
        $class = $this->recorded(['media_provider' => 'r2', 'audio_file_id' => $upload->id]);
        [$one, $two] = [$file('one', $class), $file('two', $class)];
        $this->actingAs($this->makeAdmin())->put(route('admin.live-recordings.publish', $one))->assertSessionHasNoErrors();
        $this->assertSame(['upload'], $this->bucket->deleted);
        $this->put(route('admin.live-recordings.publish', $two));
        $this->assertSame([$two->id, true], [$class->lesson->fresh()->audio_file_id, $one->fresh() !== null]);
        $this->delete(route('admin.live-recordings.destroy', $one))->assertSessionHas('success', __('live.rec_deleted'));
        $this->assertSame(['upload', 'one'], $this->bucket->deleted);
        // An ordinary upload is not reachable through these routes.
        $this->put(route('admin.live-recordings.publish', $file('plain')))->assertNotFound();
        $this->assertSame(1, AuditLog::query()->where('action', 'live_class.recording_deleted')->count());
    }

    public function test_only_staff_send_recordings_and_only_for_a_courses_audio_class(): void
    {
        $body = ['type' => 'm4a', 'size' => 10, 'seconds' => 5, 'started' => 1];
        $class = $this->recorded();
        $this->postJson(route('admin.live-recordings.store', $class), $body)->assertUnauthorized();
        $this->actingAs($this->makeStudent())->postJson(route('admin.live-recordings.store', $class), $body)->assertForbidden();
        $this->actingAs($this->makeAdmin())->postJson(route('admin.live-recordings.store', $class), $body)->assertStatus(422);   // no storage set up
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee(__('live.record_not_ready'))->assertSee('\u0022record\u0022:false', false);
        $this->storage();
        $this->postJson(route('admin.live-recordings.store', $class), ['type' => 'exe'] + $body)->assertStatus(422);
        $this->postJson(route('admin.live-recordings.store', $this->audio()), $body)->assertNotFound();
        $this->assertSame(0, MediaFile::query()->count());

        // Five hours at the best quality is over the size limit of ordinary uploads, but still welcome while there is space.
        $big = 300 * 1024 ** 2;
        $this->postJson(route('admin.live-recordings.store', $class), ['size' => $big] + $body)->assertOk();
        app(SettingService::class)->set(['r2_quota_gb' => 1]);
        $this->postJson(route('admin.live-recordings.store', $class), ['size' => $big * 3] + $body)->assertStatus(422);
        $this->assertLessThan(40, app(LiveRecordingService::class)->hoursLeft(48));
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertDontSee('আর প্রায়');
        MediaFile::query()->update(['size_bytes' => 1000 * 1024 ** 2]);
        $this->get(route('admin.live-classes.studio', $class))->assertOk()->assertSee(__('live.rec_low_space', ['h' => bn(1)]));
    }

    public function test_the_super_admin_chooses_the_quality_and_the_default(): void
    {
        $recordings = app(LiveRecordingService::class);
        $this->assertSame([true, 48], [$recordings->byDefault(), $recordings->kbps()]);
        $this->actingAs($this->makeAdmin())->put(route('admin.live-audio.recording'), ['rtc_record_kbps' => 96])->assertForbidden();
        $this->actingAs($this->makeSuperAdmin())->put(route('admin.live-audio.recording'), ['rtc_record_kbps' => 500])->assertSessionHasErrors('rtc_record_kbps');
        $this->put(route('admin.live-audio.recording'), ['rtc_record_kbps' => 96])->assertSessionHasNoErrors();
        $this->assertSame([false, 96], [$recordings->byDefault(), $recordings->kbps()]);
        $this->get(route('admin.audio-storage.index'))->assertOk()->assertSee(__('live.record_kbps'));
        $this->get(route('admin.live-classes.studio', $this->recorded()))->assertOk()->assertSee('\u0022kbps\u0022:96', false);
        app()->setLocale('en');
        $this->get(route('admin.audio-storage.index'))->assertOk();
    }
}
