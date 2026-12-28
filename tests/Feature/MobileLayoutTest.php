<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Post;
use App\Models\PostCategory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What keeps the site usable on a phone (owner 2026-12-29). */
class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_shared_rules_that_keep_a_page_inside_the_phone_are_in_place(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));

        $this->assertStringContainsString('overflow-wrap: break-word;', $css, 'long links must break');
        $this->assertMatchesRegularExpression("/\\.grid:is\\([^{]*lg:grid-cols-[^{]*\\{ grid-template-columns: minmax\\(0, 1fr\\)/", $css);
        // iPhones zoom into any field under 16px.
        $this->assertMatchesRegularExpression('/@media \(pointer: coarse\) \{\s*input:not\([^{]*select, textarea \{ font-size: 1rem; \}/', $css);
    }

    public function test_the_reject_box_never_shows_the_same_word_on_both_buttons(): void
    {
        $course = Course::factory()->create();
        CourseEnrollmentRequest::create(['course_id' => $course->id, 'user_id' => $this->makeStudent()->id, 'status' => 'pending']);

        $this->actingAs($this->makeSuperAdmin())->get(route('admin.enrollment-requests.index'))->assertOk()
            ->assertSee(__('profile_requests.reject_confirm'))->assertSee(__('ui.back'));
        $this->assertNotSame(__('profile_requests.reject_confirm'), __('ui.back'));
    }

    public function test_a_post_carries_its_actions_under_the_title_on_phones(): void
    {
        $category = PostCategory::create(['name' => 'ফতোয়া', 'slug' => 'fatwa-x', 'is_active' => true]);
        $post = Post::create(['title' => 'একটি লেখা', 'slug' => 'ekti-lekha', 'body' => '<p>লেখা</p>', 'status' => 'draft',
            'post_category_id' => $category->id, 'author_id' => $this->makeAdmin()->id]);

        $html = $this->actingAs($this->makeSuperAdmin())->get(route('admin.posts.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, 'action="'.route('admin.posts.publish', $post).'"'));
    }
}
