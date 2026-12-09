<?php

namespace Tests\Feature\Public;

use App\Models\Course;
use App\Models\FeedbackForm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** The homepage hero centres on today's Hijri date and the day's prayer times. */
class HomeHeroTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_hero_shows_the_hijri_date_and_the_five_prayers(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-10-21 10:00', 'Asia/Dhaka'));

        $html = $this->get(route('home'))->assertOk()->getContent();

        $this->assertStringContainsString(__('calendar.ah'), $html);
        $this->assertStringContainsString(__('amol.next_prayer'), $html);
        foreach (['fajr', 'zuhr', 'asr', 'maghrib', 'isha'] as $key) {
            $this->assertStringContainsString(__('amol.group_'.$key), $html);
        }

        Carbon::setTestNow();
    }

    public function test_the_hero_has_no_second_login_button_and_the_bottom_cta_is_for_guests_only(): void
    {
        // login / dashboard already sits in the header — the hero no longer repeats it (owner 2026-12-06)
        $this->get(route('home'))->assertOk()
            ->assertDontSee(__('public.hero_login'))
            ->assertSee(__('public.student_cta_title'))
            ->assertSee(__('public.student_cta_button'));

        // signed in: the "registered student? log in" card is hidden (owner 2026-12-09); the header keeps the dashboard link
        $this->actingAs($this->makeStudent())->get(route('home'))->assertOk()
            ->assertDontSee(__('public.student_cta_title'))
            ->assertDontSee(__('public.student_cta_button'))
            ->assertSee('href="'.route('student.dashboard').'"', false);

        $this->actingAs($this->makeAdmin())->get(route('home'))->assertOk()
            ->assertDontSee(__('public.student_cta_title'))
            ->assertSee('href="'.route('admin.dashboard').'"', false);
    }

    private function feedbackForm(User $admin, array $over = [], bool $open = true): FeedbackForm
    {
        $this->actingAs($admin)->post(route('admin.feedback.store'), array_merge([
            'title' => 'কোর্স নিয়ে মতামত',
            'questions' => [['type' => 'yes_no', 'body' => 'ভালো লেগেছে?', 'is_required' => '1']],
        ], $over))->assertSessionHasNoErrors();
        $form = FeedbackForm::query()->latest('id')->firstOrFail();
        if ($open) {
            $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'open']);
        }
        auth()->logout();

        return $form->fresh();
    }

    public function test_an_open_feedback_form_is_invited_from_the_homepage(): void
    {
        $admin = $this->makeAdmin();
        $this->get(route('home'))->assertOk()->assertDontSee(__('public.feedback_cta'));   // nothing open → no card

        $form = $this->feedbackForm($admin, ['title' => 'সবার জন্য ফর্ম']);
        $this->feedbackForm($admin, ['title' => 'খসড়া ফর্ম'], open: false);
        $course = Course::factory()->create();
        $this->feedbackForm($admin, ['title' => 'কোর্সের ফর্ম', 'audience' => 'course', 'course_id' => $course->id]);

        // guests: the open all-students form, linked through its one share link; never a draft or a course-only form
        $this->get(route('home'))->assertOk()
            ->assertSee(__('public.feedback_cta'))->assertSee('সবার জন্য ফর্ম')
            ->assertSee('href="'.$form->shareUrl().'"', false)
            ->assertDontSee('খসড়া ফর্ম')->assertDontSee('কোর্সের ফর্ম');

        // a student who already answered no longer sees it
        $student = $this->makeStudent();
        $this->actingAs($student)->get(route('home'))->assertSee('সবার জন্য ফর্ম');
        $q = $form->questions()->with('options')->first();
        $this->actingAs($student)->post(route('student.feedback.store', $form), ['answers' => [$q->id => $q->options[0]->id]]);
        $this->actingAs($student)->get(route('home'))->assertDontSee('সবার জন্য ফর্ম');

        // closed → gone for everyone
        $this->actingAs($admin)->put(route('admin.feedback.status', $form), ['action' => 'close']);
        auth()->logout();
        $this->get(route('home'))->assertDontSee('সবার জন্য ফর্ম')->assertDontSee(__('public.feedback_cta'));
    }
}
