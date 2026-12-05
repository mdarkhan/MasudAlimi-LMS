@php
    $current = app()->getLocale();
    $options = ['bn' => 'বাং', 'en' => 'EN'];
@endphp

{{-- iOS segmented control: a recessed track, the current language on a raised thumb. --}}
<div class="segmented" role="group" aria-label="ভাষা / Language">
    @foreach ($options as $code => $label)
        <form method="POST" action="{{ route('locale.update') }}">
            @csrf
            <input type="hidden" name="locale" value="{{ $code }}">
            <button type="submit" class="segmented-item" aria-current="{{ $current === $code ? 'true' : 'false' }}">{{ $label }}</button>
        </form>
    @endforeach
</div>
