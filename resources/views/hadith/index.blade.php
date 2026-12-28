@php use App\Support\HadithMeta; $en = app()->getLocale() === 'en'; @endphp
@include('hadith._font')

@push('head')
    {!! \App\Support\StructuredData::breadcrumbs(['হাদীস' => route('hadith.index')]) !!}
@endpush
<x-layout.public :title="__('hadith.seo_index_title')" :description="__('hadith.seo_description')" :canonical="route('hadith.index')">
    <div class="pb-16 {{ 'hd-'.app(\App\Services\Settings\Appearance::class)->hadithDome() }}">
        @include('hadith._dome')
        <x-hadith.hero>
            <p class="hadith-ar hadith-night-ar text-4xl sm:text-5xl leading-tight lg:text-left" lang="ar" dir="rtl">الحديث النبوي الشريف</p>
            <h1 class="hadith-night-title mt-2 text-2xl sm:text-3xl font-black">{{ __('hadith.title') }}</h1>
            <p class="hadith-night-sub mt-2 text-sm sm:text-base max-w-xl mx-auto lg:mx-0">{{ __('hadith.intro') }}</p>
        </x-hadith.hero>

        <div class="max-w-6xl mx-auto px-4 sm:px-6 mt-8">
            <h2 class="text-xs font-extrabold tracking-wider uppercase text-muted mb-3">{{ __('hadith.books') }}</h2>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (HadithMeta::BOOKS as $slug => [$bnName, $enName, $arName, $bnBy, $enBy])
                    <a href="{{ route('hadith.book', $slug) }}" class="quran-card group items-start!">
                        <span class="hadith-dome"><svg aria-hidden="true"><use href="#hd-dome" width="100%" height="100%"/></svg><span>{{ bn($loop->iteration) }}</span></span>
                        <span class="min-w-0 flex-1">
                            <span class="flex items-baseline justify-between gap-3">
                                <span class="font-bold text-ink">{{ $en ? $enName : $bnName }}</span>
                                <span class="hadith-ar text-lg leading-none text-brand shrink-0" lang="ar" dir="rtl">{{ $arName }}</span>
                            </span>
                            <span class="mt-1 block text-xs text-muted truncate">{{ $en ? $enBy : $bnBy }}</span>
                            <span class="mt-1 block text-xs font-semibold text-brand tabular-nums">
                                {{ __('hadith.hadith_count', ['n' => bn(number_format(HadithMeta::count($slug)))]) }}
                                · {{ __('hadith.chapter_count', ['n' => bn(count(HadithMeta::SECTIONS[$slug]))]) }}
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>

            <p class="mt-10 text-center text-xs text-muted max-w-2xl mx-auto">{{ __('hadith.source') }}</p>
        </div>
    </div>
</x-layout.public>
