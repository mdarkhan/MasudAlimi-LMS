<?php

namespace App\Http\Controllers;

use App\Services\Push\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A signed-in user's browser turns push notifications on/off, and students switch prayer reminders. */
class PushController extends Controller
{
    public function __construct(private readonly PushService $push) {}

    public function subscribe(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:2000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);
        $this->push->subscribe($request->user(), $data, $request->userAgent());

        return response()->json(['ok' => true]);
    }

    public function unsubscribe(Request $request): JsonResponse
    {
        $data = $request->validate(['endpoint' => ['required', 'string', 'max:2000']]);
        $this->push->unsubscribe($request->user(), $data['endpoint']);

        return response()->json(['ok' => true]);
    }

    public function prayerReminders(Request $request): JsonResponse
    {
        $on = $request->boolean('on');
        $request->user()->forceFill(['prayer_reminders' => $on])->save();

        return response()->json(['ok' => true, 'on' => $on]);
    }
}
