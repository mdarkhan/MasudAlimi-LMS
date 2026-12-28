<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveClass;
use App\Models\LiveListener;
use App\Services\Live\LiveListenerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The people in a live audio class, on the ustaz's page (owner 2026-12-29). */
class LiveListenerController extends Controller
{
    public function __construct(private readonly LiveListenerService $listeners) {}

    public function index(LiveClass $liveClass): JsonResponse
    {
        abort_unless($liveClass->isAudio(), 404);

        return response()->json($this->listeners->people($liveClass))->header('Cache-Control', 'no-store');
    }

    /** Remove someone, or let them back in. */
    public function update(Request $request, LiveClass $liveClass, LiveListener $listener): JsonResponse
    {
        abort_unless((int) $listener->live_class_id === (int) $liveClass->getKey(), 404);
        $request->validate(['removed' => ['required', 'boolean']])['removed']
            ? $this->listeners->remove($listener, $liveClass, $request->user())
            : $this->listeners->readmit($listener, $liveClass, $request->user());

        return response()->json($this->listeners->people($liveClass));
    }
}
