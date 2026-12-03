<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ProfileChangeRequest;
use App\Services\Profile\ProfileChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** A student asking staff to correct their name / guardian name. Always about the caller themselves. */
class ProfileChangeRequestController extends Controller
{
    public function __construct(private readonly ProfileChangeService $changes) {}

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'guardian_name' => ['nullable', 'string', 'max:150'],
            'name_en' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z][A-Za-z .\'\-]*$/'],
            'guardian_name_en' => ['nullable', 'string', 'max:150', 'regex:/^[A-Za-z][A-Za-z .\'\-]*$/'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'name_en.regex' => __('signup.needs_english'),
            'guardian_name_en.regex' => __('signup.needs_english'),
        ]);

        $this->changes->submit(
            $request->user(), $data['name'], $data['guardian_name'] ?? null, $data['reason'],
            $data['name_en'] ?? null, $data['guardian_name_en'] ?? null,
        );

        return back()->with('success', __('profile_requests.submitted'));
    }

    public function destroy(Request $request, ProfileChangeRequest $changeRequest): RedirectResponse
    {
        $this->changes->cancel($changeRequest, $request->user());

        return back()->with('success', __('profile_requests.cancelled'));
    }
}
