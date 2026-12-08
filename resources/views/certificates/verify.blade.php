@php
    $en = app()->getLocale() === 'en';
    $when = fn ($d) => $en ? $d->format('j M Y') : bn($d->format('d/m/Y'));
@endphp
<x-layout.public :title="__('certificates.verify_heading')" :description="__('certificates.verify_intro')" :canonical="route('certificates.verify')">
    <div class="max-w-xl mx-auto px-4 sm:px-6 py-10 sm:py-14">
        <div class="text-center mb-6">
            <div class="mx-auto size-14 rounded-2xl bg-brand-tint text-brand grid place-items-center mb-3"><x-ui.icon name="shield" class="w-7 h-7" /></div>
            <h1 class="text-2xl font-black text-ink">{{ __('certificates.verify_heading') }}</h1>
            <p class="text-muted mt-1 text-sm">{{ __('certificates.verify_intro') }}</p>
        </div>

        <x-ui.card class="mb-5">
            <form method="GET" action="{{ route('certificates.verify') }}" class="flex flex-wrap items-end gap-2">
                <x-ui.field :label="__('certificates.verify_code')" name="code" class="flex-1 min-w-[12rem]">
                    <x-ui.input name="code" :value="$code" dir="ltr" class="uppercase tracking-wider" required />
                </x-ui.field>
                <x-ui.button type="submit">{{ __('certificates.verify_button') }}</x-ui.button>
            </form>
        </x-ui.card>

        @if ($code !== '')
            @if (! $cert)
                <div class="rounded-2xl border border-rose-300 bg-rose-50 dark:bg-rose-500/10 dark:border-rose-500/30 p-5 text-center">
                    <p class="font-bold text-rose-700 dark:text-rose-300">✕ {{ __('certificates.invalid') }}</p>
                    <p class="text-sm text-muted mt-1">{{ __('certificates.invalid_hint') }}</p>
                </div>
            @else
                <div @class(['rounded-2xl border p-5', 'border-emerald-300 bg-emerald-50 dark:bg-emerald-500/10 dark:border-emerald-500/30' => $cert->isValid(), 'border-rose-300 bg-rose-50 dark:bg-rose-500/10 dark:border-rose-500/30' => ! $cert->isValid()])>
                    <p @class(['font-bold text-center text-lg', 'text-emerald-700 dark:text-emerald-300' => $cert->isValid(), 'text-rose-700 dark:text-rose-300' => ! $cert->isValid()])>
                        {{ $cert->isValid() ? '✓ '.__('certificates.valid') : '✕ '.__('certificates.cancelled') }}
                    </p>
                    <dl class="mt-4 grid grid-cols-[auto_1fr] gap-x-4 gap-y-2 text-sm">
                        <dt class="text-muted">{{ __('certificates.holder') }}</dt><dd class="font-semibold text-ink">{{ $cert->student_name }}@if ($cert->student_name_en) <span class="text-muted font-normal">({{ $cert->student_name_en }})</span>@endif</dd>
                        <dt class="text-muted">{{ __('certificates.course') }}</dt><dd class="font-semibold text-ink">{{ $cert->course_title }}</dd>
                        <dt class="text-muted">{{ __('certificates.date') }}</dt><dd class="text-ink tabular-nums">{{ $when($cert->issued_at) }}</dd>
                        <dt class="text-muted">{{ __('certificates.serial') }}</dt><dd class="text-ink tabular-nums" dir="ltr">{{ $cert->serial }}</dd>
                    </dl>
                </div>
            @endif
        @endif
    </div>
</x-layout.public>
