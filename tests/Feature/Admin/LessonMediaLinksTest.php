<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The class page's video/audio sources: what staff may paste and what students then get. */
class LessonMediaLinksTest extends TestCase
{
    use RefreshDatabase;

    private function save(array $fields)
    {
        return $this->actingAs($this->makeAdmin())->post(route('admin.lessons.store'), array_merge([
            'course_id' => Course::factory()->create()->id,
            'title' => 'ক্লাস',
            'media_provider' => 'none',
        ], $fields));
    }

    public function test_a_pasted_youtube_embed_code_is_reduced_to_its_link(): void
    {
        $this->save(['video_url' => '<iframe width="560" height="315" src="https://www.youtube.com/embed/dQw4w9WgXcQ?si=abc" title="YouTube video player" allowfullscreen></iframe>'])
            ->assertSessionHasNoErrors();

        $this->assertSame('dQw4w9WgXcQ', Lesson::query()->firstOrFail()->youtubeVideoId());
    }

    public function test_a_non_youtube_video_link_is_refused_instead_of_showing_nothing(): void
    {
        $this->save(['video_url' => 'https://vimeo.com/123456'])->assertSessionHasErrors('video_url');
    }

    public function test_live_and_mobile_links_and_start_times_are_understood(): void
    {
        $this->assertSame('dQw4w9WgXcQ', Lesson::parseYoutubeId('https://www.youtube.com/live/dQw4w9WgXcQ?si=x'));
        $this->assertSame('dQw4w9WgXcQ', Lesson::parseYoutubeId('https://m.youtube.com/watch?feature=share&v=dQw4w9WgXcQ'));
        $this->assertSame(90, (new Lesson(['video_url' => 'https://youtu.be/dQw4w9WgXcQ?t=1m30s']))->youtubeStart());

        $lesson = Lesson::factory()->withVideo('https://youtu.be/dQw4w9WgXcQ?t=95')->create();
        $this->actingAs($this->makeStudent())->get(route('student.courses.show', $lesson))
            ->assertOk()->assertSee('embed/dQw4w9WgXcQ?rel=0&playsinline=1&amp;start=95', false)
            ->assertSee('referrerpolicy="strict-origin-when-cross-origin"', false);
    }

    public function test_a_drive_folder_link_is_refused_but_file_links_in_any_form_work(): void
    {
        $this->save(['media_provider' => 'google_drive', 'media_url' => 'https://drive.google.com/drive/folders/1AbCdEfGhIjKlMn'])
            ->assertSessionHasErrors('media_url');

        $this->assertSame('1AbCdEfGhIjKlMn', Lesson::parseDriveFileId('https://drive.google.com/open?id=1AbCdEfGhIjKlMn'));
        $this->assertSame('1AbCdEfGhIjKlMn', Lesson::parseDriveFileId('https://drive.google.com/file/d/1AbCdEfGhIjKlMn/view?usp=sharing'));
    }

    public function test_a_direct_audio_file_link_plays_in_the_site_player_not_an_iframe(): void
    {
        $lesson = Lesson::factory()->create([
            'media_provider' => 'external',
            'media_url' => 'https://archive.org/download/some-item/class-01.mp3',
        ]);

        $this->actingAs($this->makeStudent())->get(route('student.courses.show', $lesson))
            ->assertOk()
            ->assertSee('audioPlayer', false)
            ->assertSee('src="https://archive.org/download/some-item/class-01.mp3"', false)
            ->assertDontSee('<iframe', false);
    }
}
