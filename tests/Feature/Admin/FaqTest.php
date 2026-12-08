<?php

namespace Tests\Feature\Admin;

use App\Models\Faq;
use App\Models\FaqSection;
use App\Models\FaqVote;
use App\Support\FaqStarter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** FAQ: sections, where each answer shows (public / student panel / both), the suggested set, student help + votes. */
class FaqTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_creates_a_faq_in_a_section(): void
    {
        $admin = $this->makeAdmin();
        $section = FaqSection::query()->create(['name' => 'ভর্তি', 'icon' => 'profile', 'color' => 'sky']);

        $this->actingAs($admin)->post(route('admin.faqs.store'), [
            'question' => 'কীভাবে ভর্তি হব?', 'answer' => 'রেজিস্ট্রেশন ফর্ম পূরণ করুন।', 'faq_section_id' => $section->id,
            'audience' => 'both', 'is_published' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('faqs', ['question' => 'কীভাবে ভর্তি হব?', 'is_published' => true, 'audience' => 'both', 'faq_section_id' => $section->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'faq.created']);
        $this->actingAs($admin)->get(route('admin.faqs.index'))->assertOk()->assertSee('কীভাবে ভর্তি হব?')->assertSee('ভর্তি');
    }

    public function test_admin_can_update_toggle_and_reorder(): void
    {
        $admin = $this->makeAdmin();
        $a = Faq::query()->create(['question' => 'Q', 'answer' => 'A', 'is_published' => true, 'sort_order' => 1]);
        $b = Faq::query()->create(['question' => 'Q2', 'answer' => 'A', 'is_published' => true, 'sort_order' => 2]);

        $this->actingAs($admin)->put(route('admin.faqs.update', $a), [
            'question' => 'Updated Q', 'answer' => 'Updated A', 'audience' => 'students',
        ])->assertRedirect();
        $this->assertSame('Updated Q', $a->fresh()->question);
        $this->assertSame('students', $a->fresh()->audience);
        $this->assertFalse($a->fresh()->is_published, 'unchecked switch keeps it a draft');

        $this->actingAs($admin)->put(route('admin.faqs.toggle', $a))->assertRedirect();
        $this->assertTrue($a->fresh()->is_published);

        $this->actingAs($admin)->put(route('admin.faqs.move', $b), ['direction' => 'up'])->assertRedirect();
        $this->assertLessThan($a->fresh()->sort_order, $b->fresh()->sort_order);
    }

    public function test_deleting_a_section_keeps_its_answers(): void
    {
        $admin = $this->makeAdmin();
        $section = FaqSection::query()->create(['name' => 'S', 'icon' => 'exam', 'color' => 'violet']);
        $faq = Faq::query()->create(['faq_section_id' => $section->id, 'question' => 'Q', 'answer' => 'A']);

        $this->actingAs($admin)->delete(route('admin.faqs.sections.destroy', $section))->assertRedirect();

        $this->assertNull($faq->fresh()->faq_section_id);
        $this->actingAs($admin)->delete(route('admin.faqs.destroy', $faq))->assertRedirect();
        $this->assertDatabaseMissing('faqs', ['id' => $faq->id]);
    }

    public function test_the_suggested_set_arrives_as_drafts_once(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->post(route('admin.faqs.starter'))->assertRedirect();

        $this->assertSame(FaqStarter::count(), Faq::query()->count());
        $this->assertSame(0, Faq::query()->where('is_published', true)->count(), 'nothing is published by code');
        $this->assertSame(count(FaqStarter::sections()), FaqSection::query()->count());

        $this->actingAs($admin)->post(route('admin.faqs.starter'))->assertRedirect();
        $this->assertSame(FaqStarter::count(), Faq::query()->count(), 'running it again adds nothing');
    }

    public function test_the_homepage_shows_only_published_public_answers(): void
    {
        Faq::query()->create(['question' => 'পাবলিক প্রশ্ন', 'answer' => 'A', 'audience' => 'public', 'is_published' => true]);
        Faq::query()->create(['question' => 'দুই জায়গার প্রশ্ন', 'answer' => 'A', 'audience' => 'both', 'is_published' => true]);
        Faq::query()->create(['question' => 'ছাত্রদের প্রশ্ন', 'answer' => 'A', 'audience' => 'students', 'is_published' => true]);
        Faq::query()->create(['question' => 'অপ্রকাশিত প্রশ্ন', 'answer' => 'A', 'audience' => 'public', 'is_published' => false]);

        $this->get(route('home'))->assertOk()
            ->assertSee('পাবলিক প্রশ্ন')->assertSee('দুই জায়গার প্রশ্ন')
            ->assertDontSee('ছাত্রদের প্রশ্ন')->assertDontSee('অপ্রকাশিত প্রশ্ন');
    }

    public function test_students_see_their_answers_and_can_vote(): void
    {
        $student = $this->makeStudent();
        $mine = Faq::query()->create(['question' => 'ছাত্রদের প্রশ্ন', 'answer' => 'A', 'audience' => 'students', 'is_published' => true]);
        $public = Faq::query()->create(['question' => 'শুধু পাবলিক প্রশ্ন', 'answer' => 'A', 'audience' => 'public', 'is_published' => true]);
        Faq::query()->create(['question' => 'খসড়া প্রশ্ন', 'answer' => 'A', 'audience' => 'students', 'is_published' => false]);

        $this->actingAs($student)->get(route('student.help.index'))->assertOk()
            ->assertSee('ছাত্রদের প্রশ্ন')->assertDontSee('শুধু পাবলিক প্রশ্ন')->assertDontSee('খসড়া প্রশ্ন');

        $this->actingAs($student)->postJson(route('student.help.vote', $mine), ['helpful' => false])->assertOk();
        $this->actingAs($student)->postJson(route('student.help.vote', $mine), ['helpful' => true])->assertOk();
        $this->assertSame(1, FaqVote::query()->count(), 'one vote each, changeable');
        $this->assertTrue((bool) FaqVote::query()->value('helpful'));
        $this->actingAs($student)->postJson(route('student.help.vote', $public), ['helpful' => true])->assertNotFound();
    }

    public function test_publish_all_drafts_in_one_click(): void
    {
        Faq::query()->create(['question' => 'Q1', 'answer' => 'A', 'is_published' => false]);
        Faq::query()->create(['question' => 'Q2', 'answer' => 'A', 'is_published' => false]);
        $this->actingAs($this->makeAdmin())->post(route('admin.faqs.publish-drafts'))->assertRedirect();
        $this->assertSame(0, Faq::query()->where('is_published', false)->count());
        $this->assertDatabaseHas('audit_logs', ['action' => 'faq.published_all']);
    }

    public function test_a_student_cannot_manage_faqs(): void
    {
        $this->actingAs($this->makeStudent())->get(route('admin.faqs.index'))->assertForbidden();
        $this->actingAs($this->makeStudent())->post(route('admin.faqs.store'), ['question' => 'x', 'answer' => 'y', 'audience' => 'public'])->assertForbidden();
        $this->actingAs($this->makeStudent())->post(route('admin.faqs.starter'))->assertForbidden();
    }
}
