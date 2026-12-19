@props(['title' => null, 'wide' => false])

<x-layout.base :title="$title" noindex>
    <div class="min-h-screen flex flex-col">
        <header class="p-5 flex items-center justify-between">
            <x-ui.brand :sub="false" />
            <div class="flex items-center gap-2">
                <x-ui.locale-toggle />
                <x-ui.theme-toggle />
            </div>
        </header>

        <main id="main" tabindex="-1" class="flex-1 grid place-items-center px-4 py-8">
            <div class="w-full {{ $wide ? 'max-w-2xl' : 'max-w-md' }} animate-rise">
                {{ $slot }}
            </div>
        </main>

        <footer class="py-6 text-center text-xs text-muted">
            {{ __('ui.copyright', ['year' => date('Y')]) }} · মাসউদ আলিমী
            · <a href="{{ route('privacy') }}" class="hover:text-brand">{{ __('privacy.footer_link') }}</a>
            <x-layout.dev-credit class="mt-2" />
        </footer>
    </div>
    <x-ui.loading-overlay />
</x-layout.base>
