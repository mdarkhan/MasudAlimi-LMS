<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\FeedbackForm;
use App\Models\FeedbackResponse;
use App\Models\User;
use App\Services\Feedback\FeedbackResponseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Reminders, the extra question types, "Other" answers and the admin dashboard widget. */
class FeedbackExtrasTest extends TestCase
{
    use RefreshDatabase;

    private function build(User $admin, array $questions, array $over = []): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), array_merge([
            'title' => 'মতামত ফর্ম',
            'questions' => $questions,
        ], $over))->assertSessionHasNoErrors();

        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open'])->assertSessionHasNoErrors();

        return $form->fresh();
    }

    private function simpleForm(User $admin, array $over = []): FeedbackForm
    {
        return $this->build($admin, [['type' => 'yes_no', 'body' => 'ক্লাস ভালো লেগেছে?', 'is_required' => '1']], $over);
    }

    private function answerYes(User $student, FeedbackForm $form): void
    {
        $q = $form->questions()->with('options')->first();
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [$q->id => $q->options[0]->id]])
            ->assertSessionHasNoErrors();
    }

    // ── New question types ────────────────────────────────────────────────

    public function test_yes_no_dropdown_and_scale_questions_store_and_validate(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent();
        $form = $this->build($admin, [
            ['type' => 'yes_no', 'body' => 'আবার ভর্তি হবেন?', 'is_required' => '1', 'options' => ['ভুল', 'অপশন', 'উপেক্ষিত']],
            ['type' => 'dropdown', 'body' => 'কোন ব্যাচ?', 'is_required' => '1', 'options' => ['সকাল', 'বিকাল', 'রাত']],
            ['type' => 'scale', 'body' => 'বন্ধুকে সুপারিশের সম্ভাবনা?', 'is_required' => '1'],
        ]);
        [$yn, $dd, $sc] = $form->questions()->with('options')->get()->all();

        $this->assertSame(['হ্যাঁ', 'না'], $yn->options->pluck('body')->all(), 'yes/no always gets its two fixed options');

        // Scale past 10 and two dropdown picks are refused.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [
            $yn->id => $yn->options[0]->id,
            $dd->id => [$dd->options[0]->id, $dd->options[1]->id],
            $sc->id => 11,
        ]])->assertSessionHasErrors(['answers.'.$dd->id, 'answers.'.$sc->id]);

        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [
            $yn->id => $yn->options[1]->id,
            $dd->id => $dd->options[2]->id,
            $sc->id => 9,
        ]])->assertSessionHasNoErrors();

        $report = app(FeedbackResponseService::class)->report($form);
        $this->assertSame([0, 100], array_column($report['questions'][0]['options'], 'percent'));
        $this->assertSame(9.0, $report['questions'][2]['average']);
        $this->assertSame(10, $report['questions'][2]['max']);
        $this->assertCount(10, $report['questions'][2]['distribution']);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()->assertSee('রাত');
        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertOk()->assertSee('রাত');
    }

    public function test_other_choice_needs_text_only_where_allowed_and_is_reported(): void
    {
        $admin = $this->makeAdmin();
        $student = $this->makeStudent(['name' => 'আব্দুল্লাহ']);
        $form = $this->build($admin, [
            ['type' => 'multiple', 'body' => 'কোথা থেকে জেনেছেন?', 'is_required' => '1', 'allow_other' => '1', 'options' => ['ফেসবুক', 'বন্ধু']],
            ['type' => 'single', 'body' => 'সময় ঠিক আছে?', 'is_required' => '0', 'allow_other' => '0', 'options' => ['হ্যাঁ', 'না']],
            ['type' => 'dropdown', 'body' => 'ব্যাচ', 'is_required' => '0', 'allow_other' => '1', 'options' => ['ক', 'খ']],
        ]);
        [$multi, $single, $dropdown] = $form->questions()->with('options')->get()->all();
        $this->assertTrue($multi->allow_other);
        $this->assertFalse($dropdown->allow_other, 'dropdowns never carry an Other choice');

        // "Other" with no text.
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [$multi->id => ['other']]])
            ->assertSessionHasErrors('answers.'.$multi->id);

        // "Other" on a question that does not allow it.
        $this->actingAs($student)->post(route('student.feedback.store', $form), [
            'answers' => [$multi->id => [$multi->options[0]->id], $single->id => 'other'],
            'other' => [$single->id => 'চেষ্টা'],
        ])->assertSessionHasErrors('answers.'.$single->id);
        $this->assertSame(0, FeedbackResponse::query()->count());

        $this->actingAs($student)->post(route('student.feedback.store', $form), [
            'answers' => [$multi->id => [$multi->options[0]->id, 'other']],
            'other' => [$multi->id => 'ইউটিউব চ্যানেল'],
        ])->assertSessionHasNoErrors();

        $answer = FeedbackResponse::query()->sole()->answers()->where('feedback_question_id', $multi->id)->first();
        $this->assertSame('ইউটিউব চ্যানেল', $answer->text_value);
        $this->assertSame([$multi->options[0]->id], $answer->options()->pluck('feedback_options.id')->all());

        $row = app(FeedbackResponseService::class)->report($form)['questions'][0];
        $other = collect($row['options'])->firstWhere('is_other', true);
        $this->assertSame(1, $other['count']);
        $this->assertSame('ইউটিউব চ্যানেল', $row['other_texts'][0]['text']);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()->assertSee('ইউটিউব চ্যানেল');
        $this->assertStringContainsString('ইউটিউব চ্যানেল', $this->actingAs($admin)->get(route('admin.feedback.export', $form))->streamedContent());
        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertOk()->assertSee('ইউটিউব চ্যানেল');
    }

    // ── Non-responders & manual reminder ──────────────────────────────────

    public function test_results_list_who_has_not_answered_and_a_reminder_reaches_only_them(): void
    {
        $admin = $this->makeAdmin();
        $done = $this->makeStudent(['name' => 'উত্তরদাতা']);
        $waiting = $this->makeStudent(['name' => 'অপেক্ষমাণ']);
        $suspended = $this->makeStudent(['name' => 'স্থগিত', 'status' => User::STATUS_SUSPENDED]);
        $form = $this->simpleForm($admin);
        $this->answerYes($done, $form);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()
            ->assertSee('অপেক্ষমাণ')->assertDontSee('স্থগিত')
            ->assertSee(__('feedback.not_answered_count', ['n' => bn(1)]));

        AppNotification::query()->delete();
        $this->actingAs($admin)->post(route('admin.feedback.remind', $form))->assertSessionHas('success');

        $this->assertDatabaseHas('app_notifications', ['user_id' => $waiting->id, 'type' => 'feedback', 'subject_id' => $form->id]);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $done->id]);
        $this->assertDatabaseMissing('app_notifications', ['user_id' => $suspended->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'feedback.reminded']);
        $this->assertNotNull($form->fresh()->reminded_at);

        // A second click within the cooldown is refused; after it, allowed again.
        $this->actingAs($admin)->post(route('admin.feedback.remind', $form))->assertSessionHasErrors('remind');
        $this->travel(61)->minutes();
        $this->actingAs($admin)->post(route('admin.feedback.remind', $form))->assertSessionHasNoErrors();
    }

    public function test_anonymous_results_hide_non_responder_names_and_closed_forms_cannot_be_reminded(): void
    {
        $admin = $this->makeAdmin();
        $this->makeStudent(['name' => 'গোপন শিক্ষার্থী']);
        $form = $this->simpleForm($admin, ['is_anonymous' => '1']);

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()
            ->assertDontSee('গোপন শিক্ষার্থী')->assertSee(__('feedback.not_answered_anon'));

        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        $this->actingAs($admin)->post(route('admin.feedback.remind', $form))->assertSessionHasErrors('remind');
    }

    // ── Automatic closing reminder ────────────────────────────────────────

    public function test_closing_reminder_goes_once_within_24_hours_and_again_for_a_new_deadline(): void
    {
        $admin = $this->makeAdmin();
        $done = $this->makeStudent();
        $waiting = $this->makeStudent();
        $form = $this->simpleForm($admin, ['closes_at' => now()->addDays(3)->format('Y-m-d H:i')]);
        $this->answerYes($done, $form);
        AppNotification::query()->delete();

        // Three days out: nothing yet.
        $this->artisan('feedback:send-reminders')->assertSuccessful();
        $this->assertSame(0, AppNotification::query()->count());

        // Inside the last 24 hours: once, to the non-responder only.
        $this->travel(50)->hours();
        $this->artisan('feedback:send-reminders')->assertSuccessful();
        $this->assertSame([$waiting->id], AppNotification::query()->pluck('user_id')->all());
        $this->assertNotNull($form->fresh()->closing_reminder_sent_at);

        AppNotification::query()->delete();
        $this->artisan('feedback:send-reminders');
        $this->assertSame(0, AppNotification::query()->count(), 'never twice for the same deadline');

        // The admin extends the deadline: the flag resets, so the new deadline earns its own reminder later.
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), [
            'title' => $form->title, 'closes_at' => now()->addDays(2)->format('Y-m-d H:i'),
        ])->assertSessionHasNoErrors();
        $this->assertNull($form->fresh()->closing_reminder_sent_at);
        $this->travel(26)->hours();
        $this->artisan('feedback:send-reminders');
        $this->assertSame([$waiting->id], AppNotification::query()->pluck('user_id')->all());
    }

    // ── Admin dashboard widget ────────────────────────────────────────────

    public function test_admin_dashboard_shows_open_forms_with_their_response_rate(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->makeStudent();
        $this->makeStudent();
        $form = $this->simpleForm($admin, ['title' => 'ড্যাশবোর্ড উইজেট ফর্ম']);
        $this->answerYes($a, $form);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(__('feedback.widget_title'))->assertSee('ড্যাশবোর্ড উইজেট ফর্ম')
            ->assertSee(bn(50).'%');

        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertDontSee('ড্যাশবোর্ড উইজেট ফর্ম');
    }
}
