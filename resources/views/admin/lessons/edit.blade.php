<x-layout.admin :title="__('lessons.edit_lesson')" :heading="__('lessons.edit_lesson')">
    <x-ui.breadcrumbs :items="[__('nav.lessons') => route('admin.lessons.index'), $lesson->title => null]" class="mb-5" />
    @if (\App\Support\Features::on('live_classes') && $lesson->liveClass?->isRecorded() && $lesson->liveClass->stateAt() === \App\Models\LiveClass::ENDED)
        <div class="mb-6">@include('admin.live-classes._recordings', ['class' => $lesson->liveClass, 'auto' => true])</div>
    @endif
    <form method="POST" action="{{ route('admin.lessons.update', $lesson) }}">
        @csrf @method('PUT')
        @include('admin.lessons._form')
        <div class="flex justify-between gap-3 mt-6">
            <x-ui.button type="submit" form="lesson-delete" variant="ghost" class="text-danger">{{ __('ui.delete') }}</x-ui.button>
            <div class="flex gap-3">
                <x-ui.button :href="route('admin.lessons.index')" variant="ghost">{{ __('ui.cancel') }}</x-ui.button>
                <x-ui.button type="submit">{{ __('admin.save_changes') }}</x-ui.button>
            </div>
        </div>
    </form>
    <form id="lesson-delete" method="POST" action="{{ route('admin.lessons.destroy', $lesson) }}" class="hidden"
          data-confirm="{{ __('admin.confirm_delete_lesson') }}">
        @csrf @method('DELETE')
    </form>
</x-layout.admin>
