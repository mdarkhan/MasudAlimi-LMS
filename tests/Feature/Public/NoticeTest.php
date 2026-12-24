<?php

namespace Tests\Feature\Public;

use App\Models\Notice;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticeTest extends TestCase
{
    use RefreshDatabase;

    private function notice(array $o = []): Notice
    {
        return Notice::query()->create(array_merge([
            'body' => 'A notice', 'is_active' => true, 'priority' => 0, 'audience' => Notice::AUDIENCE_PUBLIC,
        ], $o));
    }

    public function test_an_active_public_notice_shows_on_the_homepage(): void
    {
        $this->notice(['body' => 'রমজানের ক্লাস শুরু']);
        $this->get(route('home'))->assertOk()->assertSee('রমজানের ক্লাস শুরু');
    }

    public function test_future_and_expired_notices_are_hidden(): void
    {
        $this->notice(['body' => 'Future notice', 'starts_at' => now()->addDay()]);
        $this->notice(['body' => 'Expired notice', 'ends_at' => now()->subDay()]);
        $this->notice(['body' => 'Inactive notice', 'is_active' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Future notice')
            ->assertDontSee('Expired notice')
            ->assertDontSee('Inactive notice');
    }

    public function test_window_uses_server_time_without_cron(): void
    {
        $this->notice(['body' => 'Just started', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addHour()]);
        $this->notice(['body' => 'Not yet', 'starts_at' => now()->addMinute()]);

        $this->get(route('home'))->assertOk()->assertSee('Just started')->assertDontSee('Not yet');
    }

    public function test_higher_priority_notices_come_first(): void
    {
        $this->notice(['body' => 'Low priority', 'priority' => 1]);
        $this->notice(['body' => 'High priority', 'priority' => 10]);

        $content = $this->get(route('home'))->assertOk()->getContent();
        $this->assertTrue(strpos($content, 'High priority') < strpos($content, 'Low priority'));
    }

    public function test_audience_is_respected(): void
    {
        $this->notice(['body' => 'Public only', 'audience' => Notice::AUDIENCE_PUBLIC]);
        $this->notice(['body' => 'Students only', 'audience' => Notice::AUDIENCE_STUDENTS]);
        $this->notice(['body' => 'Everyone notice', 'audience' => Notice::AUDIENCE_ALL]);

        // Homepage: public + all, not students-only.
        $this->get(route('home'))
            ->assertOk()->assertSee('Public only')->assertSee('Everyone notice')->assertDontSee('Students only');

        // Student dashboard: students + all, not public-only.
        $this->actingAs($this->makeStudent())->get(route('student.dashboard'))
            ->assertOk()->assertSee('Students only')->assertSee('Everyone notice')->assertDontSee('Public only');
    }

    public function test_notice_management_requires_permission(): void
    {
        $this->actingAs($this->makeStudent())->get(route('admin.notices.index'))->assertForbidden();

        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.notices.index'))->assertOk();

        $admin->roles()->first()->permissions()->detach(Permission::query()->where('name', 'notices.manage')->pluck('id'));
        $this->actingAs($admin->fresh())->get(route('admin.notices.index'))->assertForbidden();
    }

    public function test_end_before_start_is_rejected(): void
    {
        $this->actingAs($this->makeAdmin())->post(route('admin.notices.store'), [
            'body' => 'bad window', 'priority' => 0, 'audience' => 'all',
            'starts_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'ends_at' => now()->format('Y-m-d\TH:i'),
        ])->assertSessionHasErrors('ends_at');
    }

    // ── Display options (owner 2026-12-20) ──────────────────────────────────────────

    public function test_a_ticker_notice_scrolls_under_the_header_on_public_pages_and_a_card_only_notice_does_not(): void
    {
        $this->notice(['title' => 'নতুন কোর্স: সূরা নূর', 'body' => 'বিস্তারিত', 'show_ticker' => true, 'show_card' => false,
            'link_url' => '/course/nur', 'link_label' => 'রেজিস্ট্রেশন করুন']);
        $this->notice(['title' => 'শুধু কার্ড', 'body' => 'কার্ডের লেখা']);

        $html = $this->get(route('quran.index'))->assertOk()->getContent();
        $this->assertStringContainsString('notice-ticker', $html);
        $this->assertStringContainsString('নতুন কোর্স: সূরা নূর', $html);
        $this->assertStringContainsString('href="/course/nur"', $html);
        $this->assertStringNotContainsString('শুধু কার্ড', $html);

        // On the homepage the ticker-only notice has no card; the card-only one has no ticker line.
        $this->get(route('home'))->assertOk()->assertSee('কার্ডের লেখা')->assertDontSee('বিস্তারিত');
    }

    public function test_the_ticker_cannot_be_closed_and_staff_set_its_speed(): void
    {
        $this->notice(['title' => str_repeat('ক', 72), 'show_ticker' => true]);   // 72 + 8 characters, 4 times a round
        $page = fn () => $this->get(route('quran.index'))->assertOk();
        $page()->assertSee('--ticker-duration: 40s', false)->assertDontSee('notice-ticker:hidden', false);

        $put = fn ($speed) => $this->put(route('admin.notices.ticker-speed'), ['speed' => $speed]);
        $this->actingAs($this->makeStudent());
        $put(8)->assertForbidden();

        $this->actingAs($this->makeAdmin())->get(route('admin.notices.index'))->assertOk()->assertSee(__('notices.speed'));
        foreach ([0, 11, 'x', null] as $bad) {
            $put($bad)->assertSessionHasErrors('speed');
        }
        $put(8)->assertSessionHasNoErrors();
        $page()->assertSee('--ticker-duration: 20s', false);
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.ticker_updated']);
    }

    public function test_no_ticker_markup_when_no_notice_asks_for_it(): void
    {
        $this->notice(['body' => 'সাধারণ নোটিশ']);
        $this->assertStringNotContainsString('notice-ticker', $this->get(route('home'))->getContent());
    }

    public function test_an_inline_numbered_notice_renders_as_a_list_with_labels(): void
    {
        $this->notice(['tone' => 'announcement', 'title' => 'নতুন কোর্স',
            'body' => 'ভূমিকা কথা। ১. পরিচালক: উস্তায। ২. পদ্ধতি: অফলাইন। ৩. দিন: শনিবার। শুরু: ২ জানুয়ারি']);

        $this->get(route('home'))->assertOk()
            ->assertSee('ভূমিকা কথা।')
            ->assertSeeInOrder(['<ol', 'পরিচালক:', 'উস্তায।', 'পদ্ধতি:', 'দিন:', '</ol>', 'শুরু: ২ জানুয়ারি'], false)
            ->assertSee(__('notices.tone_announcement'));
    }

    public function test_a_stray_number_in_a_sentence_is_not_a_list(): void
    {
        $blocks = \App\Support\PointList::parse('ফি ৭০০ টাকা। ক্লাস ৫. তারিখে নয়, ১ ঘণ্টা।');
        $this->assertSame([], $blocks['items']);
        $this->assertCount(1, $blocks['intro']);

        $lines = \App\Support\PointList::parse("শিরোনাম\n1. এক\n2. দুই\nশেষ");
        $this->assertSame(['এক', 'দুই'], array_column($lines['items'], 'text'));
        $this->assertSame(['শিরোনাম'], $lines['intro']);
        $this->assertSame(['শেষ'], $lines['outro']);
    }

    public function test_admin_saves_title_tone_places_and_button(): void
    {
        $this->actingAs($this->makeAdmin())->post(route('admin.notices.store'), [
            'title' => 'নতুন কোর্স', 'body' => 'লেখা', 'tone' => 'announcement', 'priority' => 0, 'audience' => 'all',
            'show_ticker' => '1', 'link_url' => '/course/nur', 'link_label' => 'রেজিস্ট্রেশন', 'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $n = Notice::query()->sole();
        $this->assertSame(['নতুন কোর্স', 'announcement', false, true, '/course/nur'], [$n->title, $n->tone, $n->show_card, $n->show_ticker, $n->link_url]);
    }

    public function test_a_notice_must_show_somewhere_and_links_must_be_safe(): void
    {
        $admin = $this->makeAdmin();
        $base = ['body' => 'লেখা', 'tone' => 'info', 'priority' => 0, 'audience' => 'all'];

        $this->actingAs($admin)->post(route('admin.notices.store'), $base)->assertSessionHasErrors('show_card');
        foreach (['javascript:alert(1)', '//evil.example', 'data:text/html,x'] as $bad) {
            $this->actingAs($admin)->post(route('admin.notices.store'), $base + ['show_card' => '1', 'link_url' => $bad])
                ->assertSessionHasErrors('link_url');
        }
        $this->assertSame(0, Notice::query()->count());
    }
}
