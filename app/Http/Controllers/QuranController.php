<?php

namespace App\Http\Controllers;

use App\Services\Settings\Appearance;
use App\Support\QuranMeta;
use Illuminate\View\View;

/**
 * Al-Quran: read and listen (owner 2026-12-07). The pages are only a shell — the browser fetches the Arabic
 * text, the translation and the recitation straight from Al Quran Cloud (alquran.cloud, free, no key), so this
 * site stores and proxies nothing. Reading preferences live in the reader's own browser (localStorage).
 */
class QuranController extends Controller
{
    public function __construct(private readonly Appearance $appearance) {}

    public function index(): View
    {
        return view('quran.index', ['names' => QuranMeta::BN_NAMES, 'meanings' => QuranMeta::BN_MEANINGS, 'accent' => $this->appearance->quranAccent()]);
    }

    public function show(int $surah, ?int $ayah = null): View
    {
        abort_unless($surah >= 1 && $surah <= QuranMeta::SURAHS, 404);
        abort_unless($ayah === null || ($ayah >= 1 && $ayah <= QuranMeta::AYAHS[$surah]), 404);

        return view('quran.show', [
            'surah' => $surah,
            'startAyah' => $ayah,
            'names' => QuranMeta::BN_NAMES,
            'meanings' => QuranMeta::BN_MEANINGS,
            'accent' => $this->appearance->quranAccent(),
            'mark' => $this->appearance->ayahMark(),
        ]);
    }
}
