<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\Book;
use App\Models\Notice;
use App\Models\Permission;
use App\Services\Media\CoverImage;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Small covers, readable names and dates, and a name on every form field (owner 2026-12-23). */
class InterfacePolishTest extends TestCase
{
    use RefreshDatabase;

    /** A picture that is heavy as a PNG, like the covers staff upload. */
    private function heavyPng(int $width, int $height): UploadedFile
    {
        $image = imagecreatetruecolor($width, $height);
        mt_srand(7);
        // Photo-like: soft colours with grain, which PNG stores badly and WebP well.
        for ($x = 0; $x < $width; $x += 2) {
            for ($y = 0; $y < $height; $y += 2) {
                $grain = mt_rand(0, 24);
                imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, imagecolorallocate($image, 60 + $grain, 40 + intdiv($x, 16) + $grain, 30 + intdiv($y, 12) + $grain));
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'cover').'.png';
        imagepng($image, $path);

        return new UploadedFile($path, 'cover.png', 'image/png', null, true);
    }

    public function test_an_uploaded_cover_is_stored_as_a_smaller_webp_no_wider_than_needed(): void
    {
        Storage::fake(config('filesystems.uploads_disk'));
        $file = $this->heavyPng(2400, 1350);
        $before = $file->getSize();

        $this->actingAs($this->makeAdmin())->post(route('admin.books.store'), [
            'title' => 'ভারী কাভার', 'author' => 'লেখক', 'cover' => $file,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $path = Book::query()->firstOrFail()->cover_path;
        $this->assertStringStartsWith('books/', $path);
        $this->assertStringEndsWith('.webp', $path);
        $bytes = Storage::disk(config('filesystems.uploads_disk'))->get($path);
        [$width, $height, $type] = getimagesizefromstring($bytes);
        $this->assertSame([CoverImage::MAX_WIDTH, 900, IMAGETYPE_WEBP], [$width, $height, $type]);
        $this->assertLessThan($before, strlen($bytes));
    }

    public function test_an_unreadable_picture_is_not_turned_into_a_broken_one(): void
    {
        $this->assertNull(app(CoverImage::class)->toWebp('not a picture'));
    }

    public function test_every_action_the_site_records_has_a_name_in_both_languages(): void
    {
        $actions = collect(File::allFiles(app_path()))
            ->flatMap(function ($file) {
                preg_match_all("/audit->log\(\s*'([a-z_]+\.[a-z_]+)'\s*[,)]/", $file->getContents(), $m);

                return $m[1];
            })->unique()->values();
        $this->assertGreaterThan(80, $actions->count());

        foreach (['bn', 'en'] as $locale) {
            app()->setLocale($locale);
            $nameless = $actions->filter(fn ($a) => AuditLog::actionLabel($a) === $a)->values()->all();
            $this->assertSame([], $nameless, "Actions without a name in lang/{$locale}/audit.php");
        }
    }

    public function test_every_permission_has_a_bengali_and_an_english_name(): void
    {
        $this->makeAdmin();
        $permissions = Permission::all();
        $this->assertNotEmpty($permissions);

        foreach (['bn', 'en'] as $locale) {
            foreach ($permissions as $permission) {
                $this->assertTrue(trans()->has('roles.permissions.'.$permission->name, $locale, false), "{$permission->name} ({$locale})");
                $this->assertTrue(trans()->has('roles.permission_groups.'.$permission->group, $locale, false), "{$permission->group} ({$locale})");
            }
        }
    }

    public function test_dates_are_written_one_way_in_each_language(): void
    {
        $date = CarbonImmutable::parse('2026-12-21 16:47');
        app()->setLocale('bn');
        $this->assertSame('২১ ডিসেম্বর ২০২৬, ৪:৪৭ PM', dt_label($date));
        app()->setLocale('en');
        $this->assertStringContainsString('2026, 4:47 PM', dt_label($date));
    }

    public function test_the_bulk_points_search_is_not_part_of_the_points_form(): void
    {
        $student = $this->makeStudent();
        $x = $this->page(route('admin.points.bulk.form'));

        $this->assertSame(0, $x->query('//form//form')->length);
        $this->assertSame('bulk-search', $x->evaluate('string(//input[@name="q"]/@form)'));
        $this->assertSame('GET', strtoupper($x->evaluate('string(//form[@id="bulk-search"]/@method)')));
        $this->assertSame(1, $x->query('//form[@method="POST"]//input[@name="student_ids[]" and @value="'.$student->id.'"]')->length);
    }

    public function test_every_field_on_the_staff_pages_has_a_name_and_no_id_is_repeated(): void
    {
        $this->makeStudent();
        foreach (['ক', 'খ'] as $title) {
            Notice::query()->create(['title' => $title, 'body' => 'বার্তা', 'audience' => 'all', 'is_active' => true]);
        }

        foreach ([
            'admin.notices.index', 'admin.payment-accounts.index', 'admin.mail-templates.index', 'admin.books.create', 'admin.courses.create',
            'admin.lessons.create', 'admin.quizzes.index', 'admin.students.index', 'admin.students.create', 'admin.points.index',
            'admin.points.bulk.form', 'admin.results.index', 'admin.posts.index', 'admin.zakat.edit', 'admin.live-classes.create', 'admin.live-classes.index', 'admin.live-classes.reminders',
        ] as $route) {
            $x = $this->page(route($route));
            $ids = [];
            foreach ($x->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $field) {
                $id = $field->getAttribute('id');
                $named = $field->getAttribute('aria-label') !== '' || $field->getAttribute(':aria-label') !== ''
                    || $x->query('ancestor::label', $field)->length > 0
                    || ($id !== '' && $x->query('//label[@for="'.$id.'"]')->length > 0)
                    || str_contains(' '.$field->getAttribute('class').' ', ' hidden ');
                $this->assertTrue($named, "{$route}: field without a name — ".$field->ownerDocument->saveHTML($field));
                if ($id !== '') {
                    $this->assertNotContains($id, $ids, "{$route}: id used twice");
                    $ids[] = $id;
                }
            }
        }
    }

    private function page(string $url): DOMXPath
    {
        $html = $this->actingAs($this->makeSuperAdmin())->get($url)->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return new DOMXPath($dom);
    }

    /** Dark mode has its own logo copy, for every image logo; printing never uses dark colours (owner 2026-12-23). */
    public function test_dark_mode_has_its_own_logo_and_paper_is_light(): void
    {
        foreach (glob(public_path('images/logos/*/mark.webp')) as $mark) {
            $this->assertFileExists(dirname($mark).'/mark-dark.webp');
        }

        $this->get('/')->assertOk()->assertSee('mark-dark.webp', false);

        // Paper is light by CSS alone: outside `@media not print { … }` there is no dark rule at all.
        $files = [resource_path('css/app.css')];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $files[] = $file->getPathname();
        }
        foreach ($files as $file) {
            $css = preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents($file));
            $css = preg_replace('/@media not print (\{(?:[^{}]++|(?1))*\})/', '', $css);
            $this->assertDoesNotMatchRegularExpression('/^[^\n@]*\.dark\b[^\n;]*[{,]\s*$|\.dark\b[^{};\n]*\{/m', $css, $file);
        }
    }

    /** Blade does not compile @js() inside a component tag's attributes: the button then silently does nothing. Use a data-… attribute. */
    public function test_no_component_tag_carries_js_in_its_attributes(): void
    {
        foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views')) as $file) {
            $this->assertDoesNotMatchRegularExpression('/<x-[\w.:-]+(?=[\s>])(?:[^>"\']|"[^"]*"|\'[^\']*\')*?"[^"]*@js\(/', $file->getContents(), $file->getRelativePathname());
        }
    }
}
