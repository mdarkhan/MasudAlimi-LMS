<x-ui.badge :color="$book->is_published ? 'success' : 'neutral'">{{ $book->is_published ? __('admin.published') : __('admin.draft') }}</x-ui.badge>
