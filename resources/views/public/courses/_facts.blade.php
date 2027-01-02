{{-- Registration facts of a course as small tiles (owner 2026-12-20): start, end, days, mode, fee, seats left (per gender too),
     deadline, who may join. Only the filled ones show. $course; $variant = 'hero' (white on the cover) | 'card'. --}}
@php
    $variant ??= 'card';
    $seatRows = $course->seatRows();
    $facts = array_filter([
        ['calendar', __('registration.fact_starts'), date_label($course->class_starts_on)],
        ['calendar', __('registration.fact_ends'), date_label($course->class_ends_on)],
        ['clock', __('registration.fact_schedule'), $course->class_schedule],
        ['location', __('registration.fact_mode'), $course->class_mode],
        ['points', __('registration.fact_fee'), $course->hasFee() ? __('registration.fee_amount', ['amount' => bn(number_format($course->fee))]) : ($course->fee === 0 ? __('registration.free') : null)],
        ['group', __('registration.fact_seats'), $seatRows],
        ['flag', __('registration.fact_deadline'), $course->registration === \App\Models\Course::REGISTRATION_OPEN ? dt_label($course->registration_closes_at) : null],
        ['user-plus', __('registration.fact_eligibility'), $course->audienceLabel()],
    ], fn ($f) => filled($f[2]));
    $genders = $course->audienceGenders();
@endphp
@if ($facts !== [])
    <ul role="list" @class([
        'grid gap-2',
        'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4' => $variant === 'hero',
        'grid-cols-1 sm:grid-cols-2' => $variant === 'card',
    ])>
        @foreach ($facts as [$icon, $label, $value])
            @php $withAvatars = $icon === 'user-plus' && $genders !== []; @endphp
            @php $twoSeatLines = is_array($value) && $value[0]['key'] !== 'all'; @endphp
            <li @class([
                'max-sm:col-span-2' => $twoSeatLines && $variant === 'hero',
                'flex items-start gap-2.5 rounded-xl px-3 py-2.5',
                'bg-black/30 ring-1 ring-white/20 backdrop-blur-sm text-white' => $variant === 'hero',
                'bg-surface-raised border border-line' => $variant === 'card',
            ])>
                <x-ui.icon :name="$icon" @class(['w-4 h-4 mt-0.5 shrink-0', 'text-emerald-200' => $variant === 'hero', 'text-brand' => $variant === 'card']) />
                <div class="min-w-0">
                    <p @class(['text-xs font-semibold', 'text-white/70' => $variant === 'hero', 'text-muted' => $variant === 'card'])>{{ $label }}</p>
                    <div class="text-sm font-bold leading-snug">
                        @if (is_array($value))
                            {{-- The avatars stand in the tile's icon column, so each line keeps its full width. --}}
                            <span @class(['block space-y-1', '-ml-7 mt-1.5' => $twoSeatLines])>@foreach ($value as $row)@include('public.courses._seat-line')@endforeach</span>
                        @elseif ($withAvatars)
                            {{-- Men and women drawn beside the words (owner 2026-12-24) --}}
                            <span class="flex items-center gap-2">
                                <span class="flex shrink-0 gap-1">@foreach ($genders as $g)<x-ui.avatar bare :gender="$g" class="w-5 h-5" />@endforeach</span>
                                <span class="min-w-0">{{ $value }}</span>
                            </span>
                        @else
                            {{ $value }}
                            {{-- The fee tile also shows the offer --}}
                            @if ($icon === 'points' && $course->discountPercent())@include('public.courses._offer', ['class' => 'block mt-0.5'])@endif
                        @endif
                    </div>
                </div>
            </li>
        @endforeach
    </ul>
@endif
