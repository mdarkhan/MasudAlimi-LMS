{{-- One class's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.lessons.publish', $lesson) }}">
    @csrf @method('PUT')
    <button class="row-action">{{ $lesson->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
@if ($lesson->activeLive()?->isAudio())<a href="{{ route('admin.live-classes.studio', $lesson->activeLive()) }}" class="row-action">{{ __('live.go_studio') }}</a>@endif
<a href="{{ route('admin.lessons.edit', $lesson) }}" class="row-action is-main">{{ __('ui.edit') }}</a>
