@php
    // Distinct, readable in both themes; cycles for long option lists.
    // Glossy chart palette: [base, highlight, shade]. Bright enough to stand out in both themes.
    $palette = [
        ['#10B981', '#6EE7B7', '#047857'],   // emerald
        ['#3B82F6', '#93C5FD', '#1D4ED8'],   // bright royal blue
        ['#FACC15', '#FEF08A', '#CA8A04'],   // glossy yellow
        ['#F97316', '#FDBA74', '#C2410C'],   // orange
        ['#A855F7', '#D8B4FE', '#7E22CE'],   // purple
        ['#EC4899', '#F9A8D4', '#BE185D'],   // pink
        ['#14B8A6', '#5EEAD4', '#0F766E'],   // teal
        ['#84CC16', '#BEF264', '#4D7C0F'],   // lime
    ];
    $red = ['#EF4444', '#FCA5A5', '#B91C1C'];
    $grey = ['#94A3B8', '#CBD5E1', '#64748B'];
    $green = $palette[0];
    $yellow = $palette[2];
    // Yes/No: হ্যাঁ green, না red. "Other" grey. Everything else cycles the palette.
    $paletteFor = fn (int $i, array $o = [], $q = null) => match (true) {
        $o['is_other'] ?? false => $grey,
        $q?->type === 'yes_no' => $i === 0 ? $green : $red,
        default => $palette[$i % count($palette)],
    };
    $color = fn (int $i, array $o = [], $q = null) => $paletteFor($i, $o, $q)[0];
    // A glossy bar: light top edge, base body, darker foot, plus a soft inner highlight.
    $gloss = fn (array $c, string $dir = '180deg') => "background: linear-gradient($dir, {$c[1]} 0%, {$c[0]} 45%, {$c[2]} 100%); box-shadow: inset 0 1px 0 rgba(255,255,255,.45), 0 1px 3px {$c[0]}55;";
    $glossFor = fn (int $i, array $o = [], $q = null) => $gloss($paletteFor($i, $o, $q));
    $isOpen = $form->isOpenAt();
    $nextReminder = $form->nextReminderAt();
    $anon = $form->is_anonymous;
    // "Respondent's choice": only what a respondent typed in about themselves is shown — never their account.
    $optional = $form->identityOptional();
    $who = fn ($r) => $optional ? $r->volunteeredIdentity() : false;
    $total = $individual->count();
@endphp

