<?php

namespace App\Http\Controllers;

use App\Models\FeedbackForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The readable link staff share with students: /form/{slug}.
 *
 * It holds no form of its own — it only sends each visitor to the right place:
 *   guest   → the login screen (with a note naming the form), and back here after login;
 *   student → their own form page, which shows the form or "already submitted";
 *   staff   → the form's results (or edit page while it is still a draft).
 * A draft is never revealed to a student or a guest (404), same as the student pages.
 */
class FeedbackShareController extends Controller
{
    public const SESSION_KEY = 'login_feedback';

    public function __invoke(Request $request, string $slug): RedirectResponse
    {
        $form = FeedbackForm::query()->where('slug', $slug)->firstOrFail();
        $user = $request->user();

        if ($user !== null && $user->isAdmin()) {
            abort_unless($user->hasPermission('feedback.manage'), 403);

            return $form->status === FeedbackForm::STATUS_DRAFT
                ? redirect()->route('admin.feedback.edit', $form)
                : redirect()->route('admin.feedback.results', $form);
        }

        abort_if($form->published_at === null || $form->status === FeedbackForm::STATUS_DRAFT, 404);

        if ($user === null) {
            // The login page names the form, and offers the guest link when the form has one.
            $request->session()->put(self::SESSION_KEY, [
                'title' => $form->title,
                'guest_url' => $form->publicLinkOpenAt() ? $form->publicUrl() : null,
            ]);

            return redirect()->guest(route('login'));
        }

        $request->session()->forget(self::SESSION_KEY);

        if (! $form->isAddressedTo($user) && ! $form->responses()->where('user_id', $user->getKey())->exists()) {
            return redirect()->route('student.feedback.index')->with('error', __('feedback.share_not_for_you'));
        }

        return redirect()->route('student.feedback.show', $form);
    }
}
