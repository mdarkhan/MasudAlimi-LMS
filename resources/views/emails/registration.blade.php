<x-mail::message :headline="$headline" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::greeting :name="$recipientName" />

@foreach ($lines as $line)
{{ $line }}

@endforeach
<p><span class="status">{{ $statusLabel }}</span></p>

@if ($note)
**মন্তব্য:** {{ $note }}

@endif
<x-mail::details :sections="$sections" />

@if ($groupLink)
<x-mail::button :url="$groupLink" color="soft">
কোর্সের গ্রুপে যোগ দিন
</x-mail::button>

@endif
<x-mail::button :url="$buttonUrl">
{{ $buttonLabel }}
</x-mail::button>

@if ($footnote)
<x-mail::subcopy>
{{ $footnote }}
</x-mail::subcopy>
@endif
</x-mail::message>
