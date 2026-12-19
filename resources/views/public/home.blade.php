<x-layout.public :description="$hero['subtitle']" :canonical="route('home')">
    @php
        // Signed in → the homepage's login buttons become "Dashboard", same target as the header's button.
        $dashboardUrl = auth()->check()
            ? (auth()->user()->isAdmin() ? route('admin.dashboard') : route('student.dashboard'))
            : null;
    @endphp

    {{-- Hero: full-bleed, so it reads as the page's visual anchor rather than another
         bordered card in a column of identical bordered cards. --}}
    <section class="relative isolate overflow-hidden border-b border-line">
        {{-- Soft "aurora" ground: a vertical wash, three large blurred light pools (mint top-left, green right,
             a warm gold glow low in the middle) and the girih pattern across the top that fades out — calm behind the text, never busy. All colours are theme tokens. --}}
        <div class="absolute inset-0 -z-10 bg-gradient-to-b from-surface via-brand-tint/60 to-surface" aria-hidden="true"></div>
        <div class="absolute -z-10 -top-40 -left-32 size-[480px] rounded-full bg-brand/15 blur-3xl" aria-hidden="true"></div>
        <div class="absolute -z-10 top-1/4 -right-40 size-[520px] rounded-full bg-brand-tint blur-3xl dark:bg-brand/10" aria-hidden="true"></div>
        <div class="absolute -z-10 -bottom-32 left-1/3 size-[420px] rounded-full bg-gold/15 blur-3xl dark:bg-gold/10" aria-hidden="true"></div>
        {{-- Girih pattern (owner 2026-12-09, owner-supplied art): the raised star lattice across the top, fading out
             downward. Multiply keeps only its soft shadows on the tinted ground; dark mode inverts it into faint light lines. --}}
        <div class="hero-girih absolute inset-x-0 top-0 -z-10" style="background-image: url('{{ asset('images/home/girih-pattern.webp') }}')" aria-hidden="true"></div>

        <div class="relative max-w-6xl mx-auto px-4 sm:px-6 pt-10 sm:pt-16 pb-16 sm:pb-20">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-10 items-start">
                <div class="lg:col-span-7">
                    {{-- Bismillah (owner 2026-12-09): no badge behind it; the calligraphic ﷽ (U+FDFD, Amiri) with the long
                         stroke after the "ba". The glyph is in the Amiri subset (resources/fonts/amiri-bismillah.woff2). --}}
                    <p class="hero-bismillah font-arabic text-brand mb-4" lang="ar" dir="rtl" role="img" aria-label="بِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ">&#xFDFD;</p>

                    <h1 class="text-4xl sm:text-5xl font-black text-ink leading-[1.5] tracking-tight">
                        {{ $hero['pre'] }}<span class="text-brand relative inline-block">{{ $hero['emphasis'] }}
                            <svg class="absolute -bottom-1.5 left-0 w-full text-brand/40" viewBox="0 0 200 8" fill="none" aria-hidden="true"><path d="M1 5.5C40 2 160 2 199 5.5" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        </span>
                    </h1>
                    <p class="mt-5 text-base sm:text-lg text-muted max-w-xl leading-relaxed">{{ $hero['subtitle'] }}</p>

                    <form method="GET" action="{{ route('search.index') }}" class="mt-7 max-w-lg">
                        <div class="relative flex items-center">
                            <input type="search" name="q" placeholder="{{ __('public.search_placeholder') }}"
                                   class="w-full bg-card pl-5 pr-14 py-3.5 rounded-2xl border border-line shadow-(--shadow-soft) text-ink placeholder-muted text-base outline-none focus:border-brand focus:ring-4 focus:ring-brand/10 transition">
                            <button type="submit" aria-label="{{ __('public.search_heading') }}"
                                    class="absolute right-2 bg-brand hover:bg-brand-strong text-brand-ink p-2.5 rounded-xl transition-colors">
                                <x-ui.icon name="search" class="w-5 h-5" />
                            </button>
                        </div>
                    </form>

                    {{-- Two calls to action (owner 2026-12-09): Al-Quran first, then Al-Hadith. The login button was taken
                         out of the hero (login stays in the header). --}}
                    {{-- Two equal halves spanning the search bar's width, on every screen size (owner 2026-12-09) --}}
                    <div class="hero-cta-pair mt-5 grid w-full max-w-lg grid-cols-2 gap-3">
                        <x-quran.cta />
                        <x-hadith.cta />
                    </div>

                    {{-- Open feedback forms, made hard to miss (owner 2026-12-06). Solid brand card, colours from the
                         brand / brand-ink pair so it stays legible in both themes and every palette. --}}
                    @foreach ($openFeedback as $form)
                        <a href="{{ $form->shareUrl() }}" class="feedback-invite group relative mt-7 block max-w-xl overflow-hidden rounded-3xl bg-brand text-brand-ink p-5 sm:p-6 shadow-xl shadow-brand/25 ring-1 ring-brand-strong/40 transition-transform hover:-translate-y-0.5 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-brand/40">
                            <span class="absolute -right-12 -top-12 size-44 rounded-full bg-brand-ink/10" aria-hidden="true"></span>
                            <span class="absolute -right-4 bottom-[-3.5rem] size-32 rounded-full bg-brand-ink/10" aria-hidden="true"></span>
                            <span class="absolute right-5 top-5 opacity-20 rotate-6" aria-hidden="true"><x-ui.icon name="checklist" class="w-14 h-14" /></span>

                            <div class="relative flex flex-wrap items-center gap-2 text-xs font-bold">
                                <span class="inline-flex items-center gap-2 rounded-full bg-brand-ink/15 px-3 py-1">
                                    <span class="relative flex size-2"><span class="absolute inline-flex size-full rounded-full bg-brand-ink opacity-75 animate-ping"></span><span class="relative inline-flex size-2 rounded-full bg-brand-ink"></span></span>
                                    {{ __('public.feedback_live') }}
                                </span>
                                @if ($form->closes_at)
                                    <span class="rounded-full bg-brand-ink/15 px-3 py-1">{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>
                                @endif
                            </div>

                            <h2 class="relative mt-3 text-xl sm:text-2xl font-black leading-snug pr-12">{{ $form->title }}</h2>
                            <p class="relative mt-1.5 text-sm sm:text-base opacity-90 line-clamp-2">{{ filled($form->description) ? $form->description : __('public.feedback_invite') }}</p>

                            <div class="relative mt-4 flex flex-wrap items-center justify-between gap-3">
                                <p class="text-xs sm:text-sm font-semibold opacity-90 flex flex-wrap gap-x-2">
                                    <span>{{ __('public.feedback_questions', ['count' => bn($form->questions_count)]) }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span>{{ $form->is_anonymous ? __('public.feedback_anonymous') : ($form->is_public || auth()->check() ? __('public.feedback_no_login') : __('public.feedback_login')) }}</span>
                                </p>
                                <span class="inline-flex items-center gap-2 rounded-full bg-brand-ink text-brand px-5 py-2.5 text-sm sm:text-base font-bold shadow-sm group-hover:gap-3 transition-all">
                                    {{ __('public.feedback_cta') }} <x-ui.icon name="chevron" class="w-4 h-4 rtl:rotate-180" />
                                </span>
                            </div>
                        </a>
                    @endforeach
                </div>

                <div class="lg:col-span-5 flex flex-col gap-4">
                    <x-ui.hijri-hero :calendar="$calendar" :prayer="$prayer" />
                    <x-ui.islamic-events-widget :events="$upcomingEvents" class="shadow-(--shadow-soft)" />
                </div>
            </div>

            {{-- Notices: the mockup this hero follows has no slot for them, but they're a
                 real, tested feature (server-windowed, priority-ordered) — a slim strip
                 under the two-column layout keeps them visible without crowding either
                 card. --}}
            @if ($notices->isNotEmpty())
                <div class="relative mt-8">
                    <x-ui.notice-banner :notices="$notices" />
                </div>
            @endif
        </div>
    </section>

    {{-- Stats: one floating bar overlapping the hero's bottom edge, ties the two
         sections together instead of sitting as a fifth identical card. --}}
    <div class="max-w-6xl mx-auto px-4 sm:px-6 -mt-8 sm:-mt-10 relative z-10">
        <div class="rounded-2xl border border-line bg-card shadow-(--shadow-soft) overflow-hidden grid grid-cols-2 sm:grid-cols-4 divide-x divide-y sm:divide-y-0 divide-line">
            @foreach ([
                ['icon' => 'students', 'value' => $stats['students'], 'label' => __('public.stats_students')],
                ['icon' => 'courses', 'value' => $stats['courses'], 'label' => __('public.stats_courses')],
                ['icon' => 'lessons', 'value' => $stats['lessons'], 'label' => __('public.stats_lessons')],
                ['icon' => 'book', 'value' => $stats['books'], 'label' => __('public.stats_books')],
            ] as $stat)
                <div class="group p-5 sm:p-6 text-center hover:bg-brand-tint/40 transition-colors">
                    <div class="mx-auto w-10 h-10 rounded-full bg-brand-tint text-brand grid place-items-center mb-2.5 group-hover:scale-110 transition-transform">
                        <x-ui.icon :name="$stat['icon']" class="w-4 h-4" />
                    </div>
                    {{-- data-count-up: app.js animates 0 → value (locale-aware digits) the
                         first time this scrolls into view. The server-rendered {{ bn(...) }}
                         is the real, correct value from the start — JS only replaces it with
                         an animated version; without JS (or before it runs) the right number
                         is already there, just static. --}}
                    <p class="text-2xl sm:text-3xl font-black text-ink tabular-nums" data-count-up="{{ $stat['value'] }}">{{ bn($stat['value']) }}</p>
                    <p class="text-xs sm:text-sm text-muted mt-0.5">{{ $stat['label'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    <div class="max-w-6xl mx-auto px-4 sm:px-6 pt-12 sm:pt-16 pb-12 sm:pb-16 space-y-16 sm:space-y-20">

        {{-- About the Ustaz --}}
        @php $aboutBio = \App\Support\RichText::toHtml($about['about_bio']); @endphp
        @if ($aboutBio !== '')
            <section data-reveal class="rounded-3xl border border-line bg-card p-6 sm:p-8">
                <div class="grid gap-6 sm:grid-cols-[auto_1fr] items-start">
                    @if ($about['about_photo'])
                        <img src="{{ \Illuminate\Support\Facades\Storage::disk(config('filesystems.uploads_disk'))->url($about['about_photo']) }}" alt="" loading="lazy" decoding="async"
                             class="w-24 h-24 sm:w-32 sm:h-32 rounded-2xl object-cover border border-line shrink-0">
                    @endif
                    <div>
                        <h2 class="text-xl font-black text-ink mb-2">{{ __('public.about_heading') }}</h2>
                        {{-- Sanitised HTML from the admin's rich editor (old plain-text bios become paragraphs). --}}
                        {{-- Folded to a few lines so the page stays short; "read more" opens the rest (owner 2026-12-07). --}}
                        <div x-data="{ open: false, long: false }" x-init="$nextTick(() => long = $refs.bio.scrollHeight > $refs.bio.clientHeight + 4)">
                            <div x-ref="bio" class="rich-text text-muted about-bio" :class="open && 'is-open'">{!! $aboutBio !!}</div>
                            <button type="button" x-show="long" x-cloak @click="open = !open" :aria-expanded="open"
                                    class="mt-3 inline-flex items-center gap-1 text-sm font-semibold text-brand hover:underline">
                                <span x-text="open ? @js(__('public.read_less')) : @js(__('public.read_more'))"></span>
                                <x-ui.icon name="chevron-down" class="w-4 h-4 transition" ::class="open && 'rotate-180'" />
                            </button>
                        </div>
                    </div>
                </div>
            </section>
        @endif

        {{-- Upcoming exam banner --}}
        @if ($upcomingQuiz)
            @php $isOpen = $upcomingQuiz->officialState(now()) === \App\Models\Quiz::STATE_OPEN; @endphp
            <section data-reveal @class([
                'rounded-2xl border p-5 sm:p-6 flex flex-wrap items-center justify-between gap-4',
                'border-emerald-300/60 bg-emerald-50 dark:border-emerald-500/30 dark:bg-emerald-500/10' => $isOpen,
                'border-brand/30 bg-brand-tint/40' => ! $isOpen,
            ])>
                <div class="flex items-center gap-4">
                    <div class="w-11 h-11 rounded-xl bg-card text-brand grid place-items-center shrink-0 border border-line">
                        <x-ui.icon name="exam" class="w-5 h-5" />
                    </div>
                    <div>
                        <x-ui.badge :color="$isOpen ? 'success' : 'info'">{{ $isOpen ? __('public.exam_banner_live') : __('public.exam_banner_soon') }}</x-ui.badge>
                        <p class="font-bold text-ink mt-1.5">{{ $upcomingQuiz->title }}</p>
                        @if ($upcomingQuiz->course)
                            <p class="text-xs text-muted">{{ $upcomingQuiz->course->title }}</p>
                        @endif
                    </div>
                </div>
                <x-ui.button :href="$dashboardUrl ?? route('login')" size="sm">{{ $dashboardUrl ? __('nav.dashboard') : __('public.exam_banner_cta') }}</x-ui.button>
            </section>
        @endif

        {{-- Courses overview --}}
        <section id="courses" data-reveal class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-6">
                <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                <div>
                    <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.courses_heading') }}</h2>
                    <p class="text-sm text-muted mt-0.5">{{ __('public.courses_intro') }}</p>
                </div>
            </div>
            {{-- Each card opens the course's public page (owner 2026-12-19): its first `free_lessons` classes are open to
                 anyone, the rest ask the visitor to register. The background is the staff-uploaded image (admin → course),
                 or the palette's panel colours until one is set. A course with no class yet is not a link. --}}
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($courses as $course)
                    @php
                        $regOpen = $course->registrationOpenAt();
                        $hasLessons = $course->lessons_count > 0;
                        $linked = $hasLessons || $regOpen;
                        $free = min($course->free_lessons, $course->lessons_count);
                    @endphp
                    <{{ $linked ? 'a' : 'div' }} @if ($linked) href="{{ route('courses.show', $course) }}" @endif
                        class="group relative flex flex-col overflow-hidden rounded-3xl border border-line bg-card shadow-(--shadow-soft) transition-all duration-300 {{ $linked ? 'hover:-translate-y-1 hover:shadow-xl hover:border-brand/40 focus-visible:outline-2 focus-visible:outline-brand' : '' }}">
                        <div class="relative h-48 sm:h-52">
                            <x-course.cover :course="$course" :zoom="$linked" />
                            <div class="relative h-full p-5 flex flex-col justify-between">
                                <div class="flex items-start justify-between gap-2">
                                    <span class="w-11 h-11 rounded-2xl bg-white/15 ring-1 ring-white/25 backdrop-blur-sm text-white grid place-items-center">
                                        <x-ui.icon :name="$course->icon()" class="w-6 h-6" />
                                    </span>
                                    @if ($regOpen)
                                        <span class="rounded-full bg-amber-300 px-3 py-1 text-xs font-bold text-amber-950 shadow-sm flex items-center gap-1.5">
                                            <span class="w-1.5 h-1.5 rounded-full bg-amber-800" aria-hidden="true"></span> {{ __('registration.open_badge') }}
                                        </span>
                                    @elseif ($free > 0)
                                        <span class="rounded-full bg-white/95 px-3 py-1 text-xs font-bold text-emerald-800 shadow-sm flex items-center gap-1">
                                            <x-ui.icon name="volume" class="w-3.5 h-3.5" /> {{ __('public.courses_free', ['count' => bn($free)]) }}
                                        </span>
                                    @elseif (! $hasLessons)
                                        <span class="rounded-full bg-black/40 ring-1 ring-white/25 backdrop-blur-sm px-3 py-1 text-xs font-semibold text-white">{{ __('public.courses_coming_soon') }}</span>
                                    @endif
                                </div>
                                <h3 class="text-white text-2xl font-black leading-snug drop-shadow-sm">{{ $course->title }}</h3>
                            </div>
                        </div>
                        <div class="flex-1 flex flex-col justify-between p-5 pt-4">
                            @if ($course->description)
                                <p class="text-sm text-muted leading-relaxed line-clamp-2">{{ $course->description }}</p>
                            @endif
                            <div class="mt-4 flex items-center justify-between gap-3">
                                @if ($hasLessons)
                                    <span class="flex items-center gap-1.5 text-xs font-medium text-muted">
                                        <x-ui.icon name="lessons" class="w-4 h-4" /> {{ __('public.courses_lessons', ['count' => bn($course->lessons_count)]) }}
                                    </span>
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-brand-ink transition-transform group-hover:translate-x-0.5">
                                        {{ $free > 0 ? __('public.courses_cta_free') : __('public.courses_cta') }}
                                        <x-ui.icon name="chevron" class="w-4 h-4" />
                                    </span>
                                @elseif ($regOpen)
                                    <span class="text-xs font-medium text-muted">{{ $course->class_starts_on ? __('registration.starts_on', ['date' => date_label($course->class_starts_on)]) : '' }}</span>
                                    <span class="inline-flex items-center gap-1.5 rounded-full bg-brand px-4 py-2 text-sm font-semibold text-brand-ink transition-transform group-hover:translate-x-0.5">
                                        {{ __('registration.cta') }} <x-ui.icon name="chevron" class="w-4 h-4" />
                                    </span>
                                @else
                                    <span class="text-xs text-muted">{{ __('public.courses_soon_note') }}</span>
                                @endif
                            </div>
                        </div>
                    </{{ $linked ? 'a' : 'div' }}>
                @endforeach
            </div>
            <p class="text-xs text-muted mt-5 flex items-center gap-1.5">
                <x-ui.icon name="key" class="w-3.5 h-3.5 shrink-0" /> {{ __('public.courses_login_note') }}
            </p>
        </section>

        {{-- Books --}}
        <section id="books" data-reveal class="scroll-mt-20">
            <div class="flex items-center gap-3 mb-6">
                <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                <div>
                    <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.books_heading') }}</h2>
                    <p class="text-sm text-muted mt-0.5">{{ __('public.books_intro') }}</p>
                </div>
            </div>
            <div class="grid gap-5 sm:gap-6 grid-cols-2 sm:grid-cols-3 lg:grid-cols-5">
                @foreach ($books as $book)
                    {{-- The cover/title link and the store links are siblings, not nested — an
                         <a> inside an <a> is invalid HTML and browsers split it unpredictably. --}}
                    <div class="flex flex-col items-center text-center">
                        <a href="{{ route('books.show', $book) }}" target="_blank" rel="noopener" class="group flex flex-col items-center w-full">
                            <div class="book-spine-effect w-full aspect-[3/4.2] rounded-2xl border border-brand/25 shadow-(--shadow-soft) overflow-hidden relative bg-brand-tint">
                                @if ($book->coverUrl())
                                    <img src="{{ $book->coverUrl() }}" alt="{{ $book->title }}" class="absolute inset-0 w-full h-full object-cover" loading="lazy" decoding="async">
                                @else
                                    <div class="absolute inset-0 geo-accent opacity-60" aria-hidden="true"></div>
                                    <div class="absolute inset-0 grid place-items-center text-brand/60">
                                        <x-ui.icon name="book" class="w-10 h-10" />
                                    </div>
                                @endif
                            </div>
                            {{-- One line + ellipsis (like the author below), not line-clamp-2: a long
                                 title wrapping to two lines pushed that card's store links lower
                                 than its neighbours'. Full title stays available on hover. --}}
                            <h3 title="{{ $book->title }}" class="mt-3 w-full truncate text-xs sm:text-sm font-bold text-ink group-hover:text-brand-strong transition-colors leading-snug">{{ $book->title }}</h3>
                            <p class="text-xs text-muted mt-0.5 truncate max-w-full">{{ $book->author }}</p>
                        </a>
                        <x-ui.buy-links :links="$book->purchaseLinks" size="sm" class="mt-2.5 justify-center" />
                    </div>
                @endforeach
            </div>
        </section>

        {{-- Featured Fatwa --}}
        @if ($featuredPost)
            <section data-reveal>
                <div class="flex items-center gap-3 mb-6">
                    <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                    <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.featured_fatwa_heading') }}</h2>
                </div>
                <a href="{{ route('blog.show', $featuredPost) }}" class="block rounded-2xl border border-brand/30 bg-brand-tint/30 p-6 sm:p-8 hover:border-brand/50 hover:shadow-(--shadow-soft) transition-all">
                    <x-ui.badge color="brand">{{ $featuredPost->category->name }}</x-ui.badge>
                    <h3 class="font-bold text-ink mt-3 text-lg sm:text-xl leading-snug">{{ $featuredPost->question ?: $featuredPost->title }}</h3>
                    <p class="text-sm text-muted mt-2 leading-relaxed line-clamp-2">{{ $featuredPost->excerptText(160) }}</p>
                </a>
            </section>
        @endif

        {{-- Recent articles --}}
        @if ($recentPosts->isNotEmpty())
            <section data-reveal>
                <div class="flex items-center justify-between gap-4 mb-6">
                    <div class="flex items-center gap-3">
                        <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                        <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.articles_heading') }}</h2>
                    </div>
                    <a href="{{ route('blog.index') }}" class="text-sm text-brand font-semibold hover:underline shrink-0">{{ __('public.articles_all') }}</a>
                </div>
                <div class="grid gap-5 sm:grid-cols-3">
                    @foreach ($recentPosts as $post)
                        <a href="{{ route('blog.show', $post) }}" class="block rounded-2xl border border-line bg-card p-5 sm:p-6 hover:border-brand/40 hover:shadow-(--shadow-soft) transition-all">
                            <x-ui.badge color="brand">{{ $post->category->name }}</x-ui.badge>
                            <h3 class="font-bold text-ink mt-3 leading-snug">{{ $post->title }}</h3>
                            <p class="text-sm text-muted mt-1.5 leading-relaxed line-clamp-2">{{ $post->excerptText(120) }}</p>
                        </a>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- FAQ --}}
        @if ($faqs->isNotEmpty())
            <section x-data="{ open: null }" data-reveal>
                <div class="flex items-center gap-3 mb-6">
                    <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                    <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.faq_heading') }}</h2>
                </div>
                <div class="rounded-2xl border border-line bg-card divide-y divide-line overflow-hidden">
                    @foreach ($faqs as $i => $faq)
                        <div>
                            <button type="button" @click="open = (open === {{ $i }} ? null : {{ $i }})"
                                    class="w-full flex items-center justify-between gap-3 text-start px-5 py-4 hover:bg-ink/[0.02] transition-colors">
                                <span class="font-semibold text-ink">{{ $faq->question }}</span>
                                <span class="shrink-0 transition-transform" :class="{ 'rotate-90': open === {{ $i }} }">
                                    <x-ui.icon name="chevron" class="w-4 h-4 text-muted" />
                                </span>
                            </button>
                            <div x-show="open === {{ $i }}" x-transition x-cloak class="px-5 pb-4 text-sm text-muted leading-relaxed whitespace-pre-line">
                                {{ $faq->answer }}
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Islamic tools --}}
        <section data-reveal>
            <div class="flex items-center gap-3 mb-6">
                <span class="w-1.5 h-8 rounded-full bg-brand shrink-0" aria-hidden="true"></span>
                <h2 class="text-2xl sm:text-3xl font-black text-ink">{{ __('public.utilities_heading') }}</h2>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <a href="{{ route('zakat.index') }}" class="group flex items-center gap-5 rounded-2xl border border-line bg-card p-5 sm:p-6 hover:border-brand/40 hover:shadow-(--shadow-soft) transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-brand-tint text-brand grid place-items-center shrink-0 group-hover:bg-brand group-hover:text-brand-ink transition-colors"><x-ui.icon name="points" class="w-7 h-7" /></div>
                    <div><p class="font-bold text-ink">{{ __('public.zakat_cta') }}</p><p class="text-sm text-muted mt-0.5">{{ __('public.zakat_cta_sub') }}</p></div>
                </a>
                <a href="{{ route('ask-ustaz.show') }}" class="group flex items-center gap-5 rounded-2xl border border-line bg-card p-5 sm:p-6 hover:border-brand/40 hover:shadow-(--shadow-soft) transition-all">
                    <div class="w-14 h-14 rounded-2xl bg-brand-tint text-brand grid place-items-center shrink-0 group-hover:bg-brand group-hover:text-brand-ink transition-colors"><x-ui.icon name="profile" class="w-7 h-7" /></div>
                    <div><p class="font-bold text-ink">{{ __('public.ask_cta') }}</p><p class="text-sm text-muted mt-0.5">{{ __('public.ask_cta_sub') }}</p></div>
                </a>
            </div>
        </section>

        {{-- Telegram CTA — a solid brand block so the page has a second strong colour
             anchor besides the hero, rather than yet another white bordered card. --}}
        @if ($telegramUrl)
            <section data-reveal class="relative overflow-hidden rounded-3xl bg-brand text-brand-ink p-6 sm:p-8 flex flex-wrap items-center justify-between gap-4">
                <div class="absolute -right-10 -bottom-10 w-48 h-48 rounded-full bg-brand-ink/10 blur-2xl pointer-events-none" aria-hidden="true"></div>
                <div class="relative flex items-center gap-4">
                    <div class="w-12 h-12 rounded-2xl bg-brand-ink/15 grid place-items-center shrink-0">
                        <x-ui.icon name="send" class="w-5 h-5" />
                    </div>
                    <div>
                        <p class="font-black text-lg">{{ __('public.telegram_cta') }}</p>
                        <p class="text-sm opacity-90 mt-1">{{ __('public.telegram_cta_sub') }}</p>
                    </div>
                </div>
                <x-ui.button :href="$telegramUrl" target="_blank" rel="noopener" variant="secondary" class="relative shrink-0">{{ __('public.telegram_cta_button') }} <x-ui.icon name="chevron" class="w-4 h-4" /></x-ui.button>
            </section>
        @endif

        {{-- Student CTA — guests only (owner 2026-12-09): a signed-in visitor already has the dashboard button in the header,
             and "log in to take exams" makes no sense to someone who is logged in. --}}
        @guest
            <section data-reveal class="relative overflow-hidden rounded-3xl border border-brand/30 bg-brand-tint/50 p-8 sm:p-10 text-center">
                <div class="absolute inset-0 geo-accent opacity-40" aria-hidden="true"></div>
                <div class="relative">
                    <h2 class="text-2xl font-black text-ink">{{ __('public.student_cta_title') }}</h2>
                    <p class="text-muted mt-2">{{ __('public.student_cta_sub') }}</p>
                    <div class="mt-5"><x-ui.button :href="route('login')" size="lg">{{ __('public.student_cta_button') }}</x-ui.button></div>
                </div>
            </section>
        @endguest
    </div>
</x-layout.public>
