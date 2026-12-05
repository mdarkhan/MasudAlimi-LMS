<?php

namespace Tests\Feature;

use App\Models\FeedbackForm;
use App\Models\FeedbackResponse;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** "Respondent's choice": each person stays anonymous or volunteers their identity (owner 2026-12-06). */
class FeedbackOptionalIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function form(User $admin, string $mode = FeedbackForm::IDENTITY_OPTIONAL): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), [
            'title' => 'মতামত ফর্ম',
            'identity_mode' => $mode,
            'questions' => [['type' => 'short_text', 'body' => 'কী ভালো লাগলো?', 'is_required' => '1']],
        ])->assertSessionHasNoErrors();
        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open']);
        auth()->logout();

        return $form->fresh();
    }

    private function answer(FeedbackForm $form): array
    {
        return ['answers' => [$form->questions()->value('id') => 'সব কিছু']];
    }

    public function test_the_builder_offers_three_modes_and_optional_stays_anonymous_and_public(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.feedback.create', ['template' => 'blank']))->assertOk()
            ->assertSee(__('feedback.identity_mode_optional'))->assertSee('name="identity_mode"', false);

        $form = $this->form($admin);
        $this->assertTrue($form->is_anonymous);
        $this->assertTrue($form->identity_optional);
        $this->assertTrue($form->is_public);
        $this->assertSame(FeedbackForm::IDENTITY_OPTIONAL, $form->identityMode());

        $named = $this->form($admin, FeedbackForm::IDENTITY_NAMED);
        $this->assertFalse($named->is_anonymous);
        $this->assertFalse($named->identity_optional);
    }

    public function test_public_respondents_choose_to_identify_or_not(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin);

        $this->get($form->shareUrl())->assertOk()->assertSee(__('feedback.identity_question'));

        // gives identity
        $this->post(route('feedback.public.store', $form->public_token), $this->answer($form) + [
            'identify' => '1',
            'respondent' => ['name' => 'আব্দুল্লাহ', 'roll' => '২৫', 'guardian' => 'আব্দুর রহমান', 'phone' => '01700000000', 'email' => 'a@example.com'],
        ])->assertRedirect();
        // stays anonymous — even if the hidden fields were somehow posted, nothing is kept
        $this->flushSession();
        $this->post(route('feedback.public.store', $form->public_token), $this->answer($form) + [
            'identify' => '0', 'respondent' => ['name' => 'লুকানো'],
        ])->assertRedirect();

        [$given, $hidden] = FeedbackResponse::query()->oldest('id')->get()->all();
        $this->assertSame('আব্দুল্লাহ', $given->respondent_name);
        $this->assertSame('25', $given->respondent_roll);
        $this->assertSame('আব্দুর রহমান', $given->respondent_guardian);
        $this->assertSame('01700000000', $given->respondent_phone);
        $this->assertNull($hidden->respondent_name);

        // a name is required only when identifying
        $this->flushSession();
        $this->post(route('feedback.public.store', $form->public_token), $this->answer($form) + ['identify' => '1', 'respondent' => ['roll' => '9']])
            ->assertSessionHasErrors('respondent.name');

        // staff see the volunteered identity; the other stays "#n"
        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()
            ->assertSee('আব্দুল্লাহ')->assertSee('আব্দুর রহমান')->assertSee(__('feedback.identity_given'))
            ->assertDontSee('লুকানো')->assertSee(__('feedback.respondent', ['n' => bn(2)]));

        $csv = $this->actingAs($admin)->get(route('admin.feedback.export', $form))->streamedContent();
        $this->assertStringContainsString('আব্দুল্লাহ', $csv);
        $this->assertStringContainsString('আব্দুর রহমান', $csv);
        $this->assertStringNotContainsString('লুকানো', $csv);
    }

    public function test_staff_choose_which_answer_the_form_starts_on(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin);
        $this->assertFalse($form->identity_default_given);   // default: "stay anonymous" preselected
        $this->get($form->shareUrl())->assertOk()->assertSee('<div x-data="{ identify: false }"', false);

        $meta = ['title' => $form->title, 'identity_mode' => 'optional', 'identity_default' => 'given', 'audience' => 'all'];
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $meta)->assertSessionHasNoErrors();
        $this->assertTrue($form->fresh()->identity_default_given);
        $this->actingAs($admin)->get(route('admin.feedback.edit', $form))->assertOk()->assertSee(__('feedback.identity_default'));
        auth()->logout();
        $this->get($form->shareUrl())->assertOk()->assertSee('<div x-data="{ identify: true }"', false);

        // only meaningful under "respondent's choice" — switching to fully anonymous clears it
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), ['identity_mode' => 'anonymous', 'identity_default' => 'given'] + $meta)
            ->assertSessionHasNoErrors();
        $this->assertFalse($form->fresh()->identity_default_given);
    }

    public function test_a_logged_in_student_is_never_named_from_their_account(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin);
        $hider = $this->makeStudent(['name' => 'গোপন শিক্ষার্থী', 'roll' => '71']);
        $teller = $this->makeStudent(['name' => 'খোলা শিক্ষার্থী', 'roll' => '72']);

        // the form suggests the student's own details, but nothing is kept unless they choose to identify
        $this->actingAs($hider)->get(route('student.feedback.show', $form))->assertOk()->assertSee('গোপন শিক্ষার্থী');
        $this->actingAs($hider)->post(route('student.feedback.store', $form), $this->answer($form) + ['identify' => '0'])->assertSessionHasNoErrors();
        $this->actingAs($teller)->post(route('student.feedback.store', $form), $this->answer($form) + [
            'identify' => '1', 'respondent' => ['name' => 'খোলা শিক্ষার্থী', 'roll' => '72'],
        ])->assertSessionHasNoErrors();

        $this->actingAs($hider)->get(route('student.feedback.show', $form))->assertSee(__('feedback.identity_you_hid'));
        $this->assertNull(FeedbackResponse::query()->where('user_id', $hider->id)->value('respondent_name'));

        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()
            ->assertSee('খোলা শিক্ষার্থী')->assertDontSee('গোপন শিক্ষার্থী');
    }

    public function test_an_anonymous_form_with_answers_can_switch_to_respondents_choice_without_exposing_anyone(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin, FeedbackForm::IDENTITY_ANONYMOUS);
        $early = $this->makeStudent(['name' => 'আগের উত্তরদাতা']);
        // a fully anonymous form ignores any identity posted
        $this->actingAs($early)->post(route('student.feedback.store', $form), $this->answer($form) + [
            'identify' => '1', 'respondent' => ['name' => 'আগের উত্তরদাতা'],
        ])->assertSessionHasNoErrors();
        $this->assertNull(FeedbackResponse::query()->value('respondent_name'));
        $this->actingAs($admin)->get(route('admin.feedback.edit', $form))->assertOk()->assertSee(__('feedback.identity_mode_locked'));

        $meta = fn (string $mode) => ['title' => $form->title, 'identity_mode' => $mode, 'audience' => 'all'];
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $meta(FeedbackForm::IDENTITY_OPTIONAL))->assertSessionHasNoErrors();
        $this->assertTrue($form->fresh()->identityOptional());
        $this->assertTrue($form->fresh()->is_anonymous);

        // the earlier respondent is still anonymous
        $this->actingAs($admin)->get(route('admin.feedback.results', $form))->assertOk()->assertDontSee('আগের উত্তরদাতা');

        // switching to "named" after answers is refused
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $meta(FeedbackForm::IDENTITY_NAMED))->assertSessionHasErrors();
        $this->assertTrue($form->fresh()->is_anonymous);

        // and back to fully anonymous is fine
        $this->actingAs($admin)->put(route('admin.feedback.update', $form), $meta(FeedbackForm::IDENTITY_ANONYMOUS))->assertSessionHasNoErrors();
        $this->assertFalse($form->fresh()->identityOptional());
    }
}
