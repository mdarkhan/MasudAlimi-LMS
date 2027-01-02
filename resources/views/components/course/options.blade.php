@props(['courses', 'selected' => null, 'value' => 'id', 'prefix' => '', 'label' => null, 'grouped' => false])
{{-- The courses inside a <select> (owner 2027-01-02): paid first, then free, under their own headings. $courses come from Course::inOrder().
     The headings are left out when all are of one kind, unless grouped. $label = a closure for a longer text than the title. --}}
@php
    $kinds = collect($courses)->groupBy(fn ($c) => data_get($c, 'is_free') ? 'free' : 'paid');
    $headed = $grouped || $kinds->count() > 1;
@endphp
@foreach (['paid', 'free'] as $kind)
    @continue(! $kinds->has($kind))
    @if ($headed)<optgroup label="{{ __('courses.section_'.$kind) }}"><legend>{{ __('courses.section_'.$kind) }}</legend>@endif
    @foreach ($kinds[$kind] as $c)
        @php $v = $prefix.data_get($c, $value); @endphp
        <option value="{{ $v }}" @selected($selected !== null && $selected !== '' && (string) $selected === $v)>{{ $label ? $label($c) : data_get($c, 'title') }}</option>
    @endforeach
    @if ($headed)</optgroup>@endif
@endforeach
