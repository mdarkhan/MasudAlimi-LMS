{{-- One course's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.courses.publish', $course) }}">
    @csrf @method('PUT')
    <button class="row-action">{{ $course->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
<a href="{{ route('admin.courses.students.index', $course) }}" class="row-action">{{ __('courses.students_link') }}</a>
@if (\App\Support\Features::on('presence') && auth()->user()->hasPermission('presence.manage'))
    <a href="{{ route('admin.courses.presence.index', $course) }}" class="row-action">{{ __('presence.admin_link') }}</a>
@endif
@if (\App\Support\Features::on('certificates'))
    <a href="{{ route('admin.courses.certificates.index', $course) }}" class="row-action">{{ __('certificates.admin_link') }}</a>
@endif
<a href="{{ route('admin.courses.edit', $course) }}" class="row-action is-main">{{ __('ui.edit') }}</a>
