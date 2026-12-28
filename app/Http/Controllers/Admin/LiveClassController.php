<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LiveClassRequest;
use App\Models\Course;
use App\Models\LiveClass;
use App\Services\Live\LiveClassService;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin → লাইভ ক্লাস (owner 2026-12-23): the schedule of classes held on Google Meet, Zoom or YouTube Live. */
class LiveClassController extends Controller
{
    public function __construct(private readonly LiveClassService $live) {}

    public function index(Request $request): View
    {
        $past = $request->query('tab') === 'past';
        $current = LiveClass::query()->current()->select('id');

        return view('admin.live-classes.index', [
            'past' => $past,
            'classes' => LiveClass::query()->with('course:id,title')
                ->when($past, fn ($q) => $q->whereNotIn('id', $current)->orderByDesc('starts_at'), fn ($q) => $q->whereIn('id', $current)->orderBy('starts_at'))
                ->orderBy('id')->paginate(PerPage::resolve($request))->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.live-classes.form', $this->formData(null));
    }

    public function store(LiveClassRequest $request): RedirectResponse
    {
        $repeat = $request->boolean('repeat');
        $classes = $this->live->create(
            $request->classData(),
            $request->user(),
            $repeat ? array_map('intval', $request->validated('repeat_days')) : [],
            $repeat ? CarbonImmutable::parse($request->validated('repeat_until')) : null,
        );

        return redirect()->route('admin.live-classes.index')->with('success', trans_choice('live.created', $classes->count(), ['n' => bn($classes->count())]));
    }

    public function edit(LiveClass $liveClass): View|RedirectResponse
    {
        if ($liveClass->cancelled_at !== null) {
            return redirect()->route('admin.live-classes.index', ['tab' => 'past'])->with('error', __('live.not_current'));
        }

        // A course's live class is edited with the class itself, so there is one form for it.
        if ($liveClass->lesson_id !== null) {
            return redirect()->route('admin.lessons.edit', $liveClass->lesson_id);
        }

        return view('admin.live-classes.form', $this->formData($liveClass));
    }

    public function update(LiveClassRequest $request, LiveClass $liveClass): RedirectResponse
    {
        abort_if($liveClass->cancelled_at !== null || $liveClass->lesson_id !== null, 404);
        $count = $this->live->update($liveClass, $request->classData(), $request->boolean('following'));

        return redirect()->route('admin.live-classes.index')->with('success', trans_choice('live.updated', $count, ['n' => bn($count)]));
    }

    public function cancel(Request $request, LiveClass $liveClass): RedirectResponse
    {
        $count = $this->live->cancel($liveClass, $request->boolean('following'));

        return back()->with('success', trans_choice('live.cancelled_done', $count, ['n' => bn($count)]));
    }

    public function end(LiveClass $liveClass): RedirectResponse
    {
        $this->live->end($liveClass);

        // From the studio: back to where the recording can be added, else to the list.
        if (request()->has('to')) {
            if ($liveClass->isRecorded()) {   // the studio uploads the recording
                return redirect()->route('admin.live-classes.studio', $liveClass);
            }

            return ($liveClass->lesson_id ? redirect()->route('admin.lessons.edit', $liveClass->lesson_id) : redirect()->route('admin.live-classes.index'))
                ->with('success', __('live.ended_done'));
        }

        return back()->with('success', __('live.ended_done'));
    }

    public function destroy(LiveClass $liveClass): RedirectResponse
    {
        $this->live->delete($liveClass);

        return back()->with('success', __('live.deleted'));
    }

    /** May students comment without their name, in every live class. */
    public function anonymousComments(Request $request, \App\Services\Live\LiveCommentService $comments): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $comments->allowAnonymous($on, $request->user());

        return back()->with('success', __($on ? 'live.c_anonymous_now_on' : 'live.c_anonymous_now_off'));
    }

    /** How long comments are kept after a class. */
    public function keepComments(Request $request, \App\Services\Live\LiveCommentService $comments): RedirectResponse
    {
        $comments->keepFor((int) $request->validate(['days' => ['required', 'integer', \Illuminate\Validation\Rule::in($comments::KEEP_DAYS)]])['days'], $request->user());

        return back()->with('success', __('live.c_keep_saved'));
    }

    public function clearComments(Request $request, LiveClass $liveClass, \App\Services\Live\LiveCommentService $comments): RedirectResponse
    {
        $comments->clear($liveClass, $request->user());

        return back()->with('success', __('live.c_cleared'));
    }

    /** What the listeners write beside a class (a YouTube class has no studio page of its own). */
    public function comments(LiveClass $liveClass): View
    {
        abort_unless($liveClass->hasComments(), 404);

        return view('admin.live-classes.comments', ['class' => $liveClass->load('course:id,title')]);
    }

    private function formData(?LiveClass $class): array
    {
        return [
            'class' => $class,
            'audioReady' => app(\App\Services\Live\RealtimeSfu::class)->configured(),
            'courses' => Course::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'title', 'is_published']),
            // A course usually keeps one Meet / Zoom room: its last one is offered again. (A YouTube link is new each time.)
            'lastLinks' => $class ? [] : LiveClass::query()->whereNotNull('course_id')->whereNotNull('url')->orderBy('id')->get(['course_id', 'url'])
                ->filter(fn (LiveClass $c) => in_array($c->provider(), ['meet', 'zoom'], true))
                ->mapWithKeys(fn (LiveClass $c) => ['course:'.$c->course_id => $c->url])->all(),
            'following' => $class?->series_id
                ? LiveClass::query()->current()->where('series_id', $class->series_id)->where('starts_at', '>', $class->starts_at)->count() : 0,
        ];
    }
}
