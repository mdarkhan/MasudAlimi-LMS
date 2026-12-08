<?php

namespace App\Services\Faq;

use App\Models\Faq;
use App\Models\FaqSection;
use App\Models\FaqVote;
use App\Models\User;
use App\Services\Import\BengaliText;
use App\Support\FaqStarter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of faqs / faq_sections / faq_votes (owner 2026-12-08). Sections group answers; `audience` says where
 * an answer shows (public homepage, the student help page, or both); students mark an answer helpful or not, one vote
 * each (changeable), so staff can see which answers need work.
 */
class FaqService
{
    /** Section order (null = "other", last), then the FAQ's own order. */
    public function ordered(Collection $faqs): Collection
    {
        return $faqs->sortBy(fn (Faq $f) => [
            $f->section ? 0 : 1, $f->section?->sort_order ?? 0, $f->section?->id ?? 0, $f->sort_order, $f->id,
        ])->values();
    }

    public function nextOrder(?int $sectionId): int
    {
        return (int) Faq::query()->where('faq_section_id', $sectionId)->max('sort_order') + 1;
    }

    /** Move an answer one step up or down inside its section (swaps with its neighbour). */
    public function move(Faq $faq, string $direction): void
    {
        DB::transaction(function () use ($faq, $direction) {
            $siblings = Faq::query()->where('faq_section_id', $faq->faq_section_id)
                ->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $i = $siblings->search(fn ($f) => $f->id === $faq->id);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || ! isset($siblings[$j])) {
                return;
            }
            [$siblings[$i], $siblings[$j]] = [$siblings[$j], $siblings[$i]];
            foreach ($siblings as $n => $f) {
                $f->update(['sort_order' => $n + 1]);
            }
        });
    }

    public function moveSection(FaqSection $section, string $direction): void
    {
        DB::transaction(function () use ($section, $direction) {
            $all = FaqSection::query()->orderBy('sort_order')->orderBy('id')->lockForUpdate()->get()->values();
            $i = $all->search(fn ($s) => $s->id === $section->id);
            $j = $direction === 'up' ? $i - 1 : $i + 1;
            if ($i === false || ! isset($all[$j])) {
                return;
            }
            [$all[$i], $all[$j]] = [$all[$j], $all[$i]];
            foreach ($all as $n => $s) {
                $s->update(['sort_order' => $n + 1]);
            }
        });
    }

    /** Deleting a section keeps its answers; they move to "other" (no section). */
    public function deleteSection(FaqSection $section): void
    {
        $section->delete();   // faqs.faq_section_id → NULL (nullOnDelete)
    }

    /** Suggested questions not yet added (matched by normalised question text). */
    public function missingStarterCount(): int
    {
        $have = $this->existingQuestions();
        $n = 0;
        foreach (FaqStarter::sections() as $s) {
            foreach ($s['items'] as [$q]) {
                $n += isset($have[$this->key($q)]) ? 0 : 1;
            }
        }

        return $n;
    }

    /** Add the suggested set as DRAFTS (never published by code); sections are reused by name. Returns how many added. */
    public function importStarter(): int
    {
        return DB::transaction(function () {
            $have = $this->existingQuestions();
            $added = 0;
            $sectionOrder = (int) FaqSection::query()->max('sort_order');
            foreach (FaqStarter::sections() as $s) {
                $section = FaqSection::query()->get()->first(fn ($x) => $this->key($x->name) === $this->key($s['name']))
                    ?? FaqSection::query()->create(['name' => $s['name'], 'icon' => $s['icon'], 'color' => $s['color'], 'sort_order' => ++$sectionOrder]);
                foreach ($s['items'] as [$q, $a, $audience]) {
                    if (isset($have[$this->key($q)])) {
                        continue;
                    }
                    Faq::query()->create([
                        'faq_section_id' => $section->id, 'question' => $q, 'answer' => $a, 'audience' => $audience,
                        'sort_order' => $this->nextOrder($section->id), 'is_published' => false,
                    ]);
                    $have[$this->key($q)] = true;
                    $added++;
                }
            }

            return $added;
        });
    }

    /** A student's "was this helpful?" — one vote per answer, changeable. Only answers the student can see. */
    public function vote(User $user, Faq $faq, bool $helpful): void
    {
        FaqVote::query()->updateOrCreate(['faq_id' => $faq->id, 'user_id' => $user->id], ['helpful' => $helpful]);
    }

    /** @return array<int, array{yes: int, no: int}> keyed by faq id */
    public function voteCounts(): array
    {
        return FaqVote::query()->selectRaw('faq_id, SUM(helpful = 1) AS yes, SUM(helpful = 0) AS no')->groupBy('faq_id')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->faq_id => ['yes' => (int) $r->yes, 'no' => (int) $r->no]])->all();
    }

    /** Needs work: at least 2 votes and more "no" than "yes". */
    public static function needsWork(?array $v): bool
    {
        return $v !== null && ($v['yes'] + $v['no']) >= 2 && $v['no'] > $v['yes'];
    }

    private function existingQuestions(): array
    {
        return Faq::query()->pluck('question')->mapWithKeys(fn ($q) => [$this->key($q) => true])->all();
    }

    private function key(string $s): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim(BengaliText::normalise($s))));
    }
}
