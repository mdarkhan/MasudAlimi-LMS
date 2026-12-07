<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FeedbackFormRequest;
use App\Models\Course;
use App\Models\FeedbackForm;
use App\Models\FeedbackResponse;
use App\Models\FeedbackTemplate;
use App\Models\User;
use App\Services\Feedback\FeedbackFormService;
use App\Services\Feedback\FeedbackResponseService;
use App\Services\Feedback\FeedbackTemplates;
use App\Support\PerPage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Feedback forms — builder, open/close, results. Gated by perm:feedback.manage on the routes. */
class FeedbackController extends Controller
{
    public function __construct(
        private readonly FeedbackFormService $forms,
        private readonly FeedbackResponseService $responses,
    ) {}

    public function index(): View
    {
        return view('admin.feedback.index', [
            'forms' => FeedbackForm::query()->with('course:id,title')->withCount(['responses', 'questions'])->latest()->paginate(PerPage::resolve(request()))->withQueryString(),
        ]);
    }

    /**
     * Step 1 is the template gallery (blank form, the built-ins, saved templates); picking one opens
     * the builder pre-filled with it (?template=…). Nothing is stored until the admin saves.
     */
    public function create(Request $request): View
    {
        $key = $request->query('template');

        if ($key === null) {
            return view('admin.feedback.templates', [
                'builtIn' => FeedbackTemplates::builtIn(),
                'saved' => FeedbackTemplates::saved(),
            ]);
        }

        $template = FeedbackTemplates::resolve($key);
        $form = new FeedbackForm([
            'is_anonymous' => $key === 'teaching',
            'audience' => FeedbackForm::AUDIENCE_ALL,
            'title' => $template['title'] ?? null,
            'description' => $template['description'] ?? null,
        ]);

        return view('admin.feedback.create', [
            'form' => $form,
            'templateQuestions' => $template['questions'] ?? null,
            'recipientIds' => [],
            ...$this->builderData(),
        ]);
    }

    public function store(FeedbackFormRequest $request): RedirectResponse
    {
        $form = $this->forms->create($request->meta(), $request->questions() ?? [], $request->user());

        return redirect()->route('admin.feedback.edit', $form)->with('success', __('feedback.saved'));
    }

    public function edit(FeedbackForm $feedbackForm): View
    {
        $feedbackForm->load('questions.options');

        return view('admin.feedback.edit', [
            'form' => $feedbackForm,
            'locked' => $feedbackForm->structureLocked(),
            'counts' => $this->forms->answerCounts($feedbackForm),
            'recipientIds' => $feedbackForm->recipients()->pluck('users.id')->all(),
            ...$this->builderData(),
        ]);
    }

    public function update(FeedbackFormRequest $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $this->forms->update($feedbackForm, $request->meta(), $request->questions(), $request->user());

        return redirect()->route('admin.feedback.edit', $feedbackForm)->with('success', __('feedback.saved'));
    }

