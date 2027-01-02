<?php

namespace Tests\Feature;

use App\Models\Course;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourseDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function course(array $attributes = []): Course
    {
        return Course::query()->create($attributes + [
            'slug' => 'offer-course', 'title' => 'অফার কোর্স', 'sort_order' => 1, 'is_published' => true,
            'registration' => Course::REGISTRATION_OPEN, 'fee' => 1000, 'regular_fee' => 1220,
        ]);
    }

    public function test_the_percent_comes_from_the_two_fees(): void
    {
        $this->assertSame(18, $this->course()->discountPercent());
    }

    public function test_a_regular_fee_that_is_no_offer_is_not_kept(): void
    {
        $this->assertNull($this->course(['regular_fee' => 1000])->regular_fee);
    }

    public function test_visitors_see_the_offer_on_the_home_course_and_registration_pages(): void
    {
        $course = $this->course();

        foreach ([route('home'), route('courses.show', $course), route('courses.register', $course)] as $url) {
            $this->get($url)->assertOk()->assertSee('১,২২০')->assertSee('১৮% ছাড়')->assertSee('১,০০০');
        }
    }

    public function test_the_join_card_shows_the_fee_before_and_after_the_offer_without_an_icon(): void
    {
        $html = $this->get(route('courses.show', $this->course()))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/<del[^>]*>.*৳১,২২০<\/del>/s', $html);
        $this->assertStringContainsString('৳২২০ সাশ্রয়', $html);
        $this->assertStringContainsString('কোর্স ফি', $html);
    }

    public function test_a_regular_fee_without_a_fee_is_refused_with_its_own_message(): void
    {
        $course = $this->course(['regular_fee' => null]);

        $this->actingAs($this->makeSuperAdmin())
            ->put(route('admin.courses.update', $course), ['title' => $course->title, 'slug' => $course->slug, 'is_free' => '0', 'registration' => 'open', 'fee' => '', 'regular_fee' => 1220])
            ->assertSessionHasErrors(['regular_fee' => __('registration.regular_fee_needs_fee')]);
    }

    public function test_staff_save_the_offer_and_a_lower_regular_fee_is_refused(): void
    {
        $course = $this->course(['regular_fee' => null]);
        $data = ['title' => $course->title, 'slug' => $course->slug, 'is_free' => '0', 'registration' => 'open', 'fee' => 1000];

        $this->actingAs($this->makeSuperAdmin())
            ->put(route('admin.courses.update', $course), $data + ['regular_fee' => 900])
            ->assertSessionHasErrors('regular_fee');

        $this->put(route('admin.courses.update', $course), $data + ['regular_fee' => 1220])->assertSessionHasNoErrors();

        $this->assertSame(1220, $course->refresh()->regular_fee);
        $this->get(route('admin.courses.edit', $course))->assertOk()->assertSee('name="regular_fee"', false);
    }
}
