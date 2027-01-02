{{-- $rows = the lessons shown --}}
<x-ui.table>
    <x-slot:head>
        <th class="px-4 py-3 text-center align-middle"><x-ui.sort-link sort="title" :current="$sort->key" :dir="$sort->dir" :label="__('courses.title')" /></th>
        <th class="px-4 py-3 text-center align-middle hidden md:table-cell"><x-ui.sort-link sort="course" :current="$sort->key" :dir="$sort->dir" :label="__('admin.course')" /></th>
        <th class="px-4 py-3 text-center align-middle hidden sm:table-cell"><x-ui.sort-link sort="date" :current="$sort->key" :dir="$sort->dir" :label="__('lessons.date')" /></th>
        <th class="px-4 py-3 text-center align-middle hidden lg:table-cell"><x-ui.sort-link sort="views" :current="$sort->key" :dir="$sort->dir" :label="__('lessons.viewed_by_col')" /></th>
        <th class="px-4 py-3 text-center align-middle hidden md:table-cell">{{ __('ui.status') }}</th>
        <th class="px-4 py-3 align-middle hidden md:table-cell"><span class="sr-only">{{ __('ui.actions') }}</span></th>
    </x-slot:head>
    @foreach ($rows as $lesson)
        <tr>
            <td class="px-4 py-3">
                <p class="font-semibold text-ink">{{ $lesson->title }}</p>
                <div class="flex items-center gap-2 mt-0.5">
                    @if ($live = $lesson->activeLive())@include('live._state', ['class' => $live])<span class="text-xs text-muted">{{ dt_label($live->starts_at) }}</span>@endif
                    @if ($lesson->video_url)<span class="text-xs text-muted flex items-center gap-0.5"><x-ui.icon name="video" class="w-3 h-3" /> {{ __('lessons.video_url') }}</span>@endif
                    @if ($lesson->embedUrl() || $lesson->media_provider === 'r2')<span class="text-xs text-muted flex items-center gap-0.5"><x-ui.icon name="volume" class="w-3 h-3" /> {{ __('lessons.audio') }}</span>@endif
                </div>
                {{-- Phones: status and actions sit under the title, so nothing hides off to the right. --}}
                <div class="md:hidden mt-1.5 flex flex-wrap items-center gap-2">
                    <x-ui.badge :color="$lesson->is_published ? 'success' : 'neutral'">{{ $lesson->is_published ? __('admin.published') : __('admin.draft') }}</x-ui.badge>
                    @include('admin.lessons._actions')
                </div>
            </td>
            <td class="px-4 py-3 text-center align-middle text-muted hidden md:table-cell">{{ $lesson->course->title }}</td>
            <td class="px-4 py-3 text-center align-middle text-muted hidden sm:table-cell">{{ $lesson->date_label ?? '—' }}</td>
            <td class="px-4 py-3 text-center align-middle text-muted tabular-nums hidden lg:table-cell">{{ bn($lesson->views_count) }}/{{ bn($activeStudentCount) }}</td>
            <td class="px-4 py-3 text-center align-middle hidden md:table-cell"><x-ui.badge :color="$lesson->is_published ? 'success' : 'neutral'">{{ $lesson->is_published ? __('admin.published') : __('admin.draft') }}</x-ui.badge></td>
            <td class="px-4 py-3 hidden md:table-cell">
                <div class="flex items-center justify-end gap-1.5">@include('admin.lessons._actions')</div>
            </td>
        </tr>
    @endforeach
</x-ui.table>
