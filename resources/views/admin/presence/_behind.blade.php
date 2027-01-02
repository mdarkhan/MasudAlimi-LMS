{{-- Students who miss most classes. $behind (PresenceOverview::behind()), $limit --}}
<ul class="divide-y divide-line">
    @foreach ($behind->take($limit) as $r)
        <li>
            <a href="{{ route('admin.courses.presence.student', [$r['course'], $r['student']]) }}" class="flex items-center gap-3 px-4 py-3 transition-colors hover:bg-surface-raised sm:px-5">
                <x-ui.avatar :user="$r['student']" size="sm" />
                <span class="min-w-0 grow">
                    <span class="block font-semibold leading-snug text-ink">{{ $r['student']->display_name }}</span>
                    <span class="block text-xs text-muted">{{ __('presence.roll', ['n' => bn($r['student']->roll)]) }} · {{ $r['course']->title }}</span>
                </span>
                <span class="shrink-0 text-right">
                    <span class="block font-bold tabular-nums text-danger">{{ bn($r['percent']) }}%</span>
                    <span class="block text-xs tabular-nums text-muted">{{ __('presence.present_of', ['present' => bn($r['present']), 'total' => bn($r['of'])]) }}</span>
                </span>
            </a>
        </li>
    @endforeach
</ul>
