<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\FeedbackAnswer;
use App\Models\FeedbackForm;
use App\Models\User;
use App\Services\Feedback\FeedbackFormService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A form stays editable after responses arrive: rows are updated in place by id, so a spelling fix keeps
 * every answer; deleting answered rows deletes those answers; an answered question's type is frozen
 * (except single → multiple); "Other" with answers stays on; anonymity never flips.
 */
class FeedbackEditAfterResponsesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private FeedbackForm $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = $this->makeAdmin();
        $this->actingAs($this->admin)->post(route('admin.feedback.store'), [
            'title' => 'শিক্ষাগত যোগ্যতা জরিপ',
            'questions' => [
                ['type' => 'single', 'body' => 'আপনার শিক্ষাগত যোগ্যাতা কী?', 'is_required' => '1', 'allow_other' => '1', 'options' => ['মাস্টার্স', 'অনার্স', 'হাফেজ']],
                ['type' => 'rating', 'body' => 'রেটিং দিন', 'is_required' => '0'],
            ],
        ])->assertSessionHasNoErrors();
        $this->form = FeedbackForm::query()->latest('id')->firstOrFail();
        $this->actingAs($this->admin)->put(route('admin.feedback.status', $this->form), ['action' => 'open']);
    }

    /** Builder payload built from the current rows; $edit may change it before posting. */
    private function payload(?callable $edit = null): array
    {
        $questions = $this->form->questions()->with('options')->get()->map(fn ($q) => [
            'id' => $q->id, 'type' => $q->type, 'body' => $q->body, 'is_required' => $q->is_required ? '1' : '0',
            'allow_other' => $q->allow_other ? '1' : '0',
            'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'body' => $o->body])->all(),
        ])->all();
        if ($edit) {
            $questions = $edit($questions);
        }

        return ['title' => $this->form->title, 'is_anonymous' => '0', 'builder_sync' => '1', 'questions' => $questions];
    }

    private function save(array $payload)
    {
        return $this->actingAs($this->admin)->put(route('admin.feedback.update', $this->form), $payload);
    }

    private function answer(int $optionIndex, ?string $other = null): User
    {
        $student = $this->makeStudent();
        $q = $this->form->questions()->with('options')->get();
        $answers = [$q[0]->id => $other !== null ? 'other' : $q[0]->options[$optionIndex]->id, $q[1]->id => 4];
        $this->actingAs($student)->post(route('student.feedback.store', $this->form), [
            'answers' => $answers, 'other' => $other !== null ? [$q[0]->id => $other] : [],
        ])->assertSessionHasNoErrors();

        return $student;
    }

    public function test_spelling_fix_keeps_answers_and_ids_and_is_audited(): void
    {
        $this->answer(0);
        $q = $this->form->questions()->with('options')->first();
        $optionId = $q->options[0]->id;

        $this->save($this->payload(function ($qs) {
            $qs[0]['body'] = 'আপনার শিক্ষাগত যোগ্যতা কী?';
            $qs[0]['options'][0]['body'] = 'মাস্টার্স কমপ্লিট';

            return $qs;
        }))->assertSessionHasNoErrors();

        $q->refresh()->load('options');
        $this->assertSame('আপনার শিক্ষাগত যোগ্যতা কী?', $q->body);
        $this->assertSame($optionId, $q->options[0]->id);
        $this->assertSame('মাস্টার্স কমপ্লিট', $q->options[0]->body);
        $this->assertSame(1, DB::table('feedback_answer_options')->where('feedback_option_id', $optionId)->count());

        $log = AuditLog::query()->where('action', 'feedback.structure_edited')->latest('id')->firstOrFail();
        $this->assertSame(1, $log->after['questions_edited']);
        $this->assertSame(1, $log->after['options_edited']);
        $this->assertSame(0, $log->after['answers_removed']);

        $this->actingAs($this->admin)->get(route('admin.feedback.results', $this->form))->assertOk()->assertSee('মাস্টার্স কমপ্লিট');
    }

    public function test_options_and_questions_can_be_added(): void
    {
        $this->answer(1);

        $this->save($this->payload(function ($qs) {
            $qs[0]['options'][] = ['id' => '', 'body' => 'মাওলানা'];
            $qs[] = ['id' => '', 'type' => 'short_text', 'body' => 'আপনার এলাকা?', 'is_required' => '0'];

            return $qs;
        }))->assertSessionHasNoErrors();

        $this->assertSame(3, $this->form->questions()->count());
        $this->assertSame(['মাস্টার্স', 'অনার্স', 'হাফেজ', 'মাওলানা'], $this->form->questions()->first()->options()->pluck('body')->all());
        $this->assertSame(2, FeedbackAnswer::query()->count(), 'existing answers untouched');
    }

    public function test_deleting_an_answered_option_deletes_only_those_answers(): void
    {
        $this->answer(0);
        $this->answer(1);

        $this->save($this->payload(function ($qs) {
            array_splice($qs[0]['options'], 0, 1);   // drop "মাস্টার্স"

            return $qs;
        }))->assertSessionHasNoErrors();

        $q = $this->form->questions()->first();
        $this->assertSame(['অনার্স', 'হাফেজ'], $q->options()->pluck('body')->all());
        // The student who picked only the deleted option no longer has an answer to that question.
        $this->assertSame(1, FeedbackAnswer::query()->where('feedback_question_id', $q->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'feedback.structure_edited')->latest('id')->first()->after['answers_removed']);
    }

    public function test_deleting_an_answered_question_deletes_its_answers(): void
    {
        $this->answer(0);
        $ratingId = $this->form->questions()->get()[1]->id;

        $this->save($this->payload(fn ($qs) => [$qs[0]]))->assertSessionHasNoErrors();

        $this->assertSame(1, $this->form->questions()->count());
        $this->assertSame(0, FeedbackAnswer::query()->where('feedback_question_id', $ratingId)->count());
    }

    public function test_answered_type_is_frozen_except_single_to_multiple(): void
    {
        $this->answer(0);

        $this->save($this->payload(function ($qs) {
            $qs[1]['type'] = 'scale';

            return $qs;
        }))->assertSessionHasErrors('questions');
        $this->assertSame('rating', $this->form->questions()->get()[1]->type);

        $this->save($this->payload(function ($qs) {
            $qs[0]['type'] = 'multiple';

            return $qs;
        }))->assertSessionHasNoErrors();
        $this->assertSame('multiple', $this->form->questions()->first()->type);

        // And back to single is refused: a multi-pick answer would no longer fit.
        $this->save($this->payload(function ($qs) {
            $qs[0]['type'] = 'single';

            return $qs;
        }))->assertSessionHasErrors('questions');
    }

    public function test_unanswered_question_type_may_still_change(): void
    {
        $this->save($this->payload(function ($qs) {
            $qs[1]['type'] = 'paragraph';

            return $qs;
        }))->assertSessionHasNoErrors();
        $this->assertSame('paragraph', $this->form->questions()->get()[1]->type);
    }

    public function test_other_cannot_be_switched_off_while_other_answers_exist(): void
    {
        $this->answer(0, other: 'দাওরায়ে হাদীস');

        $this->save($this->payload(function ($qs) {
            $qs[0]['allow_other'] = '0';

            return $qs;
        }))->assertSessionHasErrors('questions');
        $this->assertTrue($this->form->questions()->first()->allow_other);
    }

    public function test_foreign_ids_fail_closed(): void
    {
        $this->answer(0);
        $this->actingAs($this->admin)->post(route('admin.feedback.store'), [
            'title' => 'অন্য ফর্ম',
            'questions' => [['type' => 'single', 'body' => 'প্রশ্ন', 'options' => ['ক', 'খ']]],
        ]);
        $foreign = FeedbackForm::query()->latest('id')->first()->questions()->with('options')->first();

        $this->save($this->payload(function ($qs) use ($foreign) {
            $qs[0]['options'][0]['id'] = $foreign->options[0]->id;

            return $qs;
        }))->assertSessionHasErrors('questions');

        $this->save($this->payload(function ($qs) use ($foreign) {
            $qs[1]['id'] = $foreign->id;

            return $qs;
        }))->assertSessionHasErrors('questions');

        $this->assertSame(['মাস্টার্স', 'অনার্স', 'হাফেজ'], $this->form->questions()->first()->options()->pluck('body')->all());
    }

    public function test_builder_shows_answer_counts_and_warning_text(): void
    {
        $this->answer(0);
        $this->answer(0);

        $this->actingAs($this->admin)->get(route('admin.feedback.edit', $this->form))->assertOk()
            ->assertSee(__('feedback.locked_notice'));

        $q = $this->form->questions()->with('options')->first();
        $counts = app(FeedbackFormService::class)->answerCounts($this->form);
        $this->assertSame(2, $counts['questions'][$q->id]);
        $this->assertSame(2, $counts['options'][$q->options[0]->id]);
        $this->assertArrayNotHasKey($q->options[1]->id, $counts['options']);
    }
}
