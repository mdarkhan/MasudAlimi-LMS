<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Faq;
use App\Models\FaqSection;
use App\Models\FaqVote;
use App\Services\Faq\FaqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HelpController extends Controller
{
    public function __construct(private readonly FaqService $faqs) {}

    public function index(Request $request): View
    {
        $faqs = $this->faqs->ordered(Faq::query()->forStudents()->with('section')->get());
        $sections = FaqSection::query()->orderBy('sort_order')->orderBy('id')->get()
            ->filter(fn ($s) => $faqs->contains('faq_section_id', $s->id))->values();
        $mine = FaqVote::query()->where('user_id', $request->user()->id)->pluck('helpful', 'faq_id')
            ->map(fn ($v) => (bool) $v)->all();
        $votes = $this->faqs->voteCounts();
        // "Most helpful": answers with the most "yes" votes (at least 2), shown above the list when nothing is searched.
        $popular = $faqs->filter(fn ($f) => ($votes[$f->id]['yes'] ?? 0) >= 2)
            ->sortByDesc(fn ($f) => $votes[$f->id]['yes'])->take(4)->pluck('id')->values();

        return view('student.help.index', compact('faqs', 'sections', 'mine', 'popular'));
    }

    public function vote(Request $request, Faq $faq): JsonResponse
    {
        abort_unless($faq->is_published && in_array($faq->audience, ['students', 'both'], true), 404);
        $data = $request->validate(['helpful' => ['required', 'boolean']]);
        $this->faqs->vote($request->user(), $faq, (bool) $data['helpful']);

        return response()->json(['ok' => true]);
    }
}
