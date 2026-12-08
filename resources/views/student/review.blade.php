@php $bnNum = app()->getLocale() !== 'en'; @endphp
<x-layout.student :title="__('review.heading')" :heading="__('review.heading')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('review.intro') }}</p>

    <div class="grid grid-cols-3 gap-3 mb-6">
        @foreach ([['due', 'brand', 'clock'], ['learning', 'lapis', 'practice'], ['mastered', 'success', 'check']] as [$k, $tone, $icon])
            <div class="rounded-2xl border border-line bg-card p-4 text-center">
                @php $iconClass = 'w-5 h-5 mx-auto '.['brand' => 'text-brand', 'lapis' => 'text-lapis', 'success' => 'text-emerald-600 dark:text-emerald-400'][$tone]; @endphp
                <x-ui.icon :name="$icon" :class="$iconClass" />
                <p class="text-2xl font-black text-ink tabular-nums mt-1">{{ bn($counts[$k]) }}</p>
                <p class="text-xs text-muted">{{ __('review.'.$k) }}</p>
            </div>
        @endforeach
    </div>

    @if ($counts['learning'] === 0 && $counts['mastered'] === 0)
        <x-ui.card><x-ui.empty icon="practice" :title="__('review.none_yet')" /></x-ui.card>
    @elseif (empty($questions))
        <x-ui.card><x-ui.empty icon="check" :title="__('review.all_done')" /></x-ui.card>
    @else
        <div x-data="{
                qs: @js($questions), i: 0, picked: [], result: null, busy: false, right: 0, finished: false,
                get q() { return this.qs[this.i] },
                num(n) { return @js($bnNum) ? String(n).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : String(n) },
                toggle(id) {
                    if (this.result) return;
                    if (this.q.multiple) { this.picked = this.picked.includes(id) ? this.picked.filter(x => x !== id) : [...this.picked, id] }
                    else { this.picked = [id] }
                },
                async check() {
                    if (! this.picked.length || this.busy) return;
                    this.busy = true;
                    try {
                        const r = await fetch(@js(route('student.review.answer')), { method: 'POST', credentials: 'same-origin',
                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                            body: JSON.stringify({ item: this.q.id, options: this.picked }) });
                        if (r.ok) { this.result = await r.json(); if (this.result.correct) this.right++; }
                    } finally { this.busy = false; }
                },
                next() {
                    if (this.i + 1 >= this.qs.length) { this.finished = true; return; }
                    this.i++; this.picked = []; this.result = null;
                },
                state(id) {
                    if (! this.result) return this.picked.includes(id) ? 'picked' : '';
                    if (this.result.correct_ids.includes(id)) return 'right';
                    return this.picked.includes(id) ? 'wrong' : '';
                },
             }">
            <template x-if="! finished">
                <x-ui.card>
                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted mb-3">
                        <span x-text="@js(__('review.question_of', ['n' => '__N__', 'total' => '__T__'])).replace('__N__', num(i + 1)).replace('__T__', num(qs.length))"></span>
                        <span x-text="@js(__('review.box', ['n' => '__B__'])).replace('__B__', num(q.box))"></span>
                    </div>
                    <div class="h-1.5 rounded-full bg-line/60 overflow-hidden mb-4"><div class="h-full bg-brand transition-all" :style="'width:' + ((i + (result ? 1 : 0)) / qs.length * 100) + '%'"></div></div>
                    <p class="text-xs text-muted mb-1" x-show="q.quiz" x-text="@js(__('review.from', ['quiz' => '__Q__'])).replace('__Q__', q.quiz)"></p>
                    <h2 class="text-lg font-bold text-ink leading-relaxed whitespace-pre-line" x-text="q.body"></h2>
                    <p class="text-xs text-lapis mt-1" x-show="q.multiple">{{ __('review.multiple') }}</p>

                    <div class="mt-4 space-y-2">
                        <template x-for="o in q.options" :key="o.id">
                            <button type="button" @click="toggle(o.id)" :disabled="!! result"
                                    class="w-full text-start rounded-xl border px-4 py-3 text-sm transition-colors flex items-start gap-3"
                                    :class="{
                                        'border-brand bg-brand-tint/50 text-ink': state(o.id) === 'picked',
                                        'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-100': state(o.id) === 'right',
                                        'border-rose-400 bg-rose-50 text-rose-900 dark:bg-rose-500/15 dark:text-rose-100': state(o.id) === 'wrong',
                                        'border-line bg-card text-ink hover:border-brand/40': state(o.id) === '',
                                    }">
                                <span class="mt-0.5 w-5 h-5 shrink-0 border-2 grid place-items-center" :class="[q.multiple ? 'rounded-md' : 'rounded-full', state(o.id) ? 'border-current' : 'border-line']">
                                    <span class="w-2.5 h-2.5" :class="[q.multiple ? 'rounded-sm' : 'rounded-full', state(o.id) ? 'bg-current' : '']"></span>
                                </span>
                                <span class="whitespace-pre-line" x-text="o.body"></span>
                            </button>
                        </template>
                    </div>

                    <template x-if="result">
                        <div class="mt-4 rounded-xl p-3.5 text-sm" :class="result.correct ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200' : 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-200'">
                            <p class="font-bold" x-text="result.correct ? @js(__('review.correct')) : @js(__('review.wrong'))"></p>
                            <p class="mt-1" x-show="result.mastered">{{ __('review.mastered_now') }}</p>
                            <template x-if="result.explanation"><p class="mt-2 text-ink/80 dark:text-ink"><b>{{ __('review.explanation') }}:</b> <span x-text="result.explanation"></span></p></template>
                        </div>
                    </template>

                    <div class="mt-5 flex justify-end">
                        <x-ui.button type="button" x-show="! result" @click="check()" ::disabled="! picked.length || busy">{{ __('review.check') }}</x-ui.button>
                        <x-ui.button type="button" x-show="result" x-cloak @click="next()"><span x-text="i + 1 >= qs.length ? @js(__('review.finish')) : @js(__('review.next'))"></span></x-ui.button>
                    </div>
                </x-ui.card>
            </template>
            <template x-if="finished">
                <x-ui.card class="text-center">
                    <x-ui.icon name="check" class="w-10 h-10 mx-auto text-emerald-600" />
                    <p class="font-bold text-ink text-lg mt-2" x-text="@js(__('review.session_done', ['right' => '__R__', 'total' => '__T__'])).replace('__R__', num(right)).replace('__T__', num(qs.length))"></p>
                    <x-ui.button :href="route('student.review.index')" class="mt-4">{{ __('review.more') }}</x-ui.button>
                </x-ui.card>
            </template>
        </div>
    @endif
</x-layout.student>
