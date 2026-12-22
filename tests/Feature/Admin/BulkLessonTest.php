<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\MediaFile;
use App\Services\Courses\BulkLessonService;
use App\Services\Media\AudioBucket;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAudioBucket;
use Tests\TestCase;

/** Many classes at once: one call per finished recording, in the right place, never twice. */
class BulkLessonTest extends TestCase
{
    use RefreshDatabase;

    private FakeAudioBucket $bucket;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bucket = new FakeAudioBucket;
        $this->app->instance(AudioBucket::class, $this->bucket);
        app(SettingService::class)->set(['r2_account_id' => str_repeat('a', 32), 'r2_access_key_id' => 'AKEY123',
            'r2_secret_access_key' => 'secret-value', 'r2_bucket' => 'audio', 'r2_cors_ok' => true]);
        $this->course = Course::factory()->create(['title' => 'সীরাত কোর্স']);
        $this->actingAs($this->makeAdmin());
    }

    private function media(string $status = 'ready', int $seconds = 4500): MediaFile
    {
        $key = 'lessons/'.uniqid().'.mp3';
        $this->bucket->objects[$key] = 1000;

        return MediaFile::query()->create(['object_key' => $key, 'original_name' => 'a.mp3', 'mime' => 'audio/mpeg',
            'size_bytes' => 1000, 'duration_seconds' => $seconds, 'status' => $status]);
    }

    private function existing(string $title, int $order, array $more = []): Lesson
    {
        return Lesson::factory()->create(['course_id' => $this->course->id, 'title' => $title, 'sort_order' => $order, ...$more]);
    }

    private function send(array $data)
    {
        return $this->postJson(route('admin.lessons.bulk.store'), ['course_id' => $this->course->id, 'action' => 'create', ...$data]);
    }

    private function titles(): array
    {
        return Lesson::query()->where('course_id', $this->course->id)->orderBy('sort_order')->pluck('title')->all();
    }

    public function test_a_recording_becomes_a_draft_class_and_the_same_one_is_never_added_twice(): void
    {
        $row = ['number' => 1, 'title' => 'সীরাত-০১: হিজরত', 'held_on' => '2026-12-20', 'audio_file_id' => $this->media()->id];
        $id = $this->send($row)->assertOk()->json('id');
        $this->send($row)->assertOk()->assertJson(['id' => $id]);   // a lost reply, sent again

        $lesson = Lesson::query()->sole();
        $this->assertSame(['r2', false, 75, '১ ঘণ্টা ১৫ মিনিট', '২০ ডিসেম্বর ২০২৬'],
            [$lesson->media_provider, $lesson->is_published, $lesson->duration_minutes, $lesson->duration_label, $lesson->date_label]);

        $this->post(route('admin.lessons.bulk.publish'), ['ids' => [$id]])
            ->assertRedirect(route('admin.lessons.index', ['course' => $this->course->slug]));
        $this->assertTrue($lesson->fresh()->is_published);
    }

    public function test_classes_land_in_number_order_whatever_order_the_uploads_finish_in(): void
    {
        $this->existing('সীরাত-০৫', 4);
        $this->existing('সীরাত-০৭', 5);

        $nine = $this->send(['number' => 9, 'title' => 'বদরের যুদ্ধ', 'audio_file_id' => $this->media()->id])->json('id');
        $this->send(['number' => 10, 'title' => 'সীরাত-১০', 'audio_file_id' => $this->media()->id, 'known' => [$nine => 9]])->assertOk();
        $this->send(['number' => 8, 'title' => 'সীরাত-০৮', 'audio_file_id' => $this->media()->id, 'known' => [$nine => 9]])->assertOk();
        $this->send(['number' => 6, 'title' => 'সীরাত-০৬', 'audio_file_id' => $this->media()->id])->assertOk();

        $this->assertSame(['সীরাত-০৫', 'সীরাত-০৬', 'সীরাত-০৭', 'সীরাত-০৮', 'বদরের যুদ্ধ', 'সীরাত-১০'], $this->titles());
    }

    public function test_a_recording_replaces_the_drive_link_of_an_existing_class_and_frees_an_old_upload(): void
    {
        $drive = $this->existing('সীরাত-০১', 0, ['media_provider' => 'google_drive', 'media_url' => 'https://drive.google.com/file/d/abcdefgh/view',
            'media_file_id' => 'abcdefgh', 'is_published' => true, 'video_url' => 'https://youtu.be/dQw4w9WgXcQ']);
        $first = $this->media();
        $this->send(['action' => 'attach', 'lesson_id' => $drive->id, 'number' => 1, 'audio_file_id' => $first->id])->assertOk();

        $drive->refresh();
        $this->assertSame(['r2', null, $first->id, 'সীরাত-০১', true, 'https://youtu.be/dQw4w9WgXcQ'],
            [$drive->media_provider, $drive->media_url, $drive->audio_file_id, $drive->title, $drive->is_published, $drive->video_url]);

        $this->send(['action' => 'attach', 'lesson_id' => $drive->id, 'number' => 1, 'audio_file_id' => $this->media()->id])->assertOk();
        $this->assertContains($first->object_key, $this->bucket->deleted);
        $this->assertSame(1, Lesson::query()->count());
    }

    public function test_what_is_refused(): void
    {
        $other = Lesson::factory()->create();
        $this->send(['number' => 1, 'title' => 'ক', 'audio_file_id' => $this->media('pending')->id])->assertJsonValidationErrors('audio_file_id');
        $this->send(['number' => 1, 'title' => 'ক'])->assertJsonValidationErrors('audio_file_id');
        $this->send(['number' => 1, 'title' => 'ক', 'video_url' => 'https://vimeo.com/1'])->assertJsonValidationErrors('video_url');
        $this->send(['number' => 1, 'action' => 'attach', 'lesson_id' => $other->id, 'audio_file_id' => $this->media()->id])->assertJsonValidationErrors('lesson_id');

        $this->actingAs($this->makeStudent());
        $this->get(route('admin.lessons.bulk'))->assertForbidden();
        $this->send(['number' => 1, 'title' => 'ক', 'audio_file_id' => $this->media()->id])->assertForbidden();
        $this->assertSame(1, Lesson::query()->count());
    }

    public function test_youtube_links_bring_their_titles_and_become_classes(): void
    {
        Http::fake(fn ($r) => str_contains(urldecode($r->url()), 'dQw4w9WgXcQ') ? Http::response(['title' => 'সীরাত পর্ব-২']) : Http::response('', 401));
        $this->postJson(route('admin.lessons.bulk.youtube'), ['links' => ['https://youtu.be/dQw4w9WgXcQ', 'https://youtu.be/aaaaaaaaaaa', 'https://vimeo.com/5']])
            ->assertOk()->assertJsonPath('videos.0.title', 'সীরাত পর্ব-২')->assertJsonPath('videos.1.title', null)->assertJsonPath('videos.2.id', null);

        $row = ['number' => 2, 'title' => 'সীরাত-০২', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ'];
        $id = $this->send($row)->assertOk()->json('id');
        $this->send($row)->assertOk()->assertJson(['id' => $id]);
        $this->assertSame('none', Lesson::query()->sole()->media_provider);
    }

    public function test_the_page_knows_the_existing_classes(): void
    {
        $lesson = $this->existing('সীরাত-০১', 0);
        $data = collect(app(BulkLessonService::class)->courseData())->firstWhere('id', $this->course->id);
        $this->assertSame(['সীরাত', 1, $lesson->id], [$data['prefix'], $data['lessons'][0]['num'], $data['lessons'][0]['id']]);
        $this->get(route('admin.lessons.bulk', ['course' => $this->course->slug]))->assertOk()->assertSee(__('lessons.bulk_drop'));
        $this->get(route('admin.lessons.index'))->assertOk()->assertSee(__('lessons.bulk_button'));
    }
}
