{{-- Status badge for a feedback form: draft / open / closed (an open form past closes_at reads as closed). --}}
@php
    $state = $form->effectiveStatus();
    $color = ['draft' => 'neutral', 'open' => 'success', 'closed' => 'warning'][$state] ?? 'neutral';
@endphp
<x-ui.badge :color="$color">
    @if ($state === 'open')<span class="w-1.5 h-1.5 rounded-full bg-current animate-pulse"></span>@endif
    {{ __('feedback.status_'.$state) }}
</x-ui.badge>
