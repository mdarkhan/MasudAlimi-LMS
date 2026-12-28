@php
    $statusMeta = [
        'draft' => ['neutral', __('quizzes.status_draft')],
        'scheduled' => ['info', __('quizzes.status_scheduled')],
        'published' => ['success', __('quizzes.status_published')],
        'archived' => ['warning', __('quizzes.status_archived')],
    ];
    $me = auth()->user();
@endphp
<x-layout.admin :title="__('nav.quizzes')" :heading="__('quizzes.admin_heading')">
    <div class="flex flex-col xl:flex-row xl:items-center gap-3 mb-6">
        <form method="GET" class="flex-1 flex flex-col sm:flex-row gap-3">
            <div class="relative flex-1">
                <x-ui.icon name="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                <input name="q" value="{{ $search }}" placeholder="{{ __('quizzes.title_search_placeholder') }}" aria-label="{{ __('quizzes.title_search_placeholder') }}"
                       class="w-full rounded-xl bg-surface-raised border border-line pl-9 pr-4 py-2.5 text-base sm:text-sm outline-none focus:border-brand">
            </div>
            <x-ui.select name="status" aria-label="{{ __('ui.status') }}" class="sm:w-40" onchange="this.form.submit()">
                <option value="">{{ __('admin.all_statuses') }}</option>
                @foreach ($statusMeta as $val => [$c, $label])
                    <option value="{{ $val }}" @selected($status === $val)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.select name="course" aria-label="{{ __('admin.course') }}" class="sm:w-44" onchange="this.form.submit()">
                <option value="">{{ __('admin.all_courses') }}</option>
                @foreach ($courses as $course)
                    <option value="{{ $course->slug }}" @selected($courseFilter === $course->slug)>{{ $course->title }}</option>
                @endforeach
            </x-ui.select>
        </form>
        <div class="flex flex-wrap gap-2">
            @if ($me->hasPermission('quizzes.import'))
                <x-ui.button :href="route('admin.quizzes.import.form')" variant="secondary"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('dashboard.import') }}</x-ui.button>
            @endif
            @if ($me->hasPermission('quizzes.create'))
                <x-ui.button :href="route('admin.quizzes.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('quizzes.new_quiz') }}</x-ui.button>
            @endif
        </div>
    </div>

    @if ($quizzes->isEmpty())
        <x-ui.card><x-ui.empty :title="__('quizzes.no_quizzes')">{{ __('quizzes.no_quizzes_hint') }}<x-slot:action><x-ui.button :href="route('admin.quizzes.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('quizzes.new_quiz') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        <x-ui.table>
            <x-slot:head>
                <th class="px-4 py-3"><x-ui.sort-link sort="title" :current="$sort->key" :dir="$sort->dir" :label="__('quizzes.title_col')" /></th>
                <th class="px-4 py-3 hidden md:table-cell"><x-ui.sort-link sort="course" :current="$sort->key" :dir="$sort->dir" :label="__('quizzes.course_lesson')" /></th>
                <th class="px-4 py-3 text-center align-middle"><x-ui.sort-link sort="status" :current="$sort->key" :dir="$sort->dir" :label="__('ui.status')" /></th>
                <th class="px-4 py-3 text-center hidden sm:table-cell">{{ __('quizzes.questions_col') }}</th>
                <th class="px-4 py-3 text-center hidden sm:table-cell">{{ __('quizzes.marks_col') }}</th>
                <th class="px-4 py-3 text-center hidden lg:table-cell"><x-ui.sort-link sort="attempts" :current="$sort->key" :dir="$sort->dir" :label="__('quizzes.attempts_col')" /></th>
                <th class="px-4 py-3"></th>
            </x-slot:head>
            @foreach ($quizzes as $quiz)
                @php [$color, $label] = $statusMeta[$quiz->status]; @endphp
                <tr class="cursor-pointer hover:bg-ink/5 transition-colors"
                    onclick="if (!event.target.closest('a, button, form, input')) window.location = this.dataset.href"
                    data-href="{{ route('admin.quizzes.edit', $quiz) }}">
                    <td class="px-4 py-3">
                        <a href="{{ route('admin.quizzes.edit', $quiz) }}" class="tap-title font-semibold text-ink hover:text-brand">{{ $quiz->title }}</a>
                        <p class="text-xs text-muted">
                            {{ $quiz->coveredByCourseFee() ? __('quizzes.paid_course_badge') : bn($quiz->point_cost).' '.__('quizzes.points_suffix') }}
                            @if ($quiz->duration_seconds) · {{ bn(intdiv($quiz->duration_seconds, 60)) }} {{ __('quizzes.minutes_suffix') }} @endif
                            @if ($quiz->practice_enabled) · {{ __('quizzes.practice_suffix') }} @endif
                        </p>
                        @if ($quiz->starts_at)
                            <p class="text-xs text-muted mt-0.5">{{ dt_label($quiz->starts_at) }}@if ($quiz->ends_at) – {{ dt_label($quiz->ends_at) }}@endif</p>
                        @endif
                    </td>
                    <td class="px-4 py-3 text-muted text-sm hidden md:table-cell">
                        {{ $quiz->course?->title ?? '—' }}
                        @if ($quiz->lesson)<span class="block text-xs">{{ $quiz->lesson->title }}</span>@endif
                    </td>
                    <td class="px-4 py-3 text-center align-middle"><x-ui.badge :color="$color">{{ $label }}</x-ui.badge></td>
                    <td class="px-4 py-3 text-center tabular-nums hidden sm:table-cell">{{ bn($quiz->questions_count) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums hidden sm:table-cell">{{ bn($quiz->total_marks) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums hidden lg:table-cell">
                        {{ bn($quiz->official_attempts_count) }}
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end" x-data="popMenu" @click.stop>
                            <button x-ref="trigger" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="menu"
                                    class="press size-9 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5" :class="open && 'bg-ink/5 text-ink'" aria-label="{{ __('quizzes.actions') }}">
                                <x-ui.icon name="more" class="w-5 h-5" />
                            </button>
                            <div x-ref="panel" x-show="open" x-cloak :style="style" @click.outside="close()" role="menu"
                                 x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                                 x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                                 class="glass-panel menu-panel w-56 text-left">
                                <a href="{{ route('admin.quizzes.edit', $quiz) }}" class="menu-item" role="menuitem"><x-ui.icon name="edit" />{{ __('quizzes.edit') }}</a>
                                <a href="{{ route('admin.quizzes.preview', $quiz) }}" class="menu-item" role="menuitem"><x-ui.icon name="eye" />{{ __('quizzes.preview') }}</a>
                                @if ($me->hasPermission('quizzes.create'))
                                    <form method="POST" action="{{ route('admin.quizzes.duplicate', $quiz) }}">@csrf<button class="menu-item" role="menuitem"><x-ui.icon name="copy" />{{ __('quizzes.duplicate') }}</button></form>
                                @endif
                                @if ($me->hasPermission('quizzes.publish'))
                                    <div class="menu-sep"></div>
                                    @foreach (['published' => [__('quizzes.publish'), 'send'], 'scheduled' => [__('quizzes.schedule'), 'calendar'], 'archived' => [__('quizzes.archive'), 'archive']] as $st => [$lbl, $ic])
                                        @if ($quiz->status !== $st)
                                            <form method="POST" action="{{ route('admin.quizzes.status', $quiz) }}">@csrf @method('PUT')<input type="hidden" name="status" value="{{ $st }}"><button class="menu-item" role="menuitem"><x-ui.icon :name="$ic" />{{ __('quizzes.do_action', ['label' => $lbl]) }}</button></form>
                                        @endif
                                    @endforeach
                                @endif
                                @if (! $quiz->official_attempts_count)
                                    <div class="menu-sep"></div>
                                    <form method="POST" action="{{ route('admin.quizzes.destroy', $quiz) }}" data-confirm="{{ __('admin.confirm_delete_quiz') }}">@csrf @method('DELETE')<button class="menu-item is-danger" role="menuitem"><x-ui.icon name="trash" />{{ __('quizzes.delete') }}</button></form>
                                @endif
                            </div>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
        <div class="mt-6">{{ $quizzes->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