    public function updateStatus(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['open', 'close'])]]);

        if ($data['action'] === 'open') {
            $this->forms->open($feedbackForm, $request->user());

            return back()->with('success', __('feedback.opened_flash'));
        }

        $this->forms->close($feedbackForm, $request->user());

        return back()->with('success', __('feedback.closed_flash'));
    }

    /** Bell reminder to every active student who has not answered (cooldown enforced in the service). */
    public function remind(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $count = $this->forms->remind($feedbackForm, $request->user());

        return back()->with('success', __('feedback.reminded_flash', ['n' => bn($count)]));
    }

    public function duplicate(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $copy = $this->forms->duplicate($feedbackForm, $request->user());

        return redirect()->route('admin.feedback.edit', $copy)->with('success', __('feedback.duplicated_flash'));
    }

    public function destroy(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $this->forms->delete($feedbackForm, $request->user());

        return redirect()->route('admin.feedback.index')->with('success', __('feedback.deleted_flash'));
    }

    public function results(FeedbackForm $feedbackForm): View
    {
        $feedbackForm->load('course:id,title');

        // Individual responses, oldest first so an anonymous "#n" label is stable.
        $individual = $feedbackForm->responses()
            ->with(['student:id,name,name_en,roll', 'answers.options:id,body'])
            ->oldest('submitted_at')->oldest('id')->get();

        // Who has not answered yet. Names only on a named form — on an anonymous one, listing the
        // non-responders would reveal the responders too, so staff see the count alone.
        $nonResponders = $this->forms->nonRespondersQuery($feedbackForm);

        return view('admin.feedback.results', [
            'form' => $feedbackForm,
            'report' => $this->responses->report($feedbackForm),
            'individual' => $individual,
            'questions' => $feedbackForm->questions()->get(),
            'nonResponderCount' => (clone $nonResponders)->count(),
            'nonResponders' => $feedbackForm->is_anonymous ? collect() : $nonResponders->orderByRoll()->get(['id', 'name', 'name_en', 'roll']),
        ]);
    }

    public function export(FeedbackForm $feedbackForm): StreamedResponse
    {
        $questions = $feedbackForm->questions()->get();
        $anonymous = $feedbackForm->is_anonymous;
        $optional = $feedbackForm->identityOptional();   // only what each respondent chose to type, never the account

        return response()->streamDownload(function () use ($feedbackForm, $questions, $anonymous, $optional) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel reads Bengali correctly

            $head = match (true) {
                $optional => ['#', 'Source', 'Identified', 'Name', 'Roll', "Father's name", 'Phone', 'Email', 'Submitted'],
                $anonymous => ['#', 'Source', 'Submitted'],
                default => ['#', 'Source', 'Name', 'Roll', 'Phone', 'Email', 'Submitted'],
            };
            fputcsv($out, array_merge($head, $questions->map(fn ($q) => csv_safe($q->body))->all()));

            $n = 0;
            $feedbackForm->responses()->with(['student:id,name,name_en,roll', 'answers.options:id,body'])
                ->oldest('submitted_at')->oldest('id')
                ->chunk(200, function ($chunk) use ($out, $questions, $anonymous, $optional, &$n) {
                    foreach ($chunk as $response) {
                        /** @var FeedbackResponse $response */
                        $byQuestion = $response->answers->keyBy('feedback_question_id');
                        $source = $response->isPublic() ? 'link' : 'student';
                        $given = $optional && $response->volunteeredIdentity();
                        $row = $optional
                            ? [
                                ++$n, $source, $given ? 'yes' : 'no',
                                $given ? csv_safe($response->respondent_name) : '', $given ? csv_safe($response->respondent_roll) : '',
                                $given ? csv_safe($response->respondent_guardian) : '', $given ? csv_safe($response->respondent_phone) : '',
                                $given ? csv_safe($response->respondent_email) : '', $response->submitted_at?->format('Y-m-d H:i'),
                            ]
                            : ($anonymous
                            ? [++$n, $source, $response->submitted_at?->format('Y-m-d H:i')]
                            : [
                                ++$n, $source, csv_safe($response->respondentName()), $response->student?->roll,
                                csv_safe($response->respondent_phone), csv_safe($response->respondent_email),
                                $response->submitted_at?->format('Y-m-d H:i'),
                            ]);

                        foreach ($questions as $q) {
                            $a = $byQuestion->get($q->getKey());
                            $row[] = csv_safe(match (true) {
                                $a === null => '',
                                $q->hasOptions() => $a->options->pluck('body')
                                    ->when(filled($a->text_value), fn ($c) => $c->push(__('feedback.other').': '.$a->text_value))
                                    ->implode('; '),
                                $q->isNumeric() => (string) $a->rating_value,
                                default => (string) $a->text_value,
                            });
                        }
                        fputcsv($out, $row);
                    }
                });

            fclose($out);
        }, 'feedback-'.$feedbackForm->getKey().'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Save this form's questions as a reusable template. */
    public function saveTemplate(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $feedbackForm->load('questions.options');
        FeedbackTemplate::query()->create([
            'title' => $feedbackForm->title,
            'description' => $feedbackForm->description,
            'questions' => $feedbackForm->questions->map(fn ($q) => [
                'type' => $q->type, 'body' => $q->body, 'help_text' => $q->help_text,
                'is_required' => $q->is_required, 'allow_other' => $q->allow_other,
                'options' => $q->hasEditableOptions() ? $q->options->pluck('body')->all() : [],
            ])->all(),
            'created_by' => $request->user()->getKey(),
        ]);

        return back()->with('success', __('feedback.template_saved'));
    }

    public function destroyTemplate(FeedbackTemplate $template): RedirectResponse
    {
        $template->delete();

        return back()->with('success', __('feedback.template_deleted'));
    }

    public function updateSlug(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $data = $request->validate(['slug' => ['nullable', 'string', 'max:150']]);
        $this->forms->updateSlug($feedbackForm, $data['slug'] ?? null, $request->user());

        return back()->with('success', __('feedback.slug_saved'));
    }

    public function regenerateLink(Request $request, FeedbackForm $feedbackForm): RedirectResponse
    {
        $this->forms->regenerateLink($feedbackForm, $request->user());

        return back()->with('success', __('feedback.link_regenerated'));
    }

    /** Courses (with enrolment counts) and active students for the audience picker. @return array<string, mixed> */
    private function builderData(): array
    {
        return [
            'courses' => Course::query()->withCount('students')->orderBy('sort_order')->get(['id', 'title']),
            'students' => User::query()->students()->where('status', User::STATUS_ACTIVE)->orderByRoll()->get(['id', 'name', 'name_en', 'roll']),
        ];
    }
}
