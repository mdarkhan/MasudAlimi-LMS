<x-layout.student :title="__('feedback.student_heading')" :heading="__('feedback.student_heading')">
    <p class="text-sm text-muted mb-5">{{ __('feedback.student_hint') }}</p>

    @if ($pending->isEmpty() && $rest->isEmpty())
        <x-ui.card><x-ui.empty :title="__('feedback.student_empty')" icon="checklist" /></x-ui.card>
    @endif

    @if ($pending->isNotEmpty())
        <h2 class="font-bold text-ink mb-3 flex items-center gap-2">
            {{ __('feedback.waiting_for_you') }}
            <span class="min-w-5 px-1.5 py-0.5 rounded-full bg-brand text-brand-ink text-xs font-bold text-center tabular-nums">{{ bn($pending->count()) }}</span>
        </h2>
        <div class="grid gap-4 md:grid-cols-2 mb-8">
            @foreach ($pending as $form)
                <a href="{{ route('student.feedback.show', $form) }}"
                   class="group block bg-card border border-line rounded-[--radius-card] shadow-[--shadow-soft] overflow-hidden hover:border-brand/60 hover:shadow-md transition">
                    <div class="h-1.5 bg-brand"></div>
                    <div class="p-5">
                        <p class="font-bold text-ink group-hover:text-brand leading-snug">{{ $form->title }}</p>
                        @if ($form->description)<p class="text-sm text-muted mt-1 line-clamp-2">{{ $form->description }}</p>@endif
                        <p class="text-xs text-muted mt-3 flex flex-wrap gap-x-2">
                            @if ($form->course)<span>{{ $form->course->title }}</span><span>·</span>@endif
                            <span class="tabular-nums">{{ __('feedback.question_count') }}: {{ bn($form->questions_count) }}</span>
                            @if ($form->closes_at)<span>·</span><span>{{ __('feedback.closes_on', ['date' => dt_label($form->closes_at)]) }}</span>@endif
                        </p>
                        <span class="mt-4 inline-flex items-center gap-1.5 text-sm font-semibold text-brand">
                            {{ __('feedback.fill_now') }} <x-ui.icon name="chevron" class="w-4 h-4 transition-transform group-hover:translate-x-0.5" />
                        </span>
                    </div>
                </a>
            @endforeach
        </div>
    @endif

    @if ($rest->isNotEmpty())
        <h2 class="font-bold text-ink mb-3">{{ __('feedback.earlier') }}</h2>
        <x-ui.card :padded="false" class="divide-y divide-line">
            @foreach ($rest as $form)
                @php $answered = $form->responses->isNotEmpty(); @endphp
                <a href="{{ route('student.feedback.show', $form) }}" class="flex items-center gap-3 px-5 py-4 hover:bg-ink/5">
                    <div class="flex-1 min-w-0">
                        <p class="font-semibold text-ink truncate">{{ $form->title }}</p>
                        <p class="text-xs text-muted mt-0.5">
                            @if ($answered)
                                {{ __('feedback.you_answered_on', ['date' => dt_label($form->responses->first()->submitted_at)]) }}
                            @else
                                {{ __('feedback.closed_unanswered') }}
                            @endif
                        </p>
                    </div>
                    @if ($answered)
                        <x-ui.badge color="success"><x-ui.icon name="check" class="w-3.5 h-3.5" /> {{ __('feedback.submitted') }}</x-ui.badge>
                    @else
                        <x-ui.badge>{{ __('feedback.status_closed') }}</x-ui.badge>
                    @endif
                </a>
            @endforeach
        </x-ui.card>
    @endif
</x-layout.student>
