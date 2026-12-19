<?php

namespace App\Services\Settings;

use Illuminate\View\Factory as ViewFactory;
use Throwable;

/**
 * The site's look: a DESIGN (markup + materials) and a colour PALETTE, both chosen by the super admin
 * (Admin\AppearanceController) and stored as the ui_design / ui_palette / ui_palette_public settings.
 * There are two palettes: one for the logged-in panels (AREA_APP) and one for the public pages (AREA_PUBLIC).
 *
 * Designs share every view, route and feature. A design other than the default may override a small
 * set of PRESENTATION views (layout chrome and ui components) from resources/views/designs/{design}/,
 * which apply() puts in front of the normal view path for the request. Pages themselves are never
 * copied, so a feature added to a page reaches every design. Palettes are pure CSS: base.blade.php
 * puts data-design / data-palette on <html> and app.css re-points the brand tokens.
 */
class Appearance
{
    /** key => [bn name, en name] — the default design comes first. */
    public const DESIGNS = [
        'glass' => ['bn' => 'কাচ', 'en' => 'Glass'],
        'manuscript' => ['bn' => 'পাণ্ডুলিপি', 'en' => 'Manuscript'],
    ];

    /**
     * key => names + the swatch colours shown in the picker (light brand, deep panel). The full token
     * set per palette lives in resources/css/app.css; every text pairing there is measured ≥ 4.5:1.
     */
    public const PALETTES = [
        'malachite' => ['bn' => 'মালাকাইট সবুজ', 'en' => 'Malachite green', 'swatch' => ['#0f6b4f', '#0b3a2c', '#34c08e']],
        'turquoise' => ['bn' => 'ফিরোজা', 'en' => 'Turquoise', 'swatch' => ['#0b6e75', '#0a3639', '#3cc4cc']],
        'sapphire' => ['bn' => 'নীলা', 'en' => 'Sapphire blue', 'swatch' => ['#1f57a6', '#0f2747', '#6ea6ef']],
        'amethyst' => ['bn' => 'বেগুনি', 'en' => 'Amethyst', 'swatch' => ['#6d3fa3', '#2b1747', '#b596ea']],
        'indigo' => ['bn' => 'ইন্ডিগো', 'en' => 'Indigo', 'swatch' => ['#4338ca', '#1e1b4b', '#a5b4fc']],
        'ocean' => ['bn' => 'সমুদ্র নীল', 'en' => 'Ocean blue', 'swatch' => ['#0b6aa2', '#0a3350', '#5cb8ea']],
        'olive' => ['bn' => 'জলপাই', 'en' => 'Olive', 'swatch' => ['#4f6b1e', '#26330c', '#a9cf5e']],
        'ruby' => ['bn' => 'রুবি', 'en' => 'Ruby', 'swatch' => ['#a61e4d', '#45081f', '#f28bb0']],
        'slate' => ['bn' => 'স্লেট', 'en' => 'Slate', 'swatch' => ['#3e5368', '#1c2733', '#9fb6cc']],
    ];

    /** Al-Quran pages' Arabic heading colour (owner 2026-12-07). Presentation only. */
    public const QURAN_ACCENTS = [
        'gold_dark' => ['bn' => 'ডার্ক মোডে সোনালী, লাইটে সবুজ', 'en' => 'Gold in dark mode, green in light'],
        'gold' => ['bn' => 'সব সময় সোনালী', 'en' => 'Always gold'],
        'green' => ['bn' => 'সব সময় সবুজ (প্যালেটের রং)', 'en' => 'Always green (the palette colour)'],
    ];

    /** Al-Quran verse-end marker designs (owner's models, 2026-12-07) — drawn in resources/views/quran/_marks. */
    public const AYAH_MARKS = [
        'classic' => ['bn' => 'ক্লাসিক অলংকার', 'en' => 'Classic ornament'],
        'medallion' => ['bn' => 'পদক', 'en' => 'Medallion'],
        'rosette' => ['bn' => 'গোলাপ-নকশা', 'en' => 'Rosette'],
        'ring' => ['bn' => 'আংটি', 'en' => 'Ring'],
        'square' => ['bn' => 'চৌকো ফ্রেম', 'en' => 'Square frame'],
        'cartouche' => ['bn' => 'লম্বা ফ্রেম', 'en' => 'Cartouche'],
        'cloud' => ['bn' => 'মেঘ-নকশা', 'en' => 'Cloud frame'],
    ];

