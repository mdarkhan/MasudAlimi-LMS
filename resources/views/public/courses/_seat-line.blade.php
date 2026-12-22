{{-- One seat line: "পুরুষ: ১০০টির মধ্যে ৯৯টি বাকি" with the small avatar when seats are counted per gender (owner
     2026-12-22), else the whole course's line. $row from Course::seatRows(). --}}
@php $byGender = $row['key'] !== 'all'; @endphp
<span class="flex items-center gap-2">
    @if ($byGender)<x-ui.avatar bare :gender="$row['key']" class="w-5 h-5" />@endif
    <span>@if ($byGender){{ __('registration.gender_'.$row['key']) }}: @endif{{ $row['left'] > 0 ? __('registration.'.($byGender ? 'seats_left_short' : 'seats_left'), ['left' => bn($row['left']), 'total' => bn($row['total'])]) : __('registration.seats_full') }}</span>
</span>
