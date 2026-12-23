<x-ui.badge :color="$course->is_published ? 'success' : 'neutral'">{{ $course->is_published ? __('admin.published') : __('admin.draft') }}</x-ui.badge>
