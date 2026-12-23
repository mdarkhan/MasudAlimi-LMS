<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LiveClass;
use App\Models\MediaFile;
use App\Services\Live\LiveRecordingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Recordings of live audio classes (perm:lessons.manage). "Arrived" is AudioUploadController::complete, as for any audio. */
class LiveRecordingController extends Controller
{
    public function __construct(private readonly LiveRecordingService $recordings) {}

    public function store(Request $request, LiveClass $liveClass): JsonResponse
    {
        abort_unless($liveClass->isAudio() && $liveClass->lesson_id !== null, 404);
        $data = $request->validate([
            'type' => ['required', Rule::in(LiveRecordingService::EXTENSIONS)],
            'size' => ['required', 'integer', 'min:1'],
            'seconds' => ['required', 'numeric', 'min:0', 'max:86400'],
            'started' => ['required', 'integer', 'min:0', 'max:9999999999999'],   // the device's clock, for the name and order only
        ]);
        $upload = $this->recordings->begin($liveClass, $request->user(), $data['type'], (int) $data['size'], (int) round((float) $data['seconds']),
            CarbonImmutable::createFromTimestampMs((int) $data['started'], config('app.timezone')));

        return response()->json(['id' => $upload['file']->getKey(), 'url' => $upload['url'], 'headers' => $upload['headers']]);
    }

    public function publish(MediaFile $media): RedirectResponse
    {
        $lesson = $this->recordings->publish($media);

        return back()->with('success', __($lesson->is_published ? 'live.rec_published' : 'live.rec_published_draft'));
    }

    public function destroy(MediaFile $media): RedirectResponse
    {
        $this->recordings->delete($media);

        return back()->with('success', __('live.rec_deleted'));
    }
}
