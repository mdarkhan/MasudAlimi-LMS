{{-- দৈনিক ৫ প্রশ্ন: choose, then "answer"; the server says which options were right. --}}
<p class="text-xs text-muted mb-1" x-show="round.quiz" x-text="@js(__('games.from_quiz', ['quiz' => '__Q__'])).replace('__Q__', round.quiz)"></p>
<h2 class="text-lg font-bold text-ink leading-relaxed whitespace-pre-line" x-text="round.body"></h2>
<p class="text-xs text-lapis mt-1" x-show="round.multiple">{{ __('games.multiple') }}</p>

<div class="mt-4 space-y-2">
    <template x-for="o in (round?.options || [])" :key="o.id">
        <button type="button" @click="toggle(o.id)" :disabled="answered"
                class="w-full text-start rounded-xl border px-4 py-3 text-sm transition-colors flex items-start gap-3"
                :class="{
                    'border-brand bg-brand-tint/50 text-ink': optionState(o.id) === 'picked',
                    'border-emerald-500 bg-emerald-50 text-emerald-900 dark:bg-emerald-500/15 dark:text-emerald-100': optionState(o.id) === 'right',
                    'border-rose-400 bg-rose-50 text-rose-900 dark:bg-rose-500/15 dark:text-rose-100': optionState(o.id) === 'wrong',
                    'border-line bg-card text-ink hover:border-brand/40': optionState(o.id) === '',
                }">
            <span class="mt-0.5 w-5 h-5 shrink-0 border-2 grid place-items-center" :class="[round.multiple ? 'rounded-md' : 'rounded-full', optionState(o.id) ? 'border-current' : 'border-line']">
                <span class="w-2.5 h-2.5" :class="[round.multiple ? 'rounded-sm' : 'rounded-full', optionState(o.id) ? 'bg-current' : '']"></span>
            </span>
            <span class="whitespace-pre-line" x-text="o.body"></span>
        </button>
    </template>
</div>

<template x-if="lastResult">
    <div class="mt-4 rounded-xl p-3.5 text-sm" :class="lastResult.correct ? 'bg-emerald-50 text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-200' : 'bg-rose-50 text-rose-800 dark:bg-rose-500/10 dark:text-rose-200'">
        <p class="font-bold" x-text="lastResult.correct ? @js(__('games.correct')) : @js(__('games.wrong'))"></p>
        <template x-if="lastResult.reveal.explanation"><p class="mt-2 text-ink/80 dark:text-ink"><b>{{ __('games.explanation') }}:</b> <span x-text="lastResult.reveal.explanation"></span></p></template>
    </div>
</template>

<div class="mt-5 flex justify-end" x-show="! answered">
    <x-ui.button type="button" @click="submit(picked)" ::disabled="! picked.length || busy">{{ __('games.check') }}</x-ui.button>
</div>
