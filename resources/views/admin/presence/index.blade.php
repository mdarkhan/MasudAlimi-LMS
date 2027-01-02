{{-- হাজিরা of every course (owner 2027-01-02): take the roll, who falls behind, who heard which class how much. --}}
<x-layout.admin :title="__('presence.heading')" :heading="__('presence.heading')">
    <div class="space-y-8">
        @if ($courses->isEmpty())
            <x-ui.card><x-ui.empty icon="checklist" :title="__('presence.no_students')" /></x-ui.card>
        @else
            <section aria-labelledby="pr-courses">
                <h2 id="pr-courses" class="mb-3 text-lg font-bold text-ink">{{ __('presence.by_course') }}</h2>
                <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($courses as $c)@include('admin.presence._course')@endforeach
                </div>
            </section>
            <div class="grid gap-6 lg:grid-cols-2 lg:items-start">
                <x-ui.card :padded="false">
                    <h2 class="border-b border-line px-4 py-3.5 font-bold text-ink sm:px-5">{{ __('presence.recent_title') }}</h2>
                    @if ($recent->isEmpty())
                        <p class="px-4 py-5 text-sm text-muted sm:px-5">{{ __('presence.recent_none') }}</p>
                    @else
                        <ul class="divide-y divide-line">
                            @foreach ($recent as $m)
                                @php $share = $m->percent(length: $m->kind === 'live' ? (int) $m->lesson->liveClass?->aired_seconds : null); @endphp
                                <li class="flex items-start gap-3 px-4 py-3 sm:px-5">
                                    <x-ui.avatar :user="$m->user" size="sm" />
                                    <div class="min-w-0 grow">
                                        <p class="font-semibold leading-snug text-ink">{{ $m->user->display_name }}</p>
                                        <p class="text-sm leading-snug text-ink">{{ $m->lesson->title }}</p>
                                        <p class="text-xs text-muted">{{ __('presence.kind_'.$m->kind) }} · {{ __('presence.minutes', ['n' => bn((int) ceil($m->played_seconds / 60))]) }} · {{ dt_label($m->last_at) }}</p>
                                        <div class="mt-1.5">@include('admin.presence._bar', ['percent' => $share])</div>
                                    </div>
                                    <span class="shrink-0 font-bold tabular-nums text-ink">{{ bn($share) }}%</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
                <x-ui.card :padded="false">
                    <h2 class="border-b border-line px-4 py-3.5 font-bold text-ink sm:px-5">{{ __('presence.behind_title') }} <x-ui.count :n="$behind->count()" class="ml-1 align-middle" /></h2>
                    @if ($behind->isEmpty())
                        <p class="px-4 py-5 text-sm text-muted sm:px-5">{{ __('presence.behind_none') }}</p>
                    @else
                        @include('admin.presence._behind', ['limit' => 20])
                    @endif
                </x-ui.card>
            </div>
        @endif
        @if ($others->isNotEmpty())
            <section aria-labelledby="pr-others">
                <h2 id="pr-others" class="mb-3 text-lg font-bold text-ink">{{ __('presence.other_courses') }}</h2>
                <x-ui.card :padded="false">
                    <ul class="divide-y divide-line">
                        @foreach ($others as $o)
                            <li><a href="{{ route('admin.courses.presence.index', $o) }}" class="flex items-center justify-between gap-3 px-4 py-3 transition-colors hover:bg-surface-raised sm:px-5">
                                <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1 font-semibold text-ink">{{ $o->title }} <x-course.kind :course="$o" /></span>
                                <span class="shrink-0 text-sm text-muted">{{ $o->presence_on ? __('presence.no_students_short') : __('presence.switched_off') }}</span>
                            </a></li>
                        @endforeach
                    </ul>
                </x-ui.card>
            </section>
        @endif
    </div>
</x-layout.admin>
