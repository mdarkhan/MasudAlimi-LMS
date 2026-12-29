<x-mail::message :headline="$headline" :tone="$look['tone']" :icon="$look['icon']">
@if ($recipientName)
<x-mail::greeting :name="$recipientName" />
@endif

@if ($bodyHtml)
<x-mail::rich :html="$bodyHtml" />

@endif
@foreach ($lines as $line)
{{ $line }}

@endforeach
@if ($facts)
<x-mail::details :sections="['' => $facts]" />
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
