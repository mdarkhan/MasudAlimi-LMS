{{-- One course's হাজিরা at a glance: the figure, the latest class and the next step. $c (PresenceOverview::courses()) --}}
@php $course = $c['course']; $latest = $c['latest']; @endphp
<div class="flex flex-col rounded-(--radius-card) border border-line bg-card p-4 shadow-(--shadow-soft) sm:p-5">
    <div class="flex items-start justify-between gap-3">
        <h3 class="min-w-0 font-bold leading-snug text-ink"><a href="{{ route('admin.courses.presence.index', $course) }}" class="tap-title hover:text-brand">{{ $course->title }}</a></h3>
        <span class="shrink-0 text-2xl font-black leading-none tabular-nums text-ink">{{ $c['percent'] === null ? '–' : bn($c['percent']).'%' }}</span>
    </div>
    <div class="mt-3">@include('admin.presence._bar', ['percent' => $c['percent']])</div>
    @if ($latest)
        <div class="mt-4 min-w-0 grow">
            <p class="text-xs text-muted">{{ $latest->presenceDate()->isToday() ? __('presence.today_class') : __('presence.latest_class').' · '.date_label($latest->presenceDate()) }}</p>
            <p class="font-semibold leading-snug text-ink">{{ $latest->title }}</p>
            <p class="mt-0.5 text-sm text-muted">{{ __('presence.here_of', ['n' => bn($c['here']), 'of' => bn($c['of'])]) }}@if ($c['unmarked'] > 0) · <span class="font-semibold text-amber-700 dark:text-amber-400">{{ __('presence.unmarked', ['n' => bn($c['unmarked'])]) }}</span>@endif</p>
        </div>
        <div class="mt-4 flex flex-wrap gap-2">
            <x-ui.button :href="route('admin.courses.presence.lesson', [$course, $latest])" size="sm"><x-ui.icon name="checklist" class="w-4 h-4" /> {{ __('presence.take_roll') }}</x-ui.button>
            <x-ui.button :href="route('admin.courses.presence.index', $course)" variant="secondary" size="sm" class="btn-outline">{{ __('presence.all_students') }}</x-ui.button>
        </div>
    @else
        <p class="mt-4 text-sm text-muted">{{ __('presence.no_classes') }}</p>
    @endif
</div>
