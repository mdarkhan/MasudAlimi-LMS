<x-mail::message>
# {{ $headline }}

@if ($recipientName)
<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>
@endif

@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($facts)
<x-mail::details :sections="['তথ্য' => $facts]" />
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
