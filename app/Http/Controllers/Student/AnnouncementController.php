<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Services\Notifications\NotificationService;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** A student's announcements — only the ones sent to them (resolved from the signed-in user, no id in the route). */
class AnnouncementController extends Controller
{
    public function index(Request $request, NotificationService $notifications): View
    {
        $user = $request->user();
        $announcements = Announcement::query()
            ->whereHas('recipients', fn ($q) => $q->where('user_id', $user->getKey()))
            ->latest('id')
            ->paginate(PerPage::resolve($request))->withQueryString();

        // Opening the list is reading them: clear these bells.
        foreach ($announcements as $a) {
            $notifications->markReadForSubject($user, 'announcement', (int) $a->getKey());
        }

        return view('student.announcements.index', compact('announcements'));
    }
}
