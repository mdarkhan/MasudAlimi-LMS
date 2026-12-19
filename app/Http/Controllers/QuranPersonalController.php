<?php

namespace App\Http\Controllers;

use App\Services\Quran\QuranPersonalService;
use App\Support\QuranMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A signed-in reader's Quran bookmarks and hifz progress ("আমার কুরআন"). */
class QuranPersonalController extends Controller
{
    public function __construct(private readonly QuranPersonalService $personal) {}

    public function index(Request $request): View
    {
        $hifz = $this->personal->hifz($request->user());

        return view('quran.mine', [
            'bookmarks' => $this->personal->bookmarks($request->user()),
            'hifz' => $hifz,
            'memorized' => array_sum($hifz),
            'names' => QuranMeta::BN_NAMES,
            'ayahs' => QuranMeta::AYAHS,
        ]);
    }

    public function bookmark(Request $request): JsonResponse
    {
        $data = $request->validate(['surah' => ['required', 'integer'], 'ayah' => ['required', 'integer']]);
        abort_unless($this->personal->valid($data['surah'], $data['ayah']), 422);

        return response()->json(['bookmarked' => $this->personal->toggleBookmark($request->user(), $data['surah'], $data['ayah'])]);
    }

    /** Toggle one verse memorised (owner 2026-12-11). */
    public function hifz(Request $request): JsonResponse
    {
        $data = $request->validate(['surah' => ['required', 'integer'], 'ayah' => ['required', 'integer']]);
        abort_unless($this->personal->valid($data['surah'], $data['ayah']), 422);

        return response()->json(['memorized' => $this->personal->toggleMemorized($request->user(), $data['surah'], $data['ayah'])]);
    }

    /** Mark a whole surah memorised, or clear it. */
    public function hifzSurah(Request $request): JsonResponse
    {
        $data = $request->validate(['surah' => ['required', 'integer'], 'all' => ['required', 'boolean']]);
        abort_unless($this->personal->valid($data['surah']), 422);

        return response()->json(['ayahs' => $this->personal->setWholeSurah($request->user(), $data['surah'], (bool) $data['all'])]);
    }
}
