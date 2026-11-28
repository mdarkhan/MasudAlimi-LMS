<x-layout.admin :title="__('feedback.create_heading')" :heading="__('feedback.create_heading')">
    <div class="max-w-3xl mx-auto">
        <div class="mb-4">
            <x-ui.button :href="route('admin.feedback.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.heading') }}
            </x-ui.button>
        </div>
        <p class="text-sm text-muted mb-5">{{ __('feedback.create_hint') }}</p>

        @include('admin.feedback._builder', ['action' => route('admin.feedback.store'), 'method' => 'POST', 'locked' => false])
    </div>
</x-layout.admin>
