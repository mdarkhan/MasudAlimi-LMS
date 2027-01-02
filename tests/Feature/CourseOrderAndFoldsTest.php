<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Services\Progress\LessonProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** One order of courses everywhere (paid first) and a folder per course in long lists (owner 2027-01-02). */
class CourseOrderAndFoldsTest extends TestCase
{
    use RefreshDatabase;

    private Course $free;

    private Course $paid;

    private Course $paidTwo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->free = Course::factory()->create(['title' => 'ফ্রি-ক', 'sort_order' => 1, 'is_free' => true, 'is_published' => true]);
        $this->paidTwo = Course::factory()->create(['title' => 'পেইড-খ', 'sort_order' => 3, 'is_free' => false, 'is_published' => true]);
        $this->paid = Course::factory()->create(['title' => 'পেইড-ক', 'sort_order' => 2, 'is_free' => false, 'is_published' => true]);
    }

    private function quiz(Course $course, string $title, array $with = []): Quiz
    {
        return Quiz::factory()->create($with + ['course_id' => $course->id, 'title' => $title, 'status' => Quiz::STATUS_ARCHIVED,
            'starts_at' => now()->subDays(9), 'ends_at' => now()->subDays(8), 'result_release_at' => now()->subDays(7), 'leaderboard_visible' => true]);
    }

    public function test_paid_courses_come_first_then_the_order_set_by_staff(): void
    {
        $this->assertSame(['পেইড-ক', 'পেইড-খ', 'ফ্রি-ক'], Course::query()->inOrder()->pluck('title')->all());
        $this->assertSame(['পেইড-ক', 'পেইড-খ', 'ফ্রি-ক'], Course::all()->sortBy(fn (Course $c) => $c->place())->pluck('title')->values()->all());
    }

    public function test_every_course_picker_follows_it(): void
    {
        foreach ([$this->free, $this->paid, $this->paidTwo] as $course) {
            $this->quiz($course, 'পরীক্ষা '.$course->id);
        }
        $order = ['<optgroup label="পেইড কোর্স">', 'পেইড-ক', 'পেইড-খ', '<optgroup label="ফ্রি কোর্স">', 'ফ্রি-ক'];
        $admin = $this->makeSuperAdmin();
        foreach (['admin.lessons.index', 'admin.lessons.create', 'admin.lessons.bulk', 'admin.quizzes.index', 'admin.quizzes.create', 'admin.results.index',
            'admin.announcements.index', 'admin.live-classes.create', 'admin.feedback.create', 'admin.students.create'] as $route) {
            $this->actingAs($admin)->get(route($route, $route === 'admin.feedback.create' ? ['template' => 'blank'] : []))->assertOk()->assertSeeInOrder($order, false);
        }
        foreach (['quiz', 'course'] as $tab) {
            $this->get(route('admin.leaderboards.index', ['tab' => $tab]))->assertOk()->assertSeeInOrder($order, false);
        }
        $this->actingAs($this->makeStudent());
        foreach (['student.leaderboards.overall', 'student.exams.index'] as $route) {
            $this->get(route($route))->assertOk()->assertSeeInOrder($order, false);
        }
    }

    public function test_the_payment_ledger_lists_paid_courses_only(): void
    {
        $this->assertSame(['পেইড-ক', 'পেইড-খ'], $this->actingAs($this->makeSuperAdmin())->get(route('admin.payments.index'))
            ->assertOk()->viewData('courses')->pluck('title')->all());
    }

    public function test_past_exams_lie_in_folders_while_open_ones_stay_in_sight(): void
    {
        $this->quiz($this->free, 'পুরোনো-১');
        $this->quiz($this->free, 'পুরোনো-২');
        $this->quiz($this->paid, 'পুরোনো-৩');
        $this->quiz($this->free, 'চলমান-১', ['status' => Quiz::STATUS_PUBLISHED, 'starts_at' => now()->subHour(), 'ends_at' => now()->addDay()]);
        $waiting = $this->quiz($this->free, 'অপেক্ষা-১', ['status' => Quiz::STATUS_PUBLISHED, 'ends_at' => now()->subHour(), 'result_release_at' => now()->addDay()]);
        $student = $this->makeStudent();
        QuizAttempt::factory()->create(['user_id' => $student->id, 'quiz_id' => $waiting->id, 'kind' => QuizAttempt::KIND_OFFICIAL,
            'status' => QuizAttempt::STATUS_SUBMITTED, 'submitted_at' => now()->subHours(2)]);

        $page = $this->actingAs($student)->get(route('student.exams.index'))->assertOk()
            ->assertSeeInOrder(['চলমান-১', 'অপেক্ষা-১', 'data-fold="'.$this->paid->id.'"', 'পুরোনো-৩', 'data-fold="'.$this->free->id.'"', 'পুরোনো-১', 'পুরোনো-২'], false);
        $this->assertSame(0, preg_match('/<details[^>]*data-fold[^>]*\sopen/', $page->getContent()));
        // a search or one chosen course opens what it found
        $this->get(route('student.exams.index', ['course' => $this->free->id]))->assertSee('পুরোনো-২')->assertDontSee('পুরোনো-৩');
        $this->assertSame(1, preg_match('/<details[^>]*data-fold[^>]*\sopen/', $this->get(route('student.exams.index', ['q' => 'পুরোনো-২']))->getContent()));
    }

    public function test_the_admin_exam_list_has_the_same_folders_and_a_filter_gives_the_table(): void
    {
        $this->quiz($this->free, 'পুরোনো-১');
        $this->quiz($this->paid, 'পুরোনো-৩');
        $this->quiz($this->free, 'নতুন-খসড়া', ['status' => Quiz::STATUS_DRAFT]);
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.quizzes.index'))->assertOk()
            ->assertSeeInOrder(['নতুন-খসড়া', 'data-fold="'.$this->paid->id.'"', 'পুরোনো-৩', 'data-fold="'.$this->free->id.'"', 'পুরোনো-১'], false);
        $this->get(route('admin.quizzes.index', ['course' => $this->free->slug]))->assertOk()->assertDontSee('data-fold', false)->assertSee('পুরোনো-১')->assertDontSee('পুরোনো-৩');
        $this->get(route('admin.quizzes.index', ['sort' => 'title']))->assertOk()->assertDontSee('data-fold', false)->assertSee('পুরোনো-৩');
    }

    public function test_classes_lie_in_folders_for_students_and_staff(): void
    {
        foreach ([$this->free, $this->paid] as $course) {
            Lesson::factory()->count(2)->create(['course_id' => $course->id, 'is_published' => true]);
        }
        $order = ['data-fold="'.$this->paid->id.'"', 'data-fold="'.$this->free->id.'"'];
        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('student.lessons.index'))->assertOk()->assertSeeInOrder($order, false);
        // the courses page shows the courses only, and an older link to one course's classes still arrives
        $this->get(route('student.courses.index'))->assertOk()->assertSeeInOrder(['পেইড-ক', 'পেইড-খ', 'ফ্রি-ক'])->assertDontSee('data-fold', false);
        $this->get(route('student.courses.index').'?course='.$this->free->slug)->assertRedirect(route('student.lessons.index', ['course' => $this->free->slug]));
        $this->get(route('student.lessons.index', ['course' => $this->free->slug]))->assertOk()->assertDontSee('data-fold', false);
        $this->assertSame($this->paid->id, app(LessonProgressService::class)->nextUnviewedLesson($student)->course_id);
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.lessons.index'))->assertOk()->assertSeeInOrder($order, false);
    }

    public function test_results_can_be_narrowed_to_one_course(): void
    {
        $student = $this->makeStudent();
        foreach ([$this->free, $this->paid] as $course) {
            QuizAttempt::factory()->create(['user_id' => $student->id, 'quiz_id' => $this->quiz($course, 'পরীক্ষা '.$course->id)->id,
                'kind' => QuizAttempt::KIND_OFFICIAL, 'status' => QuizAttempt::STATUS_SUBMITTED, 'submitted_at' => now()->subDays($course->is_free ? 8 : 9)]);
        }
        $html = $this->actingAs($student)->get(route('student.results.index'))->assertOk()->getContent();
        // paid first; the folder holding the newest result is the open one
        $this->assertSame(2, preg_match_all('/<details[^>]*data-fold="released-(\d+)"\s*(open)?/', $html, $m));
        $this->assertSame([[(string) $this->paid->id, (string) $this->free->id], ['', 'open']], [$m[1], $m[2]]);
        $attempts = $this->actingAs($this->makeSuperAdmin())->get(route('admin.results.index', ['course_id' => $this->paid->id]))->assertOk()->viewData('attempts');
        $this->assertSame($this->paid->id, $attempts->items()[0]->quiz()->value('course_id'));
        $this->assertCount(1, $attempts->items());
        $csv = $this->get(route('admin.results.export', ['course_id' => $this->paid->id]))->assertOk()->streamedContent();
        $this->assertStringContainsString('পরীক্ষা '.$this->paid->id, $csv);
        $this->assertStringNotContainsString('পরীক্ষা '.$this->free->id, $csv);
    }
}
