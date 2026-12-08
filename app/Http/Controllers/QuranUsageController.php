<?php

namespace App\Http\Controllers;

use App\Services\Quran\QuranUsageService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Heartbeat from the Al-Quran pages: "this visitor read N s and listened M s since the last one". Sent every 30 s
 * while the page is visible and once on leaving (navigator.sendBeacon). Answers 204 and stores only counters.
 */
class QuranUsageController extends Controller
{
    public function store(Request $request, QuranUsageService $usage): Response
    {
        $data = $request->validate([
            'v' => ['required', 'string', 'regex:/^[a-f0-9]{32}$/'],
            's' => ['nullable', 'integer', 'between:0,114'],
            'r' => ['nullable', 'integer', 'min:0'],
            'l' => ['nullable', 'integer', 'min:0'],
        ]);

        $user = $request->user();
        // Staff (owner 2026-12-08): their reading/visits are not counted, only their listening to the recitation.
        $read = $user && ! $user->isStudent() ? 0 : (int) ($data['r'] ?? 0);
        $usage->record($data['v'], $user?->getKey(), (int) ($data['s'] ?? 0), $read, (int) ($data['l'] ?? 0));

        return response()->noContent();
    }
}
