@php
    $other = __('faqs.no_section');
    $groups = $sections->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'icon' => $s->icon, 'color' => $s->color]);
    if ($faqs->contains(fn ($f) => $f->faq_section_id === null)) {
        $groups->push(['id' => 0, 'name' => $other, 'icon' => 'document', 'color' => 'slate']);
    }
    $cfg = [
        'items' => $faqs->map(fn ($f) => ['id' => $f->id, 'q' => $f->question, 'a' => $f->answer, 's' => $f->faq_section_id ?? 0])->values(),
        'sectionNames' => $groups->mapWithKeys(fn ($g) => [$g['id'] => $g['name']]),
        'mine' => (object) $mine,
        'voteUrl' => route('student.help.vote', '__ID__'),
    ];
    $popularItems = $faqs->whereIn('id', $popular)->sortBy(fn ($f) => $popular->search($f->id))->values();
@endphp

<x-layout.student :title="__('help.title')" :heading="__('help.title')">
<div x-data="faqHelp(@js($cfg))" class="max-w-4xl">

    {{-- Search hero --}}
    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-brand to-brand-strong text-brand-ink p-6 sm:p-8 mb-6 shadow-(--shadow-soft)">
        <div class="absolute inset-0 geo-accent opacity-20" aria-hidden="true"></div>
        <div class="absolute -top-16 -end-16 size-56 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
        <div class="relative">
            <p class="text-sm opacity-90 max-w-xl">{{ __('help.intro') }}</p>
            <div class="relative mt-4">
                <x-ui.icon name="search" class="absolute start-4 top-1/2 -translate-y-1/2 w-5 h-5 text-muted pointer-events-none" />
                <input type="search" autocomplete="off" x-model.debounce.120ms="q" placeholder="{{ __('help.search') }}" aria-label="{{ __('help.search') }}"
                       class="w-full rounded-2xl border-0 bg-card ps-12 pe-12 py-3.5 text-base text-ink shadow-lg outline-none placeholder:text-muted focus:ring-4 focus:ring-white/40">
                <button type="button" x-show="q" x-cloak @click="q = ''" class="absolute end-3 top-1/2 -translate-y-1/2 grid place-items-center size-8 rounded-full text-muted hover:bg-ink/5 hover:text-ink" aria-label="{{ __('help.clear') }}"><x-ui.icon name="close" class="w-4 h-4" /></button>
            </div>
            <p x-show="searching" x-cloak class="mt-3 text-sm font-semibold opacity-95" x-text="@js(__('help.results', ['n' => '__N__'])).replace('__N__', num(results.length))"></p>
        </div>
    </div>

    @if ($faqs->isEmpty())
        <div class="rounded-2xl border border-dashed border-line bg-card px-6 py-14 text-center text-muted">{{ __('help.empty') }}</div>
    @else
        {{-- Section chips --}}
        <x-ui.scroll-row x-show="!searching" class="-mx-1 mb-5">
            <button type="button" @click="section = 'all'" :aria-pressed="section === 'all'" class="press shrink-0 inline-flex items-center gap-2 rounded-full border px-3.5 py-2 text-sm font-semibold transition"
                    :class="section === 'all' ? 'border-brand bg-brand text-brand-ink shadow-sm' : 'border-line bg-card text-ink hover:border-brand/40'">
                {{ __('help.all') }} <span class="text-xs opacity-80 tabular-nums">{{ bn($faqs->count()) }}</span>
            </button>
            @foreach ($groups as $g)
                <button type="button" @click="section = '{{ $g['id'] }}'" :aria-pressed="section === '{{ $g['id'] }}'" class="press shrink-0 inline-flex items-center gap-2 rounded-full border ps-1.5 pe-3.5 py-1.5 text-sm font-semibold transition"
                        :class="section === '{{ $g['id'] }}' ? 'border-brand bg-brand-tint text-brand-strong ring-1 ring-brand/20' : 'border-line bg-card text-ink hover:border-brand/40'">
                    <x-faq.tile :icon="$g['icon']" :color="$g['color']" size="sm" />
                    {{ $g['name'] }} <span class="text-xs text-muted tabular-nums">{{ bn($faqs->where('faq_section_id', $g['id'] ?: null)->count()) }}</span>
                </button>
            @endforeach
        </x-ui.scroll-row>

        {{-- Most helpful --}}
        @if ($popularItems->isNotEmpty())
            <div x-show="!searching && section === 'all'" class="mb-6">
                <h2 class="flex items-center gap-2 text-sm font-bold text-ink mb-2.5"><x-ui.icon name="sparkles" class="w-4 h-4 text-gold-ink" /> {{ __('help.popular') }}</h2>
                <div class="grid sm:grid-cols-2 gap-2.5">
                    @foreach ($popularItems as $p)
                        <button type="button" @click="jump({{ $p->id }})" class="press text-start rounded-2xl border border-line bg-card px-4 py-3 hover:border-brand/40 hover:shadow-sm transition">
                            <span class="block text-sm font-semibold text-ink leading-snug">{{ $p->question }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Search results: one flat, ranked list --}}
        <div x-show="searching" x-cloak class="space-y-2.5">
            <template x-for="it in results" :key="it.id">@include('student.help._item')</template>
            <div x-show="results.length === 0" class="rounded-2xl border border-line bg-card px-6 py-12 text-center">
                <span class="mx-auto grid place-items-center size-12 rounded-2xl bg-ink/5 text-muted mb-3"><x-ui.icon name="search" class="w-6 h-6" /></span>
                <p class="font-bold text-ink">{{ __('help.not_found_title') }}</p>
                <p class="text-sm text-muted mt-1">{{ __('help.not_found_body') }}</p>
                <a href="{{ route('student.messages.index') }}" class="press mt-4 inline-flex items-center gap-1.5 rounded-full bg-brand text-brand-ink px-5 py-2 text-sm font-bold"><x-ui.icon name="message" class="w-4 h-4" /> {{ __('help.ask_ustaz') }}</a>
            </div>
        </div>

        {{-- Browsing: grouped by section --}}
        <div x-show="!searching" class="space-y-7">
            @foreach ($groups as $g)
                <section x-show="section === 'all' || section === '{{ $g['id'] }}'">
                    <h2 class="flex items-center gap-2.5 mb-3">
                        <x-faq.tile :icon="$g['icon']" :color="$g['color']" />
                        <span class="text-lg font-black text-ink">{{ $g['name'] }}</span>
                    </h2>
                    <div class="space-y-2.5">
                        <template x-for="it in inSection({{ $g['id'] }})" :key="it.id">@include('student.help._item')</template>
                    </div>
                </section>
            @endforeach
        </div>
    @endif

    {{-- Still need help --}}
    <div class="mt-8 flex flex-col sm:flex-row sm:items-center gap-4 rounded-2xl border border-line bg-card p-5">
        <span class="shrink-0 grid place-items-center size-12 rounded-2xl bg-gradient-to-br from-violet-400 to-indigo-600 text-white shadow-sm"><x-ui.icon name="message" class="w-6 h-6" /></span>
        <div class="flex-1 min-w-0">
            <p class="font-bold text-ink">{{ __('help.still_need') }}</p>
            <p class="text-sm text-muted mt-0.5">{{ __('help.still_need_body') }}</p>
        </div>
        <x-ui.button :href="route('student.messages.index')" class="shrink-0"><x-ui.icon name="message" class="w-4 h-4" /> {{ __('help.ask_ustaz') }}</x-ui.button>
    </div>
</div>
</x-layout.student>
