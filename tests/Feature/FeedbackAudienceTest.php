<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Course;
use App\Models\FeedbackForm;
use App\Models\FeedbackResponse;
use App\Models\FeedbackTemplate;
use App\Models\Quiz;
use App\Models\QuizAttempt;
use App\Models\User;
use App\Services\Feedback\FeedbackResponseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Course enrolment, form audiences, templates and the public shareable link. */
class FeedbackAudienceTest extends TestCase
{
    use RefreshDatabase;

    private function course(string $title = 'সীরাত'): Course
    {
        return Course::query()->create(['slug' => 'c-'.uniqid(), 'title' => $title, 'sort_order' => 1, 'is_published' => true]);
    }

    private function form(User $admin, array $over = [], bool $open = true): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), array_merge([
            'title' => 'মতামত ফর্ম',
            'questions' => [['type' => 'yes_no', 'body' => 'ভালো লেগেছে?', 'is_required' => '1']],
        ], $over))->assertSessionHasNoErrors();

        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        if ($open) {
            $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertSessionHasNoErrors();
        }

        return $form->fresh();
    }

    private function yes(FeedbackForm $form): array
    {
        $q = $form->questions()->with('options')->first();

        return [$q->id => $q->options[0]->id];
    }

    // ── Enrolment ─────────────────────────────────────────────────────────

    public function test_admin_enrols_students_by_hand_and_from_exam_participants(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeStudent(['name' => 'আব্দুল্লাহ']);
        $b = $this->makeStudent();
        $examTaker = $this->makeStudent();
        $course = $this->course();
        $quiz = Quiz::factory()->create(['course_id' => $course->id]);
        QuizAttempt::factory()->create(['quiz_id' => $quiz->id, 'user_id' => $examTaker->id, 'kind' => QuizAttempt::KIND_OFFICIAL]);

        $this->actingAs($admin)->get(route('admin.courses.students.index', $course))->assertOk()->assertSee('আব্দুল্লাহ');

        $this->actingAs($admin)->post(route('admin.courses.students.store', $course), ['user_ids' => [$a->id, $b->id, $admin->id]])
            ->assertSessionHas('success');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], $course->students()->pluck('users.id')->all(), 'staff are never enrolled');

        $this->actingAs($admin)->post(route('admin.courses.students.from-exams', $course))->assertSessionHas('success');
        $this->assertTrue($course->students()->whereKey($examTaker->id)->exists());

        $this->actingAs($admin)->delete(route('admin.courses.students.destroy', [$course, $b]))->assertSessionHas('success');
        $this->assertFalse($course->students()->whereKey($b->id)->exists());
        $this->assertDatabaseHas('audit_logs', ['action' => 'course.enrolled']);

        $this->actingAs($a)->get(route('admin.courses.students.index', $course))->assertForbidden();
    }

    // ── Audiences ─────────────────────────────────────────────────────────

    public function test_a_course_form_reaches_only_that_courses_students(): void
    {
        $admin = $this->makeAdmin();
        $in = $this->makeStudent();
        $out = $this->makeStudent();
        $course = $this->course();
        $course->students()->attach($in->id);

        $form = $this->form($admin, ['audience' => 'course', 'course_id' => $course->id, 'title' => 'কোর্স ফর্ম']);

        $this->assertDatabaseHas('app_notifications', ['user_id' => $in->id, 'subject_id' => $form->id]);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $out->id, 'subject_id' => $form->id]);

        $this->actingAs($in)->get(route('student.feedback.index'))->assertSee('কোর্স ফর্ম');
        $this->actingAs($out)->get(route('student.feedback.index'))->assertDontSee('কোর্স ফর্ম');
        $this->actingAs($out)->get(route('student.feedback.show', $form))->assertNotFound();
        $this->actingAs($out)->get(route('student.dashboard'))->assertDontSee('id="feedback-heading"', false);
        $this->actingAs($out)->post(route('student.feedback.store', $form), ['answers' => $this->yes($form)])->assertSessionHasErrors('form');

        $this->actingAs($in)->post(route('student.feedback.store', $form), ['answers' => $this->yes($form)])->assertSessionHasNoErrors();
        $report = app(FeedbackResponseService::class)->report($form);
        $this->assertSame([1, 1, 100], [$report['eligible'], $report['student_responses'], $report['rate']]);
    }

    public function test_selected_students_only_and_audience_validation(): void
    {
        $admin = $this->makeAdmin();
        $picked = $this->makeStudent();
        $other = $this->makeStudent();

        $this->actingAs($admin)->post(route('admin.feedback.store'), [
            'title' => 'x', 'audience' => 'selected', 'questions' => [['type' => 'yes_no', 'body' => 'প্রশ্ন']],
        ])->assertSessionHasErrors('recipients');
        $this->actingAs($admin)->post(route('admin.feedback.store'), [
            'title' => 'x', 'audience' => 'course', 'questions' => [['type' => 'yes_no', 'body' => 'প্রশ্ন']],
        ])->assertSessionHasErrors('course_id');

        $form = $this->form($admin, ['audience' => 'selected', 'recipients' => [$picked->id]]);
        $this->assertSame([$picked->id], $form->audienceQuery()->pluck('id')->all());
        $this->actingAs($other)->get(route('student.feedback.show', $form))->assertNotFound();
        $this->actingAs($picked)->get(route('student.feedback.show', $form))->assertOk();
        $this->assertSame(0, app(FeedbackResponseService::class)->pendingCountFor($other));
    }

    public function test_widening_an_open_forms_audience_notifies_only_the_new_students(): void
    {
        $admin = $this->makeAdmin();
        $first = $this->makeStudent();
        $added = $this->makeStudent();
        $form = $this->form($admin, ['audience' => 'selected', 'recipients' => [$first->id]]);
        AppNotification::query()->delete();

        $this->actingAs($admin)->put(route('admin.feedback.update', $form), [
            'title' => $form->title, 'audience' => 'selected', 'recipients' => [$first->id, $added->id],
            'questions' => [['type' => 'yes_no', 'body' => 'ভালো লেগেছে?', 'is_required' => '1']],
        ])->assertSessionHasNoErrors();

        $this->assertSame([$added->id], AppNotification::query()->pluck('user_id')->all());
    }

    // ── Templates ─────────────────────────────────────────────────────────

    public function test_templates_prefill_the_builder_and_forms_can_be_saved_as_templates(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get(route('admin.feedback.create'))->assertOk()
            ->assertSee('কোর্স শেষের মূল্যায়ন')->assertSee(__('feedback.blank_form'));
        $this->actingAs($admin)->get(route('admin.feedback.create', ['template' => 'course_end']))->assertOk()
            ->assertSee('কোর্স শেষের মূল্যায়ন')->assertSee('পরবর্তী কোর্সেও ভর্তি হতে চান?');
        $this->actingAs($admin)->get(route('admin.feedback.create', ['template' => 'blank']))->assertOk();

        $form = $this->form($admin, ['title' => 'আমার নিজের ফর্ম'], open: false);
        $this->actingAs($admin)->post(route('admin.feedback.save-template', $form))->assertSessionHas('success');
        $template = FeedbackTemplate::query()->sole();
        $this->assertSame('আমার নিজের ফর্ম', $template->title);
        $this->assertSame('yes_no', $template->questions[0]['type']);

        $this->actingAs($admin)->get(route('admin.feedback.create'))->assertSee('আমার নিজের ফর্ম');
        $this->actingAs($admin)->get(route('admin.feedback.create', ['template' => 'saved-'.$template->id]))->assertOk()->assertSee('ভালো লেগেছে?');

        $this->actingAs($admin)->delete(route('admin.feedback.templates.destroy', $template))->assertSessionHas('success');
        $this->assertModelMissing($template);
    }

    // ── Public link ───────────────────────────────────────────────────────

    public function test_anyone_with_the_link_can_answer_after_giving_their_details(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $draft = $this->form($admin, ['is_public' => '1', 'title' => 'লিংক ফর্ম'], open: false);
        $this->assertNotNull($draft->public_token);

        // Not reachable while a draft.
        $this->get(route('feedback.share', $draft->public_token))->assertNotFound();

        $this->actingAs($admin)->put(route('admin.feedback.status', $draft), ['action' => 'open']);
        $form = $draft->fresh();
        auth()->logout();

        $this->get(route('feedback.share', $form->public_token))->assertOk()->assertSee('লিংক ফর্ম')->assertSee(__('feedback.public_name'));

        // Name plus phone or email is required.
        $this->post(route('feedback.public.store', $form->public_token), ['name' => 'অতিথি', 'answers' => $this->yes($form)])
            ->assertSessionHasErrors('phone');
        $this->post(route('feedback.public.store', $form->public_token), ['phone' => '01711000000', 'answers' => $this->yes($form)])
            ->assertSessionHasErrors('name');

        $this->post(route('feedback.public.store', $form->public_token), [
            'name' => 'অতিথি শ্রোতা', 'phone' => '01711-000000', 'answers' => $this->yes($form),
        ])->assertRedirect(route('feedback.public.thanks', $form->public_token));

        $response = FeedbackResponse::query()->sole();
        $this->assertSame([null, 'public', 'অতিথি শ্রোতা', '01711-000000'], [$response->user_id, $response->source, $response->respondent_name, $response->respondent_phone]);

        // Public answers count as responses but not toward the students' response rate.
        $report = app(FeedbackResponseService::class)->report($form);
        $this->assertSame([1, 1, 0, 0], [$report['responses'], $report['public_responses'], $report['student_responses'], $report['rate']]);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()
            ->assertSee('অতিথি শ্রোতা')->assertSee('01711-000000')->assertSee(__('feedback.via_link'));
        $this->assertStringContainsString('01711-000000', $this->actingAs($admin)->get(route('admin.feedback.export', $form))->streamedContent());
        $this->assertTrue($student->exists);
    }

    public function test_public_link_honeypot_anonymity_closing_and_regeneration(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin, ['is_public' => '1', 'is_anonymous' => '1']);
        $token = $form->public_token;
        auth()->logout();

        // Anonymous: nothing identifying is asked or stored.
        $this->get(route('feedback.share', $token))->assertOk()->assertDontSee(__('feedback.public_name'));
        $this->post(route('feedback.public.store', $token), ['name' => 'কেউ', 'phone' => '0171', 'answers' => $this->yes($form)])
            ->assertSessionHasNoErrors();
        $this->assertNull(FeedbackResponse::query()->sole()->respondent_name);

        // Honeypot: looks like success, stores nothing.
        $this->post(route('feedback.public.store', $token), ['website' => 'spam', 'answers' => $this->yes($form)])->assertRedirect();
        $this->assertSame(1, FeedbackResponse::query()->count());

        // A new link kills the old one.
        $this->actingAs($admin)->post(route('admin.feedback.regenerate-link', $form))->assertSessionHas('success');
        $this->assertNotSame($token, $form->fresh()->public_token);
        auth()->logout();
        $this->get(route('feedback.share', $token))->assertNotFound();

        // Closed form: the page explains, submitting is refused.
        $newToken = $form->fresh()->public_token;
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        auth()->logout();
        $this->flushSession();   // a different visitor (no "already answered" flag)
        $this->get(route('feedback.share', $newToken))->assertOk()->assertSee(__('feedback.closed_error'));
        $this->post(route('feedback.public.store', $newToken), ['answers' => $this->yes($form)])->assertSessionHasErrors('form');

        // An anonymous form cannot switch its no-login link off (owner decision 2026-12-05).
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), ['title' => $form->title, 'is_public' => '0', 'is_anonymous' => '1']);
        $this->assertTrue($form->fresh()->is_public);
        auth()->logout();
        $this->get(route('feedback.share', $newToken))->assertOk();
    }
}
