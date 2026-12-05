@php
    $canAnswer = $open && $response === null;
    $star = '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/>';
@endphp

<x-layout.student :title="$form->title" :heading="__('feedback.student_heading')">
    <div class="max-w-2xl mx-auto">
        <div class="mb-4">
            <x-ui.button :href="route('student.feedback.index')" variant="ghost" size="sm">
                <x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /> {{ __('feedback.student_heading') }}
            </x-ui.button>
        </div>

        {{-- Header --}}
        <x-ui.card class="!p-0 overflow-hidden mb-4">
            <div class="h-2.5 bg-brand"></div>
            <div class="p-5 sm:p-6">
                <h1 class="text-2xl font-bold text-ink leading-snug">{{ $form->title }}</h1>
                @if ($form->description)<p class="text-sm text-ink/80 mt-2 whitespace-pre-line">{{ $form->description }}</p>@endif
                <div class="mt-4 pt-3 border-t border-line text-xs text-muted flex flex-wrap gap-x-3 gap-y-1">
                    @if ($form->course)<span>{{ __('feedback.course') }}: {{ $form->course->title }}</span>@endif
                    @if ($form->closes_at && $open)<span>{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>@endif
                    @if ($form->is_anonymous)
                        <span class="inline-flex items-center gap-1 text-brand font-semibold"><x-ui.icon name="shield" class="w-3.5 h-3.5" /> {{ $form->identityOptional() ? __('feedback.identity_badge') : __('feedback.anonymous_student') }}</span>
                    @endif
                    @if ($canAnswer)<span class="text-rose-500">* {{ __('feedback.required_legend') }}</span>@endif
                </div>
            </div>
        </x-ui.card>

        @if ($response)
            <x-ui.alert type="success" class="mb-4" :title="__('feedback.thanks_title')">
                {{ __('feedback.you_answered_on', ['date' => dt_label($response->submitted_at)]) }}
            </x-ui.alert>
        @elseif (! $open)
            <x-ui.alert type="warning" class="mb-4">{{ __('feedback.closed_error') }}</x-ui.alert>
        @endif

        @error('form')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
        @if ($errors->any() && ! $errors->has('form'))
            <x-ui.alert type="error" class="mb-4">{{ __('feedback.fix_errors') }}</x-ui.alert>
        @endif

        @if ($canAnswer || $response)
            <form method="POST" action="{{ route('student.feedback.store', $form) }}" class="space-y-4"
                  x-data="{ sending: false }" @submit="sending = true">
                @csrf
                @if ($canAnswer && $form->identityOptional())
                    @php $me = auth()->user(); @endphp
                    @include('feedback._identity', ['form' => $form, 'prefill' => [
                        'name' => $me->display_name, 'roll' => $me->roll, 'guardian' => $me->guardian_display_name,
                        'phone' => $me->phone, 'email' => $me->email,
                    ]])
                @elseif ($response && $form->identityOptional())
                    <x-ui.alert class="mb-1">{{ $response->volunteeredIdentity() ? __('feedback.identity_you_gave', ['name' => $response->respondent_name]) : __('feedback.identity_you_hid') }}</x-ui.alert>
                @endif
                @foreach ($form->questions as $q)
                    @include('feedback._question', ['q' => $q, 'canAnswer' => $canAnswer, 'saved' => $answers->get($q->id)])
                @endforeach

                @if ($canAnswer)
                    <div class="flex items-center justify-between gap-3 pt-2">
                        <p class="text-xs text-muted">{{ __('feedback.once_only') }}</p>
                        <x-ui.button type="submit" size="lg" x-bind:disabled="sending">
                            <x-ui.icon name="send" class="w-4 h-4" /> {{ __('feedback.submit') }}
                        </x-ui.button>
                    </div>
                @endif
            </form>
        @endif
    </div>
</x-layout.student>
