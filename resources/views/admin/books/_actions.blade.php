{{-- One book's row actions: at the end of the row on wide screens, under the title on phones. --}}
<form method="POST" action="{{ route('admin.books.publish', $book) }}">
    @csrf @method('PUT')
    <button class="row-action">{{ $book->is_published ? __('admin.unpublish') : __('admin.publish') }}</button>
</form>
<a href="{{ route('admin.books.edit', $book) }}" class="row-action is-main">{{ __('ui.edit') }}</a>
