<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Live\LiveReminderSchedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Admin → লাইভ ক্লাস → ইমেইল রিমাইন্ডার: how many reminder emails a class sends and how long before (owner 2026-12-24). */
class LiveReminderController extends Controller
{
    public function __construct(private readonly LiveReminderSchedule $schedule) {}

    public function edit(): View
    {
        return view('admin.live-classes.reminders', [
            'rows' => $this->schedule->rows(),
            'atStart' => $this->schedule->atStart(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'before' => ['nullable', 'array', 'max:'.LiveReminderSchedule::MAX],
            'before.*.value' => ['required', 'integer', 'min:1', 'max:'.LiveReminderSchedule::MAX_MINUTES],
            'before.*.unit' => ['required', Rule::in(array_keys(LiveReminderSchedule::UNITS))],
        ], ['before.*.value.*' => __('live.mail_bad_number')]);

        $minutes = array_map(fn (array $row) => (int) $row['value'] * LiveReminderSchedule::UNITS[$row['unit']], array_values($data['before'] ?? []));
        foreach ($minutes as $m) {
            if ($m < LiveReminderSchedule::MIN_MINUTES || $m > LiveReminderSchedule::MAX_MINUTES) {
                return back()->withInput()->withErrors(['before' => __('live.mail_out_of_range')]);
            }
        }
        if (count($minutes) !== count(array_unique($minutes))) {
            return back()->withInput()->withErrors(['before' => __('live.mail_twice')]);
        }
        $this->schedule->save($minutes, $request->boolean('at_start'), $request->user());

        return redirect()->route('admin.live-classes.reminders')->with('success', __('live.setup_saved'));
    }
}
