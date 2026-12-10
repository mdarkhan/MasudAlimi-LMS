<?php

namespace App\Http\Controllers;

use App\Http\Requests\ZakatDayRequest;
use App\Models\ZakatDay;
use App\Services\Zakat\ZakatDayService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The Zakat day (owner 2026-12-10). `info` answers anyone (guests keep their date in their own browser only);
 * `save` / `destroy` keep a signed-in user's Zakat day and reminder choices. All logic is ZakatDayService.
 */
class ZakatDayController extends Controller
{
    public function __construct(private readonly ZakatDayService $zakatDays) {}

    public function info(Request $request): JsonResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->addYear()->toDateString()],
        ]);

        return response()->json($this->zakatDays->describe(CarbonImmutable::createFromFormat('!Y-m-d', $data['date'])));
    }

    public function save(ZakatDayRequest $request): RedirectResponse
    {
        $this->zakatDays->save(
            $request->user(),
            CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('date')),
            $request->validated('remind_days') ?? [],
            $request->boolean('email'),
        );

        return back()->with('success', __('zakat.day_saved'))->withFragment('zakat-day');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->zakatDays->remove($request->user());

        return back()->with('success', __('zakat.day_removed'))->withFragment('zakat-day');
    }

    /** The student panel's own page for it. */
    public function student(Request $request): View
    {
        return view('student.zakat-day', [
            'zakatDay' => ZakatDay::query()->where('user_id', $request->user()->getKey())->first(),
        ]);
    }
}
