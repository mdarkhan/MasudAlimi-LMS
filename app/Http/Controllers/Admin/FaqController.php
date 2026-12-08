<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FaqRequest;
use App\Http\Requests\Admin\FaqSectionRequest;
use App\Models\Faq;
use App\Models\FaqSection;
use App\Services\Audit\AuditLogger;
use App\Services\Faq\FaqService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FaqController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly FaqService $faqs) {}

    public function index(): View
    {
        $sections = FaqSection::query()->orderBy('sort_order')->orderBy('id')->get();
        $all = Faq::query()->orderBy('sort_order')->orderBy('id')->get();
        $votes = $this->faqs->voteCounts();

        return view('admin.faqs.index', [
            'sections' => $sections,
            'faqs' => $all,
            'votes' => $votes,
            'missingStarter' => $this->faqs->missingStarterCount(),
            'stats' => [
                'total' => $all->count(),
                'published' => $all->where('is_published', true)->count(),
                'draft' => $all->where('is_published', false)->count(),
                'students' => $all->where('is_published', true)->whereIn('audience', ['students', 'both'])->count(),
                'public' => $all->where('is_published', true)->whereIn('audience', ['public', 'both'])->count(),
                'needs_work' => $all->filter(fn ($f) => FaqService::needsWork($votes[$f->id] ?? null))->count(),
            ],
        ]);
    }

    public function store(FaqRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['faq_section_id'] = isset($data['faq_section_id']) ? (int) $data['faq_section_id'] : null;
        $faq = Faq::query()->create($data + [
            'sort_order' => $this->faqs->nextOrder($data['faq_section_id']),
            'is_published' => $request->boolean('is_published'),
        ]);
        $this->audit->log('faq.created', $faq, after: ['question' => $faq->question, 'audience' => $faq->audience, 'is_published' => $faq->is_published]);

        return back()->with('success', __('faqs.saved'))->withFragment('faq-'.$faq->id);
    }

    public function update(FaqRequest $request, Faq $faq): RedirectResponse
    {
        $data = $request->validated() + ['is_published' => $request->boolean('is_published')];
        $data['faq_section_id'] = isset($data['faq_section_id']) ? (int) $data['faq_section_id'] : null;
        if ($data['faq_section_id'] !== $faq->faq_section_id) {
            $data['sort_order'] = $this->faqs->nextOrder($data['faq_section_id']);   // joins the end of its new section
        }
        $faq->update($data);
        $this->audit->log('faq.updated', $faq, after: ['question' => $faq->question, 'audience' => $faq->audience, 'is_published' => $faq->is_published]);

        return back()->with('success', __('faqs.saved'))->withFragment('faq-'.$faq->id);
    }

    public function togglePublish(Faq $faq): RedirectResponse
    {
        $faq->update(['is_published' => ! $faq->is_published]);
        $this->audit->log('faq.updated', $faq, after: ['is_published' => $faq->is_published]);

        return back()->with('success', $faq->is_published ? __('faqs.published_now') : __('faqs.hidden_now'))->withFragment('faq-'.$faq->id);
    }

    public function move(Request $request, Faq $faq): RedirectResponse
    {
        $this->faqs->move($faq, $request->input('direction') === 'up' ? 'up' : 'down');

        return back()->withFragment('faq-'.$faq->id);
    }

    public function destroy(Faq $faq): RedirectResponse
    {
        $this->audit->log('faq.deleted', $faq, before: ['question' => $faq->question]);
        $faq->delete();

        return back()->with('success', __('faqs.deleted'));
    }

    /** "Publish all drafts" — one click once the drafts have been reviewed. */
    public function publishDrafts(): RedirectResponse
    {
        $n = Faq::query()->where('is_published', false)->update(['is_published' => true]);
        $this->audit->log('faq.published_all', null, after: ['published' => $n]);

        return back()->with('success', __('faqs.published_all', ['n' => bn($n)]));
    }

    public function importStarter(): RedirectResponse
    {
        $added = $this->faqs->importStarter();
        $this->audit->log('faq.starter_imported', null, after: ['added' => $added]);

        return back()->with('success', __('faqs.starter_added', ['n' => bn($added)]));
    }

    /* --- sections --- */

    public function storeSection(FaqSectionRequest $request): RedirectResponse
    {
        $section = FaqSection::query()->create($request->validated() + ['sort_order' => (int) FaqSection::query()->max('sort_order') + 1]);
        $this->audit->log('faq.section_created', $section, after: ['name' => $section->name]);

        return back()->with('success', __('faqs.section_saved'));
    }

    public function updateSection(FaqSectionRequest $request, FaqSection $section): RedirectResponse
    {
        $section->update($request->validated());
        $this->audit->log('faq.section_updated', $section, after: ['name' => $section->name]);

        return back()->with('success', __('faqs.section_saved'))->withFragment('section-'.$section->id);
    }

    public function moveSection(Request $request, FaqSection $section): RedirectResponse
    {
        $this->faqs->moveSection($section, $request->input('direction') === 'up' ? 'up' : 'down');

        return back()->withFragment('section-'.$section->id);
    }

    public function destroySection(FaqSection $section): RedirectResponse
    {
        $this->audit->log('faq.section_deleted', $section, before: ['name' => $section->name]);
        $this->faqs->deleteSection($section);

        return back()->with('success', __('faqs.section_deleted'));
    }
}
