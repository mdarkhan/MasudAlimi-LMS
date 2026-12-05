<?php

namespace App\Http\Controllers;

use App\Models\FeedbackForm;
use App\Services\Feedback\FeedbackResponseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A feedback form answered through its shareable link (/f/{token}) — by anyone, no account.
 * Open only while the form is open AND its link is switched on. The respondent gives their
 * name (and phone or email) first, unless the form is anonymous. Anti-spam: honeypot + IP throttle.
 */
class PublicFeedbackController extends Controller
{
    public function __construct(private readonly FeedbackResponseService $responses) {}

    public function show(string $token): View
    {
        $form = $this->find($token);
        $form->load(['questions.options', 'course:id,title']);

        return view('public.feedback.show', [
            'form' => $form,
            'open' => $form->publicLinkOpenAt(),
            'answered' => session()->has($this->sessionKey($form)),
        ]);
    }

    public function store(Request $request, string $token): RedirectResponse
    {
        $form = $this->find($token);

        // Honeypot: a bot filled the hidden field — pretend success, store nothing.
        if (filled($request->input('website'))) {
            return redirect()->route('feedback.public.thanks', $token);
        }

        $respondent = $form->is_anonymous ? [] : $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9০-৯+\-\s()]{6,30}$/u', 'required_without:email'],
            'email' => ['nullable', 'email:rfc', 'max:190', 'required_without:phone'],
        ], [
            'phone.required_without' => __('feedback.public_contact_required'),
            'email.required_without' => __('feedback.public_contact_required'),
            'phone.regex' => __('feedback.public_phone_invalid'),
        ]);

        $identity = $form->identityOptional()
            ? ['identify' => $request->validate(FeedbackResponseService::identityRules())['identify'] ?? false, ...(array) $request->input('respondent', [])]
            : [];
        $answers = $request->input('answers', []);
        $other = $request->input('other', []);
        $this->responses->submitPublic($form, [
            'name' => isset($respondent['name']) ? trim($respondent['name']) : null,
            'phone' => isset($respondent['phone']) ? trim($respondent['phone']) : null,
            'email' => isset($respondent['email']) ? trim($respondent['email']) : null,
        ], is_array($answers) ? $answers : [], is_array($other) ? $other : [], $identity);

        // Remembers this browser answered, so a refresh shows "thank you" rather than a blank form.
        session()->put($this->sessionKey($form), true);

        return redirect()->route('feedback.public.thanks', $token);
    }

    public function thanks(string $token): View
    {
        return view('public.feedback.thanks', ['form' => $this->find($token)]);
    }

    /** Drafts and forms whose link is switched off look exactly like a wrong link. */
    private function find(string $token): FeedbackForm
    {
        $form = FeedbackForm::query()->where('public_token', $token)->firstOrFail();
        abort_unless($form->is_public && $form->published_at !== null && $form->status !== FeedbackForm::STATUS_DRAFT, 404);

        return $form;
    }

    private function sessionKey(FeedbackForm $form): string
    {
        return 'feedback_public_answered.'.$form->getKey();
    }
}
