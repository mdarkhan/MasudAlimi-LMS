<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveClass;
use App\Services\Live\LiveBroadcastService;
use App\Services\Live\LiveClassService;
use App\Services\Live\LiveListenerService;
use App\Services\Live\LiveRecordingService;
use App\Services\Live\RealtimeException;
use App\Services\Live\RealtimeSfu;
use App\Services\Media\AudioStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/** Where the ustaz speaks from (owner 2026-12-24): one button, the microphone goes live on our own pages. */
class LiveStudioController extends Controller
{
    public function __construct(private readonly LiveBroadcastService $broadcast) {}

    public function show(LiveClass $liveClass, LiveListenerService $listeners, RealtimeSfu $sfu, AudioStorageService $storage, LiveRecordingService $recordings): View
    {
        abort_unless($liveClass->isAudio(), 404);

        return view('admin.live-classes.studio', [
            'class' => $liveClass->load('course:id,title', 'lesson'),
            'configured' => $sfu->configured(),
            'canRecord' => $storage->configured(),
            'kbps' => $recordings->kbps(),
            'people' => $listeners->people($liveClass),
            'hoursLeft' => $recordings->hoursLeft($recordings->kbps()),
        ]);
    }

    /** Before the set time: the class starts now. Our own audio then goes on air by itself on the page that opens. */
    public function startNow(LiveClass $liveClass, LiveClassService $live): RedirectResponse
    {
        $live->startNow($liveClass);

        return $liveClass->isAudio() ? redirect()->route('admin.live-classes.studio', $liveClass)->with('go_live', true)
            : back()->with('success', __('live.started_now'));
    }

    /** A class set to end on time may go on after all. */
    public function extend(LiveClass $liveClass, LiveClassService $live): JsonResponse
    {
        abort_unless($liveClass->isAudio(), 404);
        $live->allowOverrun($liveClass);

        return response()->json($this->timing($liveClass));
    }

    /** @return array{ends: ?int, sharp: bool} */
    private function timing(LiveClass $class): array
    {
        return ['ends' => $class->ends_at?->getTimestampMs(), 'sharp' => $class->endsSharp()];
    }

    public function start(Request $request, LiveClass $liveClass): JsonResponse
    {
        $data = $request->validate([
            'sdp' => ['required', 'string', 'max:60000'], 'mid' => ['required', 'string', 'max:20'],
            'key' => ['nullable', 'string', 'size:40'], 'take_over' => ['sometimes', 'boolean'],
        ]);
        if (! $liveClass->isAudio() || ! $liveClass->isOpen()) {
            return response()->json(['reason' => 'closed'], 409);
        }
        try {
            $made = $this->broadcast->start($liveClass, $data['sdp'], $data['mid'], $data['key'] ?? null, $request->boolean('take_over'));
        } catch (RealtimeException $e) {
            Log::warning('Live audio could not start', ['live_class_id' => $liveClass->getKey(), 'error' => $e->getMessage()]);

            return response()->json(['reason' => 'service'], 502);
        }

        return $made ? response()->json($made) : response()->json(['reason' => 'busy'], 409);
    }

    public function beat(Request $request, LiveClass $liveClass): JsonResponse
    {
        $key = (string) $request->validate(['key' => ['required', 'string', 'size:40']])['key'];
        if ($request->boolean('off')) {
            $this->broadcast->stop($liveClass, $key);

            return response()->json(['ok' => true]);
        }

        return $this->broadcast->beat($liveClass, $key) ? response()->json($this->timing($liveClass))
            : response()->json(['reason' => $liveClass->isOpen() ? 'taken' : 'closed'], 409);
    }
}
