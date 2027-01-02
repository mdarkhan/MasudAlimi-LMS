<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Course;
use App\Models\CourseEnrollmentRequest;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** What the design review of 2026-12-24 found, one guard per fix. */
class DesignReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_waiting_applications_are_a_task_on_the_admin_dashboard(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee(__('dashboard.task_all_clear'));

        CourseEnrollmentRequest::query()->create(['user_id' => $this->makeStudent()->id, 'course_id' => Course::factory()->create()->id, 'status' => 'pending']);

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()
            ->assertSee(__('dashboard.task_enrollments_body', ['count' => bn(1)]))->assertDontSee(__('dashboard.task_all_clear'));
    }

    public function test_the_amol_checklist_comes_before_the_reminders_and_figures(): void
    {
        $student = $this->makeStudent();
        $url = route('student.amol.index');
        $this->actingAs($student)->get($url)->assertOk()
            ->assertSeeInOrder([__('amol.prayer_times_heading'), 'id="amol-progress"', __('amol.reminders'), __('amol.sum_week'), 'id="amol-stats"'], false)
            ->assertSee('elsewhere: false', false);

        DB::table('push_subscriptions')->insert(['user_id' => $student->id, 'endpoint' => 'https://push.example/1', 'endpoint_hash' => hash('sha256', 'https://push.example/1'),
            'public_key' => 'k', 'auth_token' => 'a', 'created_at' => now()]);
        $this->actingAs($student)->get($url)->assertOk()->assertSee('elsewhere: true', false);
    }

    public function test_a_picture_that_cannot_load_falls_back_to_the_drawn_cover(): void
    {
        Book::factory()->create(['title' => 'ছবি ছাড়া বই', 'cover_path' => 'covers/gone.webp', 'is_published' => true]);
        $course = Course::factory()->create(['is_published' => true]);
        $course->forceFill(['cover_path' => 'courses/gone.webp'])->save();

        $html = $this->get(route('home'))->assertOk()->getContent();
        // A resized copy that fails tries the original file first (data-original), then shows the drawn cover.
        $this->assertSame(2, substr_count($html, 'else { this.previousElementSibling.hidden = false; this.remove() }"'));
    }

    public function test_no_id_is_used_twice_and_the_menu_has_the_new_icons_in_both_designs(): void
    {
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            foreach ([[$this->makeStudent(), 'student.dashboard'], [$this->makeAdmin(), 'admin.dashboard']] as [$user, $route]) {
                $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();
                preg_match_all('/<[^>]*\sid="(nav-[^"]+)"/', $html, $m);
                $this->assertNotEmpty($m[1]);
                $this->assertSame(array_unique($m[1]), $m[1], "$design $route");
            }
            foreach (['certificate', 'review'] as $icon) {
                $this->assertStringContainsString("'$icon' ", file_get_contents(resource_path('views/'.($design === 'glass' ? '' : 'designs/manuscript/').'components/ui/icon.blade.php')));
            }
        }
    }

    public function test_an_inner_admin_page_has_one_trail_with_the_record_in_it(): void
    {
        $lesson = Lesson::factory()->create(['title' => 'ক্লাস এগারো']);
        foreach (['glass', 'manuscript'] as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            $html = $this->actingAs($this->makeAdmin())->get(route('admin.lessons.edit', $lesson))->assertOk()->getContent();
            $this->assertStringNotContainsString('aria-label="breadcrumb"', $html);
            $trail = substr($html, strpos($html, 'aria-label="'.__('nav.you_are_here').'"'));
            $trail = substr($trail, 0, strpos($trail, '</nav>'));
            $this->assertStringContainsString('href="'.route('admin.lessons.index').'"', $trail);
            $this->assertStringContainsString('ক্লাস এগারো', $trail);
        }
    }

    public function test_the_password_eye_button_is_reachable_and_named(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('aria-label="'.__('auth.show_password').'"', false)
            ->assertDontSee('@click="show = !show" tabindex="-1"', false);
    }

    public function test_the_intro_ends_at_a_sentence_and_an_empty_course_shows_no_count(): void
    {
        $rest = implode(' ', array_map(fn ($i) => 'শব্দ'.$i, range(1, 40)));
        $course = Course::factory()->create(['is_published' => true, 'description' => 'এটি প্রথম পুরো বাক্য হলো। '.$rest]);

        $this->assertSame('এটি প্রথম পুরো বাক্য হলো।', $course->heroIntro());
        $quoted = Course::factory()->make(['description' => 'তিনি বলেছেন, “সবাইকে সুন্দরভাবে শিক্ষা দাও।” [একটি সূত্র] '.str_repeat('আরও কথা ', 20)]);
        $this->assertSame('তিনি বলেছেন, “সবাইকে সুন্দরভাবে শিক্ষা দাও।” [একটি সূত্র]', $quoted->heroIntro());
        $this->assertSame('ছোট বিবরণ', Course::factory()->make(['description' => 'ছোট বিবরণ'])->heroIntro());
        $this->get(route('courses.show', $course))->assertOk()->assertDontSee(__('public.courses_lessons', ['count' => bn(0)]))->assertSee('শব্দ40');
    }

    public function test_the_practice_note_is_said_once(): void
    {
        foreach ([1, 2] as $n) {
            Quiz::factory()->ended()->practice()->create(['title' => 'অনুশীলন '.$n, 'results_released_at' => now()->subHour()]);
        }
        $html = $this->actingAs($this->makeStudent())->get(route('student.practice.index'))->assertOk()->getContent();
        $this->assertSame(2, substr_count($html, __('practice.start')));
        $this->assertSame(1, substr_count($html, __('practice.untimed_note')));
    }

    public function test_the_bengali_interface_says_porikkha_and_archive(): void
    {
        // "যেমনঃ" is written with a visarga instead of a colon — a common typing mistake.
        foreach (Finder::create()->files()->in(lang_path('bn'))->name('*.php') as $file) {
            $this->assertDoesNotMatchRegularExpression('/কুইজ|সংরক্ষণাগার|যেমনঃ/u', $file->getContents(), $file->getFilename());
        }
    }

    /** Words the owner replaced with the everyday (mostly English) word on 2026-12-24. */
    public function test_the_bengali_interface_uses_the_words_the_owner_chose(): void
    {
        $nfc = fn (string $text) => \Normalizer::normalize($text, \Normalizer::FORM_C);
        $old = $nfc('/হালনাগাদ|পর্যালোচনা|পুনর্মূল্যায়ন|খসড়া|সম্পাদনা|সম্পাদিত|সংরক্ষণ|সংরক্ষিত|বোতাম|নিষ্ক্রিয়|(?<!পুনরা)বৃত্তি|অপেক্ষমাণ|(?<!কথা)বার্তা|অনুসন্ধান|মুদ্রণ|নিবন্ধন|উপলব্ধ|সমাপ্ত|এডিট/u');
        // Real meanings of the word, not the button: copyright, a system role, kept jewellery, the privacy policy.
        $kept = array_map($nfc, ['সর্বস্বত্ব সংরক্ষিত', 'সিস্টেম-সংরক্ষিত', 'ব্যবহৃত হোক বা সংরক্ষিত', 'প্রযুক্তিগতভাবে তথ্য সংরক্ষণ করে']);

        foreach (Finder::create()->files()->in(lang_path('bn'))->name('*.php') as $file) {
            $lines = require $file->getPathname();
            array_walk_recursive($lines, function ($line, $key) use ($nfc, $old, $kept, $file) {
                $this->assertDoesNotMatchRegularExpression($old, str_replace($kept, '', $nfc((string) $line)), $file->getFilename().': '.$key);
            });
        }
    }

    public function test_the_class_page_has_one_trail_and_no_empty_facts(): void
    {
        $course = Course::factory()->create(['is_published' => true]);
        $lessons = collect(range(1, 3))->map(fn (int $n) => Lesson::factory()->create(['course_id' => $course->id, 'is_published' => true, 'sort_order' => $n,
            'date_label' => null, 'duration_label' => null]));

        $this->actingAs($this->makeStudent())->get(route('student.courses.show', $lessons[1]->slug))->assertOk()
            ->assertSee(route('student.lessons.index', ['course' => $course->slug]), false)
            ->assertDontSee('aria-label="breadcrumb"', false)->assertDontSee('—</span>', false)
            ->assertSee('flex-col gap-3 sm:flex-row', false)
            ->assertSee('mb-3 lg:hidden', false);   // phones: the way back to the course, above the page's own title
        $this->get(route('student.courses.index'))->assertOk()->assertDontSee('—</p>', false);
    }

    public function test_the_english_interface_has_no_bengali_notes(): void
    {
        foreach (['results.regrade_note', 'lessons.page_summary', 'lessons.page_next_prep', 'lessons.page_resources', 'lessons.page_no_resources'] as $key) {
            $this->assertDoesNotMatchRegularExpression('/[\x{0980}-\x{09FF}]/u', __($key, [], 'en'), $key);
        }
        $this->assertStringNotContainsString('রিসোর্স', file_get_contents(resource_path('views/student/courses/show.blade.php')));
        $this->assertSame(array_keys(require lang_path('bn/live.php')), array_keys(require lang_path('en/live.php')));
    }

    /** Second review (2026-12-24): white text on the coloured tiles needs dark colours at both ends. */
    public function test_the_coloured_tiles_are_dark_enough_for_white_text(): void
    {
        preg_match_all('/^\.qs-tile[^{]*\{ --a: (#[0-9a-f]{6}); --b: (#[0-9a-f]{6});/m', file_get_contents(resource_path('css/app.css')), $tiles, PREG_SET_ORDER);
        $this->assertGreaterThanOrEqual(5, count($tiles));
        $light = function (string $hex): float {
            [$r, $g, $b] = array_map(function (string $part) {
                $c = hexdec($part) / 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        };
        foreach ($tiles as [, $a, $b]) {
            foreach ([$a, $b] as $colour) {
                $this->assertGreaterThanOrEqual(4.5, 1.05 / ($light($colour) + 0.05), $colour);
            }
        }
    }

    public function test_pages_do_not_skip_a_heading_level(): void
    {
        $this->actingAs($this->makeSuperAdmin());
        foreach (['admin.account.edit', 'admin.notices.index', 'admin.quizzes.create', 'admin.posts.create', 'admin.points.bulk.form', 'admin.lessons.create'] as $name) {
            $html = $this->get(route($name))->assertOk()->getContent();
            preg_match_all('/<h([1-6])[\s>]/', $html, $found);
            $before = 0;
            foreach ($found[1] as $level) {
                $this->assertLessThanOrEqual($before + 1, (int) $level, $name.': '.implode(' ', $found[1]));
                $before = (int) $level;
            }
        }
    }

    public function test_a_day_without_any_deed_is_not_drawn_as_partly_done(): void
    {
        $this->seed(\Database\Seeders\AmolSeeder::class);
        $student = $this->makeStudent();
        $today = fn (): string => preg_match('/data-today\s+class=.*?<span class="([^"]*)"/s', $this->actingAs($student)->get(route('student.amol.index'))->assertOk()->getContent(), $m) ? $m[1] : '';

        $this->assertStringContainsString('bg-line', $today());
        $this->assertStringNotContainsString('bg-brand/50', $today());

        app(\App\Services\Amol\AmolService::class)->toggle($student, \App\Models\Amol::query()->firstOrFail());
        $this->assertStringContainsString('bg-brand/50', $today());
    }

    public function test_an_exam_debit_reads_as_an_exam_and_the_ledger_row_stays_as_written(): void
    {
        $student = $this->makeStudent();
        $points = app(\App\Services\Points\PointService::class);
        $points->credit($student, 2, \App\Models\PointTransaction::TYPE_ADJUSTMENT, 'হাদিয়া');
        $row = $points->debit($student->fresh(), 1, reason: 'Quiz: seerat-26');

        foreach (['student.points', 'student.dashboard'] as $page) {
            $this->actingAs($student->fresh())->get(route($page))->assertOk()
                ->assertSee('পরীক্ষা: seerat-26')->assertSee('হাদিয়া')->assertDontSee('Quiz: seerat-26');
        }
        $this->assertSame('Quiz: seerat-26', $row->fresh()->reason);
    }

    public function test_the_exam_submit_box_is_announced_as_a_dialog(): void
    {
        $blade = file_get_contents(resource_path('views/student/exams/live.blade.php'));
        foreach (['exam-confirm', 'exam-unsaved'] as $id) {
            $this->assertStringContainsString('role="alertdialog" aria-modal="true" aria-labelledby="'.$id.'-title"', $blade);
            $this->assertStringContainsString('id="'.$id.'-title"', $blade);
            $this->assertStringContainsString('id="'.$id.'-body"', $blade);
        }
    }

    public function test_contact_forms_can_be_filled_in_by_the_browser(): void
    {
        foreach (['contact', 'ask-ustaz'] as $view) {
            $blade = file_get_contents(resource_path("views/public/{$view}.blade.php"));
            foreach (['name', 'email', 'tel'] as $kind) {
                $this->assertStringContainsString('autocomplete="'.$kind.'"', $blade, $view);
            }
        }
    }
}
