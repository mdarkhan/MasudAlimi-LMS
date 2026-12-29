<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Course;
use App\Services\Announcements\AnnouncementService;
use App\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin → ঘোষণা: write one message, every addressed student gets a bell and (if they have one) an email. */
class AnnouncementController extends Controller
{
    public function __construct(private readonly AnnouncementService $announcements) {}

    public function index(Request $request): View
    {
        $courses = Course::query()->orderBy('sort_order')->orderBy('id')->get(['id', 'title']);
        $counts = ['all' => $this->announcements->audienceQuery(Announcement::AUDIENCE_ALL, null)->count()];
        foreach ($courses as $c) {
            $counts['course_'.$c->id] = $this->announcements->audienceQuery(Announcement::AUDIENCE_COURSE, $c->id)->count();
            $counts['except_course_'.$c->id] = $this->announcements->audienceQuery(Announcement::AUDIENCE_EXCEPT_COURSE, $c->id)->count();
        }
        $withEmail = $this->announcements->audienceQuery(Announcement::AUDIENCE_ALL, null)
            ->whereNotNull('email')->where('email', '!=', '')->where('notify_by_email', true)->count();

        $history = Announcement::query()->with(['course:id,title', 'author:id,name,name_en'])->latest('id')
            ->paginate(PerPage::resolve($request))->withQueryString();
        $emailCounts = $history->getCollection()->mapWithKeys(fn ($a) => [$a->id => $this->announcements->emailCounts($a)]);

        return view('admin.announcements.index', compact('courses', 'counts', 'withEmail', 'history', 'emailCounts'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'link' => ['nullable', 'url:https,http', 'max:500'],
            'audience' => ['required', Rule::in(Announcement::AUDIENCES)],
            'course_id' => ['nullable', 'required_if:audience,course,except_course', 'integer', 'exists:courses,id'],
            'send_email' => ['sometimes', 'boolean'],
        ]);
        $data['send_email'] = $request->boolean('send_email');

        $a = $this->announcements->send($data, $request->user());

        return redirect()->route('admin.announcements.index')
            ->with('success', __('announcements.sent', ['n' => bn($a->recipients_count)]));
    }
}
