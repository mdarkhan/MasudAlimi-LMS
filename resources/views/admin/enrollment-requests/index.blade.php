<x-layout.admin :title="__('enrollment.admin_title')" :heading="__('enrollment.admin_title')">
    <p class="text-sm text-muted mb-5">{{ __('enrollment.admin_hint') }}</p>

    @if ($pending->isEmpty())
        <x-ui.card><x-ui.empty :title="__('enrollment.none')" /></x-ui.card>
    @else
        <div class="space-y-4">
            @foreach ($pending as $r)
                <x-ui.card>
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <a href="{{ route('admin.students.show', $r->student) }}" class="font-bold text-ink hover:text-brand">{{ $r->student->display_name }}</a>
                            <span class="text-sm text-muted tabular-nums"> · {{ __('students.roll_col') }} {{ bn($r->student->roll) }}</span>
                            <p class="text-sm text-muted mt-0.5">{{ $r->student->phone }}@if ($r->student->email) · {{ $r->student->email }}@endif</p>
                        </div>
                        <div class="text-right">
                            <x-ui.badge color="brand">{{ $r->course->title }}</x-ui.badge>
                            <p class="text-xs text-muted tabular-nums mt-1">{{ dt_label($r->created_at) }}</p>
                        </div>
                    </div>

                    @if ($r->message)
                        <p class="mt-3 text-sm text-ink whitespace-pre-wrap rounded-xl bg-surface-raised border border-line px-3 py-2"><span class="text-muted">{{ __('enrollment.message') }}:</span> {{ $r->message }}</p>
                    @endif

                    <div class="mt-4 grid gap-3 sm:grid-cols-2" x-data="{ rejecting: false }">
                        <form method="POST" action="{{ route('admin.enrollment-requests.approve', $r) }}" class="flex">
                            @csrf
                            <x-ui.button type="submit" class="w-full"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('enrollment.approve') }}</x-ui.button>
                        </form>
                        <div>
                            <x-ui.button type="button" variant="secondary" class="w-full" x-show="!rejecting" @click="rejecting = true">{{ __('enrollment.reject') }}</x-ui.button>
                            <form method="POST" action="{{ route('admin.enrollment-requests.reject', $r) }}" x-show="rejecting" x-cloak class="space-y-2">
                                @csrf
                                <x-ui.textarea name="note" rows="2" maxlength="500" placeholder="{{ __('enrollment.decision_note_ph') }}"></x-ui.textarea>
                                <div class="flex gap-2">
                                    <x-ui.button type="button" variant="secondary" size="sm" @click="rejecting = false">{{ __('ui.cancel') }}</x-ui.button>
                                    <button type="submit" class="flex-1 inline-flex items-center justify-center gap-2 text-sm font-semibold px-3 py-1.5 rounded-xl border border-rose-500/50 text-rose-600 bg-card hover:bg-rose-600 hover:text-white hover:border-rose-600 transition-colors">{{ __('enrollment.reject') }}</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </x-ui.card>
            @endforeach
        </div>
    @endif

    @if ($recent->isNotEmpty())
        <h2 class="font-bold text-ink mt-8 mb-3">{{ __('enrollment.tab_decided') }}</h2>
        <x-ui.table>
            <x-slot:head>
                <th class="px-4 py-3">{{ __('enrollment.student') }}</th>
                <th class="px-4 py-3">{{ __('enrollment.course') }}</th>
                <th class="px-4 py-3 text-center">{{ __('ui.status') }}</th>
                <th class="px-4 py-3">{{ __('profile_requests.decided_by') }}</th>
            </x-slot:head>
            @foreach ($recent as $r)
                <tr class="border-t border-line">
                    <td class="px-4 py-3">{{ $r->student?->display_name }} <span class="text-muted tabular-nums">· {{ bn($r->student?->roll) }}</span></td>
                    <td class="px-4 py-3">{{ $r->course?->title }}</td>
                    <td class="px-4 py-3 text-center">
                        <x-ui.badge :color="$r->status === 'approved' ? 'success' : 'danger'">{{ __('enrollment.status_'.$r->status) }}</x-ui.badge>
                    </td>
                    <td class="px-4 py-3 text-sm text-muted">{{ __('enrollment.decided_by', ['name' => $r->decider?->display_name ?? '—', 'date' => dt_label($r->decided_at)]) }}</td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-layout.admin>
