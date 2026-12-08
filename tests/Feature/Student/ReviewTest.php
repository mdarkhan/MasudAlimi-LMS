<?php

namespace Tests\Feature\Student;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizOption;
use App\Models\QuizQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Wrong-question practice: only released, closed exams; server-checked; Leitner boxes; never a live key. */
class ReviewTest extends TestCase
{
    use RefreshDatabase;

    private function wrongAnswer(array $quizAttrs): array
    {
        $s = $this->makeStudent();
        $quiz = Quiz::factory()->create($quizAttrs);
        $q = QuizQuestion::factory()->for($quiz)->create(['type' => 'single', 'body' => 'প্রথম ওহি কোথায় নাজিল হয়?', 'explanation' => 'হেরা গুহায়।']);
        $right = QuizOption::factory()->create(['question_id' => $q->id, 'body' => 'হেরা গুহা', 'is_correct' => true]);
        $wrong = QuizOption::factory()->create(['question_id' => $q->id, 'body' => 'সাওর গুহা', 'is_correct' => false]);
        $attempt = QuizAttempt::factory()->create(['quiz_id' => $quiz->id, 'user_id' => $s->id, 'kind' => 'official', 'status' => 'submitted', 'submitted_at' => now()->subDays(2)]);
        DB::table('quiz_answers')->insert(['attempt_id' => $attempt->id, 'question_id' => $q->id, 'is_correct' => false, 'marks_awarded' => 0, 'answered_at' => now()->subDays(2)]);

        return [$s, $right, $wrong];
    }

    public function test_a_wrong_question_from_a_released_exam_comes_back_and_is_checked_on_the_server(): void
    {
        [$s, $right, $wrong] = $this->wrongAnswer(['status' => 'archived', 'results_released_at' => now()->subDay(), 'ends_at' => now()->subDays(2)]);

        $page = $this->actingAs($s)->get(route('student.review.index'))->assertOk()->assertSee('প্রথম ওহি কোথায় নাজিল হয়?');
        $this->assertStringNotContainsString('is_correct', $page->getContent());
        $item = DB::table('review_items')->sole();

        $this->actingAs($s)->postJson(route('student.review.answer'), ['item' => $item->id, 'options' => [$wrong->id]])
            ->assertJson(['correct' => false, 'correct_ids' => [$right->id], 'box' => 1]);
        $this->actingAs($s)->postJson(route('student.review.answer'), ['item' => $item->id, 'options' => [$right->id]])
            ->assertJson(['correct' => true, 'box' => 2, 'explanation' => 'হেরা গুহায়।']);
        $this->assertTrue(now()->addHours(23)->lt(DB::table('review_items')->value('due_at')));

        // A foreign option fails closed; someone else's item is not reachable.
        $this->actingAs($s)->postJson(route('student.review.answer'), ['item' => $item->id, 'options' => [999999]])->assertStatus(422);
        $this->actingAs($this->makeStudent())->postJson(route('student.review.answer'), ['item' => $item->id, 'options' => [$right->id]])->assertNotFound();
    }

    public function test_three_right_answers_in_a_row_master_a_question(): void
    {
        [$s, $right] = $this->wrongAnswer(['status' => 'archived', 'results_released_at' => now()->subDay(), 'ends_at' => now()->subDays(2)]);
        $this->actingAs($s)->get(route('student.review.index'))->assertOk();
        $item = DB::table('review_items')->sole();

        foreach ([[2, false], [3, false], [3, true]] as [$box, $mastered]) {
            DB::table('review_items')->update(['due_at' => now()->subMinute()]);
            $this->actingAs($s)->postJson(route('student.review.answer'), ['item' => $item->id, 'options' => [$right->id]])
                ->assertJson(['correct' => true, 'box' => $box, 'mastered' => $mastered]);
        }
        $this->assertNotNull(DB::table('review_items')->value('mastered_at'));
    }

    public function test_an_unreleased_exam_never_feeds_review(): void
    {
        [$s] = $this->wrongAnswer(['status' => 'archived', 'results_released_at' => null, 'result_release_at' => now()->addDay(), 'ends_at' => now()->subDay()]);

        $this->actingAs($s)->get(route('student.review.index'))->assertOk()->assertDontSee('প্রথম ওহি');
        $this->assertSame(0, DB::table('review_items')->count());
    }
}
