{{-- One course's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.courses.publish', $course) }}">
    @csrf @method('PUT')
    <button class="tap text-xs font-semibold text-muted hover:text-brand">{{ $course->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
<a href="{{ route('admin.courses.students.index', $course) }}" class="tap text-muted font-semibold hover:text-brand text-sm">{{ __('courses.students_link') }}</a>
@if (\App\Support\Features::on('certificates'))
    <a href="{{ route('admin.courses.certificates.index', $course) }}" class="tap text-muted font-semibold hover:text-brand text-sm">{{ __('certificates.admin_link') }}</a>
@endif
<a href="{{ route('admin.courses.edit', $course) }}" class="tap text-brand font-semibold hover:underline text-sm">{{ __('ui.edit') }}</a>
