<x-mail::message>
# {{ $headline }}

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::panel>
**অবস্থা:** {{ $statusLabel }}<br>
@if ($receiptNo)
**রসিদ নং:** {{ $receiptNo }}<br>
@endif
@if ($decidedAt)
**তারিখ:** {{ $decidedAt }}
@else
**জমার সময়:** {{ $submittedAt }}
@endif
</x-mail::panel>

@if ($note)
**মন্তব্য:** {{ $note }}

@endif
<x-mail::details :sections="['শিক্ষার্থীর তথ্য' => $studentRows, 'পেমেন্টের বিবরণ' => $paymentRows, 'কোর্সের বিবরণ' => $courseRows]" />

@if ($groupLink)
কোর্সের গ্রুপে যোগ দিন: [{{ $groupLink }}]({{ $groupLink }})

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
