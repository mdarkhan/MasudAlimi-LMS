{{--
    Google-Forms-style builder. The whole question list lives in Alpine state and is posted as
    questions[i][type|body|help_text|is_required|options[]]; the server re-validates everything
    (FeedbackFormRequest). When the form already has responses ($locked) the structure is shown
    read-only and not posted at all.
--}}
@php
    $locked ??= false;
    $types = \App\Models\FeedbackQuestion::TYPES;
    $typeLabels = collect($types)->mapWithKeys(fn ($t) => [$t => __('feedback.type_'.$t)])->all();

    $initial = old('questions');
    if (! is_array($initial)) {
        $initial = ! $form->exists && ! empty($templateQuestions)
            ? $templateQuestions
            : ($form->exists
            ? $form->questions->map(fn ($q) => [
                'type' => $q->type, 'body' => $q->body, 'help_text' => $q->help_text,
                'is_required' => $q->is_required, 'allow_other' => $q->allow_other, 'options' => $q->options->pluck('body')->all(),
            ])->all()
            : [['type' => 'single', 'body' => '', 'help_text' => '', 'is_required' => true, 'allow_other' => false, 'options' => ['', '']]]);
    }
    $initial = array_values(array_map(fn ($q) => [
        'type' => in_array($q['type'] ?? null, $types, true) ? $q['type'] : 'single',
        'body' => (string) ($q['body'] ?? ''),
        'help_text' => (string) ($q['help_text'] ?? ''),
        'is_required' => filter_var($q['is_required'] ?? false, FILTER_VALIDATE_BOOL),
        'allow_other' => filter_var($q['allow_other'] ?? false, FILTER_VALIDATE_BOOL),
        'options' => array_values(array_map('strval', (array) ($q['options'] ?? []))),
    ], $initial));

    $closesAt = old('closes_at', $form->closes_at?->format('Y-m-d\TH:i'));
    $audience = old('audience', $form->audience ?? \App\Models\FeedbackForm::AUDIENCE_ALL);
    $recipientIds = old('recipients', $recipientIds ?? []);
    $audiences = [
        'all' => ['icon' => 'students', 'label' => __('feedback.audience_all'), 'hint' => __('feedback.audience_all_hint')],
        'course' => ['icon' => 'courses', 'label' => __('feedback.audience_course'), 'hint' => __('feedback.audience_course_hint')],
        'selected' => ['icon' => 'checklist', 'label' => __('feedback.audience_selected'), 'hint' => __('feedback.audience_selected_hint')],
    ];
    $questionErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'questions'))->flatten()->unique();
@endphp

