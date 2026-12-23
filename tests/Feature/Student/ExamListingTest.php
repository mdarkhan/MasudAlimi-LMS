<?php

namespace Tests\Feature\Student;

use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\QuizQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\QuizBuilder;
use Tests\TestCase;

class ExamListingTest extends TestCase
{
    use RefreshDatabase;

    public function test_draft_quizzes_are_hidden_from_students(): void
    {
        Quiz::factory()->draft()->create(['title' => 'গোপন খসড়া']);

        $this->actingAs($this->makeStudent())->get(route('student.exams.index'))
            ->assertOk()->assertDontSee('গোপন খসড়া');
    }

    public function test_a_scheduled_upcoming_quiz_is_shown_as_upcoming(): void
    {
        Quiz::factory()->create([
            'title' => 'আসন্ন সীরাত',
            'status' => Quiz::STATUS_SCHEDULED,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(2),
        ]);

        $this->actingAs($this->makeStudent())->get(route('student.exams.index'))
            ->assertOk()
            ->assertSee('আসন্ন সীরাত')
            ->assertSee('আসন্ন পরীক্ষা');
    }

    public function test_an_open_quiz_is_shown_as_running(): void
    {
        Quiz::factory()->create([
            'title' => 'চলমান কুইজ',
            'status' => Quiz::STATUS_PUBLISHED,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
        ]);

        $this->actingAs($this->makeStudent())->get(route('student.exams.index'))
            ->assertOk()->assertSee('চলমান কুইজ')->assertSee('এখন চলছে');
    }

    public function test_a_past_exam_can_be_practised_straight_from_its_card(): void
    {
        $quiz = Quiz::factory()->practice()->create([
            'title' => 'আর্কাইভ অনুশীলন',
            'status' => Quiz::STATUS_ARCHIVED,
            // Window ended → official key safe → practice open (Phase 8 rule).
            'starts_at' => now()->subDays(2),
            'ends_at' => now()->subHour(),
        ]);

        // No questions yet → nothing to practise, so no button.
        $student = $this->makeStudent();
        $start = route('student.practice.start', $quiz);
        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertOk()->assertSee('আর্কাইভ অনুশীলন')->assertDontSee($start, false);

        QuizQuestion::factory()->for($quiz)->create(['is_active' => true]);
        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertOk()->assertSee($start, false)->assertSee(__('exams.practice_go'));

        // Left half-way → continue it (starting again would discard the answers).
        $this->actingAs($student)->post($start)->assertRedirect();
        $attempt = QuizAttempt::query()->where('user_id', $student->id)->where('kind', 'practice')->sole();
        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertOk()->assertSee(route('student.practice.show', $attempt), false)->assertDontSee($start, false);
    }

    public function test_no_practice_button_while_the_exam_is_open_or_its_results_are_not_out(): void
    {
        $open = Quiz::factory()->practice()->create(['status' => Quiz::STATUS_PUBLISHED, 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);
        $waiting = Quiz::factory()->practice()->ended()->create(['result_release_at' => now()->addDay()]);
        foreach ([$open, $waiting] as $quiz) {
            QuizQuestion::factory()->for($quiz)->create(['is_active' => true]);
        }
        $this->assertFalse($waiting->practiceAvailableAt(now()));

        $html = $this->actingAs($this->makeStudent())->get(route('student.exams.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('student.practice.start', $open), $html);
        $this->assertStringNotContainsString(route('student.practice.start', $waiting), $html);
    }

    public function test_a_completed_exam_appears_in_the_completed_group(): void
    {
        $student = $this->makeStudent();
        $quiz = Quiz::factory()->ended()->create(['title' => 'সম্পন্ন কুইজ']);
        QuizAttempt::factory()->for($quiz)->for($student)->create([
            'kind' => 'official', 'status' => 'submitted', 'final_score' => 8, 'total_marks_snapshot' => 10,
        ]);

        $this->actingAs($student)->get(route('student.exams.index'))
            ->assertOk()->assertSee('সম্পন্ন কুইজ')->assertSee('সম্পন্ন');
    }

    // ── Security: the answer key must never reach a student (Part 30) ─────────────

    public function test_the_exams_page_never_leaks_the_answer_key(): void
    {
        $student = $this->makeStudent();
        $quiz = Quiz::factory()->create([
            'title' => 'নিরাপত্তা কুইজ',
            'status' => Quiz::STATUS_PUBLISHED,
            'starts_at' => now()->subMinute(),
            'ends_at' => now()->addHour(),
        ]);
        // Distinctive option bodies so we can prove none of them (correct or not) appear.
        QuizBuilder::for($quiz)->question(
            ['SENTINEL_WRONG_OPTION', 'SENTINEL_CORRECT_OPTION'],
            correctPositions: [2],
        );

        $html = $this->actingAs($student)->get(route('student.exams.index'))->assertOk()->getContent();

        // No option bodies at all, and no answer-key markers.
        $this->assertStringNotContainsString('SENTINEL_CORRECT_OPTION', $html);
        $this->assertStringNotContainsString('SENTINEL_WRONG_OPTION', $html);
        $this->assertStringNotContainsString('is_correct', $html);
        $this->assertStringNotContainsString('correctOption', $html);
        $this->assertStringNotContainsString('correctIndices', $html);
    }

    public function test_an_authenticated_student_still_cannot_read_admin_answer_data(): void
    {
        // Serialising a quiz with options must not expose is_correct even if a
        // developer accidentally passes options to a student view.
        $quiz = Quiz::factory()->create();
        $question = QuizBuilder::for($quiz)->question(['ক', 'খ'], correctPositions: [1]);

        $json = $question->load('options')->toArray();

        foreach ($json['options'] as $option) {
            $this->assertArrayNotHasKey('is_correct', $option, 'is_correct is hidden from serialisation');
        }
    }
}
