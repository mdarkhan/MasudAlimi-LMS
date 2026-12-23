{{-- One class's row actions: at the end of the row on wide screens, under the title on phones. --}}
@php $state = $class->stateAt(); @endphp
@if (in_array($state, ['upcoming', 'open'], true))
    @if ($class->isAudio())<a href="{{ route('admin.live-classes.studio', $class) }}" class="row-action is-main">{{ __('live.go_studio') }}</a>@endif
    @if ($class->url)<a href="{{ $class->url }}" target="_blank" rel="noopener noreferrer" class="row-action">{{ __('live.open_link') }}</a>@endif
    @if ($state === 'open')
        <form method="POST" action="{{ route('admin.live-classes.end', $class) }}" data-confirm="{{ __('live.end_confirm') }}">@csrf @method('PUT')<button class="row-action">{{ __('live.end') }}</button></form>
    @endif
    <form method="POST" action="{{ route('admin.live-classes.cancel', $class) }}" data-confirm="{{ __('live.cancel_confirm') }}">@csrf @method('PUT')<button class="row-action">{{ __('live.cancel') }}</button></form>
    @if ($class->series_id)
        <form method="POST" action="{{ route('admin.live-classes.cancel', $class) }}" data-confirm="{{ __('live.cancel_all_confirm') }}">@csrf @method('PUT')<input type="hidden" name="following" value="1"><button class="row-action">{{ __('live.cancel_all') }}</button></form>
    @endif
@else
    @if ($state === 'ended' && $class->isRecorded())<a href="{{ route('admin.live-classes.studio', $class) }}" class="row-action is-main">{{ __('live.rec_heading') }}</a>@endif
    <form method="POST" action="{{ route('admin.live-classes.destroy', $class) }}" data-confirm="{{ __('live.delete_confirm') }}">@csrf @method('DELETE')<button class="row-action">{{ __('live.delete') }}</button></form>
@endif
@if ($state !== 'cancelled')<a href="{{ route('admin.live-classes.edit', $class) }}" class="row-action is-main">{{ __('ui.edit') }}</a>@endif
