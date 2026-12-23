{{--
    Google-Forms-style builder. The whole question list lives in Alpine state and is posted as
    questions[i][id|type|body|help_text|is_required|allow_other|options[j][id|body]]; the server re-validates
    everything (FeedbackFormRequest) and updates rows in place by id (FeedbackFormService::syncQuestions).

    Once the form has responses ($locked) it stays editable, but every question/option shows how many answers it
    holds: editing answered text warns "fix spelling, don't change the meaning", deleting answered rows asks for
    confirmation with the count, and an answered question's type is frozen (except single → multiple).
--}}
@php
    $locked ??= false;
    $counts ??= ['questions' => [], 'options' => [], 'other' => []];
    $types = \App\Models\FeedbackQuestion::TYPES;
    $typeLabels = collect($types)->mapWithKeys(fn ($t) => [$t => __('feedback.type_'.$t)])->all();

    $initial = old('questions');
    if (! is_array($initial)) {
        $initial = ! $form->exists && ! empty($templateQuestions)
            ? $templateQuestions
            : ($form->exists
            ? $form->questions->map(fn ($q) => [
                'id' => $q->id, 'type' => $q->type, 'body' => $q->body, 'help_text' => $q->help_text,
                'is_required' => $q->is_required, 'allow_other' => $q->allow_other,
                'options' => $q->options->map(fn ($o) => ['id' => $o->id, 'body' => $o->body])->all(),
            ])->all()
            : [['type' => 'single', 'body' => '', 'help_text' => '', 'is_required' => true, 'allow_other' => false, 'options' => ['', '']]]);
    }
    // Saved rows carry their original text/type and answer counts, so the builder can warn about edits.
    $saved = $form->exists ? $form->questions->keyBy('id') : collect();
    $initial = array_values(array_map(function ($q) use ($types, $saved, $counts) {
        $id = filled($q['id'] ?? null) && $saved->has((int) $q['id']) ? (int) $q['id'] : null;
        $orig = $id ? $saved->get($id) : null;
        $origOptions = $orig ? $orig->options->keyBy('id') : collect();

        return [
            'id' => $id,
            'type' => in_array($q['type'] ?? null, $types, true) ? $q['type'] : 'single',
            'body' => (string) ($q['body'] ?? ''),
            'help_text' => (string) ($q['help_text'] ?? ''),
            'is_required' => filter_var($q['is_required'] ?? false, FILTER_VALIDATE_BOOL),
            'allow_other' => filter_var($q['allow_other'] ?? false, FILTER_VALIDATE_BOOL),
            'orig_type' => $orig?->type,
            'orig_body' => $orig?->body,
            'answers' => $id ? ($counts['questions'][$id] ?? 0) : 0,
            'others' => $id ? ($counts['other'][$id] ?? 0) : 0,
            'options' => array_values(array_map(function ($o) use ($origOptions, $counts) {
                $oid = is_array($o) && filled($o['id'] ?? null) && $origOptions->has((int) $o['id']) ? (int) $o['id'] : null;

                return [
                    'id' => $oid,
                    'body' => (string) (is_array($o) ? ($o['body'] ?? '') : $o),
                    'orig' => $oid ? $origOptions->get($oid)->body : null,
                    'picks' => $oid ? ($counts['options'][$oid] ?? 0) : 0,
                ];
            }, (array) ($q['options'] ?? []))),
        ];
    }, $initial));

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

