<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AmolNoteRequest;
use App\Models\AmolDayNote;
use App\Models\User;
use App\Services\Amol\AmolService;
use App\Services\Amol\AmolStatsService;
use App\Services\Audit\AuditLogger;
use App\Services\Import\BengaliText;
use App\Support\AmolDate;
use App\Support\PerPage;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

/**
 * The ustaz side of the daily amol tracker — read-only checklists plus a per-day
 * comment. Reachable by any admin holding `amol.view` (route middleware).
 */
class AmolController extends Controller
{
    public function __construct(private readonly AmolService $amol, private readonly AmolStatsService $stats) {}

    public const FILTERS = ['all', 'full', 'partial', 'none', 'noted'];

    public const SORTS = ['roll', 'most', 'least', 'week'];

    /**
     * The ustaz's board: every active student with how much of the checklist they filled on the chosen day
     * (today by default), a 7-day trend and whether a comment is already given — filter, sort and open one.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $date = AmolDate::resolve($request->query('date'));
        $filter = in_array($request->query('filter'), self::FILTERS, true) ? $request->query('filter') : 'all';
        $sort = in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'roll';

        $students = User::query()->students()->where('status', User::STATUS_ACTIVE)
            ->when($search !== '', fn ($q) => $q->where(
                fn ($w) => $w->where('name', 'like', "%{$search}%")->orWhere('name_en', 'like', "%{$search}%")
                    ->orWhere('roll', 'like', '%'.BengaliText::toLatinDigits($search).'%')
            ))
            ->orderByRoll()
            ->get(['id', 'name', 'name_en', 'roll', 'guardian_name', 'guardian_name_en']);

        $board = $this->stats->overview($students->pluck('id')->map(fn ($id) => (int) $id)->all(), $date);
        $total = $board['total'];
        $rows = $students->map(fn (User $u) => ['student' => $u] + $board['rows'][(int) $u->id]);

        $summary = [
            'students' => $rows->count(),
            'full' => $rows->filter(fn ($r) => $total > 0 && $r['done'] >= $total)->count(),
            'partial' => $rows->filter(fn ($r) => $r['done'] > 0 && $r['done'] < $total)->count(),
            'none' => $rows->where('done', 0)->count(),
            'noted' => $rows->where('has_note', true)->count(),
            'average' => $rows->isEmpty() ? 0 : (int) round($rows->avg('percent')),
        ];

        $rows = match ($filter) {
            'full' => $rows->filter(fn ($r) => $total > 0 && $r['done'] >= $total),
            'partial' => $rows->filter(fn ($r) => $r['done'] > 0 && $r['done'] < $total),
            'none' => $rows->where('done', 0),
            'noted' => $rows->where('has_note', true),
            default => $rows,
        };

        // Stable sorts keep roll order among equals.
        $rows = (match ($sort) {
            'most' => $rows->sortByDesc('percent', SORT_NUMERIC),
            'least' => $rows->sortBy('percent', SORT_NUMERIC),
            'week' => $rows->sortByDesc('week_average', SORT_NUMERIC),
            default => $rows,
        })->values();

        $perPage = PerPage::resolve($request);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        // The comments already given on this page's students for the chosen day — the card shows and edits them in place.
        $notes = AmolDayNote::query()->whereDate('date', $date)
            ->whereIn('user_id', $paginator->getCollection()->map(fn ($r) => $r['student']->getKey()))
            ->pluck('note', 'user_id');

        return view('admin.amol.index', [
            'rows' => $paginator,
            'notes' => $notes,
            'search' => $search,
            'date' => $date,
            'today' => $this->amol->today(),
            'filter' => $filter,
            'sort' => $sort,
            'total' => $total,
            'summary' => $summary,
        ]);
    }

    public function show(Request $request, User $student): View
    {
        abort_unless($student->isStudent(), 404);

        $date = AmolDate::resolve($request->query('date'));

        return view('admin.amol.show', [
            'student' => $student,
            'date' => $date,
            'today' => $this->amol->today(),
            'checklist' => $this->amol->checklistFor($student, $date),
            'note' => $this->amol->noteFor($student, $date),
            'stats' => $this->stats->forStudent($student, AmolDate::resolveMonth($request->query('month')), $this->amol->today()),
        ]);
    }

    public function destroyNote(Request $request, User $student, AuditLogger $audit): RedirectResponse
    {
        abort_unless($student->isStudent(), 404);

        $date = AmolDate::resolve($request->input('date'));

        if ($this->amol->deleteNote($student, $date)) {
            $audit->log('amol.note_deleted', $student, null, ['date' => $date->toDateString()], $request->user());
        }

        return redirect()->route('admin.amol.show', ['student' => $student, 'date' => $date->toDateString()])
            ->with('success', __('amol.note_deleted'));
    }

    public function saveNote(AmolNoteRequest $request, User $student): RedirectResponse|JsonResponse
    {
        abort_unless($student->isStudent(), 404);

        $data = $request->validated();

        $row = $this->amol->saveNote(
            $student,
            CarbonImmutable::createFromFormat('Y-m-d', $data['date'])->startOfDay(),
            $data['note'],
            $request->user(),
        );

        // The board saves a comment in place, without leaving the page.
        if ($request->expectsJson()) {
            return response()->json(['note' => $row->note, 'message' => __('amol.board_note_saved')]);
        }

        return redirect()->route('admin.amol.show', ['student' => $student, 'date' => $data['date']])
            ->with('success', 'মন্তব্য সংরক্ষণ করা হয়েছে।');
    }
}
