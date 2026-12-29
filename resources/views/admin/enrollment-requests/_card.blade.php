{{-- One registration / enrolment request (owner 2026-12-21). Every status shows the student and the full payment
     details; open ones can be approved / rejected; the super admin and the ustaz may correct details and change a decision. --}}
@php
    $Req = \App\Models\CourseEnrollmentRequest::class;
    $s = $r->student;
    $open = $r->isOpen();
    $due = $r->amountDue();
    $approved = $r->status === $Req::APPROVED;
    $statusColor = ['pending' => 'warning', 'waitlisted' => 'neutral', 'payment_due' => 'info', 'approved' => 'success', 'rejected' => 'danger'][$r->status] ?? 'neutral';
    $grantFirst = $r->scholarship && blank($r->trx_id) && $r->status !== $Req::PAYMENT_DUE;   // the ustaz decides the percentage
    // A correction that was refused opens again with what was typed (the same form stands on every card).
    $retry = $errors->any() && (int) old('fix') === $r->id;
    $fundShown = $r->course_fee ? "kind === 'fund_part' || kind === 'scholarship'" : 'true';
    $v = fn (string $field, $now) => $retry ? old($field) : $now;
@endphp
<x-ui.card>
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0 flex items-start gap-3">
            <span class="grid place-items-center min-w-14 h-14 px-2 shrink-0 rounded-2xl bg-gradient-to-br from-brand to-brand-strong text-brand-ink shadow-sm">
                <span class="text-center leading-none"><span class="block text-xs font-semibold opacity-80">{{ __('registration.roll') }}</span>
                    <span class="block text-lg font-black tabular-nums">{{ bn($s?->roll) }}</span></span>
            </span>
            <div class="min-w-0">
                {{-- The avatar is written first but sits in the padding after the last word: never alone on a line, and it adds no height. --}}
                <p class="leading-6"><a href="{{ $s ? route('admin.students.show', $s) : '#' }}" class="tap-title relative font-bold text-ink hover:text-brand {{ $s?->gender ? 'pr-8' : '' }}">@if ($s?->gender)<span class="absolute bottom-0 right-0 flex h-full max-h-6 items-center" title="{{ __('registration.gender_'.$s->gender) }}"><x-ui.avatar :gender="$s->gender" size="xs" /><span class="sr-only">{{ __('registration.gender_'.$s->gender) }}</span></span>@endif{{ $s?->display_name }}</a></p>
                @if ($s?->guardian_display_name)
                    <p class="text-sm text-muted">{{ __('registration.guardian') }}: {{ $s->guardian_display_name }}</p>
                @endif
                <p class="text-sm text-muted mt-0.5 tabular-nums">
                    <span dir="ltr">{{ $r->phone ?: $s?->phone }}</span>@if ($s?->email) · {{ $s->email }}@endif
                </p>
            </div>
        </div>
        <div class="space-y-1 sm:text-right">
            <x-ui.badge color="brand">{{ $r->course?->title }}</x-ui.badge>
            <x-ui.badge :color="$statusColor">{{ __('enrollment.status_'.$r->status) }}</x-ui.badge>
            <p class="text-xs text-muted tabular-nums">{{ __('enrollment.entered_by') }}: <span class="font-semibold text-ink">{{ $r->enterer?->staffName() ?? __('enrollment.entered_self') }}</span> · {{ dt_label($r->created_at) }}</p>
            @if ($approved && ($r->trx_id || $r->scholarship))
                <p class="text-xs font-mono text-muted" dir="ltr">{{ $r->receiptNo() }}</p>
            @endif
        </div>
    </div>

    @if ($r->trx_id || $r->scholarship || $r->course_fee)
        <div class="mt-4 rounded-2xl border border-line bg-surface-raised/60 p-3">
            <div class="flex flex-wrap items-center gap-2 mb-3">
                @if ($r->account)<x-payment.badge :kind="$r->account->kind" :label="$r->account->label" />@endif
                @if ($r->payment_method && ! $r->sameChannel())<x-payment.badge :kind="$r->payment_method" :label="$r->methodLabel()" />@endif
                @if ($r->fromFund())<x-ui.badge color="info">{{ __('payments.fund_line', ['amount' => '৳ '.bn(number_format($r->fund_amount))]) }}</x-ui.badge>@endif
                @if ($r->scholarship)
                    <x-ui.badge color="warning">{{ __('registration.scholarship_requested') }} · {{ bn($r->scholarship_percent ?? 100) }}%</x-ui.badge>
                    @if ($r->scholarship_granted !== null)<x-ui.badge color="success">{{ __('registration.scholarship_granted') }} · {{ bn($r->scholarship_granted) }}%</x-ui.badge>@endif
                @endif
                @if ($r->trx_id && isset($dupTrx[$r->trx_id]))<x-ui.badge color="danger">{{ __('payments.flag_dup_trx') }}</x-ui.badge>@endif
                @if ($r->trx_id && $r->isUnderpaid())<x-ui.badge color="danger">{{ __('payments.flag_underpaid') }}</x-ui.badge>@endif
            </div>
            <dl class="grid gap-2 grid-cols-2 lg:grid-cols-5 text-sm">
                @if ($r->trx_id)
                    <div><dt class="text-xs text-muted">{{ $r->refLabel() }}</dt><dd class="font-mono font-bold tracking-wide text-ink" dir="ltr">{{ $r->trx_id }}</dd></div>
                    @unless ($r->isCash())
                        <div><dt class="text-xs text-muted">{{ __('registration.payer_number') }}</dt><dd class="font-semibold tabular-nums" dir="ltr">{{ $r->payer_number }}</dd></div>
                    @endunless
                    <div><dt class="text-xs text-muted">{{ __('registration.amount') }}</dt><dd class="font-bold tabular-nums">৳ {{ bn(number_format((int) $r->amount)) }}</dd></div>
                    <div><dt class="text-xs text-muted">{{ __('registration.paid_on') }}</dt><dd class="font-semibold tabular-nums">{{ date_label($r->paid_on) ?: '—' }}</dd></div>
                @endif
                <div><dt class="text-xs text-muted">{{ __('payments.due') }}</dt><dd class="font-semibold tabular-nums">{{ $due === null ? '—' : '৳ '.bn(number_format($due)) }}
                    @if ($r->course_fee && $due !== $r->course_fee)<span class="text-xs text-muted">({{ __('payments.fee_of', ['fee' => bn(number_format($r->course_fee))]) }})</span>@endif</dd></div>
            </dl>
        </div>
    @endif

    @if ($r->attendance || $r->attendance_granted)
        <div class="mt-3 rounded-xl border border-line bg-surface-raised/60 px-3 py-2 text-sm">
            <p class="flex flex-wrap items-center gap-2"><span class="text-muted">{{ __('registration.attendance') }}:</span>
                <x-ui.badge :color="$r->attendanceMode() === 'online' ? 'info' : 'neutral'">{{ __('registration.attendance_'.$r->attendanceMode()) }}</x-ui.badge>
                @if ($r->onlineRefused())<span class="text-xs text-muted">{{ __('registration.attendance_online_refused') }}</span>
                @elseif ($open && $r->attendance === 'online' && $r->attendance_reason)<span class="text-xs font-semibold text-amber-700 dark:text-amber-300">{{ __('registration.attendance_asks_permission') }}</span>@endif
            </p>
            @if ($r->attendance_reason)<p class="mt-1.5 whitespace-pre-wrap text-ink"><span class="text-muted">{{ __('registration.attendance_reason') }}:</span> {{ $r->attendance_reason }}</p>@endif
        </div>
    @endif

    @if ($r->message)
        <p class="mt-3 text-sm text-ink whitespace-pre-wrap rounded-xl bg-surface-raised border border-line px-3 py-2"><span class="text-muted">{{ $r->scholarship ? __('registration.scholarship_reason') : __('enrollment.message') }}:</span> {{ $r->message }}</p>
    @endif

    @if (! $open && $r->decided_at)
        <p class="mt-3 text-xs text-muted">{{ __('enrollment.decided_by', ['name' => $r->decider?->staffName() ?? '—', 'date' => dt_label($r->decided_at)]) }}
            @if ($r->decision_note) — {{ $r->decision_note }}@endif</p>
    @endif

    @if ($r->status === $Req::PAYMENT_DUE)
        <p class="mt-4 rounded-xl border border-lapis/30 bg-lapis-tint/50 px-3 py-2 text-sm text-ink">
            {{ __('enrollment.payment_due_note', ['p' => bn($r->scholarship_granted), 'amount' => bn(number_format((int) $r->amountDue()))]) }}</p>
    @endif

    @if ($open)
        <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-start" x-data="{ rejecting: false }">
            @if ($r->status !== $Req::PAYMENT_DUE)
                <form method="POST" action="{{ route('admin.enrollment-requests.approve', $r) }}" class="flex flex-wrap items-stretch gap-2">
                    @csrf
                    @if ($grantFirst)
                        <label class="flex items-center gap-2 rounded-xl border border-line bg-surface-raised px-3 text-sm text-muted">
                            {{ __('enrollment.grant_percent') }}
                            <input type="number" name="scholarship_granted" min="1" max="100" required value="{{ $r->scholarship_percent ?? 100 }}"
                                   class="w-16 rounded-lg border border-line bg-card px-2 py-1 text-ink font-bold tabular-nums text-right"> %
                        </label>
                    @endif
                    @if ($r->attendance || $r->course?->attendance_choice)
                        <label class="flex items-center gap-2 rounded-xl border border-line bg-surface-raised px-3 py-1 text-sm text-muted">
                            {{ __('registration.attendance_allow') }}
                            <select name="attendance" class="rounded-lg border border-line bg-card py-1 pl-2 text-ink font-bold">
                                @unless ($r->attendanceMode())<option value="">{{ __('registration.attendance_unset') }}</option>@endunless
                                @foreach (\App\Models\Course::ATTENDANCES as $a)
                                    <option value="{{ $a }}" @selected($r->attendanceMode() === $a)>{{ __('registration.attendance_'.$a) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endif
                    <x-ui.button type="submit" class="flex-1"><x-ui.icon name="check" class="w-4 h-4" /> {{ $grantFirst ? __('enrollment.approve_scholarship') : __('enrollment.approve') }}</x-ui.button>
                </form>
            @endif
            <div :class="rejecting && 'sm:flex-1 sm:min-w-72 sm:max-w-md'">
                <x-ui.button type="button" variant="danger-outline" class="w-full sm:w-auto sm:min-w-32" x-show="!rejecting" @click="rejecting = true">{{ __('profile_requests.reject') }}</x-ui.button>
                <form method="POST" action="{{ route('admin.enrollment-requests.reject', $r) }}" x-show="rejecting" x-cloak class="space-y-2">
                    @csrf
                    <x-ui.textarea name="note" rows="2" maxlength="500" placeholder="{{ __('enrollment.decision_note_ph') }}" aria-label="{{ __('enrollment.decision_note_ph') }}"></x-ui.textarea>
                    <div class="flex gap-2">
                        <x-ui.button type="button" variant="secondary" size="sm" @click="rejecting = false">{{ __('ui.back') }}</x-ui.button>
                        <x-ui.button type="submit" size="sm" variant="danger" class="flex-1">{{ __('profile_requests.reject_confirm') }}</x-ui.button>
                    </div>
                </form>
            </div>
        </div>
        @if ($grantFirst && $r->course_fee)
            <p class="mt-2 text-xs text-muted">{{ __('enrollment.grant_hint', ['fee' => bn(number_format($r->course_fee))]) }}</p>
        @endif
    @endif

    @if ($mayCorrect)
        <div class="mt-4 flex flex-wrap gap-x-5 gap-y-2 border-t border-line pt-3 text-sm" x-data="{ panel: @js($retry ? 'fix' : null), kind: @js($v('fee_kind', $r->feeKind())) }">
            <x-ui.button type="button" size="sm" variant="secondary" class="btn-outline" @click="panel = panel === 'fix' ? null : 'fix'">
                <x-ui.icon name="edit" class="w-4 h-4" /> {{ __('enrollment.correct') }}</x-ui.button>
            @if (! $open)
                <x-ui.button type="button" size="sm" :variant="$approved ? 'danger-outline' : 'secondary'" :class="$approved ? '' : 'btn-outline'"
                        @click="panel = panel === 'decide' ? null : 'decide'">
                    <x-ui.icon name="flag" class="w-4 h-4" /> {{ $approved ? __('enrollment.revoke') : __('enrollment.approve_again') }}</x-ui.button>
            @endif

            <form x-show="panel === 'fix'" x-cloak method="POST" action="{{ route('admin.enrollment-requests.correct', $r) }}" class="w-full grid gap-3 sm:grid-cols-2 lg:grid-cols-4 rounded-xl border border-line p-3">
                @csrf @method('PUT')
                <input type="hidden" name="fix" value="{{ $r->id }}">
                @if ($r->course_fee)
                    <x-ui.field :label="__('enrollment.fee_kind')" name="fee_kind" :for="'fee_kind-'.$r->id" class="sm:col-span-2">
                        <x-ui.select name="fee_kind" :id="'fee_kind-'.$r->id" x-model="kind">
                            @foreach (['paid', 'fund_full', 'fund_part', 'scholarship', 'waived'] as $k)<option value="{{ $k }}" @selected($v('fee_kind', $r->feeKind()) === $k)>{{ __('admission.fee_'.$k) }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                    <x-ui.field :label="__('enrollment.fee_percent')" name="fee_percent" :for="'fee_percent-'.$r->id" x-show="kind === 'scholarship'" x-cloak>
                        <x-ui.input type="number" name="fee_percent" :id="'fee_percent-'.$r->id" min="1" max="100" :value="$v('fee_percent', $r->scholarship ? ($r->scholarship_granted ?? $r->scholarship_percent) : null)" />
                    </x-ui.field>
                @endif
                <x-ui.field :label="__('registration.phone')" name="phone" :for="'phone-'.$r->id" ><x-ui.input name="phone" :id="'phone-'.$r->id" dir="ltr" maxlength="30" :value="$v('phone', $r->phone)" /></x-ui.field>
                <x-ui.field :label="__('payments.account')" name="payment_account_id" :for="'payment_account_id-'.$r->id" x-show="kind !== 'waived'">
                    <x-ui.select name="payment_account_id" :id="'payment_account_id-'.$r->id">
                        <option value="">—</option>
                        @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected((int) $v('payment_account_id', $r->payment_account_id) === $a->id)>{{ $a->label }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('registration.method')" name="payment_method" :for="'payment_method-'.$r->id" x-show="kind !== 'waived'">
                    <x-ui.select name="payment_method" :id="'payment_method-'.$r->id">
                        <option value="">—</option>
                        @foreach ($Req::PAYMENT_METHODS as $m)<option value="{{ $m }}" @selected($v('payment_method', $r->payment_method) === $m)>{{ __('registration.method_'.$m) }}</option>@endforeach
                    </x-ui.select>
                </x-ui.field>
                <x-ui.field :label="__('registration.payer_number')" name="payer_number" :for="'payer_number-'.$r->id" x-show="kind !== 'waived'"><x-ui.input name="payer_number" :id="'payer_number-'.$r->id" dir="ltr" maxlength="30" :value="$v('payer_number', $r->payer_number)" /></x-ui.field>
                <x-ui.field :label="__('payments.ref_col')" name="trx_id" :for="'trx_id-'.$r->id" x-show="kind !== 'waived'"><x-ui.input name="trx_id" :id="'trx_id-'.$r->id" dir="ltr" maxlength="40" class="uppercase" :value="$v('trx_id', $r->trx_id)" /></x-ui.field>
                <x-ui.field :label="__('registration.amount')" name="amount" :for="'amount-'.$r->id" x-show="kind !== 'waived'"><x-ui.input name="amount" :id="'amount-'.$r->id" type="number" min="0" :value="$v('amount', $r->amount)" /></x-ui.field>
                <x-ui.field :label="__($r->course_fee ? 'admission.fund_amount' : 'payments.fund_amount_fix')" name="fund_amount" :for="'fund_amount-'.$r->id" :x-show="$fundShown"><x-ui.input name="fund_amount" :id="'fund_amount-'.$r->id" type="number" min="0" :value="$v('fund_amount', $r->fund_amount)" /></x-ui.field>
                <x-ui.field :label="__('registration.paid_on')" name="paid_on" :for="'paid_on-'.$r->id" x-show="kind !== 'waived'"><x-ui.input name="paid_on" :id="'paid_on-'.$r->id" type="date" :value="$v('paid_on', $r->paid_on?->format('Y-m-d'))" /></x-ui.field>
                @if ($r->course_fee && $r->feeKind() !== 'waived' && filled($r->amount))
                    <p x-show="kind === 'waived'" x-cloak class="sm:col-span-2 lg:col-span-4 text-sm font-semibold text-danger">{{ __('enrollment.waive_note') }}</p>
                @endif
                @if ($r->course?->attendance_choice || $r->attendanceMode())
                    {{-- Online / offline (owner 2026-12-25): fills it in for registrations made before the course asked --}}
                    <x-ui.field :label="__('registration.attendance')" name="attendance" :for="'attendance-'.$r->id">
                        <x-ui.select name="attendance" :id="'attendance-'.$r->id">
                            @unless ($r->attendanceMode())<option value="">{{ __('registration.attendance_unset') }}</option>@endunless
                            @foreach (\App\Models\Course::ATTENDANCES as $m)<option value="{{ $m }}" @selected($r->attendanceMode() === $m)>{{ __('registration.attendance_'.$m) }}</option>@endforeach
                        </x-ui.select>
                    </x-ui.field>
                @endif
                <div class="sm:col-span-2 lg:col-span-4 flex flex-wrap gap-2">
                    <x-ui.button type="submit" size="sm">{{ __('enrollment.correct_save') }}</x-ui.button>
                    <x-ui.button type="button" size="sm" variant="secondary" class="btn-outline" x-on:click="$el.closest('form').reset(); panel = null">{{ __('enrollment.cancel') }}</x-ui.button>
                </div>
            </form>

            @if (! $open)
                <form x-show="panel === 'decide'" x-cloak method="POST" action="{{ route('admin.enrollment-requests.decision', $r) }}" class="w-full space-y-2 rounded-xl border border-line p-3">
                    @csrf
                    <input type="hidden" name="status" value="{{ $approved ? $Req::REJECTED : $Req::APPROVED }}">
                    <p class="text-sm text-muted">{{ $approved ? __('enrollment.revoke_hint') : __('enrollment.approve_again_hint') }}</p>
                    <x-ui.textarea name="note" rows="2" maxlength="500" placeholder="{{ __('enrollment.decision_note_ph') }}" aria-label="{{ __('enrollment.decision_note_ph') }}"></x-ui.textarea>
                    <button type="submit" class="inline-flex items-center gap-2 rounded-xl px-4 py-2 text-sm font-semibold text-white {{ $approved ? 'bg-rose-600 hover:bg-rose-700' : 'bg-brand hover:bg-brand-strong' }}">
                        {{ $approved ? __('enrollment.revoke') : __('enrollment.approve_again') }}</button>
                    <x-ui.button type="button" size="sm" variant="secondary" class="btn-outline" x-on:click="$el.closest('form').reset(); panel = null">{{ __('enrollment.cancel') }}</x-ui.button>
                </form>
            @endif
        </div>
    @endif
</x-ui.card>
