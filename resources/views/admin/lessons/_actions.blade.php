{{-- One class's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.lessons.publish', $lesson) }}">
    @csrf @method('PUT')
    <button class="row-action">{{ $lesson->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
@if ($lesson->activeLive()?->isAudio())<a href="{{ route('admin.live-classes.studio', $lesson->activeLive()) }}" class="row-action">{{ __('live.go_studio') }}</a>@endif
@if ($lesson->is_published && $lesson->presence_on && $lesson->course?->presence_on && \App\Support\Features::on('presence') && auth()->user()->hasPermission('presence.manage'))<a href="{{ route('admin.courses.presence.lesson', [$lesson->course, $lesson]) }}" class="row-action">{{ __('presence.heading') }}</a>@endif
<a href="{{ route('admin.lessons.edit', $lesson) }}" class="row-action is-main">{{ __('ui.edit') }}</a>
