{{-- One book's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.books.publish', $book) }}">
    @csrf @method('PUT')
    <button class="tap text-xs font-semibold text-muted hover:text-brand">{{ $book->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
<a href="{{ route('admin.books.edit', $book) }}" class="tap text-brand font-semibold hover:underline text-sm">{{ __('ui.edit') }}</a>
