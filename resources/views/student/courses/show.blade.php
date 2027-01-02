<x-layout.student :title="$lesson->title" :heading="false"
                  :crumbs="[$lesson->course->title => route('student.lessons.index', ['course' => $lesson->course->slug])]">
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <x-ui.card>
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <x-ui.badge color="brand">{{ $lesson->course->title }}</x-ui.badge>
                    @if ($lesson->date_label)<span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="calendar" class="w-3.5 h-3.5" />{{ $lesson->date_label }}</span>@endif
                    @if ($lesson->duration_label)<span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="clock" class="w-3.5 h-3.5" />{{ $lesson->duration_label }}</span>@endif
                </div>
                <h1 class="text-2xl font-black text-ink">{{ $lesson->title }}</h1>
                @if ($lesson->description)<p class="mt-2 text-sm text-muted leading-relaxed">{{ $lesson->description }}</p>@endif

                {{-- Renewed together with the live class below (_lesson-media), so "mark done" appears once the class opens. --}}
                <x-ui.on-time name="lesson-progress">
                {{-- A class that has not been held yet cannot be marked done. --}}
                @if ($progressOn && $lesson->activeLive()?->stateAt() !== 'upcoming')
                    {{-- Progress: mark done (or the player marks it at 90 %), and how far the course is. --}}
                    <div class="mt-4 rounded-xl border border-line bg-surface-raised/60 p-3.5"
                         x-data="{ done: @js($isDone), busy: false, certificate: null, completed: @js($courseProgress['completed']), total: @js($courseProgress['total']),
                                   num(n) { return @js(app()->getLocale() !== 'en') ? String(n).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : String(n) },
                                   async set(v) {
                                       if (this.busy || v === this.done) return;
                                       this.busy = true;
                                       try {
                                           const r = await fetch(@js(route('student.lessons.done', $lesson->slug)), { method: 'POST', credentials: 'same-origin',
                                               headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                               body: JSON.stringify({ done: v }) });
                                           if (r.ok) { const j = await r.json(); this.done = j.done; if (j.done) window.track?.('lesson_complete', { lesson_name: @js($lesson->title) }, { once: true }); this.completed = j.completed; this.total = j.total; if (j.certificate) this.certificate = j.certificate; }
                                       } finally { this.busy = false; }
                                   } }"
                         @lesson-heard.window="set(true)">
                        <div class="flex flex-wrap items-center gap-3">
                            <button type="button" @click="set(! done)" :disabled="busy"
                                    class="inline-flex items-center gap-2 rounded-xl px-3.5 py-2 text-sm font-semibold border transition-colors"
                                    :class="done ? 'bg-emerald-600 border-emerald-600 text-white' : 'bg-card border-line text-ink hover:border-brand/50'">
                                <span class="w-5 h-5 rounded-full grid place-items-center" :class="done ? 'bg-white/25' : 'border-2 border-line'">
                                    <x-ui.icon name="check" class="w-3.5 h-3.5" x-show="done" />
                                </span>
                                <span x-text="done ? @js(__('lessons.done')) : @js(__('lessons.mark_done'))"></span>
                            </button>
                            <div class="flex-1 min-w-[10rem]">
                                <div class="flex items-center justify-between text-xs text-muted mb-1">
                                    <span x-text="@js(__('lessons.course_progress', ['done' => '__D__', 'total' => '__T__'])).replace('__D__', num(completed)).replace('__T__', num(total))"></span>
                                    <span class="tabular-nums font-semibold text-ink" x-text="num(total ? Math.round(completed / total * 100) : 0) + '%'"></span>
                                </div>
                                <div class="h-2 rounded-full bg-line/60 overflow-hidden"><div class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-emerald-600 transition-all duration-500" :style="'width:' + (total ? completed / total * 100 : 0) + '%'"></div></div>
                            </div>
                        </div>
                        <template x-if="certificate">
                            <a :href="certificate" class="mt-3 flex items-center gap-3 rounded-xl border border-gold/40 bg-amber-50 dark:bg-amber-500/10 p-3 text-sm">
                                <x-ui.icon name="certificate" class="w-6 h-6 shrink-0 text-gold-ink" />
                                <span><span class="block font-bold text-ink">{{ __('certificates.notify_title') }}</span>
                                    <span class="block font-semibold text-brand">{{ __('certificates.open') }} →</span></span>
                            </a>
                        </template>
                        @if ($audioUrl)<p class="text-xs text-muted mt-2">{{ __('lessons.auto_done_hint') }}</p>@endif
                    </div>
                @endif

                @if ($presence)@include('student.courses._presence')@endif
                </x-ui.on-time>

                @include('courses._lesson-media')
            </x-ui.card>

            {{-- Summary --}}
            @if (! empty($lesson->summary))
                <x-ui.card>
                    <h2 class="font-bold text-ink mb-3">{{ __('lessons.page_summary') }}</h2>
                    <ul class="space-y-2">
                        @foreach ($lesson->summary as $point)
                            <li class="flex items-start gap-2 text-sm text-ink"><x-ui.icon name="check" class="w-4 h-4 text-brand mt-0.5 shrink-0" />{{ $point }}</li>
                        @endforeach
                    </ul>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
            {{-- Syllabus --}}
            @if ($lesson->syllabus)
                <x-ui.card>
                    <h2 class="font-bold text-ink mb-2 flex items-center gap-2"><x-ui.icon name="book" class="w-4 h-4 text-brand" /> {{ __('lessons.page_next_prep') }}</h2>
                    <p class="text-sm text-muted leading-relaxed">{{ $lesson->syllabus }}</p>
                </x-ui.card>
            @endif

            {{-- Resources --}}
            <x-ui.card>
                <h2 class="font-bold text-ink mb-3">{{ __('lessons.page_resources') }}</h2>
                @forelse ($lesson->resources as $res)
                    @if ($res->url)
                        <a href="{{ $res->url }}" target="_blank" rel="noopener"
                           class="flex items-center gap-3 p-3 rounded-lg border border-line hover:border-brand/40 text-sm text-ink mb-2 transition-colors">
                            <x-ui.icon name="book" class="w-4 h-4 text-brand shrink-0" />
                            <span class="min-w-0">{!! resource_label_html($res->label) !!}</span>
                        </a>
                    @else
                        <div class="flex items-center gap-3 p-3 rounded-lg border border-dashed border-line text-sm text-muted mb-2">
                            <x-ui.icon name="book" class="w-4 h-4 shrink-0" />
                            <span class="min-w-0">{!! resource_label_html($res->label) !!}</span>
                        </div>
                    @endif
                @empty
                    <p class="text-sm text-muted italic">{{ __('lessons.page_no_resources') }}</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>

    {{-- Previous / next class navigation --}}
    @if ($previousLesson || $nextLesson)
        <div class="mt-6 flex flex-col gap-3 sm:flex-row">
            @if ($previousLesson)
                <x-ui.button :href="route('student.courses.show', $previousLesson->slug)" variant="secondary" class="min-w-0 flex-1 justify-start">
                    <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" />
                    <span class="min-w-0 text-left">
                        <span class="block text-xs text-muted font-normal">{{ __('lessons.previous_lesson') }}</span>
                        <span class="block truncate">{{ $previousLesson->title }}</span>
                    </span>
                </x-ui.button>
            @endif
            @if ($nextLesson)
                <x-ui.button :href="route('student.courses.show', $nextLesson->slug)" class="min-w-0 flex-1 justify-end">
                    <span class="min-w-0 text-right">
                        <span class="block text-xs text-brand-ink font-normal">{{ __('lessons.next_lesson') }}</span>
                        <span class="block truncate">{{ $nextLesson->title }}</span>
                    </span>
                    <x-ui.icon name="chevron" class="w-4 h-4" />
                </x-ui.button>
            @endif
        </div>
    @endif
</x-layout.student>
