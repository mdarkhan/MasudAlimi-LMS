<?php

namespace App\Http\Controllers;

use App\Models\LiveClass;
use App\Services\Live\LiveBroadcastService;
use App\Services\Live\LiveListenerService;
use App\Services\Live\RealtimeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * Hearing a live audio class on our own page — a class open to everyone without any account, others for the students they
 * are meant for. Nobody signs in anywhere else. Who is in the class is kept only while it lasts (LiveListenerService).
 */
class LiveListenController extends Controller
{
    public function __construct(private readonly LiveBroadcastService $broadcast, private readonly LiveListenerService $listeners) {}

    /** How the class stands. A listener's page also says it is still here (`on` = 1 while it plays). */
    public function status(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        $open = $liveClass->isOpen();
        $in = ! $open || ($request->has('on') ? $this->listeners->here($liveClass, $request, $request->boolean('on')) : ! $this->listeners->isRemoved($liveClass, $request));
        $air = $in && $open && $liveClass->onAir();

        $call = $air && $request->user() ? app(\App\Services\Attendance\PresenceService::class)->liveCallFor($liveClass, $request->user()) : null;

        return response()->json(['state' => $in ? $liveClass->stateAt() : 'removed', 'on_air' => $air, 'rev' => $air ? $this->broadcast->rev($liveClass) : null] + ($call ? ['call' => $call] : []))
            ->header('Cache-Control', 'no-store');
    }

    /** The page was closed. */
    public function leave(Request $request, LiveClass $liveClass): Response
    {
        $this->authorizeFor($request, $liveClass);
        $this->listeners->left($liveClass, $request);

        return response()->noContent();
    }

    public function listen(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        if (! $liveClass->isOpen() || ! $liveClass->onAir()) {
            return response()->json(['reason' => 'off_air'], 409);
        }

        if (! $this->listeners->here($liveClass, $request, false)) {
            return $this->removed();
        }

        return $this->guarded($liveClass, function () use ($request, $liveClass) {
            $made = $this->broadcast->listen($liveClass);
            $this->listeners->connected($liveClass, $request, $made['session'], $made['mid']);

            return response()->json(Arr::only($made, ['sdp', 'ticket', 'rev']));
        });
    }

    public function answer(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        $data = $request->validate(['ticket' => ['required', 'string', 'max:1000'], 'sdp' => ['required', 'string', 'max:60000']]);
        if ($this->listeners->isRemoved($liveClass, $request)) {
            return $this->removed();
        }

        return $this->guarded($liveClass, fn () => $this->broadcast->finishListening($liveClass, $data['ticket'], $data['sdp'])
            ? response()->json(['ok' => true]) : response()->json(['reason' => 'ticket'], 422));
    }

    private function removed(): JsonResponse
    {
        return response()->json(['reason' => 'removed'], 403);
    }

    private function guarded(LiveClass $class, \Closure $work): JsonResponse
    {
        try {
            return $work();
        } catch (RealtimeException $e) {
            Log::warning('Live audio listener could not connect', ['live_class_id' => $class->getKey(), 'error' => $e->getMessage()]);

            return response()->json(['reason' => 'service'], 502);
        }
    }

    private function authorizeFor(Request $request, LiveClass $class): void
    {
        abort_unless($class->isAudio() && $class->followableBy($request->user()), 404);
    }
}
