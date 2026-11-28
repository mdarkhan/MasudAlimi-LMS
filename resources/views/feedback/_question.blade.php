{{--
    One question of a feedback form, shared by the student page and the public link page.
    Expects: $q (with options), $canAnswer, $saved (FeedbackAnswer|null, read-only view), $star (svg path).
--}}
@php
    $star ??= '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/>';
    $field = 'answers.'.$q->id;
    $name = 'answers['.$q->id.']';
    $saved ??= null;
    $hasError = $errors->has($field);
@endphp
<div id="q{{ $q->id }}" @class([
    'bg-card border rounded-[--radius-card] shadow-[--shadow-soft] p-5 sm:p-6 transition-colors',
    'border-rose-400 ring-4 ring-rose-500/10' => $hasError,
    'border-line focus-within:border-brand/60' => ! $hasError,
])>
    <p class="font-semibold text-ink whitespace-pre-line">
        {{ $q->body }}@if ($q->is_required && $canAnswer) <span class="text-rose-500">*</span>@endif
    </p>
    @if ($q->help_text)<p class="text-xs text-muted mt-1">{{ $q->help_text }}</p>@endif

    <div class="mt-4">
        @if ($q->type === 'short_text')
            @if ($canAnswer)
                <input type="text" name="{{ $name }}" value="{{ old($field) }}" maxlength="{{ \App\Models\FeedbackQuestion::SHORT_TEXT_MAX }}"
                       placeholder="{{ __('feedback.your_answer') }}" @if ($q->is_required) required @endif
                       class="w-full sm:w-2/3 bg-transparent border-0 border-b-2 border-line focus:border-brand outline-none py-2 text-ink placeholder-muted/60 transition-colors">
            @else
                <p class="text-ink whitespace-pre-line">{{ $saved?->text_value ?? '—' }}</p>
            @endif
        @elseif ($q->type === 'paragraph')
            @if ($canAnswer)
                <textarea name="{{ $name }}" rows="3" maxlength="{{ \App\Models\FeedbackQuestion::PARAGRAPH_MAX }}"
                          placeholder="{{ __('feedback.your_answer') }}" @if ($q->is_required) required @endif
                          class="w-full bg-surface-raised rounded-xl border border-line focus:border-brand focus:ring-4 focus:ring-brand/15 outline-none px-4 py-3 text-ink placeholder-muted/60 resize-y">{{ old($field) }}</textarea>
            @else
                <p class="text-ink whitespace-pre-line break-words">{{ $saved?->text_value ?? '—' }}</p>
            @endif
        @elseif ($q->type === 'rating')
            @php $current = (int) ($canAnswer ? old($field, 0) : ($saved?->rating_value ?? 0)); @endphp
            <div x-data="{ v: {{ $current }}, h: 0 }" class="flex items-center gap-1" role="radiogroup" aria-label="{{ $q->body }}">
                @for ($s = 1; $s <= 5; $s++)
                    <label class="cursor-pointer p-0.5 {{ $canAnswer ? '' : 'pointer-events-none' }}" @mouseenter="h = {{ $s }}" @mouseleave="h = 0">
                        <input type="radio" name="{{ $name }}" value="{{ $s }}" class="sr-only" x-model.number="v" @if (! $canAnswer) disabled @endif @if ($q->is_required && $canAnswer && $s === 1) required @endif>
                        <svg class="w-9 h-9 sm:w-10 sm:h-10 transition-transform hover:scale-110" :class="(h || v) >= {{ $s }} ? 'star-gloss' : 'text-line'" viewBox="0 0 24 24" fill="currentColor">{!! $star !!}</svg>
                        <span class="sr-only">{{ $s }}</span>
                    </label>
                @endfor
                <span class="ms-2 text-sm text-muted tabular-nums" x-show="v > 0" x-text="['', @js(__('feedback.rating_1')), @js(__('feedback.rating_2')), @js(__('feedback.rating_3')), @js(__('feedback.rating_4')), @js(__('feedback.rating_5'))][h || v]"></span>
            </div>
        @elseif ($q->type === 'scale')
            @php $current = (int) ($canAnswer ? old($field, 0) : ($saved?->rating_value ?? 0)); @endphp
            <div x-data="{ v: {{ $current }} }" role="radiogroup" aria-label="{{ $q->body }}">
                <div class="grid grid-cols-5 sm:grid-cols-10 gap-1.5">
                    @for ($n = 1; $n <= 10; $n++)
                        <label class="{{ $canAnswer ? 'cursor-pointer' : 'pointer-events-none' }}">
                            <input type="radio" name="{{ $name }}" value="{{ $n }}" class="sr-only peer" x-model.number="v" @if (! $canAnswer) disabled @endif @if ($q->is_required && $canAnswer && $n === 1) required @endif>
                            <span class="grid place-items-center h-11 rounded-xl border text-sm font-bold tabular-nums transition-colors peer-focus-visible:ring-4 peer-focus-visible:ring-brand/20"
                                  :class="v === {{ $n }} ? 'bg-brand border-brand text-brand-ink' : 'border-line text-ink {{ $canAnswer ? 'hover:border-brand hover:bg-brand-tint/50' : 'opacity-50' }}'">{{ bn($n) }}</span>
                        </label>
                    @endfor
                </div>
                <div class="flex justify-between text-[11px] text-muted mt-1.5"><span>{{ __('feedback.scale_low') }}</span><span>{{ __('feedback.scale_high') }}</span></div>
            </div>
        @elseif ($q->type === 'dropdown')
            @php $picked = $canAnswer ? (string) old($field, '') : (string) ($saved?->options->first()?->id ?? ''); @endphp
            @if ($canAnswer)
                <select name="{{ $name }}" @if ($q->is_required) required @endif
                        class="w-full sm:w-2/3 rounded-xl bg-surface-raised text-ink border border-line focus:border-brand focus:ring-4 focus:ring-brand/15 px-4 py-3 outline-none">
                    <option value="">{{ __('feedback.choose') }}</option>
                    @foreach ($q->options as $o)
                        <option value="{{ $o->id }}" @selected($picked === (string) $o->id)>{{ $o->body }}</option>
                    @endforeach
                </select>
            @else
                <p class="text-ink font-semibold">{{ $saved?->options->first()?->body ?? '—' }}</p>
            @endif
        @else
            @php
                $isSingle = $q->isSingleChoice();
                $oldPicked = (array) old($field, []);
                $picked = $canAnswer
                    ? array_map('intval', array_filter($oldPicked, fn ($v) => $v !== 'other'))
                    : ($saved?->options->modelKeys() ?? []);
                $otherPicked = $canAnswer ? in_array('other', $oldPicked, true) : filled($saved?->text_value);
                $otherText = $canAnswer ? old('other.'.$q->id, '') : ($saved?->text_value ?? '');
                $inputName = $isSingle ? $name : $name.'[]';
                $optionClass = fn (bool $isPicked) => implode(' ', array_filter([
                    'flex items-center gap-3 rounded-xl px-3 py-2.5 transition-colors',
                    $canAnswer ? 'cursor-pointer hover:bg-ink/5 has-[:checked]:bg-brand-tint/60' : null,
                    ! $canAnswer && $isPicked ? 'bg-brand-tint/60 font-semibold' : null,
                    ! $canAnswer && ! $isPicked ? 'opacity-60' : null,
                ]));
            @endphp
            <div class="space-y-1" @if ($q->acceptsOther()) x-data="{ other: {{ $otherPicked ? 'true' : 'false' }} }" @endif>
                @foreach ($q->options as $o)
                    @php $isPicked = in_array($o->id, $picked, true); @endphp
                    <label class="{{ $optionClass($isPicked) }}">
                        <input type="{{ $isSingle ? 'radio' : 'checkbox' }}" name="{{ $inputName }}" value="{{ $o->id }}"
                               class="w-5 h-5 shrink-0 accent-[var(--color-brand)]"
                               @checked($isPicked) @disabled(! $canAnswer)
                               @if ($isSingle && $q->acceptsOther()) @change="other = false" @endif
                               @if ($isSingle && $q->is_required && $canAnswer) required @endif>
                        <span class="text-ink">{{ $o->body }}</span>
                    </label>
                @endforeach

                @if ($q->acceptsOther() && ($canAnswer || $otherPicked))
                    <label class="{{ $optionClass($otherPicked) }}">
                        <input type="{{ $isSingle ? 'radio' : 'checkbox' }}" name="{{ $inputName }}" value="other"
                               class="w-5 h-5 shrink-0 accent-[var(--color-brand)]" x-ref="otherBox"
                               @checked($otherPicked) @disabled(! $canAnswer)
                               @change="other = $event.target.checked; if (other) $nextTick(() => $refs.otherText.focus())">
                        <span class="text-ink shrink-0">{{ __('feedback.other') }}:</span>
                        @if ($canAnswer)
                            <input type="text" name="other[{{ $q->id }}]" value="{{ $otherText }}" maxlength="{{ \App\Models\FeedbackQuestion::OTHER_MAX }}"
                                   x-ref="otherText" :required="other"
                                   @input="if ($event.target.value.trim() !== '' && !$refs.otherBox.checked) { $refs.otherBox.checked = true; other = true; }"
                                   class="flex-1 min-w-0 bg-transparent border-0 border-b border-line focus:border-brand outline-none py-1 text-ink">
                        @else
                            <span class="text-ink break-words">{{ $otherText }}</span>
                        @endif
                    </label>
                @endif
            </div>
            @if (! $isSingle && $canAnswer)<p class="text-xs text-muted mt-2">{{ __('feedback.pick_any') }}</p>@endif
        @endif
    </div>

    @error($field)
        <p class="mt-3 text-sm font-medium text-rose-600 dark:text-rose-400 flex items-center gap-1.5">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M12 8v4m0 4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0z"/></svg>{{ $message }}
        </p>
    @enderror
</div>
