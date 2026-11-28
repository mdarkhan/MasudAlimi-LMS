<?php

namespace Tests\Feature;

use App\Models\FeedbackForm;
use App\Models\FeedbackQuestion;
use App\Models\FeedbackResponse;
use App\Models\User;
use App\Services\Feedback\FeedbackResponseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedbackFormTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return array_merge([
            'title' => 'সীরাত কোর্স নিয়ে মতামত',
            'description' => 'আপনার সৎ মতামত দিন',
            'is_anonymous' => '0',
            'questions' => [
                ['type' => 'single', 'body' => 'ক্লাসের সময় কেমন?', 'is_required' => '1', 'options' => ['ভালো', 'খারাপ', '']],
                ['type' => 'multiple', 'body' => 'কোনগুলো ভালো লেগেছে?', 'is_required' => '0', 'options' => ['ভিডিও', 'নোট', 'পরীক্ষা']],
                ['type' => 'rating', 'body' => 'সামগ্রিক রেটিং', 'is_required' => '1'],
                ['type' => 'paragraph', 'body' => 'আর কিছু বলবেন?', 'is_required' => '0'],
            ],
        ], $over);
    }

    private function makeForm(User $admin, array $over = []): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), $this->payload($over))->assertRedirect();

        return FeedbackForm::query()->latest('id')->firstOrFail();
    }

    private function openForm(User $admin, FeedbackForm $form): void
    {
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertRedirect();
    }

    /** @return array<int, mixed> */
    private function answers(FeedbackForm $form, array $over = []): array
    {
        $q = $form->questions()->with('options')->get()->values();

        return array_replace([
            $q[0]->id => $q[0]->options[0]->id,
            $q[1]->id => [$q[1]->options[0]->id, $q[1]->options[2]->id],
            $q[2]->id => 4,
            $q[3]->id => 'জাযাকাল্লাহ',
        ], $over);
    }

    public function test_admin_builds_a_form_which_starts_as_a_hidden_draft(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);

        $this->assertSame(FeedbackForm::STATUS_DRAFT, $form->status);
        $this->assertSame(['single', 'multiple', 'rating', 'paragraph'], $form->questions->pluck('type')->all());
        $this->assertSame(['ভালো', 'খারাপ'], $form->questions[0]->options->pluck('body')->all(), 'blank option rows are dropped');
        $this->assertDatabaseHas('audit_logs', ['action' => 'feedback.created']);

        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertNotFound();
        $this->actingAs($student)->get(route('student.feedback.index'))->assertOk()->assertDontSee('সীরাত কোর্স নিয়ে মতামত');
    }

    public function test_choice_questions_need_two_distinct_options(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->post(route('admin.feedback.store'), $this->payload([
            'questions' => [['type' => 'single', 'body' => 'প্রশ্ন', 'options' => ['এক']]],
        ]))->assertSessionHasErrors('questions.0.options');

        $this->actingAs($admin)->post(route('admin.feedback.store'), $this->payload([
            'questions' => [['type' => 'multiple', 'body' => 'প্রশ্ন', 'options' => ['এক', 'এক ']]],
        ]))->assertSessionHasErrors('questions.0.options');

        $this->assertSame(0, FeedbackForm::query()->count());
    }

    public function test_students_cannot_reach_the_admin_builder(): void
    {
        $student = $this->makeStudent();

        $this->actingAs($student)->get(route('admin.feedback.index'))->assertForbidden();
        $this->actingAs($student)->post(route('admin.feedback.store'), $this->payload())->assertForbidden();
    }

    public function test_opening_notifies_active_students_and_shows_the_form(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $suspended = $this->makeStudent(['status' => User::STATUS_SUSPENDED]);
        $form = $this->makeForm($admin);

        $this->openForm($admin, $form);

        $this->assertSame(FeedbackForm::STATUS_OPEN, $form->fresh()->status);
        $this->assertNotNull($form->fresh()->published_at);
        $this->assertDatabaseHas('app_notifications', ['user_id' => $student->id, 'type' => 'feedback', 'subject_id' => $form->id]);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $suspended->id, 'type' => 'feedback']);

        $this->actingAs($student)->get(route('student.feedback.index'))->assertOk()->assertSee('সীরাত কোর্স নিয়ে মতামত');
        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertOk()->assertSee('ক্লাসের সময় কেমন?');
    }

    public function test_a_student_submits_once_and_answers_are_stored(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);

        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)])
            ->assertRedirect(route('student.feedback.show', $form))->assertSessionHas('success');

        $response = FeedbackResponse::query()->sole();
        $this->assertSame($student->id, $response->user_id);
        $this->assertSame(4, $response->answers()->whereNotNull('rating_value')->value('rating_value'));
        $this->assertSame(2, $response->answers()->where('feedback_question_id', $form->questions[1]->id)->first()->options()->count());

        // A second attempt is refused and nothing new is stored.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)])
            ->assertSessionHasErrors('form');
        $this->assertSame(1, FeedbackResponse::query()->count());
    }

    public function test_required_questions_and_foreign_options_are_rejected(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $other = $this->makeForm($admin, ['title' => 'অন্য ফর্ম']);
        $this->openForm($admin, $form);
        $q = $form->questions;

        // Required rating missing.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [$q[2]->id => ''])])
            ->assertSessionHasErrors('answers.'.$q[2]->id);

        // An option id from another form's question — fails closed, never silently dropped.
        $foreign = $other->questions[0]->options[0]->id;
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [$q[0]->id => $foreign])])
            ->assertSessionHasErrors('answers.'.$q[0]->id);

        // Two picks on a single-choice question; rating out of range.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [
            $q[0]->id => [$q[0]->options[0]->id, $q[0]->options[1]->id],
            $q[2]->id => 9,
        ])])->assertSessionHasErrors(['answers.'.$q[0]->id, 'answers.'.$q[2]->id]);

        $this->assertSame(0, FeedbackResponse::query()->count());

        // Optional questions may be left blank.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [$q[1]->id => [], $q[3]->id => ''])])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, FeedbackResponse::query()->sole()->answers()->count());
    }

    public function test_closed_or_expired_forms_take_no_answers(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);

        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)])
            ->assertSessionHasErrors('form');

        // Reopened, then its closing time passes.
        $this->openForm($admin, $form);
        $form->forceFill(['closes_at' => now()->addHour()])->save();
        $this->travel(2)->hours();
        $this->assertSame('closed', $form->fresh()->effectiveStatus());
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)])
            ->assertSessionHasErrors('form');

        $this->assertSame(0, FeedbackResponse::query()->count());
    }

    public function test_structure_and_anonymity_freeze_once_someone_answers(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)]);

        // Metadata still editable; posted questions are ignored because the request carries none when locked.
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $this->payload([
            'title' => 'নতুন শিরোনাম',
            'questions' => [['type' => 'short_text', 'body' => 'বদলানো প্রশ্ন']],
        ]))->assertRedirect();

        $form->refresh();
        $this->assertSame('নতুন শিরোনাম', $form->title);
        $this->assertSame(4, $form->questions()->count());
        $this->assertSame('ক্লাসের সময় কেমন?', $form->questions()->first()->body);

        // Flipping anonymity after responses would change who is visible — refused.
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $this->payload(['is_anonymous' => '1']))
            ->assertSessionHasErrors('questions');
        $this->assertFalse($form->fresh()->is_anonymous);
    }

    public function test_results_summarise_answers_and_anonymous_forms_hide_names(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeStudent(['name' => 'আব্দুল্লাহ']);
        $b = $this->makeStudent(['name' => 'আব্দুর রহমান']);
        $form = $this->makeForm($admin, ['is_anonymous' => '1']);
        $this->openForm($admin, $form);
        $q = $form->questions;

        $this->actingAs($a)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [$q[3]->id => 'খুব উপকারী'])]);
        $this->actingAs($b)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form, [$q[0]->id => $q[0]->options[1]->id, $q[2]->id => 5])]);

        $report = app(FeedbackResponseService::class)->report($form->fresh());
        $this->assertSame(2, $report['responses']);
        $this->assertSame([50, 50], array_column($report['questions'][0]['options'], 'percent'));
        $this->assertSame(4.5, $report['questions'][2]['average']);
        $this->assertNull($report['questions'][3]['texts'][0]['name']);

        $page = $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk();
        $page->assertSee('খুব উপকারী')->assertDontSee('আব্দুল্লাহ')->assertDontSee('আব্দুর রহমান');

        $csv = $this->actingAs($admin)->get(route('admin.feedback.export', $form))->assertOk()->streamedContent();
        $this->assertStringContainsString('খুব উপকারী', $csv);
        $this->assertStringNotContainsString('আব্দুল্লাহ', $csv);
    }

    public function test_named_results_show_who_answered(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeStudent(['name' => 'আব্দুল্লাহ']);
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);
        $this->actingAs($a)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)]);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()->assertSee('আব্দুল্লাহ');
        $this->assertStringContainsString('আব্দুল্লাহ', $this->actingAs($admin)->get(route('admin.feedback.export', $form))->streamedContent());
    }

    public function test_duplicate_and_delete(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)]);

        $this->actingAs($admin)->post(route('admin.feedback.duplicate', $form))->assertRedirect();
        $copy = FeedbackForm::query()->latest('id')->first();
        $this->assertNotSame($form->id, $copy->id);
        $this->assertSame(FeedbackForm::STATUS_DRAFT, $copy->status);
        $this->assertSame(4, $copy->questions()->count());
        $this->assertSame(0, $copy->responses()->count());

        $this->actingAs($admin)->delete(route('admin.feedback.destroy', $form))->assertRedirect(route('admin.feedback.index'));
        $this->assertModelMissing($form);
        $this->assertSame(0, FeedbackResponse::query()->count());
        $this->assertDatabaseMissing('app_notifications', ['subject_type' => 'feedback_form', 'subject_id' => $form->id]);
    }

    public function test_student_badge_counts_unanswered_open_forms_and_pages_render(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);
        $this->openForm($admin, $form);

        $service = app(FeedbackResponseService::class);
        $this->assertSame(1, $service->pendingCountFor($student));

        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)]);
        $this->assertSame(0, $service->pendingCountFor($student));

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk()->assertSee('সীরাত কোর্স নিয়ে মতামত');
        $this->actingAs($admin)->get(route('admin.feedback.create'))->assertOk();
        $this->actingAs($admin)->get(route('admin.feedback.edit', $form))->assertOk();
        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertOk()->assertSee(__('feedback.thanks_title'));
    }

    public function test_a_form_cannot_open_without_questions_or_after_its_close_time(): void
    {
        $admin = $this->makeAdmin();
        $form = FeedbackForm::query()->create(['title' => 'ফাঁকা', 'status' => 'draft']);

        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertSessionHasErrors('status');
        $this->assertSame('draft', $form->fresh()->status);

        $form = $this->makeForm($admin, ['closes_at' => now()->subHour()->format('Y-m-d H:i')]);
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertSessionHasErrors('status');
        $this->assertSame(FeedbackQuestion::TYPE_SINGLE, $form->questions()->first()->type);
    }

    public function test_the_dashboard_shows_an_open_form_only_until_the_student_answers(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->makeForm($admin);

        // Draft: not on the dashboard.
        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertDontSee('id="feedback-heading"', false);

        $this->openForm($admin, $form);
        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()
            ->assertSee('id="feedback-heading"', false)->assertSee('সীরাত কোর্স নিয়ে মতামত')
            ->assertSee(route('student.feedback.show', $form), false);

        // Answered: gone from the dashboard, still listed under Feedback.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => $this->answers($form)]);
        $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertDontSee('id="feedback-heading"', false);
        $this->actingAs($student)->get(route('student.feedback.index'))->assertOk()->assertSee('সীরাত কোর্স নিয়ে মতামত');

        // Another student who never answered loses the card once the form closes.
        $late = $this->makeStudent();
        $this->actingAs($late)->get(route('student.dashboard'))->assertSee('id="feedback-heading"', false);
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        $this->actingAs($late)->get(route('student.dashboard'))->assertOk()->assertDontSee('id="feedback-heading"', false);
    }
}
