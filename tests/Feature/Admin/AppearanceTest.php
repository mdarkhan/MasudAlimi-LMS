<?php

namespace Tests\Feature\Admin;

use App\Services\Settings\Appearance;
use App\Services\Settings\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppearanceTest extends TestCase
{
    use RefreshDatabase;

    /** The Glass and Manuscript "home" icons — each design's own drawing. */
    private const GLASS_MARK = 'M3 10a2 2 0 0 1 .7-1.53l7-6';

    private const MANUSCRIPT_MARK = 'M4 10.3 12 4l8 6.3V19';

    public function test_only_the_super_admin_reaches_or_changes_the_appearance(): void
    {
        $admin = $this->makeAdmin();
        $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertForbidden();
        $this->actingAs($admin)->put(route('admin.appearance.update'), ['ui_design' => 'manuscript', 'ui_palette' => 'sapphire', 'ui_palette_public' => 'turquoise'])->assertForbidden();
        $this->assertSame('glass', app(Appearance::class)->design());

        $this->actingAs($this->makeSuperAdmin())->get(route('admin.appearance.edit'))->assertOk()
            ->assertSee(__('appearance.heading'))->assertSee('পাণ্ডুলিপি')->assertSee('নীলা')->assertDontSee('মেহগনি');
    }

    public function test_saving_switches_the_design_and_palette_site_wide_and_is_audited(): void
    {
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.appearance.update'), ['ui_design' => 'manuscript', 'ui_palette' => 'amethyst', 'ui_palette_public' => 'sapphire'])
            ->assertRedirect(route('admin.appearance.edit'))->assertSessionHas('success');

        $this->assertSame('manuscript', app(SettingService::class)->get('ui_design'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'settings.appearance_updated']);

        $this->actingAs($this->makeStudent())->get(route('student.dashboard'))->assertOk()
            ->assertSee('data-design="manuscript"', false)->assertSee('data-palette="amethyst"', false)
            ->assertSee(self::MANUSCRIPT_MARK, false)->assertDontSee(self::GLASS_MARK, false);

        // The public pages wear their OWN palette, logged in or not; the panels keep theirs.
        $this->get(route('home'))->assertOk()->assertSee('data-palette="sapphire"', false);
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertSee('data-palette="sapphire"', false);
        $this->actingAs($super)->get(route('admin.dashboard'))->assertSee('data-palette="amethyst"', false);
    }

    public function test_the_site_logo_comes_from_the_collection_and_follows_the_super_admins_choice(): void
    {
        // every logo in the collection has its full set of files
        foreach (array_keys(Appearance::LOGOS) as $key) {
            $files = ['icon-192.png', 'icon-512.png', 'maskable-192.png', 'maskable-512.png', 'apple-touch-icon.png',
                'badge-96.png', 'favicon-32.png', 'favicon-64.png', 'favicon.ico', 'mail.png', 'og.jpg'];
            $files[] = Appearance::LOGOS[$key]['svg'] ? 'favicon.svg' : 'mark.webp';
            foreach ($files as $file) {
                $this->assertFileExists(public_path("images/logos/$key/$file"), "$key/$file");
            }
        }

        // default = the emblem: header image, favicon, app icon, manifest
        $this->assertSame('emblem', app(Appearance::class)->logo());
        $this->get(route('home'))->assertOk()
            ->assertSee('images/logos/emblem/mark.webp', false)
            ->assertSee('images/logos/emblem/favicon-32.png', false)
            ->assertSee('images/logos/emblem/apple-touch-icon.png', false);
        $this->assertStringContainsString('/images/logos/emblem/icon-192.png', $this->get(route('manifest'))->getContent());

        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->get(route('admin.appearance.edit'))->assertOk()
            ->assertSee(__('appearance.logo_heading'))->assertSee('images/logos/classic/icon-192.png', false);

        // switching back to the original line drawing changes every place, and is audited with the rest
        $this->actingAs($super)->put(route('admin.appearance.update'), ['ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'ui_logo' => 'classic'])
            ->assertSessionHas('success');
        $this->assertSame('classic', app(Appearance::class)->logo());
        auth()->logout();
        $this->get(route('login'))->assertOk()
            ->assertDontSee('images/logos/emblem/mark.webp', false)
            ->assertSee('images/logos/classic/favicon.svg', false);
        $this->assertStringContainsString('/images/logos/classic/icon-512.png', $this->get(route('manifest'))->getContent());

        // an unknown logo is refused, a bad stored value falls back to the default
        $this->actingAs($super)->put(route('admin.appearance.update'), ['ui_design' => 'glass', 'ui_palette' => 'malachite', 'ui_palette_public' => 'malachite', 'ui_logo' => 'nope'])
            ->assertSessionHasErrors('ui_logo');
        app(SettingService::class)->set(['ui_logo' => 'nope']);
        $this->assertSame(Appearance::DEFAULT_LOGO, app(Appearance::class)->logo());
    }

    public function test_unknown_values_are_refused_and_a_bad_stored_value_falls_back_to_the_default(): void
    {
        $super = $this->makeSuperAdmin();
        $this->actingAs($super)->put(route('admin.appearance.update'), ['ui_design' => 'neon', 'ui_palette' => 'mahogany', 'ui_palette_public' => 'red'])
            ->assertSessionHasErrors(['ui_design', 'ui_palette', 'ui_palette_public']);

        app(SettingService::class)->set(['ui_design' => 'neon', 'ui_palette' => 'mahogany', 'ui_palette_public' => 'red']);
        $this->assertSame(Appearance::DEFAULT_DESIGN, app(Appearance::class)->design());
        $this->assertSame(Appearance::DEFAULT_PALETTE, app(Appearance::class)->palette(Appearance::AREA_APP));
        $this->assertSame(Appearance::DEFAULT_PALETTE, app(Appearance::class)->palette(Appearance::AREA_PUBLIC));
    }

    /** Every design must render the same pages — features never depend on the design. */
    public function test_key_pages_render_in_every_design(): void
    {
        $student = $this->makeStudent();
        $admin = $this->makeSuperAdmin();

        foreach (array_keys(Appearance::DESIGNS) as $design) {
            app(SettingService::class)->set(['ui_design' => $design]);
            $mark = $design === 'glass' ? self::GLASS_MARK : self::MANUSCRIPT_MARK;

            $this->get(route('home'))->assertOk()->assertSee("data-design=\"$design\"", false);
            $this->get('/no-such-page-'.$design)->assertNotFound();
            $this->actingAs($student)->get(route('student.dashboard'))->assertOk()->assertSee($mark, false);
            $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk()->assertSee($mark, false);
            $this->actingAs($admin)->get(route('admin.quizzes.index'))->assertOk();
            $this->actingAs($admin)->get(route('admin.appearance.edit'))->assertOk();
        }
    }
}
