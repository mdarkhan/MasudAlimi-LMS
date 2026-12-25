<?php

namespace App\Http\Controllers;

use App\Services\Quran\QuranWordsService;
use App\Support\QuranMeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Word by word for one surah (owner 2026-12-25), fetched from the Quran Foundation API with the site's keys and passed
 * straight on — nothing kept on the server. 404 when no keys are set: the reader then asks the old api.quran.com itself.
 */
class QuranWordsController extends Controller
{
    public function __invoke(Request $request, int $surah, QuranWordsService $words): JsonResponse
    {
        abort_unless($surah >= 1 && $surah <= QuranMeta::SURAHS, 404);
        abort_unless($words->configured(), 404);

        try {
            $verses = $words->surah($surah, (string) $request->query('lang', 'bn'));
        } catch (\Throwable $e) {
            Log::warning('Quran words fetch failed', ['surah' => $surah, 'error' => mb_substr($e->getMessage(), 0, 200)]);

            return response()->json(['error' => 'unavailable'], 502);
        }

        // The browser may keep it a day (their terms allow up to a week); shared caches must not.
        return response()->json(['verses' => $verses])->header('Cache-Control', 'private, max-age=86400');
    }
}
