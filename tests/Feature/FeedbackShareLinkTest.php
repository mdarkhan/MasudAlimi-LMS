<?php

namespace Tests\Feature;

use App\Http\Controllers\FeedbackShareController;
use App\Models\FeedbackForm;
use App\Models\User;
use App\Support\Slug;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The readable /f/{slug} link staff share with students. */
class FeedbackShareLinkTest extends TestCase
{
    use RefreshDatabase;

    private function form(User $admin, array $over = [], bool $open = true): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), array_merge([
            'title' => 'রমযান মাহফিল নিয়ে মতামত',
            'questions' => [['type' => 'yes_no', 'body' => 'ভালো লেগেছে?', 'is_required' => '1']],
        ], $over))->assertSessionHasNoErrors();
        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        if ($open) {
            $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open']);
        }
        auth()->logout();

        return $form->fresh();
    }

    public function test_slug_is_built_from_the_title_and_kept_unique(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->form($admin);
        $b = $this->form($admin);

        // Bengali titles become English-only links.
        $this->assertSame('ramayan-mahaphil-niye-matamat', $a->slug);
        $this->assertSame('ramayan-mahaphil-niye-matamat-2', $b->slug);
        $this->assertStringEndsWith('/f/ramayan-mahaphil-niye-matamat', $a->shareUrl());
        $this->assertTrue(Slug::isLatin($a->slug));
    }

    public function test_guest_is_sent_to_login_then_straight_to_the_form(): void
    {
        $form = $this->form($this->makeAdmin());
        $student = $this->makeStudent(['roll' => '77', 'password' => 'secret-pass-1']);

        $this->get($form->shareUrl())->assertRedirect(route('login'));
        $this->get(route('login'))->assertSee($form->title)->assertSee(__('feedback.share_login_hint'));

        $this->post(route('login.store'), ['identifier' => '77', 'password' => 'secret-pass-1'])
            ->assertRedirect($form->shareUrl());
        $this->get($form->shareUrl())->assertRedirect(route('student.feedback.show', $form));
        $this->get(route('student.feedback.show', $form))->assertOk()->assertSee('ভালো লেগেছে?');
        $this->assertNull(session(FeedbackShareController::SESSION_KEY));
    }

    public function test_logged_in_student_goes_to_the_form_and_sees_already_submitted(): void
    {
        $form = $this->form($this->makeAdmin());
        $student = $this->makeStudent();

        $this->actingAs($student)->get($form->shareUrl())->assertRedirect(route('student.feedback.show', $form));

        $q = $form->questions()->with('options')->first();
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [$q->id => $q->options[0]->id]]);
        $this->actingAs($student)->get($form->shareUrl())->assertRedirect(route('student.feedback.show', $form));
        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertSee(__('feedback.thanks_title'))->assertDontSee(__('feedback.submit').'<', false);
    }

    public function test_draft_is_hidden_and_staff_go_to_admin_pages(): void
    {
        $admin = $this->makeAdmin();
        $draft = $this->form($admin, [], open: false);

        $this->get($draft->shareUrl())->assertNotFound();
        $this->actingAs($this->makeStudent())->get($draft->shareUrl())->assertNotFound();
        $this->actingAs($admin)->get($draft->shareUrl())->assertRedirect(route('admin.feedback.edit', $draft));

        $open = $this->form($admin);
        $this->actingAs($admin)->get($open->shareUrl())->assertRedirect(route('admin.feedback.results', $open));
        $this->get('/f/no-such-form')->assertNotFound();
    }

    public function test_student_outside_the_audience_gets_a_message(): void
    {
        $admin = $this->makeAdmin();
        $picked = $this->makeStudent();
        $other = $this->makeStudent();
        $form = $this->form($admin, ['audience' => 'selected', 'recipients' => [$picked->id]]);

        $this->actingAs($other)->get($form->shareUrl())
            ->assertRedirect(route('student.feedback.index'))->assertSessionHas('error', __('feedback.share_not_for_you'));
        $this->actingAs($picked)->get($form->shareUrl())->assertRedirect(route('student.feedback.show', $form));
    }

    public function test_forced_password_change_returns_to_the_form(): void
    {
        $form = $this->form($this->makeAdmin());
        $student = $this->makeStudent(['force_password_change' => true]);

        $this->actingAs($student)->get(route('student.feedback.show', $form))->assertRedirect(route('password.change'));
        $this->actingAs($student)->put(route('password.change.update'), [
            'current_password' => 'password',
            'password' => 'Brand-new-pass-9',
            'password_confirmation' => 'Brand-new-pass-9',
        ])->assertRedirect(route('student.feedback.show', $form));
    }

    public function test_staff_can_rename_the_link(): void
    {
        $admin = $this->makeAdmin();
        $a = $this->form($admin);
        $b = $this->form($admin, ['title' => 'অন্য ফর্ম']);

        $this->actingAs($admin)->put(route('admin.feedback.slug', $a), ['slug' => 'Ramadan Feedback!'])->assertSessionHasNoErrors();
        $this->assertSame('ramadan-feedback', $a->fresh()->slug);
        $this->get('/f/ramadan-feedback')->assertRedirect(route('admin.feedback.results', $a));

        $this->actingAs($admin)->put(route('admin.feedback.slug', $b), ['slug' => 'ramadan-feedback'])->assertSessionHasErrors('slug');
        $this->actingAs($admin)->put(route('admin.feedback.slug', $b), ['slug' => '!!!'])->assertSessionHasErrors('slug');
        // Bengali is refused, not silently converted.
        $this->actingAs($admin)->put(route('admin.feedback.slug', $b), ['slug' => 'রমযান'])
            ->assertSessionHasErrors(['slug' => __('feedback.slug_english_only')]);
        $this->assertSame('an-ya-pharm', $b->fresh()->slug);

        // An empty name goes back to the automatic one.
        $this->actingAs($admin)->put(route('admin.feedback.slug', $a), ['slug' => ''])->assertSessionHasNoErrors();
        $this->assertSame('ramayan-mahaphil-niye-matamat', $a->fresh()->slug);
        $this->actingAs($admin)->get(route('admin.feedback.edit', $a))->assertOk()->assertSee('/f/ramayan-mahaphil-niye-matamat');
    }

    public function test_open_link_token_is_short_and_old_long_tokens_still_work(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin, ['is_public' => '1']);

        $this->assertSame(10, strlen($form->public_token));
        $this->get($form->publicUrl())->assertOk();

        $long = str_repeat('A', 32);
        $form->forceFill(['public_token' => $long])->save();
        $this->get(route('feedback.share', $long))->assertOk();
    }

    public function test_one_link_opens_a_public_form_for_guests_without_login(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin, ['is_public' => '1']);

        // Same /f/{slug} link: the form itself, right here — no login redirect.
        $this->get($form->shareUrl())->assertOk()->assertSee('ভালো লেগেছে?')->assertSee(__('feedback.public_name'));

        $q = $form->questions()->with('options')->firstOrFail();
        $this->post(route('feedback.public.store', $form->public_token), [
            'name' => 'অতিথি', 'phone' => '01711000000', 'answers' => [$q->id => [$q->options->first()->id]],
        ])->assertRedirect(route('feedback.public.thanks', $form->public_token));
        $this->assertSame(1, $form->responses()->where('source', 'public')->count());

        // The admin page shows ONE link — /f/{slug} — and not the random-token one.
        $this->actingAs($admin)->get(route('admin.feedback.edit', $form))->assertOk()
            ->assertSee('/f/'.$form->slug)->assertDontSee('/f/'.$form->public_token)
            ->assertSee(__('feedback.share_mode_public'));
    }

    public function test_an_anonymous_form_never_needs_a_login(): void
    {
        $admin = $this->makeAdmin();
        $form = $this->form($admin, ['is_anonymous' => '1']);   // "no login" not ticked — anonymous implies it

        $this->assertTrue($form->is_public);
        $this->assertNotNull($form->public_token);
        $this->get($form->shareUrl())->assertOk()->assertSee('ভালো লেগেছে?')->assertDontSee(__('feedback.public_name'));
    }

    public function test_a_student_outside_the_audience_answers_a_public_form_through_the_same_link(): void
    {
        $admin = $this->makeAdmin();
        $course = \App\Models\Course::factory()->create();
        $form = $this->form($admin, ['is_public' => '1', 'audience' => 'course', 'course_id' => $course->id]);
        $outsider = $this->makeStudent();

        $this->actingAs($outsider)->get($form->shareUrl())->assertOk()->assertSee('ভালো লেগেছে?');
    }

    public function test_links_sent_earlier_keep_working(): void
    {
        $form = $this->form($this->makeAdmin(), ['is_public' => '1']);

        $this->assertStringEndsWith('/f/'.$form->slug, $form->shareUrl());
        // the old /form/{slug} address moves permanently to /f/{slug}
        $this->get('/form/'.$form->slug)->assertStatus(301)->assertRedirect('/f/'.$form->slug);
        // the old random-token link opens the same no-login form
        $this->get('/f/'.$form->public_token)->assertOk()->assertSee('ভালো লেগেছে?');
        $this->get('/f/nothing-here')->assertNotFound();
    }

    public function test_a_students_only_form_still_asks_guests_to_log_in(): void
    {
        $form = $this->form($this->makeAdmin());

        $this->assertFalse($form->is_public);
        $this->get($form->shareUrl())->assertRedirect(route('login'));
    }

    public function test_latin_slug_generator(): void
    {
        $this->assertSame('kors-seser-mulyayan', Slug::latin('কোর্স শেষের মূল্যায়ন'));
        $this->assertSame('agenda-feedback-2026', Slug::latin('Agenda Feedback ২০২৬'));
        $this->assertSame('form', Slug::latin('???', 'form'));
        $this->assertLessThanOrEqual(60, strlen(Slug::latin(str_repeat('দৈনন্দিন আমলের রুটিন ', 10))));
    }
}
