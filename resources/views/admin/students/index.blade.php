{{-- Students list (owner 2026-12-21): search by name / roll / email / phone / guardian, filter by status and gender,
     choose the columns to show (remembered in this browser), set a missing gender in one click or for many at once,
     and a CSV with every detail. --}}
@php
    $canBulkStatus = auth()->user()->hasPermission('students.suspend');
    $canUpdate = auth()->user()->hasPermission('students.update');
    $canSelect = $canBulkStatus || $canUpdate;
    $me = auth()->user();
    $modes = \App\Support\Features::on('student_view')
        ? array_filter(['view' => 'eye', 'edit' => 'login'], fn ($mode) => $me->hasPermission(\App\Services\Students\StudentActing::PERMISSIONS[$mode]), ARRAY_FILTER_USE_KEY) : [];
    // Optional columns: key => [label, shown by default]
    $optional = [
        'guardian' => [__('students.guardian_col'), true],
        'gender' => [__('registration.gender'), true],
        'phone' => [__('students.phone'), true],
        'email' => [__('students.email'), false],
        'points' => [__('students.points_col'), true],
        'status' => [__('students.status_col'), true],
        'access' => [__('students.course_access'), false],
        'signup' => [__('students.col_signup'), false],
        'joined' => [__('students.col_joined'), false],
        'last_login' => [__('students.col_last_login'), false],
    ];
    $defaults = array_map(fn ($c) => $c[1], $optional);
