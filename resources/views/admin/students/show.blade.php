@php $me = auth()->user(); @endphp
<x-layout.admin :title="$student->display_name" :heading="$student->display_name">
    @if (\App\Http\Requests\Admin\StudentStoreRequest::withCourse($me))
        <x-slot:actions>
            <x-ui.button :href="route('admin.course-admission.create', ['student' => $student->id])"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('admission.enrol_title') }}</x-ui.button>
        </x-slot:actions>
    @endif
    <x-temp-password />

    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Identity + actions --}}
        <div class="space-y-6">
            <x-ui.card>
                <div class="flex items-center gap-3">
                    <x-ui.avatar :user="$student" size="lg" class="!size-12" />
                    <div class="min-w-0">
                        <h2 class="font-bold text-ink truncate">{{ $student->display_name }}</h2>
                        @if ($student->name_en)<p class="text-sm text-ink/80 truncate" lang="en">{{ $student->name_en }}</p>@endif
                        <p class="text-sm text-muted">{{ __('dashboard.roll') }}: {{ bn($student->roll) }}</p>
                    </div>
                </div>
                <dl class="mt-5 space-y-2.5 text-sm">
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('profile.guardian') }}</dt><dd class="text-ink text-right">{{ $student->guardian_name ?? '—' }}@if ($student->guardian_name_en)<span class="block text-muted" lang="en">{{ $student->guardian_name_en }}</span>@endif</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.email') }}</dt><dd class="text-ink text-right truncate">{{ $student->email ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('registration.gender') }}</dt><dd class="text-ink text-right">{{ $student->gender ? __('registration.gender_'.$student->gender) : '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.phone') }}</dt><dd class="text-ink text-right">{{ $student->phone ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.status_col') }}</dt><dd><x-ui.status-badge :status="$student->status" /></dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.course_access') }}</dt><dd class="text-ink text-right">{{ $student->course_access === 'enrollment' ? __('students.course_access_enrollment') : __('students.course_access_open') }}</dd></div>
                    @if ($student->signup_method)
                        <div class="flex justify-between gap-3"><dt class="text-muted"></dt><dd><x-ui.badge color="info">{{ $student->signup_method === 'google' ? __('students.signup_google') : __('students.signup_self') }}</x-ui.badge></dd></div>
                    @endif
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.points_col') }}</dt><dd class="font-bold text-brand">{{ bn($student->points_balance) }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.col_joined') }}</dt><dd class="text-ink text-right">{{ date_label($student->created_at) ?: '—' }}</dd></div>
                    <div class="flex justify-between gap-3"><dt class="text-muted">{{ __('students.col_last_login') }}</dt><dd class="text-ink text-right">{{ $student->last_login_at ? dt_label($student->last_login_at) : '—' }}</dd></div>
                </dl>
                @if ($me->hasPermission('students.update'))
                    <x-ui.button :href="route('admin.students.edit', $student)" variant="secondary" class="w-full mt-5"><x-ui.icon name="edit" class="w-4 h-4" /> {{ __('ui.edit') }}</x-ui.button>
                @endif
            </x-ui.card>

            {{-- Account actions --}}
            @if ($me->hasPermission('students.suspend') || $me->hasPermission('students.reset_password'))
                <x-ui.card>
                    <h3 class="font-bold text-ink mb-3">{{ __('students.account_heading') }}</h3>
                    <div class="space-y-2">
                        @if ($me->hasPermission('students.suspend') && $student->id !== $me->id)
                            @if ($student->status === 'active')
                                <form method="POST" action="{{ route('admin.students.status', $student) }}">
                                    @csrf @method('PUT')<input type="hidden" name="status" value="suspended">
                                    <x-ui.button type="submit" variant="secondary" class="w-full justify-center text-amber-700 dark:text-amber-400">{{ __('students.suspend') }}</x-ui.button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('admin.students.status', $student) }}">
                                    @csrf @method('PUT')<input type="hidden" name="status" value="active">
                                    <x-ui.button type="submit" variant="secondary" class="w-full justify-center text-brand">{{ __('students.reactivate') }}</x-ui.button>
                                </form>
                            @endif
                            @if ($student->status !== 'archived')
                                <form method="POST" action="{{ route('admin.students.status', $student) }}"
                                      data-confirm="{{ __('students.confirm_archive') }}">
                                    @csrf @method('PUT')<input type="hidden" name="status" value="archived">
                                    <x-ui.button type="submit" variant="ghost" class="w-full justify-center">{{ __('students.archive_student') }}</x-ui.button>
                                </form>
                            @endif
                        @endif
                        @if ($me->hasPermission('students.reset_password'))
                            <form method="POST" action="{{ route('admin.students.reset-password', $student) }}"
                                  data-confirm="{{ __('students.confirm_reset_password') }}">
                                @csrf
                                <x-ui.button type="submit" variant="secondary" class="w-full justify-center">{{ __('students.reset_password') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                    @error('status')<p class="text-xs text-danger mt-2">{{ $message }}</p>@enderror
                </x-ui.card>
            @endif

            @if ($me->hasPermission('messages.view'))
                <x-ui.card>
                    <h3 class="font-bold text-ink mb-3">{{ __('nav.messages') }}</h3>
                    @if ($conversation)
                        <x-ui.button :href="route('admin.messages.show', $conversation)" variant="secondary" class="w-full justify-center">
                            <x-ui.icon name="message" class="w-4 h-4" /> {{ __('messages.view_thread') }}
                        </x-ui.button>
                    @else
                        <form method="POST" action="{{ route('admin.messages.start') }}">
                            @csrf
                            <input type="hidden" name="student_id" value="{{ $student->id }}">
                            <x-ui.button type="submit" variant="secondary" class="w-full justify-center">
                                <x-ui.icon name="message" class="w-4 h-4" /> {{ __('messages.start') }}
                            </x-ui.button>
                        </form>
                    @endif
                </x-ui.card>
            @endif
        </div>

        {{-- History --}}
        <div class="lg:col-span-2 space-y-6">
            <x-ui.card :padded="false">
                <div class="p-5 pb-3 flex items-center justify-between">
                    <h3 class="font-bold text-ink">{{ __('students.recent_points') }}</h3>
                    @if ($me->hasPermission('points.view'))
                        <a href="{{ route('admin.points.show', $student) }}" class="tap text-sm text-brand font-semibold hover:underline">{{ __('students.full_ledger') }}</a>
                    @endif
                </div>
                <div class="divide-y divide-line">
                    @forelse ($student->pointTransactions as $tx)
                        <div class="flex items-center justify-between px-5 py-3">
                            <div class="min-w-0">
                                <p class="text-sm text-ink truncate">{{ $tx->reason_label ?? __('students.adjustment') }}</p>
                                <p class="text-xs text-muted">{{ dt_label($tx->created_at) }} · {{ $tx->performedBy?->display_name ?? __('dashboard.system') }}</p>
                            </div>
                            <span class="font-bold tabular-nums {{ $tx->amount >= 0 ? 'text-brand' : 'text-danger' }}">{{ $tx->amount >= 0 ? '+' : '' }}{{ bn($tx->amount) }}</span>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-center text-sm text-muted">{{ __('students.no_point_transactions') }}</div>
                    @endforelse
                </div>
            </x-ui.card>

            <x-ui.card :padded="false">
                <div class="p-5 pb-3"><h3 class="font-bold text-ink">{{ __('students.exam_history') }}</h3></div>
                <div class="divide-y divide-line">
                    @forelse ($attempts as $attempt)
                        <div class="flex items-center justify-between px-5 py-3">
                            <div class="min-w-0">
                                <p class="text-sm text-ink truncate">{{ $attempt->quiz?->title ?? '—' }}</p>
                                <p class="text-xs text-muted">{{ date_label($attempt->submitted_at) ?? '—' }}</p>
                            </div>
                            <span class="text-sm font-semibold text-ink tabular-nums">{{ bn($attempt->final_score) }}/{{ bn($attempt->total_marks_snapshot) }}</span>
                        </div>
                    @empty
                        <div class="px-5 py-8 text-center text-sm text-muted">{{ __('students.no_exams_taken') }}</div>
                    @endforelse
                </div>
            </x-ui.card>
        </div>
    </div>

    {{-- Super admin only: delete the account for good (test/demo/mistaken accounts). Roll typed back. --}}
    @if ($me->hasRole(\App\Models\Role::SUPER_ADMIN) && $student->id !== $me->id)
        @php($attemptCount = $student->quizAttempts()->count())
        <x-ui.card class="mt-8 border-rose-500/40">
            <h3 class="font-bold text-danger flex items-center gap-2"><x-ui.icon name="trash" class="w-4 h-4" /> {{ __('students.purge_heading') }}</h3>
            <p class="mt-1 text-sm text-muted">{{ __('students.purge_hint') }}</p>
            @if ($attemptCount > 0)
                <p class="mt-2 text-sm font-semibold text-danger">{{ __('students.purge_has_results', ['count' => bn($attemptCount)]) }}</p>
            @endif
            <form method="POST" action="{{ route('admin.students.purge', $student) }}" class="mt-4 flex flex-col sm:flex-row gap-3 sm:items-end"
                  data-confirm="{{ __('students.purge_confirm') }}">
                @csrf @method('DELETE')
                <x-ui.field class="flex-1" :label="__('students.purge_type_roll', ['roll' => bn($student->roll)])" name="confirm_roll">
                    <x-ui.input name="confirm_roll" autocomplete="off" inputmode="numeric" />
                </x-ui.field>
                <x-ui.button type="submit" variant="danger">{{ __('students.purge_button') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif
</x-layout.admin>
