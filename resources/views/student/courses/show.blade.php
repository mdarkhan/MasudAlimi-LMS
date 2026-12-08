<x-layout.student :title="$lesson->title" :heading="false">
    <x-ui.breadcrumbs :items="[
        'কোর্স' => route('student.courses.index'),
        $lesson->course->title => route('student.courses.index', ['course' => $lesson->course->slug]),
        $lesson->title => null,
    ]" class="mb-5" />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2 space-y-6">
            <x-ui.card>
                <div class="flex flex-wrap items-center gap-2 mb-3">
                    <x-ui.badge color="brand">{{ $lesson->course->title }}</x-ui.badge>
                    <span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="calendar" class="w-3.5 h-3.5" />{{ $lesson->date_label ?? '—' }}</span>
                    <span class="text-xs text-muted flex items-center gap-1"><x-ui.icon name="clock" class="w-3.5 h-3.5" />{{ $lesson->duration_label ?? '—' }}</span>
                </div>
                <h1 class="text-2xl font-black text-ink">{{ $lesson->title }}</h1>
                @if ($lesson->description)<p class="mt-2 text-sm text-muted leading-relaxed">{{ $lesson->description }}</p>@endif

                @if ($progressOn)
                    {{-- Progress: mark done (or the player marks it at 90 %), and how far the course is. --}}
                    <div class="mt-4 rounded-xl border border-line bg-surface-raised/60 p-3.5"
                         x-data="{ done: @js($isDone), busy: false, completed: @js($courseProgress['completed']), total: @js($courseProgress['total']),
                                   num(n) { return @js(app()->getLocale() !== 'en') ? String(n).replace(/[0-9]/g, c => '০১২৩৪৫৬৭৮৯'[c]) : String(n) },
                                   async set(v) {
                                       if (this.busy || v === this.done) return;
                                       this.busy = true;
                                       try {
                                           const r = await fetch(@js(route('student.lessons.done', $lesson->slug)), { method: 'POST', credentials: 'same-origin',
                                               headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                                               body: JSON.stringify({ done: v }) });
                                           if (r.ok) { const j = await r.json(); this.done = j.done; this.completed = j.completed; this.total = j.total; }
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
                        @if ($audioUrl)<p class="text-[11px] text-muted mt-2">{{ __('lessons.auto_done_hint') }}</p>@endif
                    </div>
                @endif

                {{-- Video (YouTube) --}}
                @if ($lesson->youtubeEmbedUrl())
                    <div class="mt-5 rounded-2xl overflow-hidden border border-line shadow-sm bg-black">
                        <div class="relative w-full" style="padding-bottom:56.25%">
                            <iframe
                                src="{{ $lesson->youtubeEmbedUrl() }}?rel=0&playsinline=1{{ $lesson->youtubeStart() ? '&start='.$lesson->youtubeStart() : '' }}"
                                referrerpolicy="strict-origin-when-cross-origin"
                                class="absolute inset-0 w-full h-full"
                                allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share; fullscreen"
                                allowfullscreen
                                loading="lazy"
                                title="{{ $lesson->title }}"
                            ></iframe>
                        </div>
                    </div>
                @endif

                {{-- Audio uploaded to Cloudflare R2: the site's own player (fast start, seek, ±15 s, speed,
                     remembers where the student stopped). --}}
                @if ($audioUrl)
                    <div class="{{ $lesson->youtubeEmbedUrl() ? 'mt-4' : 'mt-5' }}"
                         x-data="audioPlayer(@js(['key' => 'lesson-audio-'.$lesson->id, 'seconds' => $lesson->audioFile?->duration_seconds, 'title' => $lesson->title, 'artist' => $lesson->course->title]))">
                        <audio x-ref="audio" src="{{ $audioUrl }}" preload="metadata"></audio>
                        <div class="rounded-2xl border border-line bg-surface-raised p-4 sm:p-5">
                            <div class="flex items-center gap-4">
                                <button type="button" @click="toggle()" :aria-label="playing ? @js(__('media.pause')) : @js(__('media.play'))"
                                        class="press relative grid place-items-center size-14 rounded-full bg-brand text-brand-ink shadow-md shrink-0">
                                    <svg x-show="!playing && !loading" viewBox="0 0 24 24" class="w-6 h-6 translate-x-0.5" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5Z"/></svg>
                                    <svg x-show="playing && !loading" x-cloak viewBox="0 0 24 24" class="w-6 h-6" fill="currentColor"><rect x="6" y="5" width="4" height="14" rx="1.2"/><rect x="14" y="5" width="4" height="14" rx="1.2"/></svg>
                                    <span x-show="loading" x-cloak class="w-6 h-6 rounded-full border-2 border-brand-ink/30 border-t-brand-ink animate-spin"></span>
                                </button>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="volume" class="w-4 h-4 text-brand" /> {{ __('lessons.audio') }}</p>
                                    <input type="range" min="0" max="1000" step="1" class="audio-range w-full mt-2.5"
                                           :value="Math.round(percent * 10)" @input="seek($event)" :style="`--p: ${percent}%`" aria-label="{{ __('media.seek') }}">
                                    <div class="flex justify-between text-xs text-muted tabular-nums mt-1">
                                        <span x-text="time(current)"></span>
                                        <span x-text="time(duration)"></span>
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-center gap-2 mt-3">
                                <button type="button" @click="skip(-15)" class="press inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold text-ink hover:bg-ink/5">
                                    <svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/></svg>{{ __('media.back15') }}
                                </button>
                                <button type="button" @click="cycleRate()" class="press rounded-full px-3 py-1.5 text-sm font-bold text-brand bg-brand-tint tabular-nums min-w-14" x-text="rateLabel()" aria-label="{{ __('media.speed') }}"></button>
                                <button type="button" @click="skip(15)" class="press inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-sm font-semibold text-ink hover:bg-ink/5">
                                    {{ __('media.fwd15') }}<svg viewBox="0 0 24 24" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>
                                </button>
                            </div>
                            <div x-show="resumeAt > 0 && !playing" x-cloak class="mt-3 flex flex-wrap items-center justify-center gap-2 text-xs text-muted">
                                <span>{{ __('media.resume_from') }} <span class="font-semibold text-ink tabular-nums" x-text="time(resumeAt)"></span></span>
                                <button type="button" @click="startOver()" class="font-semibold text-brand hover:underline">{{ __('media.start_over') }}</button>
                            </div>
                            <p x-show="failed" x-cloak class="mt-3 text-center text-sm text-rose-600 dark:text-rose-400">{{ __('media.play_failed') }}</p>
                        </div>
                    </div>
                @endif

                {{-- Audio (Google Drive / external). Google Drive files can't be streamed
                     into a native <audio> element (Drive serves no direct, CORS-friendly
                     media URL), so we embed Drive's own player. --}}
                @if ($lesson->embedUrl() && ! $audioUrl)
                    <div class="{{ $lesson->youtubeEmbedUrl() ? 'mt-4' : 'mt-5' }}">
                        <div class="flex items-center gap-2 mb-2">
                            <x-ui.icon name="volume" class="w-4 h-4 text-brand" />
                            <span class="text-sm font-semibold text-ink">{{ __('lessons.audio') }}</span>
                        </div>
                        {{-- Google Drive's own player (play button, waveform, timestamp) needs
                             more vertical room than it looks like at a glance — too short an
                             iframe clips it against the box edge instead of scaling it down.
                             No `loading="lazy"` — this section is visible without scrolling on
                             most screens, so lazy-loading only adds delay, not savings. The
                             spinner overlay covers Drive's own real (not fully controllable)
                             load time with feedback instead of a blank box. --}}
                        <div x-data="{ loaded: false }" class="relative rounded-xl overflow-hidden border border-line bg-surface-raised">
                            <div x-show="!loaded" x-transition.opacity class="absolute inset-0 grid place-items-center bg-surface-raised">
                                <span class="w-6 h-6 rounded-full border-2 border-line border-t-brand animate-spin"></span>
                            </div>
                            <iframe src="{{ $lesson->embedUrl() }}" @load="loaded = true" class="block w-full h-52" allow="autoplay" title="{{ __('lessons.audio') }}"></iframe>
                        </div>
                    </div>
                    @if ($lesson->media_url)
                        @if ($lesson->media_provider === 'google_drive')
                            <p class="mt-2 text-xs text-muted">{{ __('lessons.audio_not_playing_hint') }}</p>
                        @endif
                        <x-ui.button :href="$lesson->media_url" target="_blank" rel="noopener" variant="secondary" class="mt-2 w-full">
                            <x-ui.icon name="download" class="w-4 h-4" /> {{ $lesson->media_provider === 'google_drive' ? __('lessons.open_in_drive') : __('lessons.open_link') }}
                        </x-ui.button>
                    @endif
                @endif
            </x-ui.card>

            {{-- Summary --}}
            @if (! empty($lesson->summary))
                <x-ui.card>
                    <h3 class="font-bold text-ink mb-3">সারসংক্ষেপ</h3>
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
                    <h3 class="font-bold text-ink mb-2 flex items-center gap-2"><x-ui.icon name="book" class="w-4 h-4 text-brand" /> পরবর্তী প্রস্তুতি</h3>
                    <p class="text-sm text-muted leading-relaxed">{{ $lesson->syllabus }}</p>
                </x-ui.card>
            @endif

            {{-- Resources --}}
            <x-ui.card>
                <h3 class="font-bold text-ink mb-3">রিসোর্স ও নোট</h3>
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
                    <p class="text-sm text-muted italic">কোনো নোট যুক্ত করা হয়নি।</p>
                @endforelse
            </x-ui.card>
        </div>
    </div>

    {{-- Previous / next class navigation --}}
    @if ($previousLesson || $nextLesson)
        <div class="mt-6 flex items-center gap-3">
            @if ($previousLesson)
                <x-ui.button :href="route('student.courses.show', $previousLesson->slug)" variant="secondary" class="flex-1 justify-start">
                    <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" />
                    <span class="min-w-0 text-left">
                        <span class="block text-xs text-muted font-normal">{{ __('lessons.previous_lesson') }}</span>
                        <span class="block truncate">{{ $previousLesson->title }}</span>
                    </span>
                </x-ui.button>
            @endif
            @if ($nextLesson)
                <x-ui.button :href="route('student.courses.show', $nextLesson->slug)" class="flex-1 justify-end">
                    <span class="min-w-0 text-right">
                        <span class="block text-xs text-brand-ink/70 font-normal">{{ __('lessons.next_lesson') }}</span>
                        <span class="block truncate">{{ $nextLesson->title }}</span>
                    </span>
                    <x-ui.icon name="chevron" class="w-4 h-4" />
                </x-ui.button>
            @endif
        </div>
    @endif
</x-layout.student>
