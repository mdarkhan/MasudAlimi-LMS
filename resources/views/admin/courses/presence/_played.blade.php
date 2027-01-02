{{-- How much of a class a student played: per kind, the share, the time, the sittings, and the parts on a bar. $rows (MediaProgress), $lesson --}}
@if ($rows->isEmpty())
    <p class="mt-1 text-xs text-muted">{{ __('presence.nothing_played') }}</p>
@else
    @foreach ($rows as $m)
        @php
            $length = $m->kind === 'live' ? (int) ($lesson->liveClass?->aired_seconds ?? 0) : null;
            $dur = max((int) $m->duration_seconds, (int) $length);
        @endphp
        <div class="mt-2">
            <p class="text-xs text-ink">
                <span class="font-semibold">{{ __('presence.kind_'.$m->kind) }}: {{ __('presence.heard', ['n' => bn($m->percent(length: $length))]) }}</span>
                @if ($m->in_time_seconds !== $m->heard_seconds) · {{ __('presence.in_time', ['n' => bn($m->percent(true, $length))]) }}@endif
                · {{ __('presence.listened_time') }} {{ __('presence.minutes', ['n' => bn((int) ceil($m->played_seconds / 60))]) }}
                · {{ __('presence.sessions', ['n' => bn($m->sessions)]) }}
            </p>
            @if ($m->first_at)<p class="text-xs text-muted">{{ __('presence.first_last', ['first' => dt_label($m->first_at), 'last' => dt_label($m->last_at)]) }}</p>@endif
            @if ($m->kind !== 'live' && $dur > 0)
                <div class="relative mt-1.5 h-2 overflow-hidden rounded-full bg-line/60" role="img" aria-label="{{ __('presence.heard_bar') }}: {{ bn($m->percent()) }}%">
                    @foreach ($m->segments ?? [] as [$a, $b])
                        <span class="absolute inset-y-0 bg-emerald-500" style="left: {{ round($a * 100 / $dur, 2) }}%; width: {{ max(0.4, round(($b - $a) * 100 / $dur, 2)) }}%"></span>
                    @endforeach
                </div>
            @else
                <div class="mt-1.5 h-2 overflow-hidden rounded-full bg-line/60" role="img" aria-label="{{ __('presence.heard', ['n' => bn($m->percent(length: $length))]) }}">
                    <div class="h-full rounded-full bg-emerald-500" style="width: {{ $m->percent(length: $length) }}%"></div>
                </div>
            @endif
        </div>
    @endforeach
@endif
