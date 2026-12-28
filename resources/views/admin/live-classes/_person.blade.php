{{-- One person in the list (Alpine: `p`). $out = removed from the class --}}
<span class="lc-face" :class="{ 'is-staff': p.staff }" aria-hidden="true">
    <template x-if="p.gender"><svg viewBox="0 0 50 50" fill="currentColor"><use :href="'#av-' + p.gender"/></svg></template>
    <template x-if="p.guest"><x-ui.icon name="profile" class="w-4 h-4" /></template>
    <template x-if="! p.gender && ! p.guest"><span x-text="[...p.name][0]"></span></template>
</span>
<span class="min-w-0 flex-1">
    <span class="block font-semibold text-ink [overflow-wrap:anywhere]" x-text="p.name"></span>
    <span class="flex flex-wrap items-center gap-x-2 text-xs text-muted">
        <span x-show="p.roll" x-text="@js(__('live.p_roll')).replace(':n', p.roll)"></span>
        <span x-show="p.staff">{{ __('live.c_admin') }}</span>
        @unless ($out ?? false)
            <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full" :class="p.listening ? 'bg-emerald-600' : 'bg-amber-500'" aria-hidden="true"></span>
                <span x-text="p.listening ? @js(__('live.p_listening')) : @js(__('live.p_waiting'))"></span></span>
        @endunless
    </span>
</span>
