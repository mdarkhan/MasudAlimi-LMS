<x-mail::message>
# {{ $headline }}

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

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
