{{-- The one page for a new student (owner 2026-12-25): account, and if wanted course and fee, typed from a paper form or not.
     Only the fields the chosen course needs are shown; hidden groups are disabled fieldsets, so they are not sent. --}}
<x-layout.admin :title="__('students.new_student')" :heading="__('students.new_student')">
    @if ($withCourse)
        <x-slot:actions>
            <x-ui.button :href="route('admin.students.admission.paper')" variant="secondary" class="btn-outline"><x-ui.icon name="printer" class="w-4 h-4" /> {{ __('admission.print_form') }}</x-ui.button>
        </x-slot:actions>
    @endif
    @if (session('admitted')) @include('admin.students._admission-slip', ['a' => session('admitted')]) @endif

    <div>
    <div x-data="studentEntry(@js([
            'rules' => $rules, 'course' => (string) old('course_id', ''), 'fee' => old('fee_status', 'paid'), 'method' => old('payment_method', 'cash'),
            'percent' => (string) old('scholarship_percent', ''), 'rest' => old('rest', 'now'),
            'attendance' => (string) old('attendance', ''), 'mode' => old('password_mode', 'generate'), 'roll' => (string) old('roll', ''),
            'rollUrl' => route('admin.students.roll-check'),
         ]))">
        <form method="POST" action="{{ route('admin.students.store') }}" class="space-y-6" @submit="sending = true">
            @csrf
            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('admission.student') }}</h2>
                @error('confirm_new')
                    <div class="mb-5 rounded-xl border border-amber-400/50 bg-amber-50 dark:bg-amber-500/10 p-3 text-sm text-ink">
                        <p>{{ $message }}</p>
                        <label class="mt-2 flex items-center gap-2 font-semibold"><input type="checkbox" name="confirm_new" value="1" class="rounded border-line text-brand"> {{ __('admission.confirm_new') }}</label>
                    </div>
                @enderror

                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="space-y-1.5">
                        <label for="roll" class="block text-sm font-semibold text-ink">{{ __('students.roll_number') }}</label>
                        <x-ui.input name="roll" x-model="roll" @input="rollTyped()" inputmode="numeric" maxlength="50" autocomplete="off"
                                    :placeholder="__('admission.roll_auto', ['roll' => bn($nextRoll)])" x-bind:aria-invalid="rollState === 'taken'" aria-describedby="roll-state" />
                        <p id="roll-state" role="status" x-show="rollText" x-cloak x-text="rollText" class="text-xs font-semibold" :class="rollState === 'taken' ? 'text-danger' : 'text-brand'"></p>
                        @error('roll')<p x-show="! rollText" id="{{ field_error_id('roll') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <div class="space-y-1.5">
                        <label for="phone" class="block text-sm font-semibold text-ink">{{ __('admission.phone') }} <span x-show="rule.gated" x-cloak class="text-danger">*</span></label>
                        <x-ui.input name="phone" type="tel" inputmode="tel" autocomplete="off" :value="old('phone')" placeholder="01XXXXXXXXX" />
                        @error('phone')<p id="{{ field_error_id('phone') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.field :label="__('students.name')" name="name" required><x-ui.input name="name" autocomplete="off" :value="old('name')" /></x-ui.field>
                    <x-ui.field :label="__('students.name_en')" name="name_en"><x-ui.input name="name_en" autocomplete="off" lang="en" :value="old('name_en')" /></x-ui.field>
                    <x-ui.field :label="__('students.guardian_name')" name="guardian_name" required><x-ui.input name="guardian_name" autocomplete="off" :value="old('guardian_name')" /></x-ui.field>
                    <x-ui.field :label="__('students.guardian_name_en')" name="guardian_name_en"><x-ui.input name="guardian_name_en" autocomplete="off" lang="en" :value="old('guardian_name_en')" /></x-ui.field>
                    <div class="space-y-1.5">
                        <p id="gender-label" class="text-sm font-semibold text-ink">{{ __('registration.gender') }} <span class="text-danger">*</span></p>
                        <div class="grid grid-cols-2 gap-2" role="radiogroup" aria-labelledby="gender-label">
                            @foreach (['male', 'female'] as $g)
                                <label class="gender-tile is-row press">
                                    <input type="radio" name="gender" value="{{ $g }}" required @checked(old('gender') === $g) class="sr-only">
                                    <span class="text-sm font-bold">{{ __('registration.gender_'.$g) }}</span>
                                    <span class="gender-check" aria-hidden="true"><x-ui.icon name="check" class="w-3.5 h-3.5" /></span>
                                    <x-ui.avatar :gender="$g" size="sm" class="ml-auto" />
                                </label>
                            @endforeach
                        </div>
                        @error('gender')<p id="{{ field_error_id('gender') }}" class="text-xs font-medium text-danger">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.field :label="__('students.email_optional')" name="email">
                        <x-ui.input name="email" type="email" autocomplete="off" :value="old('email')" />
                    </x-ui.field>
                </div>
            </x-ui.card>

            @if ($withCourse)
            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('admission.course') }}</h2>
                @include('admin.students._course-fields', ['allowNone' => true])
            </x-ui.card>

            @endif

            <x-ui.card>
                <h2 class="mb-4 font-bold text-ink">{{ __('students.password_heading') }}</h2>
                <div class="space-y-3">
                    @foreach (['generate', 'manual'] as $m)
                        <label class="flex items-center gap-2 text-sm text-ink"><input type="radio" name="password_mode" value="{{ $m }}" x-model="mode" class="text-brand focus:ring-brand"> {{ __('students.password_'.$m) }}</label>
                    @endforeach
                    <fieldset x-show="mode === 'manual'" x-cloak :disabled="mode !== 'manual'">
                        <x-ui.field name="password"><x-ui.input name="password" type="text" autocomplete="off" aria-label="{{ __('students.password_manual') }}" :placeholder="__('students.password_min_placeholder')" /></x-ui.field>
                    </fieldset>
                </div>
            </x-ui.card>

            <div class="flex justify-end gap-3">
                <x-ui.button :href="route('admin.students.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit" x-bind:disabled="sending || rollState === 'taken'">{{ __('admission.save') }}</x-ui.button>
            </div>
        </form>
    </div>
    </div>
</x-layout.admin>
