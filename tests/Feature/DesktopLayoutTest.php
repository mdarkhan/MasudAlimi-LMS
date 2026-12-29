<?php

namespace Tests\Feature;

use App\Models\FeedbackForm;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** What keeps the panels tidy on laptops and wide screens (owner 2026-12-29). */
class DesktopLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_list_page_has_its_own_buttons_in_the_title_row(): void
    {
        $this->actingAs($this->makeSuperAdmin());

        foreach (['students', 'quizzes', 'lessons', 'courses', 'books', 'posts', 'staff', 'roles', 'feedback', 'live-classes'] as $area) {
            $html = $this->get(route("admin.$area.index"))->assertOk()->getContent();
            $link = 'href="'.route("admin.$area.create").'"';
            $main = substr($html, strpos($html, '<h1'));
            // The button comes before anything else on the page: no filter, table or card between the title and it.
            $before = substr($main, 0, (int) strpos($main, $link));
            $this->assertNotSame('', $before, "$area: the new button is missing");
            $this->assertStringNotContainsString('<table', $before, $area);
            $this->assertStringNotContainsString('<select', $before, $area);
        }
    }

    public function test_the_faq_buttons_in_the_title_row_reach_the_page(): void
    {
        $this->actingAs($this->makeSuperAdmin())->get(route('admin.faqs.index'))->assertOk()
            ->assertSee("\$dispatch('faq-new')", false)->assertSee('@faq-new.window="openFaq()"', false)
            ->assertSee("\$dispatch('faq-section')", false)->assertSee('@faq-section.window="openSection()"', false);
    }

    public function test_the_buttons_of_a_wide_table_stay_in_view(): void
    {
        $this->assertMatchesRegularExpression('/\.keep-actions :is\(td, th\):last-child \{\s*position: sticky; right: 0;/', file_get_contents(resource_path('css/app.css')));
        $this->actingAs($this->makeSuperAdmin());
        $this->makeStudent();
        foreach (['students', 'courses', 'books'] as $area) {
            $this->assertStringContainsString('<x-ui.table :actions="true">', file_get_contents(resource_path("views/admin/$area/index.blade.php")));
        }
        $this->get(route('admin.students.index'))->assertOk()->assertSee('keep-actions', false);
    }

    public function test_a_feedback_card_keeps_every_action(): void
    {
        $admin = $this->makeSuperAdmin();
        $form = FeedbackForm::create(['title' => 'মতামত', 'status' => 'open', 'slug' => 'motamot', 'created_by' => $admin->id]);

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk()
            ->assertSee(route('admin.feedback.edit', $form), false)->assertSee(route('admin.feedback.results', $form), false)
            ->assertSee(route('admin.feedback.duplicate', $form), false)->assertSee('action="'.route('admin.feedback.destroy', $form).'"', false);
    }

    public function test_the_public_header_is_as_wide_as_the_page_in_both_designs(): void
    {
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            $this->get('/')->assertOk()->assertSee('[--page:72rem]', false)->assertDontSee('88rem', false);
            $this->get('/quran/1')->assertOk()->assertSee('[--page:80rem]', false);
        }
    }
}
