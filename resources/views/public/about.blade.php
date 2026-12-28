{{-- Who the ustaz is (owner-approved SEO round 2026-12-24): the full bio from Settings → "About the Ustaz", which the
     homepage only shows folded. Exists only while a bio is written (AboutController). --}}
<x-layout.public :title="__('public.about_title')" :description="$description" :canonical="route('about')" :ogImage="$photo">
    @push('head')
        {!! \App\Support\StructuredData::profile() !!}
        {!! \App\Support\StructuredData::breadcrumbs(['উস্তায পরিচিতি' => route('about')]) !!}
    @endpush
    <div class="max-w-4xl mx-auto px-4 sm:px-6 py-8 sm:py-12 space-y-8">
        <article class="rounded-3xl border border-line bg-card p-6 sm:p-8">
            <div class="grid gap-6 sm:grid-cols-[auto_1fr] items-start">
                @if ($photo)
                    <img src="{{ $photo }}" alt="মাসউদ আলিমী" width="160" height="160" decoding="async"
                         class="w-28 h-28 sm:w-40 sm:h-40 rounded-2xl object-cover border border-line shrink-0">
                @endif
                <div class="min-w-0">
                    <h1 class="text-2xl sm:text-3xl font-black text-ink">মাসউদ আলিমী</h1>
                    <p class="mt-1 mb-4 text-sm font-semibold text-brand-strong">{{ __('public.about_heading') }}</p>
                    <div class="rich-text text-muted">{!! $bio !!}</div>
                </div>
            </div>
        </article>

        @if ($courses->isNotEmpty())
            <section>
                <h2 class="text-xl font-black text-ink mb-4">{{ __('nav.courses') }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach ($courses as $course)
                        <li><a href="{{ route('courses.show', $course) }}" class="block rounded-2xl border border-line bg-card px-5 py-4 font-semibold text-ink hover:border-brand/40 transition-colors">{{ $course->title }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($books->isNotEmpty())
            <section>
                <h2 class="text-xl font-black text-ink mb-4">{{ __('nav.books') }}</h2>
                <ul class="grid gap-3 sm:grid-cols-2">
                    @foreach ($books as $book)
                        <li><a href="{{ route('books.show', $book) }}" class="block rounded-2xl border border-line bg-card px-5 py-4 font-semibold text-ink hover:border-brand/40 transition-colors">{{ $book->title }}</a></li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-layout.public>
