<x-mail::message>
# {{ $headline }}

@if ($recipientName)
<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>
@endif

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($facts)
<x-mail::table>
| | |
|:--|:--|
@foreach ($facts as $label => $value)
| {{ $label }} | **{{ str_replace('|', '/', $value) }}** |
@endforeach
</x-mail::table>
@endif

@if ($buttonUrl)
<x-mail::button :url="$buttonUrl">
{{ $buttonLabel }}
</x-mail::button>
@endif

@if ($footnote)
<x-mail::subcopy>
{{ $footnote }}
</x-mail::subcopy>
@endif
</x-mail::message>
