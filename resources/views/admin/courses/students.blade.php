<x-layout.admin :title="$course->title" :heading="__('courses.students_heading', ['course' => $course->title])">
    <div class="max-w-4xl">
        <div class="mb-4">
            <x-ui.button :href="route('admin.courses.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('nav.courses') }}
            </x-ui.button>
        </div>
        <p class="text-sm text-muted mb-5">{{ __('courses.students_hint') }}</p>

        <div class="grid gap-5 lg:grid-cols-2">
            {{-- Enrolled --}}
            <x-ui.card :padded="false">
                <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-line">
                    <h2 class="font-bold text-ink">{{ __('courses.enrolled_title') }} <span class="text-muted font-normal tabular-nums">({{ bn($enrolled->count()) }})</span></h2>
                </div>
                @if ($enrolled->isEmpty())
                    <x-ui.empty :title="__('courses.enrolled_empty')" icon="students">{{ __('courses.enrolled_empty_hint') }}</x-ui.empty>
                @else
                    <ul class="divide-y divide-line max-h-[32rem] overflow-y-auto">
                        @foreach ($enrolled as $s)
                            <li class="flex items-center gap-3 px-5 py-2.5">
                                <a href="{{ route('admin.students.show', $s) }}" class="flex-1 min-w-0 truncate text-sm text-ink hover:text-brand">{{ $s->display_name }}</a>
                                <span class="text-xs text-muted tabular-nums">{{ bn($s->roll) }}</span>
                                @if ($s->status !== 'active')<x-ui.badge color="warning">{{ __('courses.inactive') }}</x-ui.badge>@endif
                                <form method="POST" action="{{ route('admin.courses.students.destroy', [$course, $s]) }}"
                                      data-confirm="{{ __('courses.unenroll_confirm', ['name' => $s->display_name]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="p-1.5 rounded-lg text-muted hover:text-rose-600 hover:bg-rose-500/10" title="{{ __('courses.unenroll') }}">
                                        <x-ui.icon name="close" class="w-4 h-4" />
                                    </button>
                                </form>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>

            {{-- Add --}}
            <div class="space-y-5">
                <x-ui.card>
                    <h2 class="font-bold text-ink mb-1">{{ __('courses.from_exams_title') }}</h2>
                    <p class="text-xs text-muted mb-3">{{ __('courses.from_exams_hint') }}</p>
                    <form method="POST" action="{{ route('admin.courses.students.from-exams', $course) }}">
                        @csrf
                        <x-ui.button type="submit" variant="subtle" size="sm"><x-ui.icon name="exam" class="w-4 h-4" /> {{ __('courses.from_exams_button') }}</x-ui.button>
                    </form>
                </x-ui.card>

                <x-ui.card>
                    <h2 class="font-bold text-ink mb-3">{{ __('courses.add_students') }}</h2>
                    @if ($candidates->isEmpty())
                        <p class="text-sm text-muted">{{ __('courses.all_enrolled') }}</p>
                    @else
                        <form method="POST" action="{{ route('admin.courses.students.store', $course) }}" class="space-y-3">
                            @csrf
                            <x-ui.student-picker name="user_ids" :students="$candidates" />
                            @error('user_ids')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror
                            <x-ui.button type="submit"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.enroll_selected') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
</x-layout.admin>
