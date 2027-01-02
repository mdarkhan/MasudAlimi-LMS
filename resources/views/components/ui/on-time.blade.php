@props(['name', 'watch' => [], 'at' => null, 'every' => null])
{{-- A part of the page that renews itself when its time comes, without a reload (owner 2027-01-02, on-time.js).
     $watch = the exams (Quiz) / live classes it shows: the earliest nextChangeAt() counts. $at = a time of one's own instead.
     $every = also look again every so many seconds, for what has no set time (the ustaz comes on air, results released early).
     The name must be the same before and after the change, and the part must always be there, even while it is empty. --}}
@php
    $next = $at ?? collect($watch)->filter()->map(fn ($item) => $item->nextChangeAt(now()))->filter()->min();
    $in = $next ? max(0, (int) ceil(now()->diffInMilliseconds($next))) : null;
    $blank = trim($slot) === '';
@endphp
<div data-on-time="{{ $name }}" @if ($in !== null) data-in="{{ $in }}" @endif @if ($every) data-every="{{ $every }}" @endif {{ $attributes->class(['hidden' => $blank]) }}>{{ $slot }}</div>
