{{-- Admin → খেলাঘর: today's puzzles with their keys (staff only) + who played over the last days. Read-only. --}}
<x-layout.admin :title="__('games.admin_title')" :heading="__('games.admin_title')">
    <p class="text-sm text-muted mb-1 max-w-3xl">{{ __('games.admin_intro', ['days' => bn(\App\Http\Controllers\Admin\GameStatsController::DAYS)]) }}</p>
    <p class="text-xs text-muted mb-6">{{ __('games.of_students', ['n' => bn($studentsTotal)]) }}</p>

    <div class="space-y-8">
        @foreach ($sections as $s)
            <section>
                <h2 class="text-lg font-bold text-ink mb-3">
                    {{ __('games.'.$s['key']) }}
                    @if ($s['number'])<span class="text-sm text-muted tabular-nums">{{ __('games.number', ['n' => bn($s['number'])]) }}</span>@endif
                </h2>

                <div class="grid gap-4 lg:grid-cols-2 items-start">
                    <x-ui.card>
                        <h3 class="font-semibold text-ink mb-3">{{ __('games.today_puzzle') }}</h3>
                        @if (empty($s['today']))
                            <p class="text-sm text-muted">{{ __('games.not_available') }}</p>
                        @elseif ($s['key'] === 'daily_five')
                            <ol class="space-y-3 text-sm list-decimal ps-5">
                                @foreach ($s['today'] as $q)
                                    <li>
                                        <p class="text-ink whitespace-pre-line">{{ $q['body'] }}</p>
                                        <p class="text-xs text-muted">{{ $q['quiz'] }}</p>
                                    </li>
                                @endforeach
                            </ol>
                        @else
                            <ol class="space-y-2 text-sm list-decimal ps-5">
                                @foreach ($s['answer']['rounds'] ?? [] as $r)
                                    <li class="text-ink">
                                        <a href="{{ route('quran.verse', [$r['surah'], $r['ayah']]) }}" class="tap text-brand font-semibold" target="_blank" rel="noopener">
                                            {{ __('games.answer_was', ['name' => \App\Support\QuranMeta::BN_NAMES[$r['surah']], 'ayah' => bn($r['ayah'])]) }}
                                        </a>
                                    </li>
                                @endforeach
                            </ol>
                        @endif
                    </x-ui.card>

                    <x-ui.card class="!p-0 relative overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="bg-surface text-muted text-xs">
                                <tr>
                                    <th class="text-start font-semibold ps-3 pe-1 sm:px-4 lg:px-3 xl:px-4 py-2">{{ __('games.date') }}</th>
                                    <th class="text-end font-semibold px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2">{{ __('games.students') }}</th>
                                    <th class="text-end font-semibold px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2">{{ __('games.guests') }}</th>
                                    <th class="text-end font-semibold px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2">{{ __('games.finished_count') }}</th>
                                    <th class="text-end font-semibold ps-1.5 pe-3 sm:px-4 lg:px-3 xl:px-4 py-2">{{ __('games.avg') }}</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line/70">
                                @foreach ($s['days'] as $d)
                                    <tr>
                                        <td class="whitespace-nowrap ps-3 pe-1 sm:px-4 lg:px-3 xl:px-4 py-2 text-ink">{{ date_label($d['date']) }}</td>
                                        <td class="px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2 text-end tabular-nums">{{ bn((int) ($d['row']->students ?? 0)) }}</td>
                                        <td class="px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2 text-end tabular-nums">{{ bn((int) ($d['row']->guests ?? 0)) }}</td>
                                        <td class="px-1.5 sm:px-3 lg:px-1 xl:px-3 py-2 text-end tabular-nums">{{ bn((int) ($d['row']->finished ?? 0)) }}</td>
                                        <td class="ps-1.5 pe-3 sm:px-4 lg:px-3 xl:px-4 py-2 text-end tabular-nums">{{ isset($d['row']->avg_pct) ? bn((int) round($d['row']->avg_pct)).'%' : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </x-ui.card>
                </div>
            </section>
        @endforeach
    </div>
</x-layout.admin>