<x-layout.admin :title="$form->title" :heading="__('feedback.results_heading')">
    <div class="max-w-4xl mx-auto" x-data="{ tab: 'summary', current: 0, total: {{ $total }} }">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <x-ui.button :href="route('admin.feedback.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.heading') }}
            </x-ui.button>
            <div class="flex gap-2">
                <x-ui.button :href="route('admin.feedback.edit', $form)" variant="ghost" size="sm"><x-ui.icon name="edit" class="w-4 h-4" /> {{ __('feedback.edit') }}</x-ui.button>
                @if ($total > 0)
                    <x-ui.button :href="route('admin.feedback.export', $form)" variant="secondary" size="sm"><x-ui.icon name="download" class="w-4 h-4" /> {{ __('feedback.export_csv') }}</x-ui.button>
                @endif
            </div>
        </div>

        {{-- Header --}}
        <x-ui.card class="!p-0 overflow-hidden mb-5">
            <div class="h-2 bg-brand"></div>
            <div class="p-5 sm:p-6">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h1 class="text-xl sm:text-2xl font-bold text-ink">{{ $form->title }}</h1>
                        <p class="text-xs text-muted mt-1 flex flex-wrap gap-x-2">
                            @if ($form->course)<span>{{ $form->course->title }}</span><span>·</span>@endif
                            @if ($anon)<span>{{ $optional ? __('feedback.identity_short') : __('feedback.anonymous_short') }}</span><span>·</span>@endif
                            @if ($optional)<span>{{ __('feedback.identity_given_count', ['count' => bn($individual->filter(fn ($r) => $r->volunteeredIdentity())->count())]) }}</span><span>·</span>@endif
                            @if ($form->published_at)<span>{{ __('feedback.published_on', ['date' => dt_label($form->published_at)]) }}</span>@endif
                        </p>
                    </div>
                    @include('admin.feedback._status', ['form' => $form])
                </div>

                <div class="mt-5 grid grid-cols-3 gap-3">
                    <div class="rounded-xl bg-surface-raised border border-line p-3 text-center">
                        <p class="text-2xl font-black text-ink tabular-nums">{{ bn($report['responses']) }}</p>
                        <p class="text-xs text-muted">{{ __('feedback.responses') }}</p>
                        @if ($report['public_responses'] > 0)
                            <p class="text-xs text-brand mt-0.5 inline-flex items-center gap-0.5"><x-ui.icon name="share" class="w-3 h-3" /> {{ __('feedback.via_link_n', ['n' => bn($report['public_responses'])]) }}</p>
                        @endif
                    </div>
                    <div class="rounded-xl bg-surface-raised border border-line p-3 text-center">
                        <p class="text-2xl font-black text-ink tabular-nums">{{ bn($report['eligible']) }}</p>
                        <p class="text-xs text-muted">{{ $form->audience === 'all' ? __('feedback.eligible') : __('feedback.eligible_addressed') }}</p>
                    </div>
                    <div class="rounded-xl bg-surface-raised border border-line p-3 flex items-center justify-center gap-3">
                        <div class="relative w-12 h-12 shrink-0 rounded-full" style="background: radial-gradient(circle at 30% 25%, rgba(255,255,255,.4), rgba(255,255,255,0) 55%), conic-gradient({{ $green[0] }} {{ $report['rate'] * 3.6 }}deg, var(--color-line, #DCE3DE) 0)">
                            <div class="absolute inset-1.5 rounded-full bg-surface-raised"></div>
                        </div>
                        <div class="text-start">
                            <p class="text-xl font-black tabular-nums" style="color: {{ $green[0] }}">{{ bn($report['rate']) }}%</p>
                            <p class="text-xs text-muted">{{ __('feedback.response_rate') }}</p>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Tabs --}}
            <div class="flex border-t border-line" role="tablist">
                <button type="button" role="tab" @click="tab = 'summary'" :aria-selected="tab === 'summary'"
                        :class="tab === 'summary' ? 'text-brand border-brand' : 'text-muted border-transparent hover:text-ink'"
                        class="flex-1 py-3 text-sm font-semibold border-b-2 transition-colors">{{ __('feedback.tab_summary') }}</button>
                <button type="button" role="tab" @click="tab = 'individual'" :aria-selected="tab === 'individual'"
                        :class="tab === 'individual' ? 'text-brand border-brand' : 'text-muted border-transparent hover:text-ink'"
                        class="flex-1 py-3 text-sm font-semibold border-b-2 transition-colors">{{ __('feedback.tab_individual') }} <span class="tabular-nums">({{ bn($total) }})</span></button>
            </div>
        </x-ui.card>

        {{-- Who has not answered + reminder --}}
        <x-ui.card class="mb-5" x-data="{ showAll: false }">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <span class="shrink-0 grid place-items-center w-10 h-10 rounded-xl {{ $nonResponderCount > 0 ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/15 dark:text-amber-300' : 'bg-brand-tint text-brand' }}">
                        <x-ui.icon :name="$nonResponderCount > 0 ? 'clock' : 'check'" class="w-5 h-5" />
                    </span>
                    <div>
                        <p class="font-bold text-ink">
                            {{ $nonResponderCount > 0 ? __('feedback.not_answered_count', ['n' => bn($nonResponderCount)]) : __('feedback.everyone_answered') }}
                        </p>
                        <p class="text-xs text-muted">
                            @if ($form->reminded_at){{ __('feedback.last_reminded', ['date' => dt_label($form->reminded_at)]) }}@endif
                            @if ($form->reminded_at && $form->closing_reminder_sent_at) · @endif
                            @if ($form->closing_reminder_sent_at){{ __('feedback.auto_reminded', ['date' => dt_label($form->closing_reminder_sent_at)]) }}@endif
                            @if (! $form->reminded_at && ! $form->closing_reminder_sent_at && $nonResponderCount > 0)
                                {{ $form->closes_at && $isOpen ? __('feedback.auto_reminder_hint') : __('feedback.remind_hint') }}
                            @endif
                        </p>
                    </div>
                </div>

                @if ($isOpen && $nonResponderCount > 0)
                    @if ($nextReminder)
                        <span class="text-xs text-muted">{{ __('feedback.remind_again_at', ['time' => dt_label($nextReminder)]) }}</span>
                    @else
                        <form method="POST" action="{{ route('admin.feedback.remind', $form) }}"
                              data-confirm="{{ __('feedback.remind_confirm', ['n' => bn($nonResponderCount)]) }}">
                            @csrf
                            <x-ui.button type="submit" size="sm"><x-ui.icon name="bell" class="w-4 h-4" /> {{ __('feedback.remind_now') }}</x-ui.button>
                        </form>
                    @endif
                @endif
            </div>
            @error('remind')<x-ui.alert type="error" class="mt-3">{{ $message }}</x-ui.alert>@enderror

            @if ($nonResponderCount > 0)
                @if ($anon)
                    <p class="mt-3 text-xs text-muted">{{ __('feedback.not_answered_anon') }}</p>
                @else
                    <div class="mt-4 flex flex-wrap gap-2">
                        @foreach ($nonResponders as $k => $s)
                            <a href="{{ route('admin.students.show', $s) }}" @if ($k >= 12) x-show="showAll" x-cloak @endif
                               class="inline-flex items-center gap-1.5 rounded-full border border-line bg-surface-raised px-3 py-1 text-sm text-ink hover:border-brand hover:text-brand">
                                {{ $s->display_name }} <span class="text-xs text-muted tabular-nums">{{ bn($s->roll) }}</span>
                            </a>
                        @endforeach
                        @if ($nonResponders->count() > 12)
                            <button type="button" x-show="!showAll" @click="showAll = true" class="tap text-sm font-semibold text-brand hover:underline px-2">
                                {{ __('feedback.show_all_n', ['n' => bn($nonResponders->count())]) }}
                            </button>
                        @endif
                    </div>
                @endif
            @endif
        </x-ui.card>

        @if ($report['responses'] === 0)
            <x-ui.card><x-ui.empty :title="__('feedback.no_responses_title')" icon="checklist">{{ __('feedback.no_responses_body') }}</x-ui.empty></x-ui.card>
        @else
            {{-- ───── Summary ───── --}}
            <div x-show="tab === 'summary'" class="space-y-4">
                @foreach ($report['questions'] as $i => $row)
                    @php $q = $row['question']; @endphp
                    <x-ui.card>
                        <div class="flex items-start gap-3 mb-1">
                            <span class="shrink-0 w-7 h-7 rounded-lg bg-brand-tint text-brand-strong grid place-items-center text-sm font-bold tabular-nums">{{ bn($i + 1) }}</span>
                            <div class="min-w-0">
                                <p class="font-semibold text-ink whitespace-pre-line">{{ $q->body }}</p>
                                <p class="text-xs text-muted mt-0.5 tabular-nums">
                                    {{ __('feedback.type_'.$q->type) }} · {{ __('feedback.answered_count', ['n' => bn($row['answered'])]) }}@if ($row['skipped'] > 0) · {{ __('feedback.skipped_count', ['n' => bn($row['skipped'])]) }}@endif
                                </p>
                            </div>
                        </div>

                        @if ($q->hasOptions() && $q->isSingleChoice())
                            {{-- Donut + legend --}}
                            @php
                                $angle = 0; $stops = [];
                                foreach ($row['options'] as $k => $o) {
                                    $deg = $row['answered'] > 0 ? $o['count'] * 360 / $row['answered'] : 0;
                                    if ($deg > 0) { $stops[] = $color($k, $o, $q).' '.$angle.'deg '.($angle + $deg).'deg'; }
                                    $angle += $deg;
                                }
                                // A radial white sheen over the conic slices gives the ring its glossy look.
                                $gradient = $stops
                                    ? 'radial-gradient(circle at 30% 25%, rgba(255,255,255,.45), rgba(255,255,255,0) 55%), conic-gradient('.implode(', ', $stops).')'
                                    : 'var(--color-line, #DCE3DE)';
                            @endphp
                            <div class="mt-4 flex flex-col sm:flex-row items-center gap-6">
                                <div class="relative w-40 h-40 shrink-0 rounded-full shadow-lg" style="background: {{ $gradient }}">
                                    <div class="absolute inset-7 rounded-full bg-card grid place-items-center text-center">
                                        <div><p class="text-2xl font-black text-ink tabular-nums">{{ bn($row['answered']) }}</p><p class="text-xs text-muted">{{ __('feedback.answers') }}</p></div>
                                    </div>
                                </div>
                                <ul class="flex-1 w-full space-y-2.5">
                                    @foreach ($row['options'] as $k => $o)
                                        <li>
                                            <div class="flex items-center gap-2 text-sm">
                                                <span class="w-3 h-3 rounded-sm shrink-0" style="{{ $glossFor($k, $o, $q) }}"></span>
                                                <span class="flex-1 min-w-0 text-ink">{{ $o['body'] }}</span>
                                                <span class="tabular-nums text-xs text-muted shrink-0">{{ bn($o['count']) }} · <b class="text-ink">{{ bn($o['percent']) }}%</b></span>
                                            </div>
                                            <div class="mt-1 h-2 rounded-full bg-line overflow-hidden"><div class="h-full rounded-full" style="width: {{ $o['percent'] }}%; {{ $glossFor($k, $o, $q) }}"></div></div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @elseif ($q->type === 'multiple')
                            <p class="text-xs text-muted mt-2">{{ __('feedback.multiple_note') }}</p>
                            <ul class="mt-3 space-y-3">
                                @foreach (collect($row['options'])->sortByDesc('count') as $k => $o)
                                    <li class="flex items-center gap-3 text-sm">
                                        <span class="w-32 sm:w-56 shrink-0 text-ink truncate" title="{{ $o['body'] }}">{{ $o['body'] }}</span>
                                        <div class="flex-1 h-6 rounded-lg bg-line/60 overflow-hidden">
                                            <div class="h-full rounded-lg transition-all" style="width: {{ max($o['percent'], $o['count'] > 0 ? 2 : 0) }}%; {{ $glossFor($k, $o, $q) }}"></div>
                                        </div>
                                        <span class="w-20 text-end tabular-nums text-xs text-muted shrink-0">{{ bn($o['count']) }} · <b class="text-ink">{{ bn($o['percent']) }}%</b></span>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($q->type === 'scale')
                            @php $peak = max(1, collect($row['distribution'])->max('count')); $dist = collect($row['distribution'])->sortBy('star'); @endphp
                            <div class="mt-4 flex flex-col sm:flex-row gap-6 sm:items-end">
                                <div class="text-center sm:w-32 shrink-0">
                                    <p class="text-5xl font-black text-ink tabular-nums">{{ $row['average'] === null ? '—' : bn(number_format($row['average'], 1)) }}</p>
                                    <p class="text-xs text-muted mt-1">{{ __('feedback.out_of', ['max' => bn($row['max'])]) }} · {{ __('feedback.average_of', ['n' => bn($row['answered'])]) }}</p>
                                </div>
                                <div class="flex-1">
                                    <div class="flex items-end gap-1 sm:gap-1.5 h-36">
                                        @foreach ($dist as $d)
                                            @php $tone = $d['star'] <= 4 ? $red : ($d['star'] <= 7 ? $yellow : $green); @endphp
                                            <div class="flex-1 h-full flex flex-col justify-end items-center gap-1" title="{{ bn($d['count']) }} · {{ bn($d['percent']) }}%">
                                                <span class="text-xs text-muted tabular-nums">{{ $d['count'] > 0 ? bn($d['count']) : '' }}</span>
                                                <div class="w-full rounded-t-md transition-all" style="height: {{ $d['count'] > 0 ? max(4, $d['count'] * 100 / $peak) : 0 }}%; {{ $gloss($tone, '90deg') }}"></div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="flex gap-1 sm:gap-1.5 border-t border-line pt-1">
                                        @foreach ($dist as $d)<span class="flex-1 text-center text-xs text-muted tabular-nums">{{ bn($d['star']) }}</span>@endforeach
                                    </div>
                                </div>
                            </div>
                        @elseif ($q->type === 'rating')
                            <div class="mt-4 flex flex-col sm:flex-row gap-6 sm:items-center">
                                <div class="text-center sm:w-40 shrink-0">
                                    <p class="text-5xl font-black text-ink tabular-nums">{{ $row['average'] === null ? '—' : bn(number_format($row['average'], 1)) }}</p>
                                    <div class="flex justify-center gap-0.5 mt-1">
                                        @for ($s = 1; $s <= 5; $s++)
                                            <svg @class(['w-5 h-5', 'star-gloss' => $row['average'] !== null && $s <= round($row['average']), 'text-line' => $row['average'] === null || $s > round($row['average'])]) viewBox="0 0 24 24" fill="currentColor"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg>
                                        @endfor
                                    </div>
                                    <p class="text-xs text-muted mt-1">{{ __('feedback.average_of', ['n' => bn($row['answered'])]) }}</p>
                                </div>
                                <ul class="flex-1 space-y-2">
                                    @foreach ($row['distribution'] as $d)
                                        <li class="flex items-center gap-3 text-sm">
                                            <span class="w-8 shrink-0 tabular-nums text-ink flex items-center gap-0.5">{{ bn($d['star']) }}<svg class="w-3.5 h-3.5 star-gloss" viewBox="0 0 24 24" fill="currentColor"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg></span>
                                            <div class="flex-1 h-3 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full" style="width: {{ $d['percent'] }}%; {{ $gloss($yellow) }}"></div></div>
                                            <span class="w-20 text-end tabular-nums text-xs text-muted shrink-0">{{ bn($d['count']) }} · {{ bn($d['percent']) }}%</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @else
                            @if (empty($row['texts']))
                                <p class="text-sm text-muted mt-3">{{ __('feedback.no_text_answers') }}</p>
                            @else
                                <ul class="mt-3 space-y-2 max-h-96 overflow-y-auto pe-1">
                                    @foreach ($row['texts'] as $t)
                                        <li class="rounded-xl bg-surface-raised border border-line px-3.5 py-2.5">
                                            <p class="text-sm text-ink whitespace-pre-line break-words">{{ $t['text'] }}</p>
                                            @if (! $anon || filled($t['name']))<p class="text-xs text-muted mt-1">— {{ $t['name'] }}@if ($t['roll']) <span class="tabular-nums">({{ bn($t['roll']) }})</span>@endif @if (! empty($t['public'])) · {{ __('feedback.via_link') }}@endif</p>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        @endif

                        @if (! empty($row['other_texts']))
                            <details class="mt-4 group">
                                <summary class="cursor-pointer list-none text-sm font-semibold text-brand hover:underline [&::-webkit-details-marker]:hidden">
                                    {{ __('feedback.other_answers', ['n' => bn(count($row['other_texts']))]) }}
                                </summary>
                                <ul class="mt-2 space-y-2 max-h-72 overflow-y-auto pe-1">
                                    @foreach ($row['other_texts'] as $t)
                                        <li class="rounded-xl bg-surface-raised border border-line px-3.5 py-2">
                                            <p class="text-sm text-ink break-words">{{ $t['text'] }}</p>
                                            @if (! $anon || filled($t['name']))<p class="text-xs text-muted mt-0.5">— {{ $t['name'] }}@if ($t['roll']) <span class="tabular-nums">({{ bn($t['roll']) }})</span>@endif @if (! empty($t['public'])) · {{ __('feedback.via_link') }}@endif</p>@endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </x-ui.card>
                @endforeach
            </div>

            {{-- ───── Individual responses, one at a time ───── --}}
            <div x-show="tab === 'individual'" x-cloak>
                <x-ui.card class="mb-4">
                    <div class="flex items-center justify-between gap-3">
                        <button type="button" @click="current = Math.max(0, current - 1)" :disabled="current === 0"
                                class="p-2 rounded-xl border border-line text-ink hover:bg-ink/5 disabled:opacity-30" aria-label="{{ __('feedback.previous') }}">
                            <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" />
                        </button>
                        <select x-model.number="current" aria-label="{{ __('feedback.pick_response') }}" class="flex-1 max-w-sm rounded-xl bg-surface-raised text-ink border border-line px-3 py-2 text-sm outline-none focus:border-brand">
                            @foreach ($individual as $n => $r)
                                <option value="{{ $n }}">{{ bn($n + 1) }}. {{ $anon ? ($who($r) ? $r->volunteeredLabel() : __('feedback.respondent', ['n' => bn($n + 1)])) : ($r->isPublic() ? $r->respondent_name.' · '.__('feedback.via_link') : $r->student?->display_name.($r->student?->roll ? ' ('.bn($r->student->roll).')' : '')) }}</option>
                            @endforeach
                        </select>
                        <button type="button" @click="current = Math.min(total - 1, current + 1)" :disabled="current === total - 1"
                                class="p-2 rounded-xl border border-line text-ink hover:bg-ink/5 disabled:opacity-30" aria-label="{{ __('feedback.next') }}">
                            <x-ui.icon name="chevron" class="w-4 h-4" />
                        </button>
                    </div>
                </x-ui.card>

                @foreach ($individual as $n => $r)
                    @php $byQ = $r->answers->keyBy('feedback_question_id'); @endphp
                    <div x-show="current === {{ $n }}" @if ($n > 0) x-cloak @endif class="space-y-3">
                        <x-ui.card class="!py-4">
                            <p class="font-bold text-ink">
                                @if ($anon && $who($r))
                                    {{ $r->respondent_name }}
                                    @if ($r->respondent_roll)<span class="text-sm text-muted font-normal tabular-nums"> · {{ __('students.roll_col') }} {{ bn($r->respondent_roll) }}</span>@endif
                                    <x-ui.badge color="success" class="ms-1 align-middle"><x-ui.icon name="profile" class="w-3 h-3" /> {{ __('feedback.identity_given') }}</x-ui.badge>
                                @elseif ($anon)
                                    {{ __('feedback.respondent', ['n' => bn($n + 1)]) }}
                                @elseif ($r->isPublic())
                                    {{ $r->respondent_name }}
                                @else
                                    <a href="{{ route('admin.students.show', $r->user_id) }}" class="hover:text-brand">{{ $r->student?->display_name }}</a>
                                    @if ($r->student?->roll)<span class="text-sm text-muted font-normal tabular-nums"> · {{ __('students.roll_col') }} {{ bn($r->student->roll) }}</span>@endif
                                @endif
                                @if ($r->isPublic())<x-ui.badge color="info" class="ms-1 align-middle"><x-ui.icon name="share" class="w-3 h-3" /> {{ __('feedback.via_link') }}</x-ui.badge>@endif
                            </p>
                            @if ($anon && $who($r) && $r->respondent_guardian)
                                <p class="text-sm text-muted mt-1">{{ __('feedback.identity_guardian') }}: <span class="text-ink">{{ $r->respondent_guardian }}</span></p>
                            @endif
                            @if ((! $anon && $r->isPublic() || $anon && $who($r)) && ($r->respondent_phone || $r->respondent_email))
                                <p class="text-sm text-ink mt-1 flex flex-wrap gap-x-4 gap-y-1">
                                    @if ($r->respondent_phone)<a href="tel:{{ $r->respondent_phone }}" class="hover:text-brand tabular-nums">📞 {{ $r->respondent_phone }}</a>@endif
                                    @if ($r->respondent_email)<a href="mailto:{{ $r->respondent_email }}" class="hover:text-brand">✉️ {{ $r->respondent_email }}</a>@endif
                                </p>
                            @endif
                            <p class="text-xs text-muted mt-0.5">{{ __('feedback.submitted_at', ['date' => dt_label($r->submitted_at)]) }}</p>
                        </x-ui.card>

                        @foreach ($questions as $qi => $q)
                            @php $a = $byQ->get($q->id); @endphp
                            <x-ui.card class="!py-4">
                                <p class="text-xs text-muted mb-1">{{ bn($qi + 1) }}. {{ $q->body }}</p>
                                @if ($a === null)
                                    <p class="text-sm text-muted italic">{{ __('feedback.no_answer') }}</p>
                                @elseif ($q->hasOptions())
                                    <div class="flex flex-wrap gap-2 mt-1">
                                        @foreach ($a->options as $o)<span class="rounded-lg bg-brand-tint text-brand-strong text-sm font-semibold px-2.5 py-1">{{ $o->body }}</span>@endforeach
                                        @if (filled($a->text_value))<span class="rounded-lg bg-ink/5 text-ink text-sm px-2.5 py-1">{{ __('feedback.other') }}: {{ $a->text_value }}</span>@endif
                                    </div>
                                @elseif ($q->type === 'scale')
                                    <p class="text-2xl font-black text-ink tabular-nums">{{ bn($a->rating_value) }}<span class="text-sm font-normal text-muted">/{{ bn(10) }}</span></p>
                                @elseif ($q->type === 'rating')
                                    <div class="flex items-center gap-0.5 mt-1" aria-label="{{ $a->rating_value }}/5">
                                        @for ($s = 1; $s <= 5; $s++)
                                            <svg @class(['w-5 h-5', 'star-gloss' => $s <= $a->rating_value, 'text-line' => $s > $a->rating_value]) viewBox="0 0 24 24" fill="currentColor"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg>
                                        @endfor
                                        <span class="ms-2 text-sm text-muted tabular-nums">{{ bn($a->rating_value) }}/{{ bn(5) }}</span>
                                    </div>
                                @else
                                    <p class="text-sm text-ink whitespace-pre-line break-words">{{ $a->text_value }}</p>
                                @endif
                            </x-ui.card>
                        @endforeach
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</x-layout.admin>
