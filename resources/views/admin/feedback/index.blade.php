<x-layout.admin :title="__('feedback.heading')" :heading="__('feedback.heading')">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <p class="text-sm text-muted max-w-2xl">{{ __('feedback.index_hint') }}</p>
        <x-ui.button :href="route('admin.feedback.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('feedback.new') }}</x-ui.button>
    </div>

    @error('status')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror

    @if ($forms->isEmpty())
        <x-ui.card>
            <x-ui.empty :title="__('feedback.empty_title')" icon="checklist">
                {{ __('feedback.empty_body') }}
                <x-slot:action>
                    <x-ui.button :href="route('admin.feedback.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('feedback.new') }}</x-ui.button>
                </x-slot:action>
            </x-ui.empty>
        </x-ui.card>
    @else
        <div class="grid gap-4 md:grid-cols-2">
            @foreach ($forms as $form)
                <x-ui.card class="!p-0 overflow-hidden flex flex-col">
                    <div @class(['h-1.5', 'bg-brand' => $form->effectiveStatus() === 'open', 'bg-amber-400' => $form->effectiveStatus() === 'closed', 'bg-line' => $form->effectiveStatus() === 'draft'])></div>
                    <div class="p-5 flex-1 flex flex-col">
                        <div class="flex items-start justify-between gap-3">
                            <a href="{{ route('admin.feedback.edit', $form) }}" class="tap-title font-bold text-ink hover:text-brand leading-snug">{{ $form->title }}</a>
                            @include('admin.feedback._status', ['form' => $form])
                        </div>
                        <p class="text-xs text-muted mt-1.5 flex flex-wrap gap-x-2 gap-y-1">
                            @if ($form->course)<span>{{ $form->course->title }}</span><span>·</span>@endif
                            <span class="tabular-nums">{{ __('feedback.question_count') }}: {{ bn($form->questions_count) }}</span>
                            @if ($form->is_anonymous)<span>·</span><span>{{ $form->identityOptional() ? __('feedback.identity_short') : __('feedback.anonymous_short') }}</span>@endif
                            @if ($form->audience !== 'all')<span>·</span><span>{{ __('feedback.audience_short_'.$form->audience) }}</span>@endif
                            @if ($form->is_public)<span>·</span><span class="inline-flex items-center gap-0.5 text-brand"><x-ui.icon name="share" class="w-3 h-3" /> {{ __('feedback.public_short') }}</span>@endif
                            @if ($form->closes_at)<span>·</span><span>{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>@endif
                        </p>

                        <div class="mt-4 flex items-end gap-2">
                            <span class="text-3xl font-black text-ink tabular-nums leading-none">{{ bn($form->responses_count) }}</span>
                            <span class="text-sm text-muted pb-0.5">{{ __('feedback.responses') }}</span>
                        </div>

                        <div class="mt-4 pt-4 border-t border-line">
                            @include('admin.feedback._actions', ['form' => $form])
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>

        <div class="mt-6">{{ $forms->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
