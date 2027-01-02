<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Services\Attendance\PresenceOverview;
use Illuminate\View\View;

/** হাজিরা of every course on one page (owner 2027-01-02): where to take the roll, who falls behind, who heard what. */
class PresenceController extends Controller
{
    public function __invoke(PresenceOverview $overview): View
    {
        $courses = $overview->courses();

        return view('admin.presence.index', [
            'courses' => $courses,
            'behind' => $overview->behind($courses),
            'recent' => $overview->recent(15),
            'others' => Course::query()->where('is_published', true)->whereKeyNot($courses->map(fn ($c) => $c['course']->id)->all())->orderBy('sort_order')->get(),
        ]);
    }
}
