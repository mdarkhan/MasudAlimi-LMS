{{-- One student's হাজিরা in a course (owner 2027-01-01): every class that counts, how much of it played, and a way to correct a mark. --}}
<x-layout.admin :title="$student->display_name.' · '.__('presence.heading')" :heading="$student->display_name"
                :crumbs="[__('nav.courses') => route('admin.courses.index'), __('presence.heading') => route('admin.courses.presence.index', $course), $student->display_name => null]">
    <div class="max-w-3xl space-y-5">
        <p class="text-sm text-muted">{{ $course->title }} · {{ bn($student->roll) }}@if ($student->pivot->attendance) · {{ __('registration.attendance_'.$student->pivot->attendance) }}@endif</p>

        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <x-ui.stat :label="__('presence.title')" :value="$row['percent'] === null ? '–' : bn($row['percent']).'%'" />
            <x-ui.stat :label="__('presence.present')" :value="bn($row['present'])" tone="ink" :sub="__('presence.offline').' '.bn($row['offline']).' · '.__('presence.online').' '.bn($row['online'])" />
            <x-ui.stat :label="__('presence.absent')" :value="bn($row['absent'])" tone="rose" />
            <x-ui.stat :label="__('presence.completion')" :value="bn($completion ?? 0).'%'" tone="ink" />
        </div>
        <p class="text-xs text-muted">{{ __('presence.measure_note') }} {{ __('presence.completion_hint') }}</p>

        @if ($lessons->isEmpty())
            <x-ui.empty :title="__('presence.no_classes')" icon="checklist">{{ __('presence.no_classes_hint') }}</x-ui.empty>
        @else
            <x-ui.card :padded="false">
                <ul class="divide-y divide-line">
                    @foreach ($lessons as $l)
                        @php
                            $cell = $row['cells'][$l->id] ?? null;
                            $mark = $marks->get($l->id);
                        @endphp
                        <li class="px-4 py-4 sm:px-5">
                            <div class="flex items-start gap-3">
                                @include('admin.courses.presence._mark', ['cell' => $cell])
                                <div class="min-w-0 grow">
                                    <p class="font-semibold leading-snug text-ink">{{ $l->title }}</p>
                                    <p class="text-xs text-muted">{{ date_label($l->presenceDate()) }}
                                        @if ($cell) · {{ match ($cell['source']) {
                                            'staff' => __('presence.marked_by', ['name' => $mark?->marker?->name ?? '–']),
                                            'self' => __('presence.self'),
                                            'auto' => __('presence.auto'),
                                            default => __('presence.'.$cell['status']),
                                        } }}@endif
                                    </p>
                                    @if ($mark?->note)<p class="mt-1 text-sm text-ink">{{ __('presence.note_shown', ['note' => $mark->note]) }}</p>@endif
                                    @include('admin.courses.presence._played', ['rows' => $media->get($l->id, collect()), 'lesson' => $l])
                                </div>
                            </div>
                            @if ($cell !== null)
                                <details class="mt-3 ml-10">
                                    <summary class="tap cursor-pointer text-sm font-semibold text-brand">{{ __('presence.correct') }}</summary>
                                    <form method="POST" action="{{ route('admin.courses.presence.mark', [$course, $l, $student]) }}" class="mt-3 space-y-3 rounded-xl border border-line bg-surface-raised p-3.5">
                                        @csrf @method('PUT')
                                        <div class="grid gap-3 sm:grid-cols-2">
                                            <x-ui.field :label="__('presence.correct_title')" :for="'st-'.$l->id">
                                                <x-ui.select name="status" :id="'st-'.$l->id">
                                                    <option value="" @selected(! $mark)>{{ __('presence.no_mark') }}</option>
                                                    @foreach (\App\Models\LessonPresence::STATUSES as $st)
                                                        <option value="{{ $st }}" @selected($mark?->status === $st)>{{ __('presence.'.$st) }}</option>
                                                    @endforeach
                                                </x-ui.select>
                                            </x-ui.field>
                                            <x-ui.field :label="__('presence.mode_label')" :for="'md-'.$l->id">
                                                <x-ui.select name="mode" :id="'md-'.$l->id">
                                                    @foreach (\App\Models\LessonPresence::MODES as $md)
                                                        <option value="{{ $md }}" @selected(($mark?->mode ?? ($student->pivot->attendance === 'online' ? 'online' : 'offline')) === $md)>{{ __('presence.'.$md) }}</option>
                                                    @endforeach
                                                </x-ui.select>
                                            </x-ui.field>
                                        </div>
                                        <x-ui.field :label="__('presence.note_label')" :for="'nt-'.$l->id" :hint="__('presence.note_hint')">
                                            <x-ui.input name="note" :id="'nt-'.$l->id" maxlength="255" :value="$mark?->note" />
                                        </x-ui.field>
                                        <x-ui.button type="submit" size="sm">{{ __('presence.save') }}</x-ui.button>
                                    </form>
                                </details>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif

        @if ($others->isNotEmpty())
            <x-ui.card>
                <h2 class="font-bold text-ink">{{ __('presence.others_title') }}</h2>
                <ul class="mt-3 space-y-4">
                    @foreach ($others as $l)
                        <li>
                            <p class="font-semibold text-ink">{{ $l->title }}</p>
                            <p class="text-xs text-muted">{{ date_label($l->presenceDate()) }}</p>
                            @include('admin.courses.presence._played', ['rows' => $media->get($l->id, collect()), 'lesson' => $l])
                        </li>
                    @endforeach
                </ul>
            </x-ui.card>
        @endif
        <p class="text-xs text-muted">{{ __('presence.correction_logged') }}</p>
    </div>
</x-layout.admin>
