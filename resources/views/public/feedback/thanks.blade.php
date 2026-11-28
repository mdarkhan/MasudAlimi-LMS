<x-layout.guest :title="__('feedback.thanks_title')">
    <x-ui.card class="text-center">
        <div class="mx-auto grid place-items-center w-16 h-16 rounded-full bg-brand-tint text-brand mb-4">
            <x-ui.icon name="check" class="w-8 h-8" />
        </div>
        <h1 class="text-2xl font-bold text-ink">{{ __('feedback.thanks_title') }}</h1>
        <p class="text-sm text-muted mt-2">{{ __('feedback.public_thanks', ['title' => $form->title]) }}</p>
        <div class="mt-6">
            <x-ui.button :href="route('home')" variant="secondary">{{ __('feedback.public_visit_site') }}</x-ui.button>
        </div>
    </x-ui.card>
</x-layout.guest>
