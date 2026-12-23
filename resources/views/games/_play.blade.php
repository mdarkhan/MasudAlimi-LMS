{{-- One game's screen. Rounds come from GameType::present() — never a key; each answer is checked by the server. --}}
@if ($locked)
    <x-ui.card class="text-center">
        <x-ui.icon name="lock" class="w-10 h-10 mx-auto text-muted" />
        <p class="font-semibold text-ink mt-3">{{ __('games.login_needed') }}</p>
        <x-ui.button :href="route('login')" class="mt-4">{{ __('games.login_to_play') }}</x-ui.button>
    </x-ui.card>
@elseif (! $puzzle || empty($rounds))
    <x-ui.card><x-ui.empty icon="game" :title="__('games.not_available')" /></x-ui.card>
@else
    @php
        $config = [
            'game' => $game,
            'puzzle' => $puzzle->id,
            'rounds' => $rounds,
            'answers' => $answers,
            'streak' => $streak,
            'answerUrl' => route('games.answer', $game),
            'shareUrl' => route('games.show', $game),
            'title' => __('games.'.$game),
            'numberLabel' => __('games.number', ['n' => bn($number)]),
            'bn' => app()->getLocale() !== 'en',
            'strings' => ['error' => __('games.error')],
        ];
    @endphp
    <div x-data="gameScreen(@js($config))">
        {{-- Progress: one square per round. --}}
        <div class="flex items-center justify-between gap-3 mb-4">
            <span class="text-sm font-semibold text-muted tabular-nums">{{ __('games.'.$game) }} {{ __('games.number', ['n' => bn($number)]) }}</span>
            <div class="flex gap-1.5" aria-hidden="true">
                <template x-for="(r, k) in rounds" :key="k">
                    <span class="w-6 h-2 rounded-full"
                          :class="results[k] ? (results[k].correct ? 'bg-emerald-500' : 'bg-rose-400') : (k === i ? 'bg-brand' : 'bg-line')"></span>
                </template>
            </div>
        </div>

        <template x-if="! finished && round">
            <x-ui.card>
                <p class="text-xs text-muted mb-3 tabular-nums"
                   x-text="@js(__('games.round_of', ['n' => '__N__', 'total' => '__T__'])).replace('__N__', num(i + 1)).replace('__T__', num(rounds.length))"></p>

                @includeWhen($game === 'daily_five', 'games._daily_five')
                @includeWhen($game === 'ayah', 'games._ayah')

                <p x-show="error" x-cloak x-text="error" class="mt-4 text-sm text-rose-700 dark:text-rose-300" role="alert"></p>
                <div class="mt-5 flex justify-end" x-show="answered" x-cloak>
                    <x-ui.button type="button" @click="next()">
                        <span x-text="i + 1 >= rounds.length ? @js(__('games.see_result')) : @js(__('games.next'))"></span>
                    </x-ui.button>
                </div>
            </x-ui.card>
        </template>

        <template x-if="finished">
            <div class="space-y-4">
                <x-ui.card class="text-center">
                    <p class="text-sm text-muted">{{ __('games.finished') }}</p>
                    <p class="text-4xl font-black text-ink tabular-nums mt-2"
                       x-text="@js(__('games.score', ['score' => '__S__', 'max' => '__M__'])).replace('__S__', num(score)).replace('__M__', num(rounds.length))"></p>
                    <p class="text-2xl mt-2 tracking-widest" x-text="results.map(r => r.correct ? '🟩' : '🟥').join('')" aria-hidden="true"></p>
                    <p class="text-sm text-ink mt-3" x-show="streak > 0">🔥 <span x-text="@js(__('games.streak', ['n' => '__N__'])).replace('__N__', num(streak))"></span></p>
                    <p class="text-xs text-muted mt-2">{{ __('games.come_back') }}</p>
                    <div class="mt-4 flex flex-wrap justify-center gap-2">
                        <x-ui.button type="button" @click="share()">
                            <x-ui.icon name="share" class="w-4 h-4" />
                            <span x-text="copied ? @js(__('games.copied')) : @js(__('games.share'))"></span>
                        </x-ui.button>
                        <x-ui.button :href="route('games.index')" variant="secondary">{{ __('games.other_games') }}</x-ui.button>
                    </div>
                </x-ui.card>

                <x-ui.card>
                    <h2 class="font-bold text-ink mb-3">{{ __('games.summary') }}</h2>
                    <ol class="space-y-3">
                        <template x-for="(r, k) in results" :key="k">
                            <li class="flex items-start gap-3 text-sm">
                                <span class="w-6 h-6 shrink-0 rounded-full grid place-items-center text-white text-xs font-bold"
                                      :class="r.correct ? 'bg-emerald-500' : 'bg-rose-400'" x-text="r.correct ? '✓' : '✗'"></span>
                                @if ($game === 'daily_five')
                                    <div class="min-w-0">
                                        <p class="text-ink whitespace-pre-line" x-text="rounds[k].body"></p>
                                        <p class="text-emerald-700 dark:text-emerald-300 mt-1 whitespace-pre-line"
                                           x-text="rounds[k].options.filter(o => r.reveal.correct_ids.includes(o.id)).map(o => o.body).join(' · ')"></p>
                                    </div>
                                @else
                                    <div class="min-w-0">
                                        <p class="text-ink" x-text="@js(__('games.answer_was', ['name' => '__S__', 'ayah' => '__A__'])).replace('__S__', r.reveal.name).replace('__A__', num(r.reveal.ayah))"></p>
                                        <a :href="r.reveal.url" class="tap text-brand font-semibold text-xs">{{ __('games.read_verse') }} →</a>
                                    </div>
                                @endif
                            </li>
                        </template>
                    </ol>
                </x-ui.card>
            </div>
        </template>
        @if ($game === 'ayah')
            <p class="text-xs text-muted mt-4">{{ __('games.source') }}</p>
        @endif
    </div>
@endif
