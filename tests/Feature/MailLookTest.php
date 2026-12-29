<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\MailTemplateController;
use App\Mail\AccountMail;
use App\Models\Announcement;
use App\Support\HtmlSanitizer;
use App\Support\MailLook;
use App\Support\MailTemplates;
use App\Support\RichText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Colourful mails with one greeting, and announcements written with bold / italic / colour (owner 2026-12-29). */
class MailLookTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_template_has_the_full_greeting_and_its_own_colour(): void
    {
        $controller = app(MailTemplateController::class);
        $preview = new \ReflectionMethod($controller, 'preview');
        foreach (array_keys(MailTemplates::all()) as $key) {
            $html = $preview->invoke($controller, $key);
            $this->assertStringContainsString('আসসালামু আলাইকুম ওয়া রাহমাতুল্লাহ', $html, $key);
            $main = MailLook::TONES[MailLook::for($key)['tone']]['main'];
            $this->assertMatchesRegularExpression('/class="hero" style="[^"]*background-color: '.$main.'/', $html, $key);
            $this->assertStringContainsString('hero-badge', $html, $key);
        }
    }

    public function test_white_and_coloured_text_is_readable_in_every_tone(): void
    {
        foreach (MailLook::TONES as $name => $t) {
            foreach ([['#ffffff', $t['main']], ['#ffffff', $t['deep']], [$t['main'], $t['soft']], [$t['main'], '#EAF0EC'], [$t['deep'], $t['edge']]] as [$a, $b]) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($a, $b), "$name: $a on $b");
            }
        }
        foreach (HtmlSanitizer::TEXT_COLORS as $name => $hex) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($hex, '#ffffff'), $name);
        }
    }

    public function test_an_announcement_keeps_bold_italic_and_named_colours_and_nothing_else(): void
    {
        Mail::fake();
        $student = $this->makeStudent(['email' => 'a@example.test']);
        $this->actingAs($this->makeAdmin())->post(route('admin.announcements.store'), [
            'title' => 'দারস', 'audience' => 'all', 'send_email' => '1', 'tone' => 'purple',
            'body' => '<p>প্রথম <b>গাঢ়</b> <i>বাঁকা</i> <span data-color="red">লাল</span> <span data-color="x&quot; onclick=&quot;y">নকল</span></p>'
                ."\n\n".'<p>দ্বিতীয়<script>alert(1)</script> [ক](https://evil.example) <a href="/courses">কোর্স</a></p>',
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $a = Announcement::query()->sole();
        $this->assertSame('purple', $a->tone);
        $this->assertStringContainsString('<span data-color="red">লাল</span>', $a->body);
        $this->assertStringNotContainsString('onclick', $a->body);
        $this->assertStringNotContainsString('<script', $a->body);

        $bell = DB::table('app_notifications')->where('user_id', $student->id)->value('body');
        $this->assertStringContainsString('প্রথম গাঢ় বাঁকা লাল নকল', $bell);
        $this->assertStringNotContainsString('<', $bell);

        Mail::assertSent(AccountMail::class, function (AccountMail $m) {
            $html = $m->render();
            $this->assertStringContainsString('tone-purple', $html);
            $this->assertMatchesRegularExpression('/<b\b[^>]*>গাঢ়<\/b>/u', $html);
            $this->assertMatchesRegularExpression('/class="c-red" style="[^"]*color: #B4232C/', $html);
            $this->assertStringContainsString('href="'.rtrim(config('app.url'), '/').'/courses"', $html);
            $this->assertDoesNotMatchRegularExpression('/<a\b[^>]*evil\.example/', $html);

            return true;
        });
        $this->actingAs($student)->get(route('student.announcements.index'))->assertOk()
            ->assertSee('<b>গাঢ়</b>', false)->assertSee('<span data-color="red">লাল</span>', false);
    }

    public function test_an_empty_or_too_long_message_and_an_unknown_colour_are_refused(): void
    {
        $this->actingAs($this->makeAdmin());
        $send = fn (array $d) => $this->post(route('admin.announcements.store'), $d + ['title' => 'ক', 'body' => 'লেখা', 'audience' => 'all']);
        $send(['body' => '<p><br></p>'])->assertSessionHasErrors('body');
        $send(['body' => '<p>'.str_repeat('ক', 5001).'</p>'])->assertSessionHasErrors('body');
        $send(['tone' => 'pink'])->assertSessionHasErrors('tone');
        $this->assertSame(0, Announcement::query()->count());
    }

    public function test_lines_typed_with_enter_stay_apart(): void
    {
        $typed = 'এক <b>দুই</b><div><i>তিন</i></div><div><br></div><div>চার</div><ul><li>পাঁচ</li></ul>';
        $html = '<p>এক <b>দুই</b></p><p><i>তিন</i></p><p><br></p><p>চার</p><ul><li>পাঁচ</li></ul>';
        $this->assertSame($html, RichText::toHtml($typed));
        $this->assertSame($html, RichText::toHtml($html));
        $this->assertSame("এক দুই\nতিন\nচার\nপাঁচ", RichText::toText($typed));
        $this->assertStringNotContainsString('<br>', RichText::forMail($typed));
    }

    public function test_an_older_plain_text_announcement_still_shows_as_paragraphs(): void
    {
        $this->assertSame("এক < দুই\nতিন", RichText::toText("এক < দুই\n\nতিন"));
        $this->assertStringContainsString('<p>তিন</p>', RichText::toHtml("এক\n\nতিন"));
    }

    private function contrast(string $a, string $b): float
    {
        $l = function (string $hex): float {
            [$r, $g, $b] = array_map(function ($i) use ($hex) {
                $v = hexdec(substr($hex, $i, 2)) / 255;

                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, [1, 3, 5]);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        [$x, $y] = [$l($a), $l($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
