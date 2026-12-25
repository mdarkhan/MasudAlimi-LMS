@php
    $lessonsByCourse = $courses->mapWithKeys(fn ($c) => [
        $c->id => $c->lessons->map(fn ($l) => ['id' => $l->id, 'title' => $l->title])->values(),
    ]);
    $dt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
@endphp

<div x-data="{ course: '{{ old('course_id', $quiz->course_id ?? '') }}', paid: {{ \Illuminate\Support\Js::from($courses->where('is_free', false)->pluck('id')->values()) }}, lessonsByCourse: {{ \Illuminate\Support\Js::from($lessonsByCourse) }} }"
     class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2 space-y-5">
        <x-ui.card>
            <div class="space-y-5">
                <x-ui.field :label="__('quizzes.title')" name="title" required>
                    <x-ui.input name="title" :value="old('title', $quiz->title ?? '')" />
                </x-ui.field>
                <x-ui.field :label="__('quizzes.slug_optional')" name="slug" :hint="__('quizzes.slug_hint')">
                    <x-ui.input name="slug" :value="old('slug', $quiz->slug ?? '')" :placeholder="__('quizzes.slug_placeholder')" />
                </x-ui.field>
                <div class="grid sm:grid-cols-2 gap-4">
                    <x-ui.field :label="__('admin.course')" name="course_id">
                        <select name="course_id" id="course_id" x-model="course"
                                class="w-full rounded-xl bg-surface-raised text-ink border border-line focus:border-brand px-4 py-2.5 text-base sm:text-sm outline-none">
                            <option value="">{{ __('admin.none_option') }}</option>
                            @foreach ($courses as $course)
                                <option value="{{ $course->id }}">{{ $course->title }}</option>
                            @endforeach
                        </select>
                    </x-ui.field>
                    <x-ui.field :label="__('admin.lesson').' ('.__('admin.optional').')'" name="lesson_id">
                        <select name="lesson_id" id="lesson_id"
                                class="w-full rounded-xl bg-surface-raised text-ink border border-line focus:border-brand px-4 py-2.5 text-base sm:text-sm outline-none">
                            <option value="">{{ __('admin.none_option') }}</option>
                            <template x-for="lesson in (lessonsByCourse[course] || [])" :key="lesson.id">
                                <option :value="lesson.id" x-text="lesson.title"
                                        :selected="lesson.id == {{ old('lesson_id', $quiz->lesson_id ?? 'null') ?: 'null' }}"></option>
                            </template>
                        </select>
                    </x-ui.field>
                </div>
                <x-ui.field :label="__('admin.description')" name="description">
                    <x-ui.textarea name="description">{{ old('description', $quiz->description ?? '') }}</x-ui.textarea>
                </x-ui.field>
            </div>
        </x-ui.card>

        <x-ui.card>
            <h2 class="font-bold text-ink mb-4">{{ __('quizzes.schedule_heading') }}</h2>
            <div class="grid sm:grid-cols-2 gap-4">
                <x-ui.field :label="__('quizzes.starts_at')" name="starts_at">
                    <x-ui.input type="datetime-local" name="starts_at" :value="old('starts_at', $dt($quiz->starts_at ?? null))" />
                </x-ui.field>
                <div x-data="{ now: @js(now()->format('Y-m-d\TH:i')), end: @js(old('ends_at', $dt($quiz->ends_at ?? null)) ?? '') }"
                     @input.capture="if ($event.target.name === 'ends_at') end = $event.target.value">
                    <x-ui.field :label="__('quizzes.ends_at')" name="ends_at">
                        <x-ui.input type="datetime-local" name="ends_at" :value="old('ends_at', $dt($quiz->ends_at ?? null))" />
                    </x-ui.field>
                    {{-- Non-blocking: shown whenever the end time is already behind us, even for an
                         already-saved quiz, so a closed exam is never mistaken for an open one. --}}
                    <p x-show="end && end < now" x-cloak class="mt-1.5 flex items-start gap-1.5 text-xs font-semibold text-amber-700 dark:text-amber-400">
                        <svg class="w-4 h-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.3 3.9 2.4 17.5A2 2 0 0 0 4.1 20.5h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg>
                        {{ __('quizzes.end_in_past_warning') }}
                    </p>
                </div>
                <x-ui.field :label="__('quizzes.result_release')" name="result_release_at" :hint="__('quizzes.result_release_hint')" class="sm:col-span-2">
                    <x-ui.input type="datetime-local" name="result_release_at" :value="old('result_release_at', $dt($quiz->result_release_at ?? null))" />
                </x-ui.field>
            </div>
            <p class="text-xs text-muted mt-3">{{ __('quizzes.schedule_note') }}</p>
        </x-ui.card>
    </div>

    <div class="space-y-5">
        <x-ui.card>
            <h2 class="font-bold text-ink mb-4">{{ __('quizzes.settings_heading') }}</h2>
            <div class="space-y-4">
                <x-ui.field :label="__('quizzes.status')" name="status">
                    <x-ui.select name="status">
                        @foreach (['draft' => __('quizzes.status_draft'), 'scheduled' => __('quizzes.status_scheduled'), 'published' => __('quizzes.status_published'), 'archived' => __('quizzes.status_archived')] as $val => $label)
                            <option value="{{ $val }}" @selected(old('status', $quiz->status ?? 'draft') === $val)>{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('quizzes.point_cost')" name="point_cost" :hint="__('quizzes.point_cost_hint')">
                    <x-ui.input type="number" name="point_cost" min="0" :value="old('point_cost', $quiz->point_cost ?? 1)" />
                    <p x-show="paid.includes(Number(course))" x-cloak class="mt-1.5 text-xs font-semibold text-brand">{{ __('quizzes.paid_course_no_points') }}</p>
                </x-ui.field>
                <x-ui.field :label="__('quizzes.duration_minutes')" name="duration_minutes" :hint="__('quizzes.duration_hint')">
                    <x-ui.input type="number" name="duration_minutes" min="1"
                                :value="old('duration_minutes', ($quiz->duration_seconds ?? null) ? intdiv($quiz->duration_seconds, 60) : '')" />
                </x-ui.field>
                <x-ui.field :label="__('quizzes.max_attempts')" name="max_official_attempts">
                    <x-ui.input type="number" name="max_official_attempts" min="1" :value="old('max_official_attempts', $quiz->max_official_attempts ?? 1)" />
                </x-ui.field>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" name="practice_enabled" value="1" @checked(old('practice_enabled', $quiz->practice_enabled ?? false)) class="rounded border-line text-brand focus:ring-brand">
                    {{ __('quizzes.practice_enabled') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" name="practice_timer_enabled" value="1" @checked(old('practice_timer_enabled', $quiz->practice_timer_enabled ?? false)) class="rounded border-line text-brand focus:ring-brand">
                    {{ __('quizzes.practice_timer_enabled') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" name="leaderboard_visible" value="1" @checked(old('leaderboard_visible', $quiz->leaderboard_visible ?? true)) class="rounded border-line text-brand focus:ring-brand">
                    {{ __('quizzes.leaderboard_visible') }}
                </label>
                <label class="flex items-center gap-2 text-sm text-ink">
                    <input type="checkbox" name="counts_toward_overall" value="1" @checked(old('counts_toward_overall', $quiz->counts_toward_overall ?? true)) class="rounded border-line text-brand focus:ring-brand">
                    {{ __('quizzes.counts_toward_overall') }}
                </label>
                @php $shuffleLocked = isset($quiz) && $quiz->exists && $quiz->scoringLocked(); @endphp
                <div>
                    <label class="flex items-center gap-2 text-sm text-ink">
                        <input type="checkbox" name="shuffle_per_student" value="1" @checked(old('shuffle_per_student', $quiz->shuffle_per_student ?? false)) @disabled($shuffleLocked) class="rounded border-line text-brand focus:ring-brand">
                        {{ __('quizzes.shuffle_per_student') }}
                    </label>
                    <p class="text-xs text-muted mt-1 ml-6">{{ $shuffleLocked ? __('quizzes.shuffle_locked') : __('quizzes.shuffle_hint') }}</p>
                </div>

                {{-- Achievement bonus --}}
                <div class="border-t border-line pt-3 space-y-3"
                     x-data="{ bonus: {{ old('bonus_enabled', $quiz->bonus_enabled ?? false) ? 'true' : 'false' }}, type: '{{ old('bonus_threshold_type', $quiz->bonus_threshold_type ?? 'full') }}' }">
                    <label class="flex items-center gap-2 text-sm font-medium text-ink">
                        <input type="checkbox" name="bonus_enabled" value="1" x-model="bonus" class="rounded border-line text-brand focus:ring-brand">
                        {{ __('quizzes.bonus_enabled') }}
                    </label>
                    <div x-show="bonus" x-cloak class="space-y-3 ps-6">
                        <div class="space-y-1.5">
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="radio" name="bonus_threshold_type" value="full" x-model="type" class="text-brand focus:ring-brand">
                                {{ __('quizzes.bonus_full') }}
                            </label>
                            <label class="flex items-center gap-2 text-sm text-ink">
                                <input type="radio" name="bonus_threshold_type" value="marks" x-model="type" class="text-brand focus:ring-brand">
                                {{ __('quizzes.bonus_marks') }}
                            </label>
                        </div>
                        <div x-show="type === 'marks'" x-cloak>
                            <x-ui.field :label="__('quizzes.bonus_threshold_marks')" name="bonus_threshold_marks">
                                <x-ui.input type="number" name="bonus_threshold_marks" min="1" :value="old('bonus_threshold_marks', $quiz->bonus_threshold_marks ?? '')" />
                            </x-ui.field>
                        </div>
                        <x-ui.field :label="__('quizzes.bonus_points')" name="bonus_points">
                            <x-ui.input type="number" name="bonus_points" min="1" :value="old('bonus_points', ($quiz->bonus_points ?? 0) ?: '')" />
                        </x-ui.field>
                    </div>
                </div>
            </div>
        </x-ui.card>
    </div>
</div>