<form method="POST" action="{{ $action }}" class="space-y-5 pb-24"
      x-data="feedbackBuilder(@js($initial), @js($typeLabels))">
    @csrf
    @if ($method !== 'POST') @method($method) @endif

    {{-- Title card --}}
    <x-ui.card class="!p-0 overflow-hidden">
        <div class="h-2 bg-brand"></div>
        <div class="p-5 sm:p-6 space-y-3">
            <x-ui.field name="title" :required="true">
                <input name="title" id="title" value="{{ old('title', $form->title) }}" required maxlength="200"
                       placeholder="{{ __('feedback.title_placeholder') }}"
                       class="w-full bg-transparent text-2xl font-bold text-ink placeholder-muted/60 border-0 border-b-2 border-line focus:border-brand outline-none py-2 transition-colors" />
            </x-ui.field>
            <x-ui.field name="description">
                <textarea name="description" id="description" rows="2" maxlength="3000"
                          placeholder="{{ __('feedback.description_placeholder') }}"
                          class="w-full bg-transparent text-sm text-ink placeholder-muted/70 border-0 border-b border-line focus:border-brand outline-none py-2 resize-y transition-colors">{{ old('description', $form->description) }}</textarea>
            </x-ui.field>
        </div>
    </x-ui.card>

    {{-- Who receives it --}}
    <x-ui.card>
      <div x-data="{ audience: @js($audience) }">
        <h2 class="font-bold text-ink mb-1">{{ __('feedback.audience') }}</h2>
        <p class="text-xs text-muted mb-4">{{ __('feedback.audience_hint') }}</p>

        <div class="grid sm:grid-cols-3 gap-3" role="radiogroup">
            @foreach ($audiences as $value => $a)
                <label class="relative flex flex-col gap-1 rounded-xl border-2 p-3.5 cursor-pointer transition-colors"
                       :class="audience === @js($value) ? 'border-brand bg-brand-tint/40' : 'border-line hover:border-brand/40'">
                    <input type="radio" name="audience" value="{{ $value }}" x-model="audience" class="sr-only">
                    <span class="flex items-center gap-2 font-semibold text-ink">
                        <x-ui.icon :name="$a['icon']" class="w-4 h-4 text-brand" /> {{ $a['label'] }}
                    </span>
                    <span class="text-xs text-muted">{{ $a['hint'] }}</span>
                    <span x-show="audience === @js($value)" class="absolute top-2.5 end-2.5 grid place-items-center w-5 h-5 rounded-full bg-brand text-brand-ink"><x-ui.icon name="check" class="w-3 h-3" /></span>
                </label>
            @endforeach
        </div>
        @error('audience')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror

        {{-- Course: the audience course, or just "what it is about" --}}
        <div class="mt-4 grid sm:grid-cols-2 gap-4">
            <x-ui.field name="course_id">
                <label for="course_id" class="block text-sm font-semibold text-ink mb-1.5">
                    <span x-show="audience === 'course'">{{ __('feedback.audience_course_pick') }} <span class="text-rose-500">*</span></span>
                    <span x-show="audience !== 'course'">{{ __('feedback.course') }}</span>
                </label>
                <x-ui.select name="course_id" x-bind:required="audience === 'course'">
                    <option value="">{{ __('feedback.course_none') }}</option>
                    @foreach ($courses as $c)
                        <option value="{{ $c->id }}" @selected((string) old('course_id', $form->course_id) === (string) $c->id)>
                            {{ $c->title }} — {{ __('feedback.enrolled_n', ['n' => bn($c->students_count)]) }}
                        </option>
                    @endforeach
                </x-ui.select>
                <p class="text-xs text-muted" x-show="audience === 'course'">
                    {{ __('feedback.audience_course_note') }}
                    <a href="{{ route('admin.courses.index') }}" target="_blank" class="text-brand font-semibold hover:underline">{{ __('feedback.manage_enrolment') }}</a>
                </p>
                <p class="text-xs text-muted" x-show="audience !== 'course'">{{ __('feedback.course_hint') }}</p>
            </x-ui.field>
            <x-ui.field :label="__('feedback.closes_at')" name="closes_at" :hint="__('feedback.closes_at_hint')">
                <x-ui.input type="datetime-local" name="closes_at" :value="$closesAt" />
            </x-ui.field>
        </div>

        <div x-show="audience === 'selected'" x-cloak class="mt-4">
            <p class="text-sm font-semibold text-ink mb-2">{{ __('feedback.audience_selected_pick') }} <span class="text-rose-500">*</span></p>
            <x-ui.student-picker name="recipients" :students="$students" :selected="$recipientIds" />
            @error('recipients')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror
        </div>
      </div>
    </x-ui.card>

    {{-- Settings --}}
    <x-ui.card>
        <h2 class="font-bold text-ink mb-4">{{ __('feedback.settings') }}</h2>
        <div class="space-y-3">
            <label @class(['flex items-start gap-3 rounded-xl border border-line p-3', 'cursor-pointer hover:bg-ink/5' => ! $locked, 'opacity-70' => $locked])>
                <input type="checkbox" name="is_anonymous" value="1" class="mt-1 w-4 h-4 accent-[var(--color-brand)]"
                       @checked(old('is_anonymous', $form->is_anonymous)) @disabled($locked)>
                @if ($locked && $form->is_anonymous)<input type="hidden" name="is_anonymous" value="1">@endif
                <span>
                    <span class="block text-sm font-semibold text-ink">{{ __('feedback.anonymous') }}</span>
                    <span class="block text-xs text-muted mt-0.5">{{ $locked ? __('feedback.anonymous_locked') : __('feedback.anonymous_hint') }}</span>
                </span>
            </label>
            <label class="flex items-start gap-3 rounded-xl border border-line p-3 cursor-pointer hover:bg-ink/5">
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" value="1" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked(old('is_public', $form->is_public))>
                <span>
                    <span class="block text-sm font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="share" class="w-4 h-4 text-brand" /> {{ __('feedback.public_toggle') }}</span>
                    <span class="block text-xs text-muted mt-0.5">{{ __('feedback.public_toggle_hint') }}</span>
                </span>
            </label>
        </div>
    </x-ui.card>

    @if ($questionErrors->isNotEmpty())
        <x-ui.alert type="error">
            <ul class="list-disc ps-5 space-y-0.5">@foreach ($questionErrors as $msg)<li>{{ $msg }}</li>@endforeach</ul>
        </x-ui.alert>
    @endif

    @if ($locked)
        {{-- Read-only structure --}}
        <x-ui.alert>{{ __('feedback.locked_notice') }}</x-ui.alert>
        @foreach ($form->questions as $i => $q)
            <x-ui.card>
                <p class="text-xs text-muted mb-1">{{ bn($i + 1) }} · {{ __('feedback.type_'.$q->type) }}@if ($q->is_required) · <span class="text-rose-500">{{ __('feedback.required') }}</span>@endif</p>
                <p class="font-semibold text-ink whitespace-pre-line">{{ $q->body }}</p>
                @if ($q->help_text)<p class="text-xs text-muted mt-1">{{ $q->help_text }}</p>@endif
                @if ($q->hasOptions())
                    <ul class="mt-3 space-y-1.5 text-sm text-ink">
                        @foreach ($q->options as $o)
                            <li class="flex items-center gap-2"><span class="w-4 h-4 border-2 border-line {{ $q->type === 'multiple' ? 'rounded' : 'rounded-full' }}"></span>{{ $o->body }}</li>
                        @endforeach
                        @if ($q->acceptsOther())
                            <li class="flex items-center gap-2 text-muted"><span class="w-4 h-4 border-2 border-line {{ $q->type === 'multiple' ? 'rounded' : 'rounded-full' }}"></span>{{ __('feedback.other') }}: ____</li>
                        @endif
                    </ul>
                @elseif ($q->type === 'scale')
                    <p class="mt-2 text-sm text-muted">{{ __('feedback.preview_scale') }}</p>
                @endif
            </x-ui.card>
        @endforeach
    @else
        {{-- Editable question cards --}}
        <template x-for="(q, i) in questions" :key="q.uid">
            <div class="bg-card border border-line rounded-[--radius-card] shadow-[--shadow-soft] overflow-hidden transition-shadow focus-within:shadow-md focus-within:border-brand/50">
                <div class="flex">
                    <div class="w-1.5 shrink-0 bg-transparent transition-colors" :class="active === q.uid ? 'bg-brand' : ''"></div>
                    <div class="flex-1 p-4 sm:p-5 space-y-3" @focusin="active = q.uid">
                        <div class="flex flex-col sm:flex-row gap-3">
                            <div class="flex-1">
                                <label class="sr-only" :for="'q-body-' + q.uid">{{ __('feedback.question') }}</label>
                                <textarea :id="'q-body-' + q.uid" :name="`questions[${i}][body]`" x-model="q.body" rows="1" maxlength="2000" required
                                          x-init="$nextTick(() => autosize($el))" @input="autosize($el)"
                                          :placeholder="`{{ __('feedback.question') }} ${toBn(i + 1)}`"
                                          class="w-full bg-surface-raised rounded-xl border border-line focus:border-brand focus:ring-4 focus:ring-brand/15 outline-none px-4 py-3 text-base font-semibold text-ink placeholder-muted/70 resize-none overflow-hidden"></textarea>
                            </div>
                            <div class="sm:w-56 shrink-0">
                                <label class="sr-only" :for="'q-type-' + q.uid">{{ __('feedback.type') }}</label>
                                <select :id="'q-type-' + q.uid" :name="`questions[${i}][type]`" x-model="q.type" @change="typeChanged(q)"
                                        class="w-full rounded-xl bg-surface-raised text-ink border border-line focus:border-brand focus:ring-4 focus:ring-brand/15 px-4 py-3 text-sm outline-none">
                                    <template x-for="(label, value) in typeLabels" :key="value">
                                        <option :value="value" x-text="label" :selected="value === q.type"></option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <input type="text" :name="`questions[${i}][help_text]`" x-model="q.help_text" maxlength="500"
                               placeholder="{{ __('feedback.help_placeholder') }}"
                               class="w-full bg-transparent border-0 border-b border-line focus:border-brand outline-none py-1.5 text-sm text-muted placeholder-muted/60">

                        {{-- Choices --}}
                        <template x-if="['single', 'multiple', 'dropdown'].includes(q.type)">
                            <div class="space-y-2">
                                <template x-for="(opt, j) in q.options" :key="j">
                                    <div class="flex items-center gap-3 group">
                                        <span x-show="q.type !== 'dropdown'" class="w-4 h-4 shrink-0 border-2 border-muted/50" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                        <span x-show="q.type === 'dropdown'" class="w-4 shrink-0 text-sm text-muted tabular-nums text-end" x-text="toBn(j + 1) + '.'"></span>
                                        <input type="text" :name="`questions[${i}][options][]`" x-model="q.options[j]" maxlength="500"
                                               :placeholder="`{{ __('feedback.option') }} ${toBn(j + 1)}`"
                                               @keydown.enter.prevent="addOption(q, j)"
                                               :data-opt="q.uid + '-' + j"
                                               class="flex-1 bg-transparent border-0 border-b border-transparent hover:border-line focus:border-brand outline-none py-1.5 text-sm text-ink placeholder-muted/60">
                                        <button type="button" @click="removeOption(q, j)" x-show="q.options.length > 2"
                                                class="p-1.5 rounded-lg text-muted hover:text-rose-600 hover:bg-rose-500/10" title="{{ __('feedback.remove_option') }}">
                                            <x-ui.icon name="close" class="w-4 h-4" />
                                        </button>
                                    </div>
                                </template>
                                {{-- "Other: ____" row (radio / checkbox questions only) --}}
                                <div x-show="q.allow_other && q.type !== 'dropdown'" class="flex items-center gap-3">
                                    <span class="w-4 h-4 shrink-0 border-2 border-muted/50" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                    <span class="flex-1 text-sm text-muted border-b border-dashed border-line py-1.5">{{ __('feedback.other') }}: ____</span>
                                    <button type="button" @click="q.allow_other = false" class="p-1.5 rounded-lg text-muted hover:text-rose-600 hover:bg-rose-500/10" title="{{ __('feedback.remove_option') }}">
                                        <x-ui.icon name="close" class="w-4 h-4" />
                                    </button>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-1 text-sm py-1.5">
                                    <button type="button" @click="addOption(q)" class="flex items-center gap-3 text-brand font-semibold hover:underline">
                                        <span x-show="q.type !== 'dropdown'" class="w-4 h-4 shrink-0 border-2 border-dashed border-muted/40" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                        {{ __('feedback.add_option') }}
                                    </button>
                                    <template x-if="q.type !== 'dropdown' && !q.allow_other">
                                        <span class="text-muted">{{ __('feedback.or') }}
                                            <button type="button" @click="q.allow_other = true" class="text-brand font-semibold hover:underline">{{ __('feedback.add_other') }}</button>
                                        </span>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <input type="hidden" :name="`questions[${i}][allow_other]`" :value="q.allow_other && q.type !== 'dropdown' ? 1 : 0">

                        <template x-if="q.type === 'yes_no'">
                            <div class="space-y-2">
                                @foreach (\App\Models\FeedbackQuestion::YES_NO_OPTIONS as $yn)
                                    <div class="flex items-center gap-3 text-sm text-ink"><span class="w-4 h-4 shrink-0 rounded-full border-2 border-muted/50"></span>{{ $yn }}</div>
                                @endforeach
                                <p class="text-xs text-muted">{{ __('feedback.yes_no_fixed') }}</p>
                            </div>
                        </template>
                        <template x-if="q.type === 'scale'">
                            <div>
                                <div class="flex gap-1">
                                    @for ($n = 1; $n <= 10; $n++)
                                        <span class="flex-1 max-w-10 aspect-square grid place-items-center rounded-lg border border-line text-xs text-muted tabular-nums">{{ bn($n) }}</span>
                                    @endfor
                                </div>
                                <p class="text-xs text-muted mt-1.5">{{ __('feedback.preview_scale') }}</p>
                            </div>
                        </template>

                        {{-- Previews for the other types --}}
                        <template x-if="q.type === 'short_text'">
                            <p class="text-sm text-muted/70 border-b border-dashed border-line py-2 sm:w-2/3">{{ __('feedback.preview_short') }}</p>
                        </template>
                        <template x-if="q.type === 'paragraph'">
                            <p class="text-sm text-muted/70 border-b border-dashed border-line py-2">{{ __('feedback.preview_paragraph') }}</p>
                        </template>
                        <template x-if="q.type === 'rating'">
                            <div class="flex items-center gap-1 text-amber-400" aria-hidden="true">
                                @for ($s = 1; $s <= 5; $s++)
                                    <svg class="w-7 h-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linejoin="round" d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9L12 3Z"/></svg>
                                @endfor
                                <span class="ms-2 text-xs text-muted">{{ __('feedback.preview_rating') }}</span>
                            </div>
                        </template>

                        {{-- Footer --}}
                        <div class="flex flex-wrap items-center justify-end gap-1 pt-3 border-t border-line">
                            <button type="button" @click="move(i, -1)" :disabled="i === 0" class="p-2 rounded-lg text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('feedback.move_up') }}">
                                <x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" />
                            </button>
                            <button type="button" @click="move(i, 1)" :disabled="i === questions.length - 1" class="p-2 rounded-lg text-muted hover:text-ink hover:bg-ink/5 disabled:opacity-30" title="{{ __('feedback.move_down') }}">
                                <x-ui.icon name="chevron" class="w-4 h-4 rotate-90" />
                            </button>
                            <button type="button" @click="duplicate(i)" class="p-2 rounded-lg text-muted hover:text-ink hover:bg-ink/5" title="{{ __('feedback.duplicate_question') }}">
                                <x-ui.icon name="document" class="w-4 h-4" />
                            </button>
                            <button type="button" @click="remove(i)" :disabled="questions.length === 1" class="p-2 rounded-lg text-muted hover:text-rose-600 hover:bg-rose-500/10 disabled:opacity-30" title="{{ __('feedback.delete_question') }}">
                                <x-ui.icon name="trash" class="w-4 h-4" />
                            </button>
                            <span class="w-px h-6 bg-line mx-2"></span>
                            <input type="hidden" :name="`questions[${i}][is_required]`" :value="q.is_required ? 1 : 0">
                            <label class="flex items-center gap-2 text-sm text-ink cursor-pointer select-none">
                                {{ __('feedback.required') }}
                                <button type="button" role="switch" :aria-checked="q.is_required" @click="q.is_required = !q.is_required"
                                        class="relative w-10 h-6 rounded-full transition-colors" :class="q.is_required ? 'bg-brand' : 'bg-line'">
                                    <span class="absolute top-0.5 start-0.5 w-5 h-5 rounded-full bg-white shadow transition-transform" :class="q.is_required ? 'translate-x-4 rtl:-translate-x-4' : ''"></span>
                                </button>
                            </label>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <button type="button" @click="add()"
                class="w-full flex items-center justify-center gap-2 rounded-[--radius-card] border-2 border-dashed border-line hover:border-brand hover:bg-brand-tint/40 text-brand font-semibold py-4 transition-colors">
            <x-ui.icon name="plus" class="w-5 h-5" /> {{ __('feedback.add_question') }}
        </button>
    @endif

    {{-- Sticky save bar --}}
    <div class="fixed bottom-0 inset-x-0 z-30 lg:static lg:z-auto bg-card/95 backdrop-blur lg:bg-transparent border-t border-line lg:border-0 px-4 py-3 lg:p-0 mb-16 lg:mb-0">
        <div class="flex items-center justify-end gap-3 max-w-5xl mx-auto">
            @unless ($locked)<span class="text-xs text-muted me-auto" x-text="`{{ __('feedback.question_count') }}: ${toBn(questions.length)}`"></span>@endunless
            <x-ui.button :href="route('admin.feedback.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
            <x-ui.button type="submit"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('feedback.save') }}</x-ui.button>
        </div>
    </div>
