@php
    use App\Services\Faq\FaqService;
    $audIcon = ['public' => 'globe', 'students' => 'students', 'both' => 'group'];
    $audTone = [
        'public' => 'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-500/10 dark:text-sky-300 dark:ring-sky-500/30',
        'students' => 'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:ring-violet-500/30',
        'both' => 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30',
    ];
    // Buckets: each section in order, then "other" (no section) if it has anything.
    $buckets = $sections->map(fn ($s) => ['section' => $s, 'items' => $faqs->where('faq_section_id', $s->id)->values()]);
    $loose = $faqs->whereNull('faq_section_id')->values();
    if ($loose->isNotEmpty()) {
        $buckets->push(['section' => null, 'items' => $loose]);
    }
    // What the client-side search/filter needs per row.
    $rows = $faqs->mapWithKeys(fn ($f) => [$f->id => [
        't' => mb_strtolower(\App\Services\Import\BengaliText::normalise($f->question.' '.$f->answer)),
        'p' => $f->is_published, 'a' => $f->audience, 'w' => FaqService::needsWork($votes[$f->id] ?? null),
    ]]);
    $faqData = $faqs->mapWithKeys(fn ($f) => [$f->id => [
        'id' => $f->id, 'question' => $f->question, 'answer' => $f->answer, 'section' => (string) ($f->faq_section_id ?? ''),
        'audience' => $f->audience, 'published' => $f->is_published,
    ]]);
    $sectionData = $sections->mapWithKeys(fn ($s) => [$s->id => ['id' => $s->id, 'name' => $s->name, 'icon' => $s->icon, 'color' => $s->color]]);
    // Re-open the right dialog with what was typed when validation failed.
    $reopen = null;
    if ($errors->any() && old('question') !== null) {
        $reopen = ['kind' => 'faq', 'data' => ['id' => old('_faq_id') ? (int) old('_faq_id') : null, 'question' => old('question'), 'answer' => old('answer'),
            'section' => (string) old('faq_section_id', ''), 'audience' => old('audience', 'students'), 'published' => (bool) old('is_published')]];
    } elseif ($errors->any() && old('name') !== null) {
        $reopen = ['kind' => 'section', 'data' => ['id' => old('_section_id') ? (int) old('_section_id') : null, 'name' => old('name'), 'icon' => old('icon', 'document'), 'color' => old('color', 'emerald')]];
    }
    $cfg = [
        'rows' => $rows, 'faqs' => $faqData, 'sections' => $sectionData, 'reopen' => $reopen,
        'faqStore' => route('admin.faqs.store'), 'faqUpdate' => route('admin.faqs.update', '__ID__'),
        'sectionStore' => route('admin.faqs.sections.store'), 'sectionUpdate' => route('admin.faqs.sections.update', '__ID__'),
    ];
    $tones = ['emerald' => 'bg-emerald-500', 'sky' => 'bg-sky-500', 'violet' => 'bg-violet-500', 'amber' => 'bg-amber-500', 'rose' => 'bg-rose-500', 'teal' => 'bg-teal-500', 'indigo' => 'bg-indigo-500', 'slate' => 'bg-slate-500'];
@endphp

