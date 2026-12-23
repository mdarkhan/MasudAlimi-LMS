<x-layout.admin :title="__('certificates.admin_heading', ['course' => $course->title])" :heading="__('certificates.admin_heading', ['course' => $course->title])">
    <p class="text-sm text-muted mb-5 max-w-3xl">{{ __('certificates.admin_intro') }}</p>

    @if ($rows->isEmpty())
        <x-ui.card><x-ui.empty :title="__('certificates.none')" /></x-ui.card>
    @else
        <form method="POST" action="{{ route('admin.courses.certificates.issue', $course) }}"
              x-data="{ picked: [], eligible: @js($rows->filter(fn ($r) => $r->eligible && ! ($r->certificate && ! $r->certificate->revoked_at))->map(fn ($r) => (string) $r->user->id)->values()) }">
            @csrf
            <div class="flex flex-wrap items-center gap-3 mb-3">
                <button type="button" class="tap text-sm font-semibold text-brand" @click="picked = [...eligible]">{{ __('certificates.select_eligible') }}</button>
                <x-ui.button type="submit" size="sm" ::disabled="picked.length === 0"><x-ui.icon name="certificate" class="w-4 h-4" /> {{ __('certificates.issue_selected') }} (<span x-text="picked.length"></span>)</x-ui.button>
            </div>
            <div class="overflow-x-auto rounded-2xl border border-line bg-card">
                <table class="w-full text-sm">
                    <thead class="text-xs text-muted bg-surface-raised/60">
                        <tr>
                            <th class="w-10 px-3 py-2"></th>
                            <th class="text-start px-3 py-2">{{ __('certificates.student') }}</th>
                            <th class="text-end px-3 py-2 hidden sm:table-cell">{{ __('certificates.lessons') }}</th>
                            <th class="text-end px-3 py-2 hidden sm:table-cell">{{ __('certificates.exams') }}</th>
                            <th class="text-end px-3 py-2 hidden sm:table-cell">{{ __('certificates.score') }}</th>
                            <th class="text-start px-3 py-2">{{ __('certificates.status') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($rows as $r)
                            @php $c = $r->certificate; $active = $c && ! $c->revoked_at; @endphp
                            <tr>
                                <td class="px-3 py-2 text-center">
                                    @unless ($active)<label class="-m-2 p-2 inline-block cursor-pointer"><input type="checkbox" name="user_ids[]" value="{{ $r->user->id }}" x-model="picked" class="block w-4 h-4 accent-[var(--color-brand)]" aria-label="{{ $r->user->display_name }}"></label>@endunless
                                </td>
                                <td class="px-3 py-2">
                                    <span class="font-semibold text-ink">{{ $r->user->display_name }}</span>
                                    <span class="text-xs text-muted">· {{ __('dashboard.roll') }} {{ bn($r->user->roll) }}</span>
                                    <span class="sm:hidden block text-xs text-muted tabular-nums">{{ __('certificates.lessons') }} {{ bn($r->lessons_done) }}/{{ bn($r->lessons_total) }} · {{ __('certificates.exams') }} {{ bn($r->exams_taken) }}/{{ bn($r->exams_total) }} · {{ __('certificates.score') }} {{ $r->percent === null ? '—' : bn($r->percent).'%' }}</span>
                                </td>
                                <td class="px-3 py-2 text-end tabular-nums hidden sm:table-cell">{{ bn($r->lessons_done) }}/{{ bn($r->lessons_total) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums hidden sm:table-cell">{{ bn($r->exams_taken) }}/{{ bn($r->exams_total) }}</td>
                                <td class="px-3 py-2 text-end tabular-nums hidden sm:table-cell">{{ $r->percent === null ? '—' : bn($r->percent).'%' }}</td>
                                <td class="px-3 py-2">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($active)
                                            <x-ui.badge color="success">{{ __('certificates.issued_badge') }}</x-ui.badge>
                                            <a href="{{ route('certificates.verify', $c->code) }}" target="_blank" class="tap text-xs text-brand font-semibold">{{ $c->serial }}</a>
                                            <button type="submit" form="revoke-{{ $c->id }}" class="tap text-xs text-danger font-semibold">{{ __('certificates.revoke') }}</button>
                                        @else
                                            @if ($c)<x-ui.badge color="danger">{{ __('certificates.revoked_badge') }}</x-ui.badge>@endif
                                            @if ($r->eligible)<x-ui.badge color="brand">{{ __('certificates.eligible') }}</x-ui.badge>@endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </form>
        @foreach ($rows as $r)
            @if ($r->certificate && ! $r->certificate->revoked_at)
                <form id="revoke-{{ $r->certificate->id }}" method="POST" action="{{ route('admin.certificates.revoke', $r->certificate) }}" data-confirm="{{ __('certificates.revoke_confirm') }}" class="hidden">@csrf</form>
            @endif
        @endforeach
    @endif
</x-layout.admin>