</form>

@once
    <script>
        function feedbackBuilder(initial, typeLabels) {
            let seq = 0;
            const withUid = (q) => ({ allow_other: false, ...q, options: [...(q.options || [])], uid: ++seq });
            const bnDigits = '০১২৩৪৫৬৭৮৯';
            const isBn = document.documentElement.lang !== 'en';

            return {
                questions: initial.map(withUid),
                typeLabels,
                active: null,
                toBn(n) { return isBn ? String(n).replace(/\d/g, d => bnDigits[d]) : String(n); },
                autosize(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
                add() {
                    const q = withUid({ type: 'single', body: '', help_text: '', is_required: true, allow_other: false, options: ['', ''] });
                    this.questions.push(q);
                    this.active = q.uid;
                    this.$nextTick(() => document.getElementById('q-body-' + q.uid)?.focus());
                },
                duplicate(i) {
                    const q = withUid(JSON.parse(JSON.stringify(this.questions[i])));
                    this.questions.splice(i + 1, 0, q);
                    this.active = q.uid;
                },
                remove(i) {
                    if (this.questions.length > 1) this.questions.splice(i, 1);
                },
                move(i, dir) {
                    const j = i + dir;
                    if (j < 0 || j >= this.questions.length) return;
                    const [q] = this.questions.splice(i, 1);
                    this.questions.splice(j, 0, q);
                },
                typeChanged(q) {
                    if (['single', 'multiple', 'dropdown'].includes(q.type)) {
                        while (q.options.length < 2) q.options.push('');
                    }
                    if (!['single', 'multiple'].includes(q.type)) q.allow_other = false;
                },
                addOption(q, after = null) {
                    const at = after === null ? q.options.length : after + 1;
                    q.options.splice(at, 0, '');
                    // x-for renders the new row after this tick; wait a frame so the input exists.
                    this.$nextTick(() => requestAnimationFrame(() => document.querySelector(`[data-opt="${q.uid}-${at}"]`)?.focus()));
                },
                removeOption(q, j) {
                    if (q.options.length > 2) q.options.splice(j, 1);
                },
            };
        }
    </script>
@endonce
