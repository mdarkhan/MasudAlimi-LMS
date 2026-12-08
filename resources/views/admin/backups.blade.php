@php
    $en = app()->getLocale() === 'en';
    $when = fn ($d) => $en ? \Carbon\CarbonImmutable::parse($d)->format('j M Y, g:i A') : bn(\Carbon\CarbonImmutable::parse($d)->format('d/m/Y, h:i')).' '.\Carbon\CarbonImmutable::parse($d)->format('A');
    $size = fn (int $b) => $b >= 1048576 ? bn(number_format($b / 1048576, 2)).' MB' : bn(number_format($b / 1024)).' KB';
@endphp

<x-layout.admin :title="__('backups.heading')" :heading="__('backups.heading')">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('backups.intro') }}</p>

    @if (! $available)
        <x-ui.alert type="warning" class="mb-5">{{ __('backups.not_configured') }}</x-ui.alert>
    @endif

    <x-ui.card class="mb-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="font-semibold text-ink">{{ $lastAt ? __('backups.last', ['when' => $when($lastAt)]) : __('backups.never') }}</p>
                @if ($lastError)<p class="text-sm text-rose-600 dark:text-rose-400 mt-1">{{ __('backups.last_error', ['error' => $lastError]) }}</p>@endif
            </div>
            <form method="POST" action="{{ route('admin.backups.store') }}">
                @csrf
                <x-ui.button type="submit" :disabled="! $available"><x-ui.icon name="archive" class="w-4 h-4" /> {{ __('backups.run_now') }}</x-ui.button>
            </form>
        </div>
    </x-ui.card>

    <x-ui.card class="p-0! overflow-hidden mb-5">
        <h2 class="font-bold text-ink px-5 pt-4 pb-2">{{ __('backups.list', ['n' => bn(count($list))]) }}</h2>
        @if ($listError)
            <p class="px-5 pb-4 text-sm text-rose-600">{{ __('backups.list_error', ['error' => $listError]) }}</p>
        @elseif (empty($list))
            <p class="px-5 pb-4 text-sm text-muted">{{ __('backups.empty') }}</p>
        @else
            <ul class="divide-y divide-line">
                @foreach ($list as $b)
                    <li class="flex items-center gap-3 px-5 py-2.5 text-sm">
                        <x-ui.icon name="archive" class="w-4 h-4 text-muted shrink-0" />
                        <span class="flex-1 min-w-0 text-ink tabular-nums">{{ $when($b['modified']->format(DATE_ATOM)) }}</span>
                        <span class="text-xs text-muted tabular-nums">{{ $size($b['size']) }}</span>
                        <a href="{{ route('admin.backups.download', ['key' => $b['key']]) }}" class="text-brand font-semibold text-sm">{{ __('backups.download') }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    <div class="space-y-2 max-w-3xl text-xs text-muted leading-relaxed">
        <p>🔑 {{ __('backups.key_note') }}</p>
        <p>↩︎ {{ __('backups.restore') }}</p>
    </div>
</x-layout.admin>
