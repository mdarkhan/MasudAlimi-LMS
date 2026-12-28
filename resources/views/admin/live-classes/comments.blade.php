{{-- What the listeners write beside a class (owner 2026-12-27). $class --}}
@php
    $shown = $class->showsComments();
    $ended = $shown && ! $class->isOpen();
    $goes = $ended ? app(\App\Services\Live\LiveCommentService::class)->goesAt($class) : null;
@endphp
<x-layout.admin :title="$class->title" :heading="$class->title">
    @if ($ended)
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.live-classes.comments.clear', $class) }}" data-confirm="{{ __('live.c_clear_confirm') }}">
                @csrf @method('DELETE')
                <x-ui.button type="submit" variant="danger-outline"><x-ui.icon name="trash" class="w-4 h-4" /> {{ __('live.c_clear') }}</x-ui.button>
            </form>
        </x-slot:actions>
    @endif
    <div class="max-w-3xl">
        @error('live_class')<x-ui.alert type="error" class="mb-4">{{ $message }}</x-ui.alert>@enderror
        <p class="mb-4 flex flex-wrap items-center gap-2 text-sm text-muted">@include('live._state') {{ dt_label($class->starts_at) }} · {{ $class->audienceLabel() }}</p>
        @if ($goes)<p class="mb-4 text-sm text-muted">{{ __('live.c_goes', ['date' => date_label($goes)]) }}</p>@endif
        @if ($shown)
            <div class="lc-tall">@include('live._comments')</div>
        @else
            <x-ui.card><x-ui.empty :title="__('live.c_none')" /></x-ui.card>
        @endif
    </div>
</x-layout.admin>
