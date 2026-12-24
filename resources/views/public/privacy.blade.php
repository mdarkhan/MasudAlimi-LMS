@php
    // "What we never do" (the fourth section) and the statistics section depend on whether tracking code is on.
    $sections = __('privacy.sections');
    if (app(\App\Services\Tracking\Tracking::class)->configured()) {
        array_splice($sections, 3, 1, [__('privacy.tracking_never'), __('privacy.tracking')]);
    }
@endphp
<x-layout.public :title="__('privacy.heading')" :description="__('privacy.intro')" :canonical="route('privacy')">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 py-8 sm:py-12">
        <header class="mb-6">
            <h1 class="text-2xl sm:text-3xl font-black text-ink">{{ __('privacy.heading') }}</h1>
            <p class="text-sm text-muted mt-1">{{ __('privacy.updated') }}</p>
        </header>

        <x-ui.card>
            <p class="text-ink leading-relaxed">{{ __('privacy.intro') }}</p>
            <div class="mt-6 space-y-6">
                @foreach ($sections as [$title, $body])
                    <section>
                        <h2 class="font-bold text-ink">{{ $title }}</h2>
                        <p class="text-muted leading-relaxed mt-1.5">{{ $body }}</p>
                    </section>
                @endforeach
                <section>
                    <h2 class="font-bold text-ink">{{ __('privacy.contact') }}</h2>
                    <p class="text-muted leading-relaxed mt-1.5">{{ __('privacy.contact_body') }}
                        <a href="mailto:hello@masudalimi.com" class="text-brand font-semibold hover:underline">hello@masudalimi.com</a></p>
                </section>
            </div>
        </x-ui.card>
    </div>
</x-layout.public>
