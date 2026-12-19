<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Settings\Appearance;
use App\Services\Settings\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Super admin → Design & colours: the site logo (from a collection), the site-wide design (Glass / Manuscript) and two colour palettes —
 * one for the logged-in panels, one for the public pages.
 * Presentation only — both are read by App\Services\Settings\Appearance; no feature depends on them.
 */
class AppearanceController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly Appearance $appearance,
        private readonly AuditLogger $audit,
    ) {}

    public function edit(): View
    {
        return view('admin.appearance', [
            'design' => $this->appearance->design(),
            'palette' => $this->appearance->palette(Appearance::AREA_APP),
            'publicPalette' => $this->appearance->palette(Appearance::AREA_PUBLIC),
            'designs' => Appearance::DESIGNS,
            'palettes' => Appearance::PALETTES,
            'quranAccent' => $this->appearance->quranAccent(),
            'quranAccents' => Appearance::QURAN_ACCENTS,
            'ayahMark' => $this->appearance->ayahMark(),
            'ayahMarks' => Appearance::AYAH_MARKS,
            'hadithDome' => $this->appearance->hadithDome(),
            'hadithDomes' => Appearance::HADITH_DOMES,
            'logo' => $this->appearance->logo(),
            'logos' => Appearance::LOGOS,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ui_design' => ['required', 'string', Rule::in(array_keys(Appearance::DESIGNS))],
            'ui_palette' => ['required', 'string', Rule::in(array_keys(Appearance::PALETTES))],
            'ui_palette_public' => ['required', 'string', Rule::in(array_keys(Appearance::PALETTES))],
            'quran_accent' => ['sometimes', 'string', Rule::in(array_keys(Appearance::QURAN_ACCENTS))],
            'quran_ayah_mark' => ['sometimes', 'string', Rule::in(array_keys(Appearance::AYAH_MARKS))],
            'hadith_dome' => ['sometimes', 'string', Rule::in(array_keys(Appearance::HADITH_DOMES))],
            'ui_logo' => ['sometimes', 'string', Rule::in(array_keys(Appearance::LOGOS))],
        ]);

        $before = [
            'ui_design' => $this->appearance->design(),
            'ui_palette' => $this->appearance->palette(Appearance::AREA_APP),
            'ui_palette_public' => $this->appearance->palette(Appearance::AREA_PUBLIC),
            'quran_accent' => $this->appearance->quranAccent(),
            'quran_ayah_mark' => $this->appearance->ayahMark(),
            'hadith_dome' => $this->appearance->hadithDome(),
            'ui_logo' => $this->appearance->logo(),
        ];
        $this->settings->set($data, $request->user());
        $this->audit->log('settings.appearance_updated', null, $before, $data, $request->user());

        return redirect()->route('admin.appearance.edit')->with('success', __('appearance.saved'));
    }
}
