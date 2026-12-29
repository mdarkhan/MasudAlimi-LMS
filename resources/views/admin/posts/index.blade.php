@php
    $statusTone = ['draft' => 'neutral', 'published' => 'success', 'archived' => 'warning'];
@endphp

<x-layout.admin :title="__('posts.heading')" :heading="__('posts.heading')">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            <x-ui.button :href="route('admin.posts.categories.index')" variant="secondary">{{ __('posts.categories') }}</x-ui.button>
            <x-ui.button :href="route('admin.posts.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('posts.create') }}</x-ui.button>
        </div>
    </x-slot:actions>
    <form method="GET" class="grid gap-3 sm:grid-cols-4 mb-5">
        <x-ui.select name="status" aria-label="{{ __('posts.status') }}">
            <option value="">{{ __('posts.status') }}: {{ __('posts.all') }}</option>
            @foreach (['draft','published','archived'] as $s)
                <option value="{{ $s }}" @selected($filters['status'] === $s)>{{ __('posts.status_'.$s) }}</option>
            @endforeach
        </x-ui.select>
        <x-ui.select name="category" aria-label="{{ __('posts.category') }}">
            <option value="">{{ __('posts.category') }}: {{ __('posts.all') }}</option>
            @foreach ($categories as $c)
                <option value="{{ $c->id }}" @selected($filters['category'] == $c->id)>{{ $c->name }}</option>
            @endforeach
        </x-ui.select>
        <x-ui.input type="search" enterkeyhint="search" name="q" value="{{ $filters['q'] }}" placeholder="{{ __('posts.search') }}" aria-label="{{ __('posts.search') }}" />
        <x-ui.button type="submit" variant="secondary" class="sm:justify-self-start">{{ __('ui.search') }}</x-ui.button>
    </form>

    @if ($posts->isEmpty())
        <x-ui.card><x-ui.empty :title="__('posts.none')"><x-slot:action><x-ui.button :href="route('admin.posts.create')"><x-ui.icon name="plus" class="w-4 h-4" /> {{ __('posts.create') }}</x-ui.button></x-slot:action></x-ui.empty></x-ui.card>
    @else
        <div class="relative overflow-x-auto rounded-2xl border border-line">
            <table class="w-full text-sm">
                <thead class="bg-surface-raised text-muted">
                    <tr>
                        <th scope="col" class="px-4 py-2.5 text-start font-semibold"><x-ui.sort-link sort="title" :current="$sort->key" :dir="$sort->dir" :label="__('posts.title')" /></th>
                        <th scope="col" class="hidden sm:table-cell px-4 py-2.5 text-start font-semibold"><x-ui.sort-link sort="category" :current="$sort->key" :dir="$sort->dir" :label="__('posts.category')" /></th>
                        <th scope="col" class="hidden sm:table-cell px-4 py-2.5 text-start font-semibold"><x-ui.sort-link sort="status" :current="$sort->key" :dir="$sort->dir" :label="__('posts.status')" /></th>
                        <th scope="col" class="hidden sm:table-cell px-4 py-2.5"><span class="sr-only">actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($posts as $post)
                        <tr class="hover:bg-surface-raised/50">
                            <td class="px-4 py-3">
                                <a href="{{ route('admin.posts.edit', $post) }}" class="tap-title font-medium text-ink hover:text-brand">{{ $post->title }}</a>
                                <div class="text-xs text-muted">{{ $post->author?->display_name }}</div>
                                {{-- Phones: category, status and actions sit under the title, so nothing hides off to the right. --}}
                                <div class="sm:hidden mt-2 flex flex-wrap items-center gap-1.5">
                                    <x-ui.badge :color="$statusTone[$post->status] ?? 'neutral'">{{ __('posts.status_'.$post->status) }}</x-ui.badge>
                                    @if ($post->category)<x-ui.badge>{{ $post->category->name }}</x-ui.badge>@endif
                                </div>
                                <div class="sm:hidden mt-2 flex flex-wrap items-center gap-1.5">@include('admin.posts._actions')</div>
                            </td>
                            <td class="hidden sm:table-cell px-4 py-3 text-muted">{{ $post->category?->name }}</td>
                            <td class="hidden sm:table-cell px-4 py-3"><x-ui.badge :color="$statusTone[$post->status] ?? 'neutral'">{{ __('posts.status_'.$post->status) }}</x-ui.badge></td>
                            <td class="hidden sm:table-cell px-4 py-3">
                                <div class="flex items-center justify-end gap-1.5">@include('admin.posts._actions')</div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $posts->links('components.pagination-admin') }}</div>
    @endif
</x-layout.admin>
