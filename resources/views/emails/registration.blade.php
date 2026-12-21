<x-mail::message>
# {{ $headline }}

<p class="greeting">আসসালামু আলাইকুম {{ $recipientName }},</p>

@foreach ($lines as $line)
{{ $line }}

@endforeach
<x-mail::panel>
@if ($receiptNo)
**রসিদ নং:** {{ $receiptNo }}<br>
@endif
**অবস্থা:** {{ $statusLabel }}<br>
@if ($decidedAt)
**তারিখ:** {{ $decidedAt }}
@else
**জমার সময়:** {{ $submittedAt }}
@endif
</x-mail::panel>

@if ($note)
**মন্তব্য:** {{ $note }}

@endif
@if ($studentRows)
## শিক্ষার্থীর তথ্য

<x-mail::table>
| | |
|:--|:--|
@foreach ($studentRows as $label => $value)
| {{ $label }} | **{{ str_replace('|', '/', $value) }}** |
@endforeach
</x-mail::table>
@endif

@if ($paymentRows)
## পেমেন্টের বিবরণ

<x-mail::table>
| | |
|:--|:--|
@foreach ($paymentRows as $label => $value)
| {{ $label }} | **{{ str_replace('|', '/', $value) }}** |
@endforeach
</x-mail::table>
@endif

@if ($courseRows)
## কোর্সের বিবরণ

<x-mail::table>
| | |
|:--|:--|
@foreach ($courseRows as $label => $value)
| {{ $label }} | **{{ str_replace('|', '/', $value) }}** |
@endforeach
</x-mail::table>
@endif

@if ($groupLink)
কোর্সের গ্রুপে যোগ দিন: [{{ $groupLink }}]({{ $groupLink }})

@endif
<x-mail::button :url="$buttonUrl">
{{ $buttonLabel }}
</x-mail::button>

<x-mail::subcopy>
এটি একটি স্বয়ংক্রিয় ইমেইল। কোনো তথ্য ভুল মনে হলে ওয়েবসাইটের বার্তা অংশে উস্তাযকে জানান।
</x-mail::subcopy>
</x-mail::message>
