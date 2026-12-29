<x-layout.admin :title="__('nav.courses')" :heading="__('courses.admin_heading')">
    <x-slot:actions>
        <x-ui.button :href="route('admin.courses.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.new_course') }}</x-ui.button>
    </x-slot:actions>
    @if ($courses->isEmpty())
        <x-ui.card><x-ui.empty :title="__('courses.no_courses_admin')">{{ __('courses.create_first_course') }}<x-slot:action><x-ui.button :href="route('admin.courses.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.new_course') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        {{-- Paid and free courses are kept apart, paid first (owner 2026-12-22); the arrows move a course within its section. --}}
        @foreach (['paid' => $courses->where('is_free', false), 'free' => $courses->where('is_free', true)] as $kind => $group)
            @continue($group->isEmpty())
            <section class="mb-8">
                <h2 class="mb-3 flex items-center gap-2 font-bold text-ink">{{ __('courses.section_'.$kind) }}
                    <span class="text-sm font-normal text-muted tabular-nums">({{ bn($group->count()) }})</span></h2>
        <x-ui.table :actions="true">
            <x-slot:head>
                <th class="px-4 py-3 text-center md:w-28">{{ __('admin.order') }}</th>
                <th class="px-4 py-3">{{ __('courses.title') }}</th>
                <th class="px-4 py-3 text-center hidden xl:table-cell xl:w-28">{{ __('admin.slug') }}</th>
                <th class="px-4 py-3 text-center hidden md:table-cell md:w-20">{{ __('nav.lessons') }}</th>
                <th class="px-4 py-3 text-center hidden md:table-cell md:w-20">{{ __('courses.students_col') }}</th>
                <th class="px-4 py-3 text-center hidden xl:table-cell xl:w-28">{{ __('courses.completions_col') }}</th>
                <th class="px-4 py-3 text-center hidden md:table-cell md:w-24">{{ __('ui.status') }}</th>
                <th class="px-4 py-3 hidden md:table-cell md:w-px"></th>
            </x-slot:head>
            @foreach ($group as $course)
                <tr>
                    <td class="px-4 py-3" data-reorder>
                        <div class="flex items-center justify-center gap-2">
                            <span class="text-muted tabular-nums w-4 text-center">{{ bn($loop->iteration) }}</span>
                            <div class="inline-flex items-center gap-0.5">
                                <form method="POST" action="{{ route('admin.courses.move', [$course, 'up']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->first)
                                            class="p-1.5 sm:p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_up') }}" title="{{ __('courses.move_up') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" />
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.courses.move', [$course, 'down']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->last)
                                            class="p-1.5 sm:p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_down') }}" title="{{ __('courses.move_down') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 rotate-90" />
                                    </button>
                                </form>
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 font-semibold text-ink">
                        {{ $course->title }}
                        {{-- Phones: counts, status and actions sit under the title, so nothing hides off to the right. --}}
                        <div class="md:hidden">
                            <p class="mt-1 text-xs font-normal text-muted tabular-nums">{{ __('nav.lessons') }} {{ bn($course->lessons_count) }} · {{ __('courses.students_col') }} {{ bn($course->students_count) }} · {{ __('courses.completions_col') }} {{ bn($course->completions_count) }}</p>
                            <div class="mt-1.5 flex flex-wrap items-center gap-2">
                                @include('admin.courses._status')
                                @include('admin.courses._actions')
                            </div>
                        </div>
                    </td>
                    <td class="px-4 py-3 text-center text-muted hidden xl:table-cell font-mono text-xs">{{ $course->slug }}</td>
                    <td class="px-4 py-3 text-center text-ink tabular-nums hidden md:table-cell">{{ bn($course->lessons_count) }}</td>
                    <td class="px-4 py-3 text-center tabular-nums hidden md:table-cell"><a href="{{ route('admin.courses.students.index', $course) }}" class="tap font-semibold text-brand hover:underline">{{ bn($course->students_count) }}</a></td>
                    <td class="px-4 py-3 text-center text-muted tabular-nums hidden xl:table-cell">{{ bn($course->completions_count) }}</td>
                    <td class="px-4 py-3 text-center hidden md:table-cell">@include('admin.courses._status')</td>
                    <td class="px-4 py-3 hidden md:table-cell">
                        <div class="grid grid-cols-[auto_auto] gap-1.5 [&_.row-action]:w-full xl:flex xl:justify-center xl:[&_.row-action]:w-auto">@include('admin.courses._actions')</div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
            </section>
        @endforeach
    @endif
</x-layout.admin>
