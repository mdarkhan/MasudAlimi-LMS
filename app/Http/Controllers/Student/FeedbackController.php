<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\FeedbackForm;
use App\Services\Feedback\FeedbackFormService;
use App\Services\Feedback\FeedbackResponseService;
use App\Services\Notifications\NotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Students answer the ustaz's feedback forms. Drafts are never reachable (404). */
class FeedbackController extends Controller
{
    public function __construct(private readonly FeedbackResponseService $responses) {}

    public function index(Request $request): View
    {
        $student = $request->user();

        // Forms addressed to this student — plus any they answered before an audience change.
        $forms = FeedbackForm::query()->visibleToStudents()->hiddenFromStaffVisit()
            ->where(fn ($q) => $q->addressedTo($student)
                ->orWhereHas('responses', fn ($r) => $r->where('user_id', $student->getKey())))
            ->with(['course:id,title', 'responses' => fn ($q) => $q->where('user_id', $student->getKey())])
            ->withCount('questions')
            ->latest('published_at')->get();

        [$pending, $rest] = $forms->partition(fn (FeedbackForm $f) => $f->isOpenAt() && $f->responses->isEmpty());

        return view('student.feedback.index', ['pending' => $pending->values(), 'rest' => $rest->values()]);
    }

    public function show(Request $request, FeedbackForm $feedbackForm, NotificationService $notifications): View
    {
        $student = $request->user();
        abort_if($feedbackForm->is_anonymous && \App\Services\Students\StudentActing::active(), 403, __('students.acting_anonymous'));
        abort_unless($feedbackForm->published_at !== null && $feedbackForm->status !== FeedbackForm::STATUS_DRAFT, 404);
        // Not addressed to this student (another course / not picked) — unless they already answered it.
        abort_unless($feedbackForm->isAddressedTo($student) || $this->responses->responseFor($feedbackForm, $student) !== null, 404);

        $notifications->markReadForSubject($student, FeedbackFormService::NOTIFICATION_SUBJECT, (int) $feedbackForm->getKey());

        $feedbackForm->load(['questions.options', 'course:id,title']);
        $response = $this->responses->responseFor($feedbackForm, $student)?->load('answers.options:id,body');

        return view('student.feedback.show', [
            'form' => $feedbackForm,
            'response' => $response,
            'answers' => $response?->answers->keyBy('feedback_question_id') ?? collect(),
            'open' => $feedbackForm->isOpenAt(),
        ]);
    }

    public function store(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        abort_if($feedbackForm->is_anonymous && \App\Services\Students\StudentActing::active(), 403, __('students.acting_anonymous'));
        abort_unless($feedbackForm->published_at !== null && $feedbackForm->status !== FeedbackForm::STATUS_DRAFT, 404);

        $identity = $feedbackForm->identityOptional()
            ? ['identify' => $request->validate(FeedbackResponseService::identityRules())['identify'] ?? false, ...(array) $request->input('respondent', [])]
            : [];
        $answers = $request->input('answers', []);
        $other = $request->input('other', []);
        $this->responses->submit($feedbackForm, $request->user(), is_array($answers) ? $answers : [], is_array($other) ? $other : [], $identity);

        return redirect()->route('student.feedback.show', $feedbackForm)->with('success', __('feedback.thanks'));
    }
}
