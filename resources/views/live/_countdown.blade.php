{{-- The big countdown to a live class, the same for students and staff. Inside liveCountdown; $class --}}
<p class="text-sm font-semibold text-muted">{{ __('live.starts_in') }}</p>
<div class="mt-3 flex justify-center gap-2 sm:gap-3" role="timer">
    <template x-for="p in parts()" :key="p.k">
        <span class="min-w-16 rounded-xl border border-line bg-card px-2 py-2.5">
            <span class="block text-2xl font-black text-ink tabular-nums" x-text="p.n"></span>
            <span class="block text-xs text-muted" x-text="p.label"></span>
        </span>
    </template>
</div>
