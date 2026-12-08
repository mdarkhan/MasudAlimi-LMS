@php
    $when = fn ($d) => app()->getLocale() === 'en' ? $d->format('j M Y, g:i A') : bn($d->format('d/m/Y'));
@endphp

<x-layout.student :title="__('announcements.student_heading')" :heading="__('announcements.student_heading')">
    <p class="text-sm text-muted mb-4">{{ __('announcements.student_intro') }}</p>

    @if ($announcements->isEmpty())
        <x-ui.card><x-ui.empty :title="__('announcements.student_none')" /></x-ui.card>
    @else
        <div class="space-y-4">
            @foreach ($announcements as $a)
                <x-ui.card id="a{{ $a->id }}" class="scroll-mt-24">
                    <div class="flex items-start gap-3">
                        <span class="w-10 h-10 rounded-xl bg-brand-tint text-brand grid place-items-center shrink-0"><x-ui.icon name="megaphone" class="w-5 h-5" /></span>
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-ink">{{ $a->title }}</p>
                            <p class="text-xs text-muted mt-0.5">{{ $when($a->created_at) }}</p>
                            <p class="text-sm text-ink mt-3 whitespace-pre-line leading-relaxed">{{ $a->body }}</p>
                            @if ($a->link)
                                <a href="{{ $a->link }}" rel="noopener" class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand">{{ __('announcements.open_link') }} <x-ui.icon name="chevron" class="w-4 h-4" /></a>
                            @endif
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
        <div class="mt-4">{{ $announcements->links('components.pagination-admin') }}</div>
    @endif
</x-layout.student>
