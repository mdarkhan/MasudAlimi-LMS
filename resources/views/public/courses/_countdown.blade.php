{{-- Days : hours : minutes : seconds until the registration closes (owner 2026-12-24), on the green join card; also until an
     exam's results come out (owner 2026-12-30), on its result card. $until = that time, $label = the line above (optional). The first numbers come from the server, and the page counts by the server's clock
     (a wrong clock on the device changes nothing). At zero the page is opened again and shows "closed". --}}
@php
    $secondsLeft = max(0, (int) now()->diffInSeconds($until));
    $parts = [
        'days' => intdiv($secondsLeft, 86400),
        'hours' => intdiv($secondsLeft, 3600) % 24,
        'minutes' => intdiv($secondsLeft, 60) % 60,
        'seconds' => $secondsLeft % 60,
    ];
@endphp
<div class="mt-4 rounded-2xl bg-black/15 ring-1 ring-white/15 px-3 py-3" x-data="countdown({{ $secondsLeft }})">
    <p class="text-center flex items-center justify-center gap-1.5 text-sm font-semibold text-white/90">
        <x-ui.icon name="clock" class="w-4 h-4 shrink-0 max-[420px]:hidden" /> <span class="text-balance">{{ $label ?? __('registration.countdown_until', ['date' => date_label($until)]) }}</span>
    </p>
    <div class="mt-2.5 flex items-start justify-center gap-1" aria-hidden="true">
        @foreach ($parts as $unit => $value)
            @unless ($loop->first)<span class="pt-1.5 text-xl font-black leading-none text-amber-300">:</span>@endunless
            <span class="flex-1 max-w-16 rounded-xl bg-white/15 ring-1 ring-white/20 py-1.5 text-center">
                <span class="block text-xl font-black leading-tight tabular-nums" x-text="{{ $unit }}">{{ bn(sprintf('%02d', $value)) }}</span>
                <span class="block text-xs text-white/80">{{ __('registration.countdown_'.$unit) }}</span>
            </span>
        @endforeach
    </div>
</div>
