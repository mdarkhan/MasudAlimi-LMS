<x-mail::message :headline="$headline" :tone="$look['tone']" :icon="$look['icon']">
<x-mail::greeting :name="$recipientName" />

@foreach (preg_split('/\R\R+/u', $line) as $para)
{{ $para }}

@endforeach
<x-mail::button :url="$url">
{{ $buttonLabel ?: 'যাকাত হিসাব করুন' }}
</x-mail::button>

@if ($footnote)
<x-mail::subcopy>
{{ $footnote }}
</x-mail::subcopy>
@endif
</x-mail::message>