<form method="POST" action="{{ $action }}" class="space-y-5"
      x-data="feedbackBuilder(@js($initial), @js($typeLabels), @js($locked), @js([
          'answers' => __('feedback.edit_answers'),
          'picks' => __('feedback.edit_picks'),
          'bodyChanged' => __('feedback.edit_body_changed'),
          'optionChanged' => __('feedback.edit_option_changed'),
          'deleteOption' => __('feedback.edit_delete_option'),
          'deleteQuestion' => __('feedback.edit_delete_question'),
      ]))">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    {{-- Marks an id-aware post, and the response count the answer badges below were computed from. --}}
    <input type="hidden" name="builder_sync" value="1">
    @if ($form->exists)<input type="hidden" name="responses_seen" value="{{ $form->responses()->count() }}">@endif

    {{-- Phones/tablets: a save button at the top too, so a quick fix does not need a scroll to the end. --}}
    <div class="lg:hidden flex items-center justify-between gap-3">
        <span class="text-xs text-muted" x-text="`{{ __('feedback.question_count') }}: ${toBn(questions.length)}`"></span>
        <x-ui.button type="submit" size="sm" class="min-h-10 px-4"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('feedback.save') }}</x-ui.button>
    </div>

    {{-- Title card --}}
    <x-ui.card class="!p-0 overflow-hidden">
        <div class="h-2 bg-brand"></div>
        <div class="p-5 sm:p-6 space-y-3">
            <x-ui.field name="title" :required="true">
                <input name="title" id="title" value="{{ old('title', $form->title) }}" required maxlength="200"
                       placeholder="{{ __('feedback.title_placeholder') }}" aria-label="{{ __('feedback.title_placeholder') }}"
                       class="w-full bg-transparent text-2xl font-bold text-ink placeholder-muted/60 border-0 border-b-2 border-line focus:border-brand outline-none py-2 transition-colors" />
            </x-ui.field>
            <x-ui.field name="description">
                <textarea name="description" id="description" rows="2" maxlength="3000"
                          placeholder="{{ __('feedback.description_placeholder') }}" aria-label="{{ __('feedback.description_placeholder') }}"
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
        @error('audience')<p class="mt-2 text-xs text-danger">{{ $message }}</p>@enderror

        {{-- Course: the audience course, or just "what it is about" --}}
        <div class="mt-4 grid sm:grid-cols-2 gap-4">
            <x-ui.field name="course_id">
                <label for="course_id" class="block text-sm font-semibold text-ink mb-1.5">
                    <span x-show="audience === 'course'">{{ __('feedback.audience_course_pick') }} <span class="text-danger">*</span></span>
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
                    <a href="{{ route('admin.courses.index') }}" target="_blank" class="tap text-brand font-semibold hover:underline">{{ __('feedback.manage_enrolment') }}</a>
                </p>
                <p class="text-xs text-muted" x-show="audience !== 'course'">{{ __('feedback.course_hint') }}</p>
            </x-ui.field>
            <x-ui.field :label="__('feedback.closes_at')" name="closes_at" :hint="__('feedback.closes_at_hint')">
                <x-ui.input type="datetime-local" name="closes_at" :value="$closesAt" />
            </x-ui.field>
        </div>

        <div x-show="audience === 'selected'" x-cloak class="mt-4">
            <p class="text-sm font-semibold text-ink mb-2">{{ __('feedback.audience_selected_pick') }} <span class="text-danger">*</span></p>
            <x-ui.student-picker name="recipients" :students="$students" :selected="$recipientIds" />
            @error('recipients')<p class="mt-2 text-xs text-danger">{{ $message }}</p>@enderror
        </div>
      </div>
    </x-ui.card>

    {{-- Settings --}}
    <x-ui.card>
        <h2 class="font-bold text-ink mb-4">{{ __('feedback.settings') }}</h2>
        @php
            $mode = old('identity_mode', $form->identityMode());
            // After answers: named stays named; an anonymous form may switch between "anonymous" and "respondent's choice".
            $modeDisabled = fn (string $m) => $locked && (($form->is_anonymous ? 'anon' : 'named') !== ($m === \App\Models\FeedbackForm::IDENTITY_NAMED ? 'named' : 'anon'));
        @endphp
        <div class="space-y-3" x-data="{ mode: '{{ $mode }}', get anon() { return this.mode !== 'named' } }">
            <fieldset>
                <legend class="text-sm font-semibold text-ink mb-2">{{ __('feedback.identity_mode') }}</legend>
                <div class="grid sm:grid-cols-3 gap-2">
                    @foreach (\App\Models\FeedbackForm::IDENTITY_MODES as $m)
                        <label @class(['flex items-start gap-2.5 rounded-xl border p-3 transition-colors', 'cursor-pointer hover:bg-ink/5' => ! $modeDisabled($m), 'opacity-50' => $modeDisabled($m)])
                               :class="mode === '{{ $m }}' ? 'border-brand bg-brand-tint/50' : 'border-line'">
                            <input type="radio" name="identity_mode" value="{{ $m }}" class="mt-1 accent-[var(--color-brand)]"
                                   @change="mode = '{{ $m }}'" @checked($mode === $m) @disabled($modeDisabled($m))>
                            <span>
                                <span class="block text-sm font-semibold text-ink">{{ __('feedback.identity_mode_'.$m) }}</span>
                                <span class="block text-xs text-muted mt-0.5">{{ __('feedback.identity_mode_'.$m.'_hint') }}</span>
                            </span>
                        </label>
                    @endforeach
                </div>
                {{-- Under "respondent's choice": which answer the form starts on. --}}
                @php $defaultGiven = old('identity_default', $form->identity_default_given ? 'given' : 'hidden') === 'given'; @endphp
                <div x-show="mode === 'optional'" @if ($mode !== 'optional') x-cloak @endif class="mt-3 rounded-xl border border-line p-3">
                    <p class="text-sm font-semibold text-ink">{{ __('feedback.identity_default') }}</p>
                    <p class="text-xs text-muted mt-0.5 mb-2">{{ __('feedback.identity_default_hint') }}</p>
                    <div class="segmented inline-flex">
                        <label class="cursor-pointer"><input type="radio" name="identity_default" value="hidden" class="sr-only peer" @checked(! $defaultGiven)>
                            <span class="block px-3.5 py-1.5 rounded-full text-sm font-semibold text-muted peer-checked:bg-brand peer-checked:text-brand-ink peer-focus-visible:ring-2 peer-focus-visible:ring-brand/40 transition-colors">{{ __('feedback.identity_hide') }}</span></label>
                        <label class="cursor-pointer"><input type="radio" name="identity_default" value="given" class="sr-only peer" @checked($defaultGiven)>
                            <span class="block px-3.5 py-1.5 rounded-full text-sm font-semibold text-muted peer-checked:bg-brand peer-checked:text-brand-ink peer-focus-visible:ring-2 peer-focus-visible:ring-brand/40 transition-colors">{{ __('feedback.identity_give') }}</span></label>
                    </div>
                </div>
                @if ($locked)<p class="text-xs text-muted mt-2">{{ __('feedback.identity_mode_locked') }}</p>@endif
            </fieldset>
            {{-- An anonymous form always opens without login (FeedbackFormService forces it), so the switch is shown on and locked. --}}
            <label class="flex items-start gap-3 rounded-xl border border-line p-3" :class="anon ? 'opacity-80' : 'cursor-pointer hover:bg-ink/5'">
                <input type="hidden" name="is_public" value="0">
                <input type="checkbox" name="is_public" value="1" class="mt-1 w-4 h-4 accent-[var(--color-brand)]" @checked(old('is_public', $form->is_public))
                       x-effect="if (anon) $el.checked = true" :disabled="anon">
                <span>
                    <span class="block text-sm font-semibold text-ink flex items-center gap-1.5"><x-ui.icon name="share" class="w-4 h-4 text-brand" /> {{ __('feedback.public_toggle') }}</span>
                    <span class="block text-xs text-muted mt-0.5" x-text="anon ? @js(__('feedback.public_toggle_anonymous')) : @js(__('feedback.public_toggle_hint'))">{{ __('feedback.public_toggle_hint') }}</span>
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
        <x-ui.alert type="warning">{{ __('feedback.locked_notice') }}</x-ui.alert>
    @endif

        {{-- Editable question cards --}}
        <template x-for="(q, i) in questions" :key="q.uid">
            <div class="bg-card border border-line rounded-(--radius-card) shadow-(--shadow-soft) overflow-hidden transition-shadow focus-within:shadow-md focus-within:border-brand/50">
                <div class="flex">
                    <div class="w-1.5 shrink-0 bg-transparent transition-colors" :class="active === q.uid ? 'bg-brand' : ''"></div>
                    <div class="flex-1 p-4 sm:p-5 space-y-3" @focusin="active = q.uid">
                        <input type="hidden" :name="`questions[${i}][id]`" :value="q.id ?? ''">
                        <div x-show="q.answers > 0 || (locked && !q.id)" class="flex flex-wrap items-center gap-2 text-xs">
                            <span x-show="q.answers > 0" class="inline-flex items-center gap-1 rounded-full bg-sky-500/10 text-sky-700 dark:text-sky-300 px-2 py-0.5 font-semibold"
                                  x-text="msg.answers.replace(':n', toBn(q.answers))"></span>
                            <span x-show="q.answers > 0" class="text-muted">{{ __('feedback.edit_type_frozen') }}</span>
                            <span x-show="locked && !q.id" class="inline-flex items-center gap-1 rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-300 px-2 py-0.5 font-semibold">{{ __('feedback.edit_new_question') }}</span>
                        </div>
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
                                        <option :value="value" x-text="label" :selected="value === q.type" :disabled="!typeAllowed(q, value)"></option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <input type="text" :name="`questions[${i}][help_text]`" x-model="q.help_text" maxlength="500"
                               placeholder="{{ __('feedback.help_placeholder') }}" aria-label="{{ __('feedback.help_placeholder') }}"
                               class="w-full bg-transparent border-0 border-b border-line focus:border-brand outline-none py-1.5 text-sm text-muted placeholder-muted/60">
                        <p x-show="q.answers > 0 && q.body.trim() !== (q.orig_body || '').trim()" x-cloak
                           class="text-xs rounded-lg bg-amber-500/10 text-amber-800 dark:text-amber-300 px-3 py-2"
                           x-text="msg.bodyChanged.replace(':n', toBn(q.answers))"></p>

                        {{-- Choices --}}
                        <template x-if="['single', 'multiple', 'dropdown'].includes(q.type)">
                            <div class="space-y-2">
                                <template x-for="(opt, j) in q.options" :key="opt.key">
                                    <div>
                                        <div class="flex items-center gap-3 group">
                                            <span x-show="q.type !== 'dropdown'" class="w-4 h-4 shrink-0 border-2 border-muted/50" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                            <span x-show="q.type === 'dropdown'" class="w-4 shrink-0 text-sm text-muted tabular-nums text-end" x-text="toBn(j + 1) + '.'"></span>
                                            <input type="hidden" :name="`questions[${i}][options][${j}][id]`" :value="opt.id ?? ''">
                                            <input type="text" :name="`questions[${i}][options][${j}][body]`" x-model="opt.body" maxlength="500"
                                                   :placeholder="`{{ __('feedback.option') }} ${toBn(j + 1)}`" :aria-label="`{{ __('feedback.option') }} ${toBn(j + 1)}`"
                                                   @keydown.enter.prevent="addOption(q, j)"
                                                   :data-opt="q.uid + '-' + j"
                                                   class="flex-1 bg-transparent border-0 border-b border-transparent hover:border-line focus:border-brand outline-none py-1.5 text-sm text-ink placeholder-muted/60">
                                            <span x-show="opt.picks > 0" class="shrink-0 text-xs font-semibold rounded-full bg-sky-500/10 text-sky-700 dark:text-sky-300 px-2 py-0.5 tabular-nums"
                                                  x-text="msg.picks.replace(':n', toBn(opt.picks))"></span>
                                            <span x-show="q.answers > 0 && !opt.id" class="shrink-0 text-xs font-semibold rounded-full bg-amber-500/10 text-amber-700 dark:text-amber-300 px-2 py-0.5">{{ __('feedback.edit_new_option') }}</span>
                                            <button type="button" @click="removeOption(q, j)" x-show="q.options.length > 2"
                                                    class="p-1.5 rounded-lg text-muted hover:text-danger hover:bg-rose-500/10" title="{{ __('feedback.remove_option') }}">
                                                <x-ui.icon name="close" class="w-4 h-4" />
                                            </button>
                                        </div>
                                        <p x-show="opt.picks > 0 && opt.body.trim() !== (opt.orig || '').trim()" x-cloak
                                           class="ms-7 mt-1 text-xs text-amber-700 dark:text-amber-300" x-text="msg.optionChanged.replace(':n', toBn(opt.picks))"></p>
                                    </div>
                                </template>
                                <p x-show="q.answers > 0 && q.options.some(o => !o.id)" x-cloak class="text-xs text-muted">{{ __('feedback.edit_new_option_hint') }}</p>
                                {{-- "Other: ____" row (radio / checkbox questions only) --}}
                                <div x-show="q.allow_other && q.type !== 'dropdown'" class="flex items-center gap-3">
                                    <span class="w-4 h-4 shrink-0 border-2 border-muted/50" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                    <span class="flex-1 text-sm text-muted border-b border-dashed border-line py-1.5">{{ __('feedback.other') }}: ____</span>
                                    <span x-show="q.others > 0" class="shrink-0 text-xs font-semibold rounded-full bg-sky-500/10 text-sky-700 dark:text-sky-300 px-2 py-0.5" x-text="msg.picks.replace(':n', toBn(q.others))"></span>
                                    <button type="button" x-show="q.others === 0" @click="q.allow_other = false" class="p-1.5 rounded-lg text-muted hover:text-danger hover:bg-rose-500/10" title="{{ __('feedback.remove_option') }}">
                                        <x-ui.icon name="close" class="w-4 h-4" />
                                    </button>
                                </div>
                                <div class="flex flex-wrap items-center gap-x-1 text-sm py-1.5">
                                    <button type="button" @click="addOption(q)" class="tap gap-3 text-brand font-semibold hover:underline">
                                        <span x-show="q.type !== 'dropdown'" class="w-4 h-4 shrink-0 border-2 border-dashed border-muted/40" :class="q.type === 'single' ? 'rounded-full' : 'rounded'"></span>
                                        {{ __('feedback.add_option') }}
                                    </button>
                                    <template x-if="q.type !== 'dropdown' && !q.allow_other">
                                        <span class="text-muted">{{ __('feedback.or') }}
                                            <button type="button" @click="q.allow_other = true" class="tap text-brand font-semibold hover:underline">{{ __('feedback.add_other') }}</button>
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
                            <p class="text-sm text-muted border-b border-dashed border-line py-2 sm:w-2/3">{{ __('feedback.preview_short') }}</p>
                        </template>
                        <template x-if="q.type === 'paragraph'">
                            <p class="text-sm text-muted border-b border-dashed border-line py-2">{{ __('feedback.preview_paragraph') }}</p>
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
                            <button type="button" @click="remove(i)" :disabled="questions.length === 1" class="p-2 rounded-lg text-muted hover:text-danger hover:bg-rose-500/10 disabled:opacity-30" title="{{ __('feedback.delete_question') }}">
                                <x-ui.icon name="trash" class="w-4 h-4" />
                            </button>
                            <span class="w-px h-6 bg-line mx-2"></span>
                            <input type="hidden" :name="`questions[${i}][is_required]`" :value="q.is_required ? 1 : 0">
                            <label class="flex items-center gap-2 text-sm text-ink cursor-pointer select-none">
                                {{ __('feedback.required') }}
                                <button type="button" role="switch" aria-label="{{ __('feedback.required') }}" :aria-checked="q.is_required" @click="q.is_required = !q.is_required"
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
                class="w-full flex items-center justify-center gap-2 rounded-(--radius-card) border-2 border-dashed border-line hover:border-brand hover:bg-brand-tint/40 text-brand font-semibold py-4 transition-colors">
            <x-ui.icon name="plus" class="w-5 h-5" /> {{ __('feedback.add_question') }}
        </button>

    {{-- Save row at the end of the form, part of the page (not floating). On phones <main> already leaves room for the
         bottom tab bar (pb-28 in x-layout.app), so this row is never hidden behind it. --}}
    <div class="flex items-center justify-end gap-2 sm:gap-3 pt-1">
        <span class="text-xs text-muted me-auto" x-text="`{{ __('feedback.question_count') }}: ${toBn(questions.length)}`"></span>
        <x-ui.button :href="route('admin.feedback.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
        <x-ui.button type="submit" class="min-h-11 px-5"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('feedback.save') }}</x-ui.button>
    </div>
