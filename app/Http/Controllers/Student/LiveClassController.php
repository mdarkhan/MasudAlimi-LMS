<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LiveClass;
use App\Services\Live\LiveClassService;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Student → লাইভ ক্লাস. The real Meet / Zoom link is given only by join(), after checking access and time. */
class LiveClassController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): View
    {
        $visible = fn () => LiveClass::query()->visibleTo($request->user())->with('course:id,title');

        return view('student.live.index', [
            'classes' => $visible()->current()->orderBy('starts_at')->orderBy('id')->limit(50)->get(),
            'recordings' => $visible()->whereNull('cancelled_at')->whereNotNull('url')->where('starts_at', '<=', now())
                ->orderByDesc('starts_at')->limit(60)->get()->filter->hasRecording()->take(20)->values(),
        ]);
    }

    public function show(Request $request, LiveClass $liveClass): View
    {
        $this->authorizeFor($request, $liveClass);
        $this->notifications->markReadForSubject($request->user(), LiveClassService::SUBJECT, (int) $liveClass->getKey());

        return view('student.live.show', ['class' => $liveClass->load('course:id,title')]);
    }

    public function join(Request $request, LiveClass $liveClass): RedirectResponse
    {
        $this->authorizeFor($request, $liveClass);
        $this->notifications->markReadForSubject($request->user(), LiveClassService::SUBJECT, (int) $liveClass->getKey());

        // Not open yet, over, no link, or watched on our own page: the class page says which.
        return $liveClass->isOpen() && $liveClass->url && ! $liveClass->isAudio() && $liveClass->youtubeId() === null
            ? redirect()->away($liveClass->url)
            : redirect()->route('student.live.show', $liveClass);
    }

    private function authorizeFor(Request $request, LiveClass $class): void
    {
        abort_unless(LiveClass::query()->visibleTo($request->user())->whereKey($class->getKey())->exists(), 404);
    }
}