    /** Hadith pages' number badge — the Green Dome (owner 2026-12-09), drawn in resources/views/hadith/_dome. */
    public const HADITH_DOMES = [
        'classic' => ['bn' => 'সাধারণ গম্বুজ (লোগোর সবুজ)', 'en' => 'Simple dome (logo green)'],
        'nabawi' => ['bn' => 'মসজিদে নববীর গম্বুজ (আসল রঙে)', 'en' => 'Masjid an-Nabawi dome (true colours)'],
    ];

    /**
     * The site logo collection (owner 2026-12-10): super admin → ডিজাইন ও রং → ওয়েবসাইটের লোগো. The first entry is the
     * default. Each logo's files live in public/images/logos/{key}/ — mark.webp (transparent, for pages), the app icons
     * (icon-192/512, maskable-192/512, apple-touch-icon, badge-96), favicon-32/64 + favicon.ico, mail.png (white tile,
     * for e-mails) and og.jpg (the 1200×630 share image). `svg` = drawn inline by x-ui.logo-mark instead of mark.webp (the original line drawing).
     * A NEW logo = a folder with the same file names + an entry here (see CLAUDE.md "Site logo").
     */
    public const LOGOS = [
        'emblem' => ['bn' => 'মিহরাব, কলম ও কিতাব (ক্যালিগ্রাফি)', 'en' => 'Mihrab, pen and book (calligraphy)', 'svg' => false],
        'classic' => ['bn' => 'আগের লোগো — মিহরাব ও খোলা কিতাব', 'en' => 'Previous logo — mihrab and open book', 'svg' => true],
    ];

    public const DEFAULT_LOGO = 'emblem';

    public const DEFAULT_DESIGN = 'glass';

    public const DEFAULT_PALETTE = 'malachite';

    /** The logged-in panels (admin + student: layout.app, the live exam screen). */
    public const AREA_APP = 'app';

    /** Pages anyone can browse without logging in (home, articles, login, public forms, error pages). */
    public const AREA_PUBLIC = 'public';

    public function __construct(
        private readonly SettingService $settings,
        private readonly ViewFactory $views,
    ) {}

    public function design(): string
    {
        return $this->pick('ui_design', self::DESIGNS, self::DEFAULT_DESIGN);
    }

    public function palette(string $area = self::AREA_APP): string
    {
        $key = $area === self::AREA_PUBLIC ? 'ui_palette_public' : 'ui_palette';

        return $this->pick($key, self::PALETTES, self::DEFAULT_PALETTE);
    }

    public function quranAccent(): string
    {
        return $this->pick('quran_accent', self::QURAN_ACCENTS, 'gold_dark');
    }

    public function ayahMark(): string
    {
        return $this->pick('quran_ayah_mark', self::AYAH_MARKS, 'classic');
    }

    public function hadithDome(): string
    {
        return $this->pick('hadith_dome', self::HADITH_DOMES, 'classic');
    }

    public function logo(): string
    {
        return $this->pick('ui_logo', self::LOGOS, self::DEFAULT_LOGO);
    }

    /** Is the chosen logo the inline line drawing (x-ui.logo-mark) rather than an image? */
    public function logoIsSvg(?string $logo = null): bool
    {
        return (bool) self::LOGOS[$logo ?? $this->logo()]['svg'];
    }

    /** Public URL of one of the chosen logo's files, e.g. logoAsset('icon-192.png'). */
    public function logoAsset(string $file, ?string $logo = null): string
    {
        return asset('images/logos/'.($logo ?? $this->logo()).'/'.$file);
    }

    /** Point the view finder at the current design's overrides (or none). Safe to call repeatedly. */
    public function apply(?string $design = null): void
    {
        $design ??= $this->design();
        $root = resource_path('views/designs');
        $finder = $this->views->getFinder();

        $paths = array_values(array_filter(
            $finder->getPaths(),
            fn (string $p) => ! str_starts_with(str_replace('\\', '/', $p), str_replace('\\', '/', $root).'/'),
        ));

        if ($design !== self::DEFAULT_DESIGN && is_dir("$root/$design")) {
            array_unshift($paths, "$root/$design");
        }

        $finder->setPaths($paths);
        $finder->flush(); // forget names resolved under the previous design
    }

    /** @param  array<string, mixed>  $allowed */
    private function pick(string $key, array $allowed, string $default): string
    {
        try {
            $value = (string) $this->settings->get($key);
        } catch (Throwable) {
            return $default; // no database (fresh install, maintenance): fall back, never break a page
        }

        return array_key_exists($value, $allowed) ? $value : $default;
    }
}
