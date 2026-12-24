@php $icons = ['daily_five' => 'exam', 'ayah' => 'quran']; @endphp
<p class="text-sm text-muted mt-1 mb-5">{{ __('games.intro') }}</p>

<div class="rounded-2xl border border-line bg-card p-4 sm:p-5 mb-5 flex items-center gap-4">
    <div class="w-12 h-12 shrink-0 rounded-2xl grid place-items-center text-2xl {{ $streak > 0 ? 'bg-amber-100 dark:bg-amber-500/15' : 'bg-line/50' }}" aria-hidden="true">🔥</div>
    <div class="min-w-0">
        <p class="font-bold text-ink text-lg tabular-nums">{{ $streak > 0 ? __('games.streak', ['n' => bn($streak)]) : __('games.streak_none') }}</p>
        <p class="text-xs text-muted">{{ __('games.streak_hint') }}</p>
    </div>
</div>

<div class="grid gap-4 sm:grid-cols-2">
    @foreach ($hub as $g)
        @php $locked = ! auth()->check() && ! $g['guests']; @endphp
        <div class="rounded-2xl border border-line bg-card p-5 flex flex-col gap-4">
            <div class="flex items-start gap-3">
                <span class="w-11 h-11 shrink-0 rounded-xl grid place-items-center bg-brand-tint text-brand"><x-ui.icon :name="$icons[$g['key']] ?? 'game'" class="w-6 h-6" /></span>
                <div class="min-w-0">
                    <h2 class="font-bold text-ink text-lg leading-snug">
                        {{ __('games.'.$g['key']) }}
                        @if ($g['number'])<span class="text-sm font-semibold text-muted tabular-nums">{{ __('games.number', ['n' => bn($g['number'])]) }}</span>@endif
                    </h2>
                    <p class="text-sm text-muted mt-0.5">{{ __('games.'.$g['key'].'_desc') }}</p>
                </div>
            </div>
            <div class="mt-auto pt-4 border-t border-line/70 flex items-center justify-between gap-3">
                @if (! $g['available'])
                    <span class="text-sm text-muted">{{ __('games.not_available') }}</span>
                @elseif ($locked)
                    <span class="text-xs text-muted">{{ __('games.login_needed') }}</span>
                    <x-ui.button :href="route('login')" size="sm" variant="secondary">{{ __('games.login_to_play') }}</x-ui.button>
                @elseif ($g['finished'])
                    <span class="text-sm font-semibold text-emerald-700 dark:text-emerald-300 tabular-nums">✓ {{ __('games.done', ['score' => bn($g['score']), 'max' => bn($g['max'])]) }}</span>
                    <a href="{{ route('games.show', $g['key']) }}" class="tap text-sm font-semibold text-brand">{{ __('games.summary') }} →</a>
                @else
                    <span></span>
                    <x-ui.button :href="route('games.show', $g['key'])" size="sm">{{ $g['played'] ? __('games.continue') : __('games.play') }}</x-ui.button>
                @endif
            </div>
        </div>
    @endforeach
</div>

@guest
    <p class="text-xs text-muted mt-5">{{ __('games.guest_note') }}</p>
@endguest
