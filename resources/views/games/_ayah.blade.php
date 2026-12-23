{{-- আয়াত চেনো: the verse (text + recitation) from Al Quran Cloud; tap a surah to answer. Meaning shows after answering. --}}
<h2 class="text-lg font-bold text-ink">{{ __('games.which_surah') }}</h2>

<div class="mt-4 rounded-2xl border border-line bg-surface p-4 sm:p-5 min-h-28">
    <p x-show="verse.loading" class="text-sm text-muted text-center py-6">{{ __('games.loading_verse') }}</p>
    <div x-show="verse.failed" x-cloak class="text-center py-4">
        <p class="text-sm text-rose-700 dark:text-rose-300">{{ __('games.verse_failed') }}</p>
        <x-ui.button type="button" size="sm" variant="secondary" class="mt-3" @click="retryVerse()">{{ __('games.retry') }}</x-ui.button>
    </div>
    <template x-if="verse.text">
        <div>
            <p dir="rtl" lang="ar" class="quran-ar quran-text text-2xl sm:text-3xl" x-text="verse.text"></p>
            <div class="mt-4 flex justify-center">
                <x-ui.button type="button" size="sm" variant="subtle" @click="toggleAudio()">
                    <x-ui.icon name="volume" class="w-4 h-4" />
                    <span x-text="playing ? @js(__('games.pause')) : @js(__('games.listen'))"></span>
                </x-ui.button>
            </div>
            <p x-show="answered" x-cloak class="mt-4 pt-3 border-t border-line text-sm text-ink leading-relaxed">
                <b>{{ __('games.meaning') }}:</b> <span x-text="verse.meaning"></span>
            </p>
        </div>
    </template>
</div>

<div class="mt-4 grid grid-cols-2 gap-2">
    <template x-for="c in (round?.choices || [])" :key="c.id">
        <button type="button" @click="submit(c.id)" :disabled="answered || busy || ! verse.text"
                class="rounded-xl border px-3 py-3 text-sm font-semibold transition-colors disabled:cursor-default"
                :class="{
                    'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-100': choiceState(c.id) === 'right',
                    'border-rose-400 bg-rose-50 text-rose-900 dark:bg-rose-500/15 dark:text-rose-100': choiceState(c.id) === 'wrong',
                    'border-line bg-card text-ink hover:border-brand/40 hover:bg-brand-tint/40': choiceState(c.id) === '',
                }">
            <span x-text="c.name"></span>
        </button>
    </template>
</div>

<template x-if="lastResult">
    <div class="mt-4 rounded-xl p-3.5 text-sm" :class="lastResult.correct ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200' : 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-200'">
        <p class="font-bold" x-text="lastResult.correct ? @js(__('games.correct')) : @js(__('games.wrong'))"></p>
        <p class="mt-1">
            <span x-text="@js(__('games.answer_was', ['name' => '__S__', 'ayah' => '__A__'])).replace('__S__', lastResult.reveal.name).replace('__A__', num(lastResult.reveal.ayah))"></span>
            · <a :href="lastResult.reveal.url" class="tap font-semibold underline">{{ __('games.read_verse') }}</a>
        </p>
    </div>
</template>
