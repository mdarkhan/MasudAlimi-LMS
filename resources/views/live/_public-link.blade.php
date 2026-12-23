{{-- The address of a class anyone may open, with a copy button. $class --}}
<div class="flex flex-wrap items-center gap-2" x-data="{ copied: false }">
    <a href="{{ route('live.show', $class) }}" target="_blank" rel="noopener" dir="ltr" class="min-w-0 flex-1 truncate rounded-xl border border-line bg-surface-raised px-3 py-2 text-sm text-ink hover:border-brand/40">{{ route('live.show', $class) }}</a>
    <x-ui.button type="button" size="sm" variant="secondary" title="{{ route('live.show', $class) }}"
                 @click="navigator.clipboard.writeText($el.title).then(() => { copied = true; setTimeout(() => copied = false, 2000) })">
        <x-ui.icon name="copy" class="w-4 h-4" /> <span x-text="copied ? @js(__('live.copied')) : @js(__('live.copy'))">{{ __('live.copy') }}</span>
    </x-ui.button>
</div>
