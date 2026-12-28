<x-layout.admin :title="$course->title" :heading="__('courses.students_heading', ['course' => $course->title])">
    <div class="max-w-4xl">
        <div class="mb-4">
            <x-ui.button :href="route('admin.courses.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('nav.courses') }}
            </x-ui.button>
        </div>
        <p class="text-sm text-muted mb-5">{{ $course->is_free ? __('courses.students_hint_free') : __('courses.students_hint') }}</p>

        <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
            {{-- Enrolled --}}
            <x-ui.card :padded="false">
                <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-line">
                    <h2 class="font-bold text-ink">{{ __('courses.enrolled_title') }} <span class="text-muted font-normal tabular-nums">({{ bn($enrolled->count()) }})</span></h2>
                    @if ($enrolled->isNotEmpty())
                        <a href="{{ route('admin.courses.students.export', $course) }}" class="tap text-sm font-semibold text-brand hover:underline gap-1"><x-ui.icon name="download" class="w-4 h-4" /> CSV</a>
                    @endif
                </div>
                {{-- The same filter bar as ভর্তির আবেদন (owner 2026-12-29): how they attend is a list with counts, men / women the chips under it. The two combine. --}}
                @if ($enrolled->isNotEmpty())
                    <div class="space-y-2.5 p-3 border-b border-line">
                        @if ($showAttendance)
                            <form method="GET">
                                @if ($gender)<input type="hidden" name="gender" value="{{ $gender }}">@endif
                                <x-ui.select name="attendance" class="min-h-11" onchange="this.form.submit()" aria-label="{{ __('registration.attendance') }}">
                                    @foreach (['', 'offline', 'online', 'unset'] as $m)
                                        <option value="{{ $m }}" @selected((string) $mode === $m)>{{ ($m ? __('registration.attendance_'.$m) : __('enrollment.all_modes')).' ('.bn($counts[$m ?: 'all'] ?? 0).')' }}</option>
                                    @endforeach
                                </x-ui.select>
                            </form>
                        @endif
                        <x-ui.scroll-row>
                            @foreach ([null, 'male', 'female', ...($genderMissing ? ['unset'] : [])] as $g)
                                <a href="{{ route('admin.courses.students.index', array_filter([$course, 'gender' => $g, 'attendance' => $mode])) }}" aria-current="{{ $gender === $g ? 'page' : 'false' }}"
                                   class="press inline-flex h-9 shrink-0 items-center gap-2 whitespace-nowrap rounded-full pl-3.5 pr-2 text-sm font-semibold {{ $gender === $g ? 'bg-brand text-brand-ink' : 'text-ink hover:bg-brand-tint' }}">
                                    {{ match ($g) { null => __('courses.attendance_all'), 'unset' => __('registration.attendance_unset'), default => __('registration.gender_'.$g) } }} <x-ui.count :n="$genderCounts[$g ?? 'all'] ?? 0" :on-brand="$gender === $g" />
                                </a>
                            @endforeach
                        </x-ui.scroll-row>
                    </div>
                @endif
                @if ($enrolled->isNotEmpty() && $shown->isEmpty())
                    <p class="px-5 py-6 text-sm text-muted">{{ __('courses.attendance_none') }}</p>
                @elseif ($enrolled->isEmpty())
                    <x-ui.empty :title="__('courses.enrolled_empty')" icon="students">{{ __('courses.enrolled_empty_hint') }}</x-ui.empty>
                @else
                    <ul class="divide-y divide-line max-h-[32rem] overflow-y-auto">
                        @foreach ($shown as $s)
                            <li class="flex flex-wrap sm:flex-nowrap items-center gap-x-3 gap-y-1.5 px-4 sm:px-5 py-2.5">
                                <a href="{{ route('admin.students.show', $s) }}" class="basis-full sm:basis-0 grow min-w-0 leading-snug py-1 text-sm text-ink hover:text-brand">{{ $s->display_name }}</a>
                                <span class="text-xs text-muted tabular-nums">{{ bn($s->roll) }}</span>
                                @if ($s->status !== 'active')<x-ui.badge color="warning">{{ __('courses.inactive') }}</x-ui.badge>@endif
                                @if ($showAttendance)
                                    <form method="POST" action="{{ route('admin.courses.students.attendance', [$course, $s]) }}">
                                        @csrf @method('PUT')
                                        <select name="attendance" onchange="this.form.submit()" aria-label="{{ __('registration.attendance') }}: {{ $s->display_name }}"
                                                class="rounded-lg border border-line bg-card py-1 pl-2 text-xs font-semibold {{ $s->pivot->attendance === 'online' ? 'text-lapis' : 'text-ink' }}">
                                            @unless ($s->pivot->attendance)<option value="" selected disabled>{{ __('registration.attendance_unset') }}</option>@endunless
                                            @foreach (\App\Models\Course::ATTENDANCES as $a)
                                                <option value="{{ $a }}" @selected($s->pivot->attendance === $a)>{{ __('registration.attendance_'.$a) }}</option>
                                            @endforeach
                                        </select>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.courses.students.destroy', [$course, $s]) }}"
                                      data-confirm="{{ __(isset($registered[$s->id]) ? 'courses.unenroll_confirm_registered' : 'courses.unenroll_confirm', ['name' => $s->display_name]) }}">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="p-1.5 rounded-lg text-muted hover:text-danger hover:bg-rose-500/10" title="{{ __('courses.unenroll') }}">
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
                            @error('user_ids')<p class="text-xs text-danger">{{ $message }}</p>@enderror
                            <x-ui.button type="submit"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('courses.enroll_selected') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            </div>
        </div>
    </div>
</x-layout.admin>