<x-layout.admin :title="__('nav.faqs')" :heading="__('faqs.heading')">
<div x-data="faqAdmin(@js($cfg))" @keydown.escape.window="closeAll()">

    {{-- Intro + main actions --}}
    <div class="flex flex-col gap-4 mb-6">
        <p class="text-sm text-muted max-w-3xl leading-relaxed">{{ __('faqs.intro') }}</p>
        <div class="flex flex-wrap items-center gap-2">
            @if (\App\Support\Features::on('help'))
                <a href="{{ route('student.help.index') }}" target="_blank" class="press inline-flex items-center gap-1.5 rounded-full px-3.5 py-2 text-sm font-semibold text-muted hover:text-ink hover:bg-ink/5">
                    <x-ui.icon name="eye" class="w-4 h-4" /> {{ __('faqs.view_student_page') }}
                </a>
            @endif
            @if ($stats['draft'] > 0)
                <form method="POST" action="{{ route('admin.faqs.publish-drafts') }}" data-confirm="{{ __('faqs.publish_all_confirm', ['n' => bn($stats['draft'])]) }}">
                    @csrf
                    <button type="submit" class="press inline-flex items-center gap-1.5 rounded-full border border-emerald-300 bg-emerald-50 px-4 py-2 text-sm font-bold text-emerald-700 hover:bg-emerald-100 dark:border-emerald-500/40 dark:bg-emerald-500/10 dark:text-emerald-300">
                        <x-ui.icon name="check" class="w-4 h-4" /> {{ __('faqs.publish_all', ['n' => bn($stats['draft'])]) }}
                    </button>
                </form>
            @endif
            <button type="button" @click="openSection()" class="press inline-flex items-center gap-1.5 rounded-full border border-line bg-card px-4 py-2 text-sm font-bold text-ink hover:border-brand/50">
                <x-ui.icon name="plus" class="w-4 h-4" /> {{ __('faqs.new_section') }}
            </button>
            <button type="button" @click="openFaq()" class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-4 py-2 text-sm font-bold shadow-sm hover:bg-brand-strong">
                <x-ui.icon name="plus" class="w-4 h-4" /> {{ __('faqs.new_faq') }}
            </button>
        </div>
    </div>

    {{-- Suggested set --}}
    @if ($missingStarter > 0)
        <div class="relative overflow-hidden rounded-2xl border border-brand/30 bg-gradient-to-br from-brand-tint via-card to-card p-5 mb-6">
            <div class="absolute inset-0 geo-accent opacity-40" aria-hidden="true"></div>
            <div class="relative flex flex-col sm:flex-row sm:items-center gap-4">
                <span class="shrink-0 grid place-items-center size-12 rounded-2xl bg-gradient-to-br from-amber-400 to-orange-500 text-white shadow-md"><x-ui.icon name="sparkles" class="w-6 h-6" /></span>
                <div class="flex-1 min-w-0">
                    <p class="font-bold text-ink">{{ __('faqs.starter_title', ['n' => bn($missingStarter)]) }}</p>
                    <p class="text-sm text-muted mt-0.5">{{ __('faqs.starter_body') }}</p>
                </div>
                <form method="POST" action="{{ route('admin.faqs.starter') }}" class="shrink-0">
                    @csrf
                    <x-ui.button type="submit"><x-ui.icon name="download" class="w-4 h-4" /> {{ __('faqs.starter_button') }}</x-ui.button>
                </form>
            </div>
        </div>
    @endif

    {{-- Stats = filters --}}
    @php
        $tiles = [
            ['all', 'stat_total', $stats['total'], 'document', 'from-slate-400 to-slate-600'],
            ['published', 'stat_published', $stats['published'], 'check', 'from-emerald-400 to-teal-600'],
            ['draft', 'stat_draft', $stats['draft'], 'pen', 'from-amber-400 to-orange-500'],
            ['students', 'stat_students', $stats['students'], 'students', 'from-violet-400 to-purple-600'],
            ['public', 'stat_public', $stats['public'], 'globe', 'from-sky-400 to-blue-600'],
            ['needs_work', 'stat_needs_work', $stats['needs_work'], 'flag', 'from-rose-400 to-red-600'],
        ];
    @endphp
    <div class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-3 mb-5">
        @foreach ($tiles as [$key, $label, $n, $icon, $grad])
            <button type="button" @click="filter = '{{ $key }}'" :aria-pressed="filter === '{{ $key }}'"
                    class="press text-start rounded-2xl border bg-card p-3.5 transition"
                    :class="filter === '{{ $key }}' ? 'border-brand ring-2 ring-brand/20 shadow-sm' : 'border-line hover:border-brand/40'">
                <span class="flex items-center justify-between gap-2">
                    <span class="inline-grid place-items-center size-8 rounded-xl bg-gradient-to-br {{ $grad }} text-white shadow-sm"><x-ui.icon :name="$icon" class="w-4 h-4" /></span>
                    <span class="text-2xl font-black tabular-nums text-ink">{{ bn($n) }}</span>
                </span>
                <span class="block mt-2 text-xs font-semibold text-muted">{{ __('faqs.'.$label) }}</span>
            </button>
        @endforeach
    </div>

    {{-- Search --}}
    @if ($faqs->isNotEmpty())
        <div class="relative mb-6">
            <x-ui.icon name="search" class="absolute start-4 top-1/2 -translate-y-1/2 w-4 h-4 text-muted pointer-events-none" />
            <input type="search" x-model="q" placeholder="{{ __('faqs.search') }}" aria-label="{{ __('faqs.search') }}"
                   class="w-full rounded-2xl border border-line bg-card ps-11 pe-4 py-3 text-base sm:text-sm text-ink outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
        </div>
    @endif

    {{-- Empty --}}
    @if ($faqs->isEmpty() && $sections->isEmpty())
        <div class="rounded-2xl border border-dashed border-line bg-card px-6 py-14 text-center">
            <span class="mx-auto grid place-items-center size-14 rounded-2xl bg-brand-tint text-brand mb-3"><x-ui.icon name="message" class="w-7 h-7" /></span>
            <p class="font-bold text-ink">{{ __('faqs.none') }}</p>
            <p class="text-sm text-muted mt-1">{{ __('faqs.none_hint') }}</p>
            <button type="button" @click="openFaq()" class="press mt-5 inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-5 py-2.5 text-sm font-bold"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('faqs.new_faq') }}</button>
        </div>
    @endif

    <p x-show="!anyVisible()" x-cloak class="rounded-2xl border border-line bg-card px-5 py-10 text-center text-sm text-muted">{{ __('faqs.no_match') }}</p>

    {{-- Sections --}}
    <div class="space-y-5">
        @foreach ($buckets as $bi => $b)
            @php $s = $b['section']; $ids = $b['items']->pluck('id')->all(); $live = $b['items']->where('is_published', true)->count(); @endphp
            <section id="{{ $s ? 'section-'.$s->id : 'section-other' }}" x-show="!filtering() || @js($ids).some((id) => visible(id))"
                     class="rounded-2xl border border-line bg-card overflow-hidden scroll-mt-24">
                <header class="flex flex-wrap items-center gap-x-3 gap-y-1 px-4 sm:px-5 py-3.5 border-b border-line bg-surface/60">
                    <x-faq.tile :icon="$s?->icon ?? 'document'" :color="$s?->color ?? 'slate'" />
                    <div class="min-w-0 flex-1 max-sm:basis-[70%]">
                        <h2 class="font-bold leading-snug text-ink">{{ $s?->name ?? __('faqs.no_section') }}</h2>
                        <p class="text-xs text-muted tabular-nums">{{ __('faqs.section_count', ['n' => bn(count($ids))]) }} · {{ __('faqs.stat_published') }} {{ bn($live) }}</p>
                    </div>
                    <div class="flex items-center gap-0.5 shrink-0 ms-auto">
                        <button type="button" @click="openFaq(null, @js($s ? (string) $s->id : ''))" class="press inline-flex items-center gap-1 rounded-full px-2.5 py-1.5 text-xs font-bold text-brand hover:bg-brand-tint" title="{{ __('faqs.add_here') }}">
                            <x-ui.icon name="plus" class="w-3.5 h-3.5" /><span class="hidden sm:inline">{{ __('faqs.add_here') }}</span>
                        </button>
                        @if ($s)
                            <button type="button" @click="openSection({{ $s->id }})" class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5" title="{{ __('faqs.edit_section') }}" aria-label="{{ __('faqs.edit_section') }}"><x-ui.icon name="edit" class="w-4 h-4" /></button>
                            <form method="POST" action="{{ route('admin.faqs.sections.move', $s) }}">@csrf @method('PUT')<input type="hidden" name="direction" value="up">
                                <button type="submit" @disabled($bi === 0) class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('faqs.move_up') }}" aria-label="{{ __('faqs.move_up') }}"><x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" /></button>
                            </form>
                            <form method="POST" action="{{ route('admin.faqs.sections.move', $s) }}">@csrf @method('PUT')<input type="hidden" name="direction" value="down">
                                <button type="submit" @disabled($bi >= $sections->count() - 1) class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('faqs.move_down') }}" aria-label="{{ __('faqs.move_down') }}"><x-ui.icon name="chevron" class="w-4 h-4 rotate-90" /></button>
                            </form>
                            <form method="POST" action="{{ route('admin.faqs.sections.destroy', $s) }}" data-confirm="{{ __('faqs.section_delete_confirm') }}">@csrf @method('DELETE')
                                <button type="submit" class="press grid place-items-center size-8 rounded-full text-muted hover:text-danger hover:bg-rose-50 dark:hover:bg-rose-500/10" title="{{ __('faqs.delete') }}" aria-label="{{ __('faqs.delete') }}"><x-ui.icon name="trash" class="w-4 h-4" /></button>
                            </form>
                        @endif
                    </div>
                </header>

                @if ($b['items']->isEmpty())
                    <p class="px-5 py-6 text-sm text-muted text-center">{{ __('faqs.section_empty') }}</p>
                @else
                    <ol class="divide-y divide-line">
                        @foreach ($b['items'] as $i => $faq)
                            @php $v = $votes[$faq->id] ?? null; $weak = FaqService::needsWork($v); @endphp
                            <li id="faq-{{ $faq->id }}" x-show="visible({{ $faq->id }})" class="group flex max-sm:flex-wrap gap-x-3 gap-y-2 px-4 sm:px-5 py-4 scroll-mt-24 transition-colors hover:bg-ink/[0.015] {{ $faq->is_published ? '' : 'bg-amber-50/40 dark:bg-amber-500/[0.03]' }}">
                                <span class="shrink-0 mt-0.5 grid place-items-center size-6 rounded-full bg-ink/5 text-xs font-bold text-muted tabular-nums">{{ bn($i + 1) }}</span>
                                <div class="min-w-0 flex-1 max-sm:basis-[75%]">
                                    <button type="button" @click="openFaq({{ $faq->id }})" class="block text-start w-full">
                                        <span class="block font-semibold text-ink leading-snug group-hover:text-brand transition-colors">{{ $faq->question }}</span>
                                        <span class="mt-1 text-sm text-muted leading-relaxed line-clamp-2">{{ $faq->answer }}</span>
                                    </button>
                                    {{-- one row, one height: status · audience · feedback, then a one-tap publish/hide --}}
                                    <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                                        <span class="inline-flex items-center gap-1.5 h-6 rounded-full px-2.5 text-xs font-bold leading-none ring-1 ring-inset {{ $faq->is_published ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-300 dark:ring-emerald-500/30' : 'bg-amber-50 text-amber-800 ring-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:ring-amber-500/30' }}">
                                            <span class="size-1.5 rounded-full {{ $faq->is_published ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                                            {{ $faq->is_published ? __('faqs.status_published') : __('faqs.status_draft') }}
                                        </span>
                                        <span class="inline-flex items-center gap-1 h-6 rounded-full px-2.5 text-xs font-semibold leading-none ring-1 ring-inset {{ $audTone[$faq->audience] }}">
                                            <x-ui.icon :name="$audIcon[$faq->audience]" class="w-3 h-3" /> {{ __('faqs.audience_'.$faq->audience) }}
                                        </span>
                                        @if (in_array($faq->audience, ['students', 'both'], true))
                                            <span class="text-xs text-muted tabular-nums ms-1">{{ $v ? __('faqs.votes', ['y' => bn($v['yes']), 'n' => bn($v['no'])]) : __('faqs.no_votes') }}</span>
                                        @endif
                                        @if ($weak)
                                            <span class="inline-flex items-center gap-1 rounded-full bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200 dark:bg-rose-500/10 dark:text-rose-300 dark:ring-rose-500/30 h-6 px-2.5 text-xs font-bold leading-none" title="{{ __('faqs.needs_work_hint') }}">
                                                <x-ui.icon name="flag" class="w-3 h-3" /> {{ __('faqs.needs_work') }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <div class="shrink-0 flex max-sm:w-full max-sm:justify-end items-center gap-1">
                                    <form method="POST" action="{{ route('admin.faqs.toggle', $faq) }}" class="order-first sm:order-none">@csrf @method('PUT')
                                        @if ($faq->is_published)
                                            <button type="submit" class="press inline-flex items-center gap-1 h-8 rounded-full px-3 text-xs font-semibold text-muted hover:text-ink hover:bg-ink/5" title="{{ __('faqs.unpublish_hint') }}"><x-ui.icon name="eye" class="w-3.5 h-3.5" /> {{ __('faqs.unpublish') }}</button>
                                        @else
                                            <button type="submit" class="press inline-flex items-center gap-1 h-8 rounded-full bg-brand text-brand-ink px-3.5 text-xs font-bold shadow-sm hover:bg-brand-strong"><x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('faqs.publish') }}</button>
                                        @endif
                                    </form>
                                    <div class="flex items-center gap-0.5 sm:opacity-60 group-hover:opacity-100 transition-opacity">
                                    <button type="button" @click="openFaq({{ $faq->id }})" class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5" title="{{ __('faqs.edit') }}" aria-label="{{ __('faqs.edit') }}"><x-ui.icon name="edit" class="w-4 h-4" /></button>
                                    <form method="POST" action="{{ route('admin.faqs.move', $faq) }}" x-show="!filtering()">@csrf @method('PUT')<input type="hidden" name="direction" value="up">
                                        <button type="submit" @disabled($i === 0) class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('faqs.move_up') }}" aria-label="{{ __('faqs.move_up') }}"><x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.faqs.move', $faq) }}" x-show="!filtering()">@csrf @method('PUT')<input type="hidden" name="direction" value="down">
                                        <button type="submit" @disabled($i === $b['items']->count() - 1) class="press grid place-items-center size-8 rounded-full text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('faqs.move_down') }}" aria-label="{{ __('faqs.move_down') }}"><x-ui.icon name="chevron" class="w-4 h-4 rotate-90" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.faqs.destroy', $faq) }}" data-confirm="{{ __('faqs.delete_confirm') }}">@csrf @method('DELETE')
                                        <button type="submit" class="press grid place-items-center size-8 rounded-full text-muted hover:text-danger hover:bg-rose-50 dark:hover:bg-rose-500/10" title="{{ __('faqs.delete') }}" aria-label="{{ __('faqs.delete') }}"><x-ui.icon name="trash" class="w-4 h-4" /></button>
                                    </form>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </section>
        @endforeach
    </div>

    {{-- ===== FAQ dialog ===== --}}
    <div x-show="faqOpen" x-cloak class="fixed inset-0 z-50 grid place-items-center p-3 sm:p-4" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" @click="faqOpen = false" x-show="faqOpen" x-transition.opacity></div>
        <form method="POST" :action="form.id ? cfg.faqUpdate.replace('__ID__', form.id) : cfg.faqStore" x-show="faqOpen"
              x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
              class="glass-panel relative w-full max-w-2xl max-h-[92dvh] overflow-y-auto rounded-[1.75rem] p-5 sm:p-6 [--menu-origin:center]">
            @csrf
            <template x-if="form.id"><input type="hidden" name="_method" value="PUT"></template>
            <input type="hidden" name="_faq_id" :value="form.id || ''">
            <div class="flex items-center justify-between gap-3 mb-5">
                <h2 class="text-lg font-black text-ink" x-text="form.id ? @js(__('faqs.edit_faq')) : @js(__('faqs.new_faq'))"></h2>
                <button type="button" @click="faqOpen = false" class="grid place-items-center size-9 rounded-full text-muted hover:bg-ink/5 hover:text-ink" aria-label="{{ __('faqs.cancel') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>
            </div>

            @if ($errors->any() && old('question') !== null)
                <div class="mb-4 rounded-xl bg-rose-50 dark:bg-rose-500/10 px-4 py-3 text-sm text-rose-700 dark:text-rose-300">{{ $errors->first() }}</div>
            @endif

            <div class="space-y-4">
                <label class="block">
                    <span class="block text-sm font-semibold text-ink mb-1.5">{{ __('faqs.question') }} <span class="text-danger">*</span></span>
                    <input type="text" name="question" x-model="form.question" x-ref="question" maxlength="500" required
                           class="w-full rounded-xl border border-line bg-surface-raised px-3.5 py-2.5 text-base sm:text-sm text-ink outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
                </label>
                <label class="block">
                    <span class="flex items-baseline justify-between gap-2 mb-1.5">
                        <span class="text-sm font-semibold text-ink">{{ __('faqs.answer') }} <span class="text-danger">*</span></span>
                        <span class="text-xs text-muted tabular-nums" x-text="num(form.answer.length) + ' / ' + num(3000)"></span>
                    </span>
                    <textarea name="answer" x-model="form.answer" rows="6" maxlength="3000" required
                              class="w-full rounded-xl border border-line bg-surface-raised px-3.5 py-2.5 text-base sm:text-sm text-ink leading-relaxed outline-none focus:border-brand focus:ring-4 focus:ring-brand/15 resize-y"></textarea>
                    <span class="block text-xs text-muted mt-1">{{ __('faqs.answer_hint') }}</span>
                </label>

                <label class="block">
                    <span class="block text-sm font-semibold text-ink mb-1.5">{{ __('faqs.section') }}</span>
                    <select name="faq_section_id" x-model="form.section" class="w-full rounded-xl border border-line bg-surface-raised px-3.5 py-2.5 text-base sm:text-sm text-ink outline-none focus:border-brand">
                        <option value="">{{ __('faqs.no_section') }}</option>
                        @foreach ($sections as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                    </select>
                </label>

                <fieldset>
                    <legend class="block text-sm font-semibold text-ink mb-1.5">{{ __('faqs.audience') }}</legend>
                    <div class="grid sm:grid-cols-3 gap-2">
                        @foreach (['students', 'both', 'public'] as $aud)
                            <label class="relative cursor-pointer rounded-xl border p-3 transition"
                                   :class="form.audience === '{{ $aud }}' ? 'border-brand bg-brand-tint/50 ring-2 ring-brand/15' : 'border-line hover:border-brand/40'">
                                <input type="radio" name="audience" value="{{ $aud }}" x-model="form.audience" class="sr-only">
                                <span class="flex items-center gap-2 text-sm font-bold text-ink"><x-ui.icon :name="$audIcon[$aud]" class="w-4 h-4 text-brand" /> {{ __('faqs.audience_'.$aud) }}</span>
                                <span class="block text-xs text-muted mt-1 leading-snug">{{ __('faqs.audience_'.$aud.'_hint') }}</span>
                                <span x-show="form.audience === '{{ $aud }}'" class="absolute top-2 end-2 grid place-items-center size-4 rounded-full bg-brand text-brand-ink"><x-ui.icon name="check" class="w-2.5 h-2.5" /></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>

                <label class="flex items-center justify-between gap-3 rounded-xl border border-line px-4 py-3 cursor-pointer">
                    <span class="text-sm font-semibold text-ink">{{ __('faqs.publish_now') }}</span>
                    <input type="hidden" name="is_published" value="0">
                    <input type="checkbox" name="is_published" value="1" x-model="form.published" class="peer sr-only">
                    <span class="relative inline-block w-11 h-6 rounded-full bg-line transition peer-checked:bg-brand after:absolute after:top-0.5 after:start-0.5 after:size-5 after:rounded-full after:bg-white after:shadow after:transition peer-checked:after:translate-x-5 rtl:peer-checked:after:-translate-x-5"></span>
                </label>
            </div>

            <div class="mt-6 flex items-center justify-end gap-2">
                <button type="button" @click="faqOpen = false" class="press rounded-full px-4 py-2 text-sm font-semibold text-muted hover:text-ink hover:bg-ink/5">{{ __('faqs.cancel') }}</button>
                <button type="submit" class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold shadow-sm"><x-ui.icon name="check" class="w-4 h-4" /> <span x-text="form.id ? @js(__('faqs.save')) : @js(__('faqs.add'))"></span></button>
            </div>
        </form>
    </div>

    {{-- ===== Section dialog ===== --}}
    <div x-show="secOpen" x-cloak class="fixed inset-0 z-50 grid place-items-center p-3 sm:p-4" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-black/40 backdrop-blur-[2px]" @click="secOpen = false" x-show="secOpen" x-transition.opacity></div>
        <form method="POST" :action="sec.id ? cfg.sectionUpdate.replace('__ID__', sec.id) : cfg.sectionStore" x-show="secOpen"
              x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
              class="glass-panel relative w-full max-w-md max-h-[92dvh] overflow-y-auto rounded-[1.75rem] p-5 sm:p-6 [--menu-origin:center]">
            @csrf
            <template x-if="sec.id"><input type="hidden" name="_method" value="PUT"></template>
            <input type="hidden" name="_section_id" :value="sec.id || ''">
            <input type="hidden" name="icon" :value="sec.icon">
            <input type="hidden" name="color" :value="sec.color">
            <div class="flex items-center justify-between gap-3 mb-5">
                <h2 class="text-lg font-black text-ink" x-text="sec.id ? @js(__('faqs.edit_section')) : @js(__('faqs.new_section'))"></h2>
                <button type="button" @click="secOpen = false" class="grid place-items-center size-9 rounded-full text-muted hover:bg-ink/5 hover:text-ink" aria-label="{{ __('faqs.cancel') }}"><x-ui.icon name="close" class="w-5 h-5" /></button>
            </div>

            {{-- live preview --}}
            <div class="flex items-center gap-3 rounded-2xl border border-line bg-surface/60 px-4 py-3 mb-4">
                <span class="shrink-0 grid place-items-center size-11 rounded-2xl text-white shadow-sm bg-gradient-to-br" :class="grad(sec.color)">
                    @foreach (\App\Models\FaqSection::ICONS as $icon)
                        <x-ui.icon :name="$icon" class="w-5 h-5" x-show="sec.icon === '{{ $icon }}'" />
                    @endforeach
                </span>
                <span class="font-bold text-ink truncate" x-text="sec.name || @js(__('faqs.section_name'))"></span>
            </div>

            <label class="block mb-4">
                <span class="block text-sm font-semibold text-ink mb-1.5">{{ __('faqs.section_name') }} <span class="text-danger">*</span></span>
                <input type="text" name="name" x-model="sec.name" x-ref="secName" maxlength="120" required
                       class="w-full rounded-xl border border-line bg-surface-raised px-3.5 py-2.5 text-base sm:text-sm text-ink outline-none focus:border-brand focus:ring-4 focus:ring-brand/15">
            </label>
            <p class="text-sm font-semibold text-ink mb-1.5">{{ __('faqs.section_icon') }}</p>
            <div class="grid grid-cols-6 gap-1.5 mb-4">
                @foreach (\App\Models\FaqSection::ICONS as $icon)
                    <button type="button" @click="sec.icon = '{{ $icon }}'" class="press grid place-items-center aspect-square rounded-xl border transition"
                            :class="sec.icon === '{{ $icon }}' ? 'border-brand bg-brand-tint text-brand ring-2 ring-brand/15' : 'border-line text-muted hover:text-ink hover:border-brand/40'" aria-label="{{ $icon }}">
                        <x-ui.icon :name="$icon" class="w-5 h-5" />
                    </button>
                @endforeach
            </div>
            <p class="text-sm font-semibold text-ink mb-1.5">{{ __('faqs.section_color') }}</p>
            <div class="flex flex-wrap gap-2">
                @foreach ($tones as $c => $cls)
                    <button type="button" @click="sec.color = '{{ $c }}'" class="press size-8 rounded-full {{ $cls }} ring-offset-2 ring-offset-[var(--card)] transition"
                            :class="sec.color === '{{ $c }}' ? 'ring-2 ring-ink scale-110' : 'hover:scale-105'" aria-label="{{ $c }}"></button>
                @endforeach
            </div>

            <div class="mt-6 flex items-center justify-end gap-2">
                <button type="button" @click="secOpen = false" class="press rounded-full px-4 py-2 text-sm font-semibold text-muted hover:text-ink hover:bg-ink/5">{{ __('faqs.cancel') }}</button>
                <button type="submit" class="press inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold shadow-sm"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('faqs.save') }}</button>
            </div>
        </form>
    </div>
</div>
</x-layout.admin>
