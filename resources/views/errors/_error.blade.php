{{-- Someone signed in goes back to their own dashboard, everyone else to the homepage. On a server error (5xx) only an
     account already loaded is used: asking the database again could break this page too. --}}
@php($viewer = $code >= 500 ? (auth()->hasUser() ? auth()->user() : null) : auth()->user())
<x-layout.base :title="$title" :noindex="true">
    <div class="min-h-screen grid place-items-center px-4 text-center bg-surface text-ink">
        <div class="max-w-md">
            <p class="text-6xl sm:text-7xl font-black text-brand tabular-nums">{{ bn($code) }}</p>
            <h1 class="mt-3 text-xl font-bold text-ink">{{ $title }}</h1>
            <p class="mt-2 text-muted leading-relaxed">{{ $message }}</p>
            <div class="mt-6">
                @if ($viewer)
                    <x-ui.button :href="$viewer->isAdmin() ? route('admin.dashboard') : route('student.dashboard')"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('errors.dashboard') }}</x-ui.button>
                @else
                    <x-ui.button :href="url('/')"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('errors.home') }}</x-ui.button>
                @endif
            </div>
        </div>
    </div>
</x-layout.base>