</form>

@once
    <script>
        function feedbackBuilder(initial, typeLabels, locked, msg) {
            let seq = 0;
            const opt = (o) => (typeof o === 'string' || o == null)
                ? { id: null, body: o ?? '', orig: null, picks: 0, key: ++seq }
                : { id: o.id ?? null, body: o.body ?? '', orig: o.orig ?? null, picks: o.picks ?? 0, key: ++seq };
            const withUid = (q) => ({ id: null, allow_other: false, orig_type: null, orig_body: null, answers: 0, others: 0,
                ...q, options: (q.options || []).map(opt), uid: ++seq });
            const bnDigits = '০১২৩৪৫৬৭৮৯';
            const isBn = document.documentElement.lang !== 'en';
            // Uses the layout's confirm modal (native confirm() is blocked in the desktop app).
            const ask = (message, action) => window.dispatchEvent(new CustomEvent('app-confirm', { detail: { message, action } }));

            return {
                questions: initial.map(withUid),
                typeLabels,
                locked,
                msg,
                active: null,
                toBn(n) { return isBn ? String(n).replace(/\d/g, d => bnDigits[d]) : String(n); },
                autosize(el) { el.style.height = 'auto'; el.style.height = el.scrollHeight + 'px'; },
                // An answered question keeps its type; only single → multiple is safe (every single answer still fits).
                typeAllowed(q, value) {
                    if (q.answers === 0) return true;
                    return value === q.orig_type || (q.orig_type === 'single' && value === 'multiple');
                },
                add() {
                    const q = withUid({ type: 'single', body: '', help_text: '', is_required: true, allow_other: false, options: ['', ''] });
                    this.questions.push(q);
                    this.active = q.uid;
                    this.$nextTick(() => document.getElementById('q-body-' + q.uid)?.focus());
                },
                duplicate(i) {
                    // A copy is a NEW question: no ids, no answers.
                    const src = JSON.parse(JSON.stringify(this.questions[i]));
                    const q = withUid({ ...src, id: null, orig_type: null, orig_body: null, answers: 0, others: 0,
                        options: src.options.map(o => o.body) });
                    this.questions.splice(i + 1, 0, q);
                    this.active = q.uid;
                },
                remove(i) {
                    if (this.questions.length <= 1) return;
                    const q = this.questions[i];
                    const go = () => this.questions.splice(this.questions.indexOf(q), 1);
                    q.answers > 0 ? ask(this.msg.deleteQuestion.replace(':n', this.toBn(q.answers)), go) : go();
                },
                move(i, dir) {
                    const j = i + dir;
                    if (j < 0 || j >= this.questions.length) return;
                    const [q] = this.questions.splice(i, 1);
                    this.questions.splice(j, 0, q);
                },
                typeChanged(q) {
                    if (['single', 'multiple', 'dropdown'].includes(q.type)) {
                        while (q.options.length < 2) q.options.push(opt(''));
                    }
                    if (!['single', 'multiple'].includes(q.type) && q.others === 0) q.allow_other = false;
                },
                addOption(q, after = null) {
                    const at = after === null ? q.options.length : after + 1;
                    q.options.splice(at, 0, opt(''));
                    // x-for renders the new row after this tick; wait a frame so the input exists.
                    this.$nextTick(() => requestAnimationFrame(() => document.querySelector(`[data-opt="${q.uid}-${at}"]`)?.focus()));
                },
                removeOption(q, j) {
                    if (q.options.length <= 2) return;
                    const o = q.options[j];
                    const go = () => q.options.splice(q.options.indexOf(o), 1);
                    o.picks > 0 ? ask(this.msg.deleteOption.replace(':n', this.toBn(o.picks)), go) : go();
                },
            };
        }
    </script>
@endonce
