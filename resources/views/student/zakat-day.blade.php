{{-- The student panel's Zakat day page (owner 2026-12-10): the same card as on the calculator, plus a link to it. --}}
<x-layout.student :title="__('nav.zakat_day')" :heading="__('nav.zakat_day')">
    <div class="max-w-3xl space-y-4">
        @include('public._zakat_day', ['zdInlineFlash' => false])
        <a href="{{ route('zakat.index') }}" class="press inline-flex items-center gap-2 rounded-full border border-line bg-card px-4 py-2 text-sm font-bold text-ink hover:border-brand/50">
            <x-ui.icon name="calendar" class="w-4 h-4 text-brand" /> {{ __('zakat.day_open_calculator') }} →
        </a>
    </div>
</x-layout.student>
