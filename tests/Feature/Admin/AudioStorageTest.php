<?php

namespace Tests\Feature\Admin;

use App\Models\AppNotification;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\MediaFile;
use App\Services\Media\AudioBucket;
use App\Services\Media\AudioStorageService;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAudioBucket;
use Tests\TestCase;

class AudioStorageTest extends TestCase
{
    use RefreshDatabase;

    private FakeAudioBucket $bucket;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bucket = new FakeAudioBucket;
        $this->app->instance(AudioBucket::class, $this->bucket);
    }

    private function connect(): void
    {
        app(SettingService::class)->set([
            'r2_account_id' => str_repeat('a', 32),
            'r2_access_key_id' => 'AKEY123',
            'r2_secret_access_key' => 'secret-value',
            'r2_bucket' => 'masudalimi-audio',
            'r2_cors_ok' => true,
        ]);
    }

    /** Begin → (browser PUT, simulated) → complete. */
    private function upload($user, string $name = 'class-1.m4a', int $size = 2_000_000, ?int $duration = 3600): MediaFile
    {
        $begin = $this->actingAs($user)->postJson(route('admin.audio-uploads.store'), [
            'name' => $name, 'size' => $size, 'duration' => $duration,
        ])->assertOk()->json();

        $file = MediaFile::query()->findOrFail($begin['id']);
        $this->bucket->objects[$file->object_key] = $size;

        $this->actingAs($user)->postJson(route('admin.audio-uploads.complete', $file))->assertOk();

        return $file->fresh();
    }

    public function test_super_admin_connects_r2_and_the_secret_is_stored_encrypted_and_never_shown(): void
    {
        $super = $this->makeSuperAdmin();

        $this->actingAs($super)->put(route('admin.audio-storage.update'), [
            'r2_account_id' => str_repeat('b', 32),
            'r2_access_key_id' => 'AKEY999',
            'r2_secret_access_key' => 'top-secret-xyz',
            'r2_bucket' => 'masudalimi-audio',
            'r2_public_url' => '',
            'r2_quota_gb' => 10,
            'r2_max_file_mb' => 500,
        ])->assertRedirect(route('admin.audio-storage.index'))->assertSessionHas('success');

        $this->assertSame('top-secret-xyz', app(SettingService::class)->get('r2_secret_access_key'));
        $this->assertDatabaseMissing('settings', ['key' => 'r2_secret_access_key', 'value' => 'top-secret-xyz']);
        $this->assertNotNull($this->bucket->corsOrigins, 'browser-upload permission set on connect');
        $this->assertTrue((bool) app(SettingService::class)->get('r2_cors_ok'));

        $page = $this->actingAs($super)->get(route('admin.audio-storage.index'))->assertOk();
        $page->assertDontSee('top-secret-xyz');

        // Leaving the secret blank keeps it.
        $this->actingAs($super)->put(route('admin.audio-storage.update'), [
            'r2_account_id' => str_repeat('b', 32), 'r2_access_key_id' => 'AKEY999', 'r2_secret_access_key' => '',
            'r2_bucket' => 'masudalimi-audio', 'r2_quota_gb' => 10, 'r2_max_file_mb' => 500,
        ])->assertRedirect();
        $this->assertSame('top-secret-xyz', app(SettingService::class)->get('r2_secret_access_key'));
    }

    public function test_bad_credentials_report_an_error_and_a_narrow_token_shows_the_cors_rule(): void
    {
        $super = $this->makeSuperAdmin();
        $this->connect();
        app(SettingService::class)->set(['r2_cors_ok' => false]);

        $this->bucket->failProbe = true;
        $this->actingAs($super)->post(route('admin.audio-storage.test'))->assertSessionHas('error');

        $this->bucket->failProbe = false;
        $this->bucket->refuseCors = true;
        $this->actingAs($super)->post(route('admin.audio-storage.test'))->assertSessionHas('warning');
        $this->actingAs($super)->get(route('admin.audio-storage.index'))->assertOk()->assertSee('AllowedOrigins');
    }

    public function test_the_storage_page_is_for_super_admins_only(): void
    {
        $this->actingAs($this->makeAdmin())->get(route('admin.audio-storage.index'))->assertForbidden();
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.audio-storage.index'))->assertOk()->assertSee(__('media.heading'));
    }

    public function test_an_admin_uploads_audio_and_attaches_it_to_a_lesson_students_hear_it_in_the_site_player(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $course = Course::factory()->create(['is_published' => true]);

        $file = $this->upload($admin);
        $this->assertTrue($file->isReady());
        $this->assertStringStartsWith('lessons/', $file->object_key);
        $this->assertSame('audio/mp4', $file->mime);
        $this->assertSame(3600, $file->duration_seconds);

        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'course_id' => $course->id,
            'title' => 'সীরাত-৪০',
            'media_provider' => 'r2',
            'audio_file_id' => $file->id,
            'is_published' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $lesson = Lesson::query()->where('title', 'সীরাত-৪০')->firstOrFail();
        $this->assertSame('r2', $lesson->media_provider);
        $this->assertSame($file->id, $lesson->audio_file_id);
        $this->assertNull($lesson->embedUrl());

        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('student.courses.show', $lesson))
            ->assertOk()
            ->assertSee('audioPlayer', false)
            ->assertSee('https://fake-r2.test/'.$file->object_key, false)
            ->assertDontSee('drive.google.com/file', false);
    }

    public function test_a_public_address_is_used_instead_of_signed_links_when_set(): void
    {
        $this->connect();
        app(SettingService::class)->set(['r2_public_url' => 'https://audio.example.com']);
        $file = $this->upload($this->makeAdmin());

        $this->assertSame('https://audio.example.com/'.$file->object_key, app(AudioStorageService::class)->playUrl($file));
    }

    public function test_replacing_and_deleting_lesson_audio_frees_the_old_file(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $course = Course::factory()->create();
        $first = $this->upload($admin, 'one.mp3');

        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'course_id' => $course->id, 'title' => 'ক্লাস', 'media_provider' => 'r2', 'audio_file_id' => $first->id,
        ])->assertRedirect();
        $lesson = Lesson::query()->where('title', 'ক্লাস')->firstOrFail();

        $second = $this->upload($admin, 'two.mp3');
        $this->actingAs($admin)->put(route('admin.lessons.update', $lesson), [
            'course_id' => $course->id, 'title' => 'ক্লাস', 'media_provider' => 'r2', 'audio_file_id' => $second->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertModelMissing($first);
        $this->assertContains($first->object_key, $this->bucket->deleted);
        $this->assertSame($second->id, $lesson->fresh()->audio_file_id);

        $this->actingAs($admin)->delete(route('admin.lessons.destroy', $lesson))->assertRedirect();
        $this->assertModelMissing($second);
        $this->assertContains($second->object_key, $this->bucket->deleted);
    }

    public function test_switching_a_lesson_to_a_drive_link_removes_the_upload(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $file = $this->upload($admin);
        $lesson = Lesson::factory()->create(['media_provider' => 'r2', 'audio_file_id' => $file->id]);

        $this->actingAs($admin)->put(route('admin.lessons.update', $lesson), [
            'course_id' => $lesson->course_id, 'title' => $lesson->title,
            'media_provider' => 'google_drive', 'media_url' => 'https://drive.google.com/file/d/1AbCdEfGhIjK/view',
            'audio_file_id' => $file->id, // stale hidden field must not keep the upload
        ])->assertRedirect()->assertSessionHasNoErrors();

        $lesson->refresh();
        $this->assertNull($lesson->audio_file_id);
        $this->assertSame('1AbCdEfGhIjK', $lesson->media_file_id);
        $this->assertModelMissing($file);
    }

    public function test_uploads_are_refused_for_wrong_types_oversize_files_full_quota_and_when_not_connected(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'a.mp3', 'size' => 100])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->connect();
        app(SettingService::class)->set(['r2_quota_gb' => 1, 'r2_max_file_mb' => 600]);

        $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'virus.exe', 'size' => 100])
            ->assertStatus(422)->assertJsonValidationErrors('file');
        $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'huge.mp3', 'size' => 700 * 1024 ** 2])
            ->assertStatus(422)->assertJsonValidationErrors('file');

        $this->upload($admin, 'big.mp3', 600 * 1024 ** 2);
        $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'more.mp3', 'size' => 500 * 1024 ** 2])
            ->assertStatus(422)->assertJsonPath('errors.file.0', fn ($m) => str_contains($m, 'স্টোরেজে জায়গা নেই'));
        $this->assertSame(1, MediaFile::query()->count());
    }

    public function test_completing_an_upload_that_never_reached_the_bucket_is_refused(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $id = $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'a.mp3', 'size' => 1000])->json('id');

        $this->actingAs($admin)->postJson(route('admin.audio-uploads.complete', $id))->assertStatus(422);
        $this->assertSame(MediaFile::STATUS_PENDING, MediaFile::query()->find($id)->status);

        // A lesson cannot point at a pending file.
        $this->actingAs($admin)->post(route('admin.lessons.store'), [
            'course_id' => Course::factory()->create()->id, 'title' => 'x', 'media_provider' => 'r2', 'audio_file_id' => $id,
        ])->assertSessionHasErrors('audio_file_id');
    }

    public function test_the_bucket_records_the_real_size_not_the_browsers_claim(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $id = $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'a.mp3', 'size' => 1000])->json('id');
        $file = MediaFile::query()->find($id);
        $this->bucket->objects[$file->object_key] = 54321;

        $this->actingAs($admin)->postJson(route('admin.audio-uploads.complete', $file))->assertOk();
        $this->assertSame(54321, $file->fresh()->size_bytes);
    }

    public function test_super_admins_are_alerted_once_per_level_as_storage_fills(): void
    {
        $this->connect();
        app(SettingService::class)->set(['r2_quota_gb' => 1, 'r2_max_file_mb' => 2000]);
        $super = $this->makeSuperAdmin();
        $admin = $this->makeAdmin();

        $this->upload($admin, 'a.mp3', (int) (0.5 * 1024 ** 3));
        $this->assertSame(0, AppNotification::query()->where('user_id', $super->id)->count());

        $this->upload($admin, 'b.mp3', (int) (0.35 * 1024 ** 3)); // 85%
        $this->assertSame(1, AppNotification::query()->where('user_id', $super->id)->where('type', 'storage_alert')->count());
        $this->assertSame(80, app(SettingService::class)->get('r2_alert_level'));

        $this->upload($admin, 'c.mp3', 1024 ** 2); // still ~85% — no new alert level
        $this->assertSame(80, app(SettingService::class)->get('r2_alert_level'));
        $this->assertSame(0, AppNotification::query()->where('user_id', $admin->id)->count(), 'regular admins are not pinged');
    }

    public function test_abandoned_uploads_are_swept_after_a_day_and_unused_files_can_be_deleted(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $id = $this->actingAs($admin)->postJson(route('admin.audio-uploads.store'), ['name' => 'a.mp3', 'size' => 1000])->json('id');
        MediaFile::query()->whereKey($id)->update(['created_at' => now()->subDays(2)]);

        $this->assertSame(1, app(AudioStorageService::class)->sweepAbandoned());
        $this->assertDatabaseMissing('media_files', ['id' => $id]);

        $unused = $this->upload($admin, 'unused.mp3');
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.audio-storage.index'))->assertOk()->assertSee('unused.mp3');
        $this->actingAs($super)->delete(route('admin.audio-storage.files.destroy', $unused))->assertSessionHas('success');
        $this->assertModelMissing($unused);

        // A file in use is never deleted from the dashboard or the uploader's cancel endpoint.
        $used = $this->upload($admin, 'used.mp3');
        Lesson::factory()->create(['media_provider' => 'r2', 'audio_file_id' => $used->id]);
        $this->actingAs($super)->delete(route('admin.audio-storage.files.destroy', $used))->assertSessionHas('error');
        $this->actingAs($admin)->deleteJson(route('admin.audio-uploads.destroy', $used))->assertStatus(409);
        $this->assertModelExists($used);
    }

    public function test_dashboard_shows_usage_by_course(): void
    {
        $this->connect();
        $admin = $this->makeAdmin();
        $course = Course::factory()->create(['title' => 'তাফসীর কোর্স']);
        $file = $this->upload($admin, 'x.mp3', 5 * 1024 ** 2, 1800);
        Lesson::factory()->create(['course_id' => $course->id, 'media_provider' => 'r2', 'audio_file_id' => $file->id]);

        $this->actingAs($this->makeSuperAdmin())->get(route('admin.audio-storage.index'))
            ->assertOk()->assertSee('তাফসীর কোর্স')->assertSee('storage-ring', false);
    }

    public function test_lesson_form_shows_the_uploader_when_connected_and_a_setup_note_when_not(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.lessons.create'))->assertOk()->assertSee(__('media.form_not_ready'));

        $this->connect();
        $this->actingAs($admin)->get(route('admin.lessons.create'))->assertOk()->assertSee('audioUploader', false);
    }

    public function test_sizes_are_formatted_without_eating_whole_number_zeros(): void
    {
        app()->setLocale('en');
        $this->assertSame('500 MB', MediaFile::formatBytes(500 * 1024 ** 2));
        $this->assertSame('10 GB', MediaFile::formatBytes(10 * 1024 ** 3));
        $this->assertSame('2.6 GB', MediaFile::formatBytes(2.6 * 1024 ** 3));
        $this->assertSame('0 B', MediaFile::formatBytes(0));
        $this->assertSame('1:05:09', MediaFile::formatDuration(3909));
    }
}
