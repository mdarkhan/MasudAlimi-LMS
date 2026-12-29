@props(['sections' => []])
@php
// Facts two in a row (label above, value below) so a mail with many of them stays short (owner 2026-12-22).
// Long values follow, one to a row. Table layout with fixed halves: works in Gmail and Outlook too.
$rowsOf = function (array $facts): array {
    $cells = array_map(fn ($label, $value) => [$label, (string) $value], array_keys($facts), $facts);
    [$long, $short] = collect($cells)->partition(fn ($c) => mb_strlen($c[1]) > 26);

    return [...$short->values()->chunk(2)->map->values()->map->all()->all(), ...$long->map(fn ($c) => [$c])->values()->all()];
};
@endphp
<table class="details" width="100%" cellpadding="0" cellspacing="0" role="presentation">
@foreach (array_filter($sections) as $title => $facts)
@if ($title !== '')
<tr><td class="details-title" colspan="2">{{ $title }}</td></tr>
@endif
@foreach ($rowsOf($facts) as $cells)
<tr>
@foreach ($cells as [$label, $value])
<td class="details-cell" valign="top" @if (count($cells) === 1) colspan="2" @else width="50%" @endif><span class="details-label">{{ $label }}</span><br><strong>{{ $value }}</strong></td>
@endforeach
</tr>
@endforeach
@endforeach
</table>
