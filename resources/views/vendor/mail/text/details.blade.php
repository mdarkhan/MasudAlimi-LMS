@props(['sections' => []])
@foreach (array_filter($sections) as $title => $facts)
{{ $title }}
@foreach ($facts as $label => $value)
- {{ $label }}: {{ $value }}
@endforeach

@endforeach