@endphp
<x-layout.admin :title="__('nav.students')" :heading="__('students.admin_heading')">
    <div x-data="{
            cols: Object.assign(@js($defaults), JSON.parse(localStorage.getItem('students:cols') || '{}')),
            save() { localStorage.setItem('students:cols', JSON.stringify(this.cols)); },
            selected: [],
         }">
    <div class="flex flex-col 2xl:flex-row 2xl:items-center gap-3 mb-4">
        <form method="GET" class="flex-1 flex flex-col sm:flex-row gap-3">
            <div class="relative flex-1">
                <x-ui.icon name="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-muted" />
                <input name="q" value="{{ $search }}" placeholder="{{ __('students.search_placeholder_full') }}" aria-label="{{ __('students.search_placeholder_full') }}"
                       class="w-full rounded-xl bg-surface-raised border border-line pl-9 pr-4 py-2.5 text-base sm:text-sm outline-none focus:border-brand">
            </div>
            <x-ui.select name="status" aria-label="{{ __('ui.status') }}" class="sm:w-40" onchange="this.form.submit()">
                <option value="">{{ __('admin.all_statuses') }}</option>
                <option value="active" @selected($status === 'active')>{{ __('students.status_active') }}</option>
                <option value="suspended" @selected($status === 'suspended')>{{ __('students.status_suspended') }}</option>
                <option value="archived" @selected($status === 'archived')>{{ __('students.status_archived') }}</option>
            </x-ui.select>
            <x-ui.select name="gender" aria-label="{{ __('registration.gender') }}" class="sm:w-40" onchange="this.form.submit()">
                <option value="">{{ __('students.all_genders') }}</option>
                <option value="female" @selected($gender === 'female')>{{ __('registration.gender_female') }}</option>
                <option value="male" @selected($gender === 'male')>{{ __('registration.gender_male') }}</option>
                <option value="none" @selected($gender === 'none')>{{ __('students.gender_none') }}</option>
            </x-ui.select>
        </form>
        <div class="flex flex-wrap gap-2">
            {{-- Column picker --}}
            <div x-data="popMenu">
                <x-ui.button type="button" variant="secondary" x-ref="trigger" @click="toggle()" ::aria-expanded="open.toString()"><x-ui.icon name="checklist" class="w-4 h-4" /> {{ __('students.columns') }}</x-ui.button>
                <div x-ref="panel" x-show="open" x-cloak x-transition :style="style" @click.outside="close()" class="w-64 max-h-[45dvh] overflow-y-auto p-2 rounded-2xl menu-surface border border-line bg-card shadow-xl">
                    <p class="px-2 pb-1 text-xs text-muted">{{ __('students.columns_hint') }}</p>
                    @foreach ($optional as $key => [$label])
                        <label class="flex items-center gap-2.5 rounded-lg px-2 py-1.5 text-sm text-ink hover:bg-surface-raised cursor-pointer">
                            <input type="checkbox" x-model="cols.{{ $key }}" @change="save()" class="rounded border-line text-brand"> {{ $label }}
                        </label>
                    @endforeach
                </div>
            </div>
            <x-ui.button :href="route('admin.students.export', request()->query())" variant="secondary">
                <x-ui.icon name="download" class="w-4 h-4" /> {{ __('admin.export_csv') }}
            </x-ui.button>
            @if (auth()->user()->hasPermission('students.create'))
                <x-ui.button :href="route('admin.students.import.form')" variant="secondary"><x-ui.icon name="import" class="w-4 h-4" /> {{ __('dashboard.import') }}</x-ui.button>
                <x-ui.button :href="route('admin.students.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('students.new') }}</x-ui.button>
            @endif
        </div>
    </div>

    @if ($noGender > 0 && $gender !== 'none' && $canUpdate)
        <a href="{{ route('admin.students.index', ['gender' => 'none']) }}" class="mb-4 flex items-center gap-3 rounded-xl border border-amber-400/40 bg-amber-50 dark:bg-amber-500/10 px-4 py-2.5 text-sm text-ink hover:border-amber-500">
            <x-ui.icon name="flag" class="w-4 h-4 text-amber-600 shrink-0" />
            <span>{{ __('students.no_gender_notice', ['n' => bn($noGender)]) }}</span>
            <span class="ml-auto font-semibold text-brand whitespace-nowrap">{{ __('students.no_gender_go') }} →</span>
        </a>
    @endif

    {{-- One-click gender (a separate form: the rows live inside the bulk form) --}}
    @if ($modes)<form id="student-as" method="POST" class="hidden">@csrf</form>@endif
    <form id="gender-one" method="POST" class="hidden">@csrf @method('PUT')</form>

    @if ($students->isEmpty())
        <x-ui.card><x-ui.empty :title="__('students.no_students')"><x-slot:action><x-ui.button :href="route('admin.students.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('students.new') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        <form method="POST" action="{{ route('admin.students.bulk-status') }}">
            @csrf @method('PUT')
            <template x-for="id in selected" :key="id">
                <input type="hidden" name="student_ids[]" :value="id">
            </template>

            @if ($canSelect)
                <div x-show="selected.length > 0" x-cloak
                     class="sticky top-20 z-20 mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-brand/40 bg-surface shadow-lg ring-1 ring-brand/20 p-3">
                    <span class="text-sm font-semibold text-ink" x-text="selected.length + ' {{ __('students.selected_suffix') }}'"></span>
                    @if ($canBulkStatus)
                        <x-ui.select name="status" id="bulk_status" aria-label="{{ __('ui.status') }}" class="sm:w-44">
                            <option value="active">{{ __('students.status_active') }}</option>
                            <option value="suspended">{{ __('students.status_suspended') }}</option>
                            <option value="archived">{{ __('students.status_archived') }}</option>
                        </x-ui.select>
                        <x-ui.button type="submit" size="sm" data-message="{{ __('students.confirm_bulk_status') }}" @click.prevent="$dispatch('app-confirm', { message: $el.dataset.message, form: $el.form })">{{ __('students.apply_bulk') }}</x-ui.button>
                    @endif
                    @if ($canUpdate)
                        <span class="flex items-center gap-1.5 {{ $canBulkStatus ? 'sm:border-l sm:border-line sm:pl-3' : '' }}">
                            <span class="text-xs text-muted">{{ __('students.set_gender') }}</span>
                            @foreach (\App\Models\User::GENDERS as $g)
                                <button type="submit" formaction="{{ route('admin.students.bulk-gender') }}" name="gender" value="{{ $g }}" class="pay-choice press !min-h-9 !py-1">
                                    <x-ui.avatar :gender="$g" size="xs" /><span class="text-xs font-semibold">{{ __('registration.gender_'.$g) }}</span>
                                </button>
                            @endforeach
                        </span>
                    @endif
                    <button type="button" @click="selected = []" class="tap ms-auto text-xs font-semibold text-muted hover:text-ink">{{ __('students.clear_selection') }}</button>
                </div>
            @endif

            {{-- Phones: cards. --}}
            <div class="sm:hidden space-y-2.5">
                @foreach ($students as $student)
                    <div class="flex items-center gap-3 rounded-2xl border border-line bg-card p-4">
                        @if ($canSelect)
                            <label class="-m-2 p-2 shrink-0 cursor-pointer"><input type="checkbox" value="{{ $student->id }}" x-model="selected" class="block size-4 rounded border-line text-brand focus:ring-brand" aria-label="{{ $student->display_name }}"></label>
                        @endif
                        <a href="{{ route('admin.students.show', $student) }}" class="flex items-center gap-3 min-w-0 flex-1">
                            <x-ui.avatar :user="$student" size="md" />
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold text-ink leading-snug">{{ $student->display_name }} <span class="text-xs text-muted tabular-nums">· {{ bn($student->roll) }}</span></p>
                                @if ($student->guardian_name)<p class="text-xs text-muted truncate">{{ $student->guardian_name }}</p>@endif
                                @if ($student->phone)<p class="text-xs text-muted tabular-nums" dir="ltr">{{ $student->phone }}</p>@endif
                                <div class="mt-1"><x-ui.status-badge :status="$student->status" /></div>
                            </div>
                            <div class="text-end shrink-0">
                                <p class="font-black text-ink tabular-nums">{{ bn($student->points_balance) }}</p>
                                <p class="text-xs text-muted">{{ __('students.points_col') }}</p>
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>

            <div class="hidden sm:block">
            <x-ui.table>
                <x-slot:head>
                    @if ($canSelect)
                        <th class="px-3 py-3 w-8">
                            <input type="checkbox" class="rounded border-line text-brand focus:ring-brand" aria-label="{{ __('points.select_all') }}"
                                   @change="selected = $event.target.checked ? [{{ $students->pluck('id')->implode(',') }}] : []">
                        </th>
                    @endif
                    <th class="px-3 py-3"><x-ui.sort-link sort="name" :current="$sort" :dir="$dir" :label="__('students.name_col')" /></th>
                    <th class="px-3 py-3 text-center"><x-ui.sort-link sort="roll" :current="$sort" :dir="$dir" :label="__('students.roll_col')" class="justify-center" /></th>
                    <th class="px-3 py-3" x-show="cols.guardian">{{ __('students.guardian_col') }}</th>
                    <th class="px-3 py-3" x-show="cols.gender">{{ __('registration.gender') }}</th>
                    <th class="px-3 py-3" x-show="cols.phone">{{ __('students.phone') }}</th>
                    <th class="px-3 py-3" x-show="cols.email" x-cloak>{{ __('students.email') }}</th>
                    <th class="px-3 py-3 text-center" x-show="cols.points"><x-ui.sort-link sort="points" :current="$sort" :dir="$dir" :label="__('students.points_col')" class="justify-center" /></th>
                    <th class="px-3 py-3" x-show="cols.status"><x-ui.sort-link sort="status" :current="$sort" :dir="$dir" :label="__('students.status_col')" /></th>
                    <th class="px-3 py-3" x-show="cols.access" x-cloak>{{ __('students.course_access') }}</th>
                    <th class="px-3 py-3" x-show="cols.signup" x-cloak>{{ __('students.col_signup') }}</th>
                    <th class="px-3 py-3" x-show="cols.joined" x-cloak>{{ __('students.col_joined') }}</th>
                    <th class="px-3 py-3" x-show="cols.last_login" x-cloak>{{ __('students.col_last_login') }}</th>
                    <th class="px-3 py-3"></th>
                </x-slot:head>
                @foreach ($students as $student)
                    <tr class="hover:bg-ink/[0.02]">
                        @if ($canSelect)
                            <td class="px-3 py-3">
                                <label class="-m-2 p-2 inline-block cursor-pointer"><input type="checkbox" value="{{ $student->id }}" x-model="selected" class="block rounded border-line text-brand focus:ring-brand" aria-label="{{ $student->display_name }}"></label>
                            </td>
                        @endif
                        <td class="px-3 py-3">
                            <a href="{{ route('admin.students.show', $student) }}" class="flex items-center gap-2.5 min-w-0 group">
                                <x-ui.avatar :user="$student" size="sm" />
                                <span class="min-w-0">
                                    <span class="block font-semibold text-ink group-hover:text-brand">{{ $student->display_name }}</span>
                                    @if ($student->name_en && app()->getLocale() === 'bn')<span class="block text-xs text-muted" lang="en">{{ $student->name_en }}</span>@endif
                                </span>
                            </a>
                        </td>
                        <td class="px-3 py-3 text-center text-muted tabular-nums">{{ bn($student->roll) }}</td>
                        <td class="px-3 py-3 text-muted" x-show="cols.guardian">{{ $student->guardian_display_name ?: '—' }}</td>
                        <td class="px-3 py-3 whitespace-nowrap" x-show="cols.gender">
                            @if ($student->gender)
                                <span class="text-sm text-ink">{{ __('registration.gender_'.$student->gender) }}</span>
                            @elseif ($canUpdate)
                                <span class="inline-flex gap-1" title="{{ __('students.set_gender') }}">
                                    @foreach (\App\Models\User::GENDERS as $g)
                                        <button type="submit" form="gender-one" formaction="{{ route('admin.students.gender', $student) }}" name="gender" value="{{ $g }}"
                                                class="rounded-full ring-1 ring-line hover:ring-brand transition" aria-label="{{ $student->display_name }}: {{ __('registration.gender_'.$g) }}" title="{{ __('registration.gender_'.$g) }}">
                                            <x-ui.avatar :gender="$g" size="xs" />
                                        </button>
                                    @endforeach
                                </span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="px-3 py-3 text-muted tabular-nums whitespace-nowrap" dir="ltr" x-show="cols.phone">{{ $student->phone ?: '—' }}</td>
                        <td class="px-3 py-3 text-muted break-all" x-show="cols.email" x-cloak>{{ $student->email ?: '—' }}</td>
                        <td class="px-3 py-3 text-center font-semibold text-ink tabular-nums" x-show="cols.points">{{ bn($student->points_balance) }}</td>
                        <td class="px-3 py-3" x-show="cols.status"><x-ui.status-badge :status="$student->status" /></td>
                        <td class="px-3 py-3 text-sm text-muted" x-show="cols.access" x-cloak>{{ $student->course_access === 'enrollment' ? __('students.course_access_enrollment') : __('students.course_access_open') }}</td>
                        <td class="px-3 py-3 text-sm text-muted" x-show="cols.signup" x-cloak>{{ __('students.signup_'.($student->signup_method ?? 'admin')) }}</td>
                        <td class="px-3 py-3 text-sm text-muted whitespace-nowrap" x-show="cols.joined" x-cloak>{{ date_label($student->created_at) }}</td>
                        <td class="px-3 py-3 text-sm text-muted whitespace-nowrap" x-show="cols.last_login" x-cloak>{{ $student->last_login_at ? dt_label($student->last_login_at) : '—' }}</td>
                        <td class="px-3 py-3 text-right">
                            <div class="inline-flex items-center gap-1">
                                <a href="{{ route('admin.students.show', $student) }}" class="tap text-brand font-semibold hover:underline whitespace-nowrap">{{ __('students.details') }}</a>
                                @if ($modes && $student->isActive())
                                    <div x-data="popMenu">
                                        <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="menu"
                                                class="press size-9 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5" :class="open && 'bg-ink/5 text-ink'" aria-label="{{ __('students.panel_heading') }}: {{ $student->display_name }}" title="{{ __('students.panel_heading') }}">
                                            <x-ui.icon name="more" class="w-5 h-5" />
                                        </button>
                                        <div x-ref="panel" x-show="open" x-cloak :style="style" @click.outside="close()" role="menu"
                                             x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                                             x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                                             class="glass-panel menu-panel w-64 text-left">
                                            {{-- The table sits in the bulk form, so these belong to #student-as outside it. --}}
                                            @foreach ($modes as $mode => $icon)
                                                <button type="submit" form="student-as" formaction="{{ route('admin.students.as', [$student, $mode]) }}" class="menu-item" role="menuitem"
                                                        @if ($mode === 'edit') data-message="{{ __('students.confirm_login_as', ['name' => $student->display_name]) }}"
                                                            @click.prevent="const f = $el.form, to = $el.formAction; $dispatch('app-confirm', { message: $el.dataset.message, action: () => { f.action = to; f.submit(); } })" @endif><x-ui.icon :name="$icon" />{{ __('students.as_'.$mode) }}</button>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
            </div>
        </form>
        <div class="mt-6">{{ $students->links('components.pagination-admin') }}</div>
    @endif
    </div>
</x-layout.admin>
