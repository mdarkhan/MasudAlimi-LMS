<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Public course pages: the first `free_lessons` classes open to anyone, the rest ask to register (owner 2026-12-19). */
class PublicCoursePreviewTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: Course, 1: array<int, Lesson>} */
    private function courseWithLessons(int $free = 2, int $count = 4): array
    {
        $course = Course::factory()->create(['slug' => 'seerat', 'title' => 'সীরাত', 'free_lessons' => $free]);
        $lessons = [];
        foreach (range(1, $count) as $i) {
            $lessons[] = Lesson::factory()->create(['course_id' => $course->id, 'slug' => "class-$i", 'title' => "ক্লাস নম্বর $i", 'sort_order' => $i]);
        }

        return [$course, $lessons];
    }

    public function test_homepage_card_links_to_the_course_page_and_shows_the_free_count(): void
    {
        [$course] = $this->courseWithLessons();
        Course::factory()->create(['slug' => 'tafsir', 'title' => 'তাফসির']); // no classes yet

        $this->get(route('home'))
            ->assertOk()
            ->assertSee(route('courses.show', $course), false)
            ->assertDontSee(route('courses.show', 'tafsir'), false)
            ->assertSee(__('public.courses_free', ['count' => bn(2)]));
    }

    public function test_guest_opens_only_the_first_free_classes(): void
    {
        [$course, $lessons] = $this->courseWithLessons();

        $page = $this->get(route('courses.show', $course))->assertOk();
        $page->assertSee(route('courses.lesson', [$course, $lessons[0]]), false)
            ->assertSee(route('courses.lesson', [$course, $lessons[1]]), false)
            ->assertDontSee(route('courses.lesson', [$course, $lessons[2]]), false)
            ->assertSee(route('register'), false);

        $this->get(route('courses.lesson', [$course, $lessons[1]]))->assertOk()->assertSee('ক্লাস নম্বর 2');
        $this->get(route('courses.lesson', [$course, $lessons[2]]))
            ->assertRedirect(route('courses.show', $course).'#join');
    }

    public function test_free_classes_skip_unpublished_ones_and_zero_opens_none(): void
    {
        [$course, $lessons] = $this->courseWithLessons();
        $lessons[0]->update(['is_published' => false]);

        $this->assertSame([$lessons[1]->id, $lessons[2]->id], $course->freeLessonIds()->all());
        $this->get(route('courses.lesson', [$course, $lessons[0]]))->assertNotFound();

        $course->update(['free_lessons' => 0]);
        $this->get(route('courses.lesson', [$course, $lessons[1]]))->assertRedirect();
    }

    public function test_unpublished_course_and_foreign_lesson_are_not_found(): void
    {
        [$course, $lessons] = $this->courseWithLessons();
        $other = Course::factory()->create(['slug' => 'jummah']);

        $this->get(route('courses.lesson', [$other, $lessons[0]]))->assertNotFound();

        $course->update(['is_published' => false]);
        $this->get(route('courses.show', $course))->assertNotFound();
        $this->get(route('courses.lesson', [$course, $lessons[0]]))->assertNotFound();
    }

    public function test_student_with_access_goes_to_the_full_lesson_page(): void
    {
        [$course, $lessons] = $this->courseWithLessons();
        $student = $this->makeStudent();

        $this->actingAs($student)->get(route('courses.lesson', [$course, $lessons[3]]))
            ->assertRedirect(route('student.courses.show', $lessons[3]->slug));
        $this->actingAs($student)->get(route('courses.show', $course))
            ->assertSee(route('student.courses.show', $lessons[3]->slug), false);
    }

    public function test_student_who_must_enrol_is_asked_to_apply(): void
    {
        [$course, $lessons] = $this->courseWithLessons();
        $student = $this->makeStudent(['course_access' => 'enrollment']);

        $this->actingAs($student)->get(route('courses.show', $course))
            ->assertSee(route('student.courses.index', ['enroll' => $course->id]), false);
        $this->actingAs($student)->get(route('courses.lesson', [$course, $lessons[0]]))->assertOk();
        $this->actingAs($student)->get(route('courses.lesson', [$course, $lessons[2]]))->assertRedirect();
    }

    public function test_admin_sets_free_lessons_and_background_image(): void
    {
        Storage::fake(config('filesystems.uploads_disk'));
        [$course] = $this->courseWithLessons();
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->put(route('admin.courses.update', $course), [
            'title' => $course->title, 'slug' => $course->slug, 'is_published' => 1,
            'free_lessons' => 3,
            'cover' => UploadedFile::fake()->image('cover.jpg', 1600, 900),
        ])->assertRedirect();

        $course->refresh();
        $this->assertSame(3, $course->free_lessons);
        $this->assertNotNull($course->cover_path);
        Storage::disk(config('filesystems.uploads_disk'))->assertExists($course->cover_path);
        $this->get(route('home'))->assertSee($course->coverUrl(), false);

        $old = $course->cover_path;
        $this->actingAs($admin)->put(route('admin.courses.update', $course), [
            'title' => $course->title, 'slug' => $course->slug, 'is_published' => 1,
            'free_lessons' => 3, 'remove_cover' => 1,
        ])->assertRedirect();

        $this->assertNull($course->fresh()->cover_path);
        Storage::disk(config('filesystems.uploads_disk'))->assertMissing($old);

        $this->actingAs($admin)->put(route('admin.courses.update', $course), [
            'title' => $course->title, 'free_lessons' => 999,
        ])->assertSessionHasErrors('free_lessons');
    }

    public function test_cover_falls_back_to_the_sites_own_drawing(): void
    {
        $seerat = Course::factory()->create(['slug' => 'seerat']);
        $other = Course::factory()->create(['slug' => 'no-drawing-here']);

        $this->assertSame(asset('images/courses/seerat.webp'), $seerat->coverUrl());
        $this->assertNull($other->coverUrl());

        Storage::fake(config('filesystems.uploads_disk'));
        $seerat->update(['cover_path' => 'courses/own.webp']);
        $this->assertStringContainsString('courses/own.webp', $seerat->fresh()->coverUrl());
    }

    public function test_sitemap_lists_course_pages_and_only_free_classes(): void
    {
        [$course, $lessons] = $this->courseWithLessons(free: 1);

        $this->get(route('sitemap'))
            ->assertSee(route('courses.show', $course), false)
            ->assertSee(route('courses.lesson', [$course, $lessons[0]]), false)
            ->assertDontSee(route('courses.lesson', [$course, $lessons[1]]), false);
    }
}
