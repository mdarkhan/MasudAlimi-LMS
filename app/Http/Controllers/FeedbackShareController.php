<?php

namespace App\Http\Controllers;

use App\Models\FeedbackForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * THE one link staff share for a feedback form: /f/{slug} (owner decision 2026-12-05 — no separate
 * public and student links). It decides per visitor:
 *   staff   → the form's results (or edit page while it is still a draft);
 *   student → their own form page (shows the form or "already submitted") when the form is addressed to them
 *             or they already answered; otherwise the no-login form if the form has one;
 *   guest   → the no-login form, right here, when the form is open to anyone (`is_public`, always true for an
 *             anonymous form); otherwise the login screen (with a note naming the form), and back here after.
 * A draft is never revealed to a student or a guest (404). Links sent earlier keep working: /form/{slug} redirects
 * here, and an old random-token link (/f/{token}, same path) is matched when no slug is — it opens the no-login form.
 */
class FeedbackShareController extends Controller
{
    public const SESSION_KEY = 'login_feedback';

    public function __invoke(Request $request, string $key): RedirectResponse|View
    {
        $form = FeedbackForm::query()->where('slug', $key)->first();
        if ($form === null) {
            // An older link carrying the random token; PublicFeedbackController 404s drafts and switched-off links.
            return app(PublicFeedbackController::class)->show($key);
        }
        $user = $request->user();

        if ($user !== null && $user->isAdmin()) {
            abort_unless($user->hasPermission('feedback.manage'), 403);

            return $form->status === FeedbackForm::STATUS_DRAFT
                ? redirect()->route('admin.feedback.edit', $form)
                : redirect()->route('admin.feedback.results', $form);
        }

        abort_if($form->is_anonymous && \App\Services\Students\StudentActing::active(), 403, __('students.acting_anonymous'));
        abort_if($form->published_at === null || $form->status === FeedbackForm::STATUS_DRAFT, 404);

        $guestForm = $form->is_public && $form->public_token !== null;

        if ($user === null) {
            if ($guestForm) {
                return app(PublicFeedbackController::class)->show($form->public_token);
            }

            $request->session()->put(self::SESSION_KEY, ['title' => $form->title, 'guest_url' => null]);

            return redirect()->guest(route('login'));
        }

        $request->session()->forget(self::SESSION_KEY);

        if ($form->isAddressedTo($user) || $form->responses()->where('user_id', $user->getKey())->exists()) {
            return redirect()->route('student.feedback.show', $form);
        }

        if ($guestForm) {
            return app(PublicFeedbackController::class)->show($form->public_token);
        }

        return redirect()->route('student.feedback.index')->with('error', __('feedback.share_not_for_you'));
    }
}
