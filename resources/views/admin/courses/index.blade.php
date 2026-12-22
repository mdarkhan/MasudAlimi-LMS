<x-layout.admin :title="__('nav.courses')" :heading="__('courses.admin_heading')">
    <div class="flex justify-end mb-6">
        <x-ui.button :href="route('admin.courses.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.new_course') }}</x-ui.button>
    </div>

    @if ($courses->isEmpty())
        <x-ui.card><x-ui.empty :title="__('courses.no_courses_admin')">{{ __('courses.create_first_course') }}<x-slot:action><x-ui.button :href="route('admin.courses.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.new_course') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        {{-- Paid and free courses are kept apart, paid first (owner 2026-12-22); the arrows move a course within its section. --}}
        @foreach (['paid' => $courses->where('is_free', false), 'free' => $courses->where('is_free', true)] as $kind => $group)
            @continue($group->isEmpty())
            <section class="mb-8">
                <h2 class="mb-3 flex items-center gap-2 font-bold text-ink">{{ __('courses.section_'.$kind) }}
                    <span class="text-sm font-normal text-muted tabular-nums">({{ bn($group->count()) }})</span></h2>
        <x-ui.table>
            <x-slot:head>
                <th class="px-4 py-3">{{ __('admin.order') }}</th>
                <th class="px-4 py-3">{{ __('courses.title') }}</th>
                <th class="px-4 py-3 hidden sm:table-cell">{{ __('admin.slug') }}</th>
                <th class="px-4 py-3 text-right">{{ __('nav.lessons') }}</th>
                <th class="px-4 py-3 text-right">{{ __('courses.students_col') }}</th>
                <th class="px-4 py-3 text-right">{{ __('courses.completions_col') }}</th>
                <th class="px-4 py-3">{{ __('ui.status') }}</th>
                <th class="px-4 py-3"></th>
            </x-slot:head>
            @foreach ($group as $course)
                <tr>
                    <td class="px-4 py-3" data-reorder>
                        <div class="flex items-center gap-2">
                            <span class="text-muted tabular-nums w-4 text-center">{{ bn($loop->iteration) }}</span>
                            <div class="inline-flex items-center gap-0.5">
                                <form method="POST" action="{{ route('admin.courses.move', [$course, 'up']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->first)
                                            class="p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_up') }}" title="{{ __('courses.move_up') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" />
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.courses.move', [$course, 'down']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->last)
                                            class="p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_down') }}" title="{{ __('courses.move_down') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 rotate-90" />
                                    </button>
                                </form>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 font-semibold text-ink">{{ $course->title }}</td>
                    <td class="px-4 py-3 text-muted hidden sm:table-cell font-mono text-xs">{{ $course->slug }}</td>
                    <td class="px-4 py-3 text-right text-ink tabular-nums">{{ bn($course->lessons_count) }}</td>
                    <td class="px-4 py-3 text-right tabular-nums"><a href="{{ route('admin.courses.students.index', $course) }}" class="font-semibold text-brand hover:underline">{{ bn($course->students_count) }}</a></td>
                    <td class="px-4 py-3 text-right text-muted tabular-nums">{{ bn($course->completions_count) }}</td>
                    <td class="px-4 py-3">
                        <x-ui.badge :color="$course->is_published ? 'success' : 'neutral'">{{ $course->is_published ? __('admin.published') : __('admin.draft') }}</x-ui.badge>
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex items-center justify-end gap-2">
                            <form method="POST" action="{{ route('admin.courses.publish', $course) }}">
                                @csrf @method('PUT')
                                <button class="text-xs font-semibold text-muted hover:text-brand">{{ $course->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
                            </form>
                            <a href="{{ route('admin.courses.students.index', $course) }}" class="text-muted font-semibold hover:text-brand text-sm">{{ __('courses.students_link') }}</a>
                            @if (\App\Support\Features::on('certificates'))
                                <a href="{{ route('admin.courses.certificates.index', $course) }}" class="text-muted font-semibold hover:text-brand text-sm">{{ __('certificates.admin_link') }}</a>
                            @endif
                            <a href="{{ route('admin.courses.edit', $course) }}" class="text-brand font-semibold hover:underline text-sm">{{ __('ui.edit') }}</a>
                        </div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
            </section>
        @endforeach
    @endif
</x-layout.admin>
