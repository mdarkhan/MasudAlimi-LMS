<?php

namespace App\Http\Controllers;

use App\Models\LiveClass;
use App\Models\User;
use App\Services\Live\LiveBroadcastService;
use App\Services\Live\RealtimeException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Hearing a live audio class on our own page — a class open to everyone without any account, others for the students they
 * are meant for. Nobody signs in anywhere else. Nothing about a listener is stored.
 */
class LiveListenController extends Controller
{
    public function __construct(private readonly LiveBroadcastService $broadcast) {}

    public function status(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        $air = $liveClass->isOpen() && $liveClass->onAir();

        return response()->json(['state' => $liveClass->stateAt(), 'on_air' => $air, 'rev' => $air ? $this->broadcast->rev($liveClass) : null])
            ->header('Cache-Control', 'no-store');
    }

    public function listen(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        if (! $liveClass->isOpen() || ! $liveClass->onAir()) {
            return response()->json(['reason' => 'off_air'], 409);
        }

        return $this->guarded($liveClass, fn () => response()->json($this->broadcast->listen($liveClass)));
    }

    public function answer(Request $request, LiveClass $liveClass): JsonResponse
    {
        $this->authorizeFor($request, $liveClass);
        $data = $request->validate(['ticket' => ['required', 'string', 'max:1000'], 'sdp' => ['required', 'string', 'max:60000']]);

        return $this->guarded($liveClass, fn () => $this->broadcast->finishListening($liveClass, $data['ticket'], $data['sdp'])
            ? response()->json(['ok' => true]) : response()->json(['reason' => 'ticket'], 422));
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
        $user = $request->user();
        abort_unless($class->isAudio() && match (true) {
            LiveClass::query()->openToEveryone()->whereKey($class->getKey())->exists() => true,
            $user === null => false,
            $user->isStudent() => $user->status === User::STATUS_ACTIVE && LiveClass::query()->visibleTo($user)->whereKey($class->getKey())->exists(),
            default => $user->hasPermission('lessons.manage'),
        }, 404);
    }
}
