{{-- Roll call for one class (owner 2027-01-01). Each tap saves at once; anyone left unmarked is counted from their listening. --}}
<x-layout.admin :title="__('presence.take_roll').' · '.$lesson->title" :heading="$lesson->title"
                :crumbs="[__('nav.courses') => route('admin.courses.index'), __('presence.heading') => route('admin.courses.presence.index', $course), date_label($lesson->presenceDate()) => null]">
    <div class="max-w-3xl space-y-5">
        <x-ui.card>
            <p class="text-sm font-semibold text-ink">{{ $course->title }} · {{ date_label($lesson->presenceDate()) }}</p>
            @if ($counted)
                <p class="mt-1 text-sm text-muted">{{ __(now()->lte($deadline) ? 'presence.roll_deadline' : 'presence.roll_deadline_over', ['time' => dt_label($deadline)]) }}</p>
            @else
                <x-ui.alert type="warning" class="mt-3">{{ __('presence.roll_not_counted') }}</x-ui.alert>
            @endif
            <p class="mt-2 text-xs text-muted">{{ __('presence.roll_hint') }} {{ __('presence.correction_logged') }}</p>
            <div class="mt-4 flex flex-wrap gap-2">
                @if ($previous)<x-ui.button :href="route('admin.courses.presence.lesson', [$course, $previous])" variant="ghost" size="sm"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('presence.previous_class') }}</x-ui.button>@endif
                @if ($next)<x-ui.button :href="route('admin.courses.presence.lesson', [$course, $next])" variant="ghost" size="sm">{{ __('presence.next_class') }} <x-ui.icon name="chevron" class="w-4 h-4" /></x-ui.button>@endif
            </div>
        </x-ui.card>

        @if ($students->isEmpty())
            <x-ui.empty :title="__('presence.no_students')" icon="students" />
        @else
            <x-ui.card :padded="false">
                <ul class="divide-y divide-line">
                    @foreach ($students as $s)
                        @php
                            $cell = $cells[$s->id] ?? null;
                            $marked = in_array($cell['source'] ?? null, ['staff', 'self'], true);
                            $cfg = ['url' => route('admin.courses.presence.mark', [$course, $lesson, $s]),
                                    'status' => $marked ? $cell['status'] : null, 'mode' => $cell['mode'] ?? ($s->pivot->attendance === 'online' ? 'online' : 'offline'),
                                    'shown' => $cell['status'] ?? null];
                        @endphp
                        <li class="px-4 py-3 sm:px-5" x-data="{ ...@js($cfg), saving: false, failed: false, done: false,
                                async save(status) {
                                    if (this.saving) return;
                                    this.saving = true; this.failed = false; this.done = false;
                                    try {
                                        const r = await fetch(this.url, { method: 'PUT', credentials: 'same-origin',
                                            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                            body: JSON.stringify({ status, mode: status === 'present' ? this.mode : null }) });
                                        if (! r.ok) throw new Error();
                                        const j = await r.json(); this.status = status; this.shown = j.cell.status; this.done = true;
                                    } catch { this.failed = true } finally { this.saving = false }
                                } }">
                            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                <a href="{{ route('admin.courses.presence.student', [$course, $s]) }}" class="min-w-0 grow basis-40 leading-snug text-ink hover:text-brand">
                                    <span class="block font-semibold">{{ $s->display_name }}</span>
                                    <span class="block text-xs text-muted tabular-nums">{{ bn($s->roll) }}@if ($s->pivot->attendance) · {{ __('registration.attendance_'.$s->pivot->attendance) }}@endif
                                        @if ($cell === null) · {{ __('presence.not_counted') }}@elseif (($cell['heard'] ?? null) !== null) · {{ __('presence.heard', ['n' => bn($cell['heard'])]) }}@endif
                                    </span>
                                </a>
                                @if ($cell !== null)
                                    <select x-model="mode" aria-label="{{ __('presence.mode_label') }}: {{ $s->display_name }}"
                                            class="rounded-lg border border-line bg-card py-2 pl-2 text-sm font-semibold text-ink">
                                        <option value="offline">{{ __('presence.offline') }}</option>
                                        <option value="online">{{ __('presence.online') }}</option>
                                    </select>
                                    <div class="flex gap-1.5" role="group" aria-label="{{ $s->display_name }}">
                                        @foreach (['present' => ['check', 'bg-emerald-600 border-emerald-600 text-white'], 'absent' => ['close', 'bg-rose-600 border-rose-600 text-white'], 'excused' => ['dot', 'bg-sky-600 border-sky-600 text-white']] as $st => [$icon, $onClass])
                                            <button type="button" @click="save('{{ $st }}')" :disabled="saving" :aria-pressed="status === '{{ $st }}'"
                                                    class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-3 text-sm font-semibold transition-colors"
                                                    :class="status === '{{ $st }}' ? '{{ $onClass }}' : 'border-line bg-card text-ink hover:border-brand/50'">
                                                <x-ui.icon :name="$icon" class="w-4 h-4" /> {{ __('presence.'.$st) }}
                                            </button>
                                        @endforeach
                                        <button type="button" x-show="status" x-cloak @click="save(null)" :disabled="saving"
                                                class="inline-flex min-h-11 items-center rounded-xl px-2.5 text-sm font-semibold text-muted hover:text-ink" title="{{ __('presence.no_mark') }}">{{ __('presence.clear') }}</button>
                                    </div>
                                @endif
                            </div>
                            <p x-show="failed" x-cloak class="mt-1 text-sm font-semibold text-danger" role="alert">{{ __('presence.save_failed') }}</p>
                            <p x-show="done && ! status" x-cloak class="mt-1 text-xs text-muted" role="status"
                               x-text="@js(__('presence.no_mark')) + ': ' + ({ present: @js(__('presence.present')), absent: @js(__('presence.absent')), pending: @js(__('presence.pending')), excused: @js(__('presence.excused')) }[shown] || '')"></p>
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>

            @if ($counted)
                <x-ui.card>
                    <h2 class="font-bold text-ink">{{ __('presence.rest_title') }}</h2>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.courses.presence.rest', [$course, $lesson]) }}">
                            @csrf<input type="hidden" name="status" value="present"><input type="hidden" name="attendance" value="offline">
                            <x-ui.button type="submit" variant="secondary">{{ __('presence.rest_offline_present') }}</x-ui.button>
                        </form>
                        <form method="POST" action="{{ route('admin.courses.presence.rest', [$course, $lesson]) }}" data-confirm="{{ __('presence.rest_absent_confirm') }}">
                            @csrf<input type="hidden" name="status" value="absent">
                            <x-ui.button type="submit" variant="danger-outline">{{ __('presence.rest_absent') }}</x-ui.button>
                        </form>
                    </div>
                </x-ui.card>
            @endif
        @endif
    </div>
</x-layout.admin>
