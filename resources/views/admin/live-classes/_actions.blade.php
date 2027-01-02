{{-- One class's row actions: at the end of the row on wide screens, under the title on phones. The next step is a button, the rest
     is in the "⋯" menu, and ending a class is kept apart from cancelling it. --}}
@php
    $state = $class->stateAt();
    $current = in_array($state, ['upcoming', 'open'], true);
    $main = match (true) {
        $current && $class->isAudio() => 'studio',
        $current && $class->url !== null => 'link',
        $state === 'ended' && $class->isRecorded() => 'recording',
        $state !== 'cancelled' => 'edit',
        default => 'delete',
    };
@endphp
<div class="flex items-center gap-1.5">
    @switch ($main)
        @case ('studio')<a href="{{ route('admin.live-classes.studio', $class) }}" class="row-action is-main">{{ __('live.go_studio') }}</a>@break
        @case ('link')<a href="{{ $class->url }}" target="_blank" rel="noopener noreferrer" class="row-action is-main">{{ __('live.open_link') }}</a>@break
        @case ('recording')<a href="{{ route('admin.live-classes.studio', $class) }}" class="row-action is-main">{{ __('live.rec_heading') }}</a>@break
        @case ('edit')<a href="{{ route('admin.live-classes.edit', $class) }}" class="row-action is-main">{{ __('ui.edit') }}</a>@break
        @default<form method="POST" action="{{ route('admin.live-classes.destroy', $class) }}" data-confirm="{{ __('live.delete_confirm') }}">@csrf @method('DELETE')<button class="row-action is-danger">{{ __('live.delete') }}</button></form>
    @endswitch
    @if ($state === 'open' && ! $class->isAudio() && $class->hasComments())<a href="{{ route('admin.live-classes.comments', $class) }}" class="row-action">{{ __('live.c_title') }}</a>@endif
    @if ($main !== 'delete')
        <div x-data="popMenu">
            <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="menu"
                    class="press size-9 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5" :class="open && 'bg-ink/5 text-ink'" aria-label="{{ __('ui.actions') }}: {{ $class->title }}">
                <x-ui.icon name="more" class="w-5 h-5" />
            </button>
            <div x-ref="panel" x-show="open" x-cloak :style="style" @click.outside="close()" role="menu"
                 x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
                 x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
                 class="glass-panel menu-panel w-56 text-left">
                @if ($main !== 'edit')<a href="{{ route('admin.live-classes.edit', $class) }}" class="menu-item" role="menuitem"><x-ui.icon name="edit" />{{ __('ui.edit') }}</a>@endif
                @if ($state === 'upcoming' && $main === 'link')
                    <form method="POST" action="{{ route('admin.live-classes.start-now', $class) }}" data-confirm="{{ __('live.start_now_confirm', ['time' => dt_label($class->starts_at)]) }}">@csrf @method('PUT')<button class="menu-item" role="menuitem"><x-ui.icon name="video" />{{ __('live.start_now') }}</button></form>
                @endif
                @if ($state === 'ended' && $class->hasComments())<a href="{{ route('admin.live-classes.comments', $class) }}" class="menu-item" role="menuitem"><x-ui.icon name="message" />{{ __('live.c_title') }}</a>@endif
                @if ($state === 'open')
                    <form method="POST" action="{{ route('admin.live-classes.end', $class) }}" data-confirm="{{ __('live.end_confirm') }}">@csrf @method('PUT')<button class="menu-item" role="menuitem"><x-ui.icon name="check" />{{ __('live.end') }}</button></form>
                @endif
                @if ($main !== 'edit' || $state === 'open')<div class="menu-sep"></div>@endif
                @if ($current)
                    <form method="POST" action="{{ route('admin.live-classes.cancel', $class) }}" data-confirm="{{ __('live.cancel_confirm') }}">@csrf @method('PUT')<button class="menu-item is-danger" role="menuitem"><x-ui.icon name="close" />{{ __('live.cancel') }}</button></form>
                    @if ($class->series_id)
                        <form method="POST" action="{{ route('admin.live-classes.cancel', $class) }}" data-confirm="{{ __('live.cancel_all_confirm') }}">@csrf @method('PUT')<input type="hidden" name="following" value="1"><button class="menu-item is-danger" role="menuitem"><x-ui.icon name="close" />{{ __('live.cancel_all') }}</button></form>
                    @endif
                @else
                    <form method="POST" action="{{ route('admin.live-classes.destroy', $class) }}" data-confirm="{{ __('live.delete_confirm') }}">@csrf @method('DELETE')<button class="menu-item is-danger" role="menuitem"><x-ui.icon name="trash" />{{ __('live.delete') }}</button></form>
                @endif
            </div>
        </div>
    @endif
</div>
