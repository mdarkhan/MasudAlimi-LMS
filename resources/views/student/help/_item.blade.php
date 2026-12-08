{{-- One answer (inside an x-for over `it`). Rendered by faqHelp in resources/js/faq.js. --}}
<div :id="`faq-${it.id}`" class="scroll-mt-28 rounded-2xl border bg-card transition"
     :class="open === it.id ? 'border-brand/40 shadow-(--shadow-soft) ring-1 ring-brand/10' : 'border-line hover:border-brand/30'">
    <button type="button" @click="toggle(it.id)" :aria-expanded="open === it.id" class="w-full flex items-start gap-3 text-start px-4 sm:px-5 py-4">
        <span class="mt-0.5 shrink-0 grid place-items-center size-6 rounded-full transition-colors"
              :class="open === it.id ? 'bg-brand text-brand-ink' : 'bg-brand-tint text-brand'"><x-ui.icon name="chevron" class="w-3.5 h-3.5 transition-transform" ::class="open === it.id && 'rotate-90'" /></span>
        <span class="flex-1 min-w-0">
            <span class="block font-semibold text-ink leading-snug" x-html="hl(it.q)"></span>
            <span x-show="searching && sectionName(it.s)" class="block text-[11px] text-muted mt-1" x-text="sectionName(it.s)"></span>
        </span>
    </button>
    <div x-show="open === it.id" x-transition.opacity.duration.150ms x-cloak>
        <div class="px-4 sm:px-5 pb-4 ps-[3.25rem] sm:ps-14">
            <p class="text-[15px] text-ink/85 leading-relaxed whitespace-pre-line" x-html="hl(it.a)"></p>
            <div class="mt-4 pt-3 border-t border-line flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2" x-show="!voted[it.id]">
                    <span class="text-xs text-muted">{{ __('help.was_helpful') }}</span>
                    <button type="button" @click="vote(it.id, true)" class="press inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-bold transition"
                            :class="votes[it.id] === true ? 'border-emerald-500 bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300' : 'border-line text-ink hover:border-emerald-400'">👍 {{ __('help.yes') }}</button>
                    <button type="button" @click="vote(it.id, false)" class="press inline-flex items-center gap-1 rounded-full border px-3 py-1 text-xs font-bold transition"
                            :class="votes[it.id] === false ? 'border-rose-400 bg-rose-50 text-rose-700 dark:bg-rose-500/10 dark:text-rose-300' : 'border-line text-ink hover:border-rose-300'">👎 {{ __('help.no') }}</button>
                </div>
                <p x-show="voted[it.id] === 'yes'" x-cloak class="text-xs font-semibold text-emerald-600 dark:text-emerald-400">{{ __('help.thanks') }}</p>
                <p x-show="voted[it.id] === 'no'" x-cloak class="text-xs text-muted">{{ __('help.sorry') }}
                    <a href="{{ route('student.messages.index') }}" class="font-bold text-brand hover:underline">{{ __('help.ask_ustaz') }} →</a></p>
                <button type="button" @click="copyLink(it.id)" class="press inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-brand">
                    <x-ui.icon name="copy" class="w-3.5 h-3.5" /> <span x-text="copied === it.id ? @js(__('help.link_copied')) : @js(__('help.copy_link'))"></span>
                </button>
            </div>
        </div>
    </div>
</div>
