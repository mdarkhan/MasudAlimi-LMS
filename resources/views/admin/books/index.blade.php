<x-layout.admin :title="__('nav.books')" :heading="__('books.admin_heading')">
    <x-slot:actions>
        <x-ui.button :href="route('admin.books.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('books.new_book') }}</x-ui.button>
    </x-slot:actions>
    @if ($books->isEmpty())
        <x-ui.card><x-ui.empty :title="__('books.no_books')"><x-slot:action><x-ui.button :href="route('admin.books.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('books.new_book') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        <x-ui.table :actions="true">
            <x-slot:head>
                <th class="px-4 py-3">{{ __('admin.order') }}</th>
                <th class="px-4 py-3"></th>
                <th class="px-4 py-3">{{ __('books.title') }}</th>
                <th class="px-4 py-3 hidden sm:table-cell">{{ __('books.author') }}</th>
                <th class="px-4 py-3 text-right hidden md:table-cell">{{ __('books.purchase_links_heading') }}</th>
                <th class="px-4 py-3 hidden sm:table-cell">{{ __('ui.status') }}</th>
                <th class="px-4 py-3 hidden sm:table-cell"></th>
            </x-slot:head>
            @foreach ($books as $book)
                <tr>
                    <td class="px-2 sm:px-4 py-3" data-reorder>
                        <div class="flex flex-col sm:flex-row items-center gap-1 sm:gap-2">
                            <span class="text-muted tabular-nums w-4 text-center">{{ bn($book->sort_order) }}</span>
                            <div class="inline-flex items-center gap-0.5">
                                <form method="POST" action="{{ route('admin.books.move', [$book, 'up']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->first)
                                            class="p-1.5 sm:p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_up') }}" title="{{ __('courses.move_up') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 -rotate-90" />
                                    </button>
                                </form>
                                <form method="POST" action="{{ route('admin.books.move', [$book, 'down']) }}">
                                    @csrf @method('PUT')
                                    <button type="submit" @disabled($loop->last)
                                            class="p-1.5 sm:p-1 rounded text-muted enabled:hover:text-brand enabled:hover:bg-brand-tint disabled:opacity-25 disabled:cursor-not-allowed transition-colors"
                                            aria-label="{{ __('courses.move_down') }}" title="{{ __('courses.move_down') }}">
                                        <x-ui.icon name="chevron" class="w-4 h-4 rotate-90" />
                                    </button>
                                </form>
                            </div>
                        </div>
                    </td>
                    <td class="px-1 sm:px-4 py-3">
                        @if ($book->coverUrl())
                            <img src="{{ $book->coverUrl() }}" alt="" class="w-8 h-11 min-w-8 max-w-none object-cover rounded border border-line" loading="lazy" decoding="async">
                        @else
                            <div class="w-8 h-11 min-w-8 rounded border border-line bg-brand-tint text-brand grid place-items-center"><x-ui.icon name="book" class="w-4 h-4" /></div>
                        @endif
                    </td>
                    <td class="px-4 py-3 font-semibold text-ink">
                        {{ $book->title }}
                        {{-- Phones: status and actions sit under the title, so nothing hides off to the right. --}}
                        <div class="sm:hidden mt-1.5 flex flex-wrap items-center gap-2">
                            @include('admin.books._status')
                            @include('admin.books._actions')
                        </div>
                    </td>
                    <td class="px-4 py-3 text-muted hidden sm:table-cell">{{ $book->author }}</td>
                    <td class="px-4 py-3 text-right text-ink tabular-nums hidden md:table-cell">{{ bn($book->purchase_links_count) }}</td>
                    <td class="px-4 py-3 hidden sm:table-cell">@include('admin.books._status')</td>
                    <td class="px-4 py-3 hidden sm:table-cell">
                        <div class="flex items-center justify-end gap-3">@include('admin.books._actions')</div>
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    @endif
</x-layout.admin>
