{{-- Registration facts of a course as small tiles (owner 2026-12-20): start, end, days, mode, fee, seats left (per gender too),
     deadline, who may join. Only the filled ones show. $course; $variant = 'hero' (white on the cover) | 'card'. --}}
@php
    $variant ??= 'card';
    $seatText = collect($course->seatRows())->map(fn ($r) => ($r['key'] === 'all' ? '' : __('registration.seats_label_'.$r['key']).': ')
        .($r['left'] > 0 ? __('registration.seats_left', ['left' => bn($r['left']), 'total' => bn($r['total'])]) : __('registration.seats_full')))->implode(' · ');
    $facts = array_filter([
        ['calendar', __('registration.fact_starts'), date_label($course->class_starts_on)],
        ['calendar', __('registration.fact_ends'), date_label($course->class_ends_on)],
        ['clock', __('registration.fact_schedule'), $course->class_schedule],
        ['location', __('registration.fact_mode'), $course->class_mode],
        ['points', __('registration.fact_fee'), $course->hasFee() ? __('registration.fee_amount', ['amount' => bn(number_format($course->fee))]) : ($course->fee === 0 ? __('registration.free') : null)],
        ['group', __('registration.fact_seats'), $seatText],
        ['flag', __('registration.fact_deadline'), $course->registration === \App\Models\Course::REGISTRATION_OPEN ? dt_label($course->registration_closes_at) : null],
        ['user-plus', __('registration.fact_eligibility'), $course->audienceLabel()],
    ], fn ($f) => filled($f[2]));
@endphp
@if ($facts !== [])
    <dl @class([
        'grid gap-2',
        'grid-cols-2 sm:grid-cols-3 lg:grid-cols-4' => $variant === 'hero',
        'grid-cols-1 sm:grid-cols-2' => $variant === 'card',
    ])>
        @foreach ($facts as [$icon, $label, $value])
            <div @class([
                'flex items-start gap-2.5 rounded-xl px-3 py-2.5',
                'bg-black/30 ring-1 ring-white/20 backdrop-blur-sm text-white' => $variant === 'hero',
                'bg-surface-raised border border-line' => $variant === 'card',
            ])>
                <x-ui.icon :name="$icon" @class(['w-4 h-4 mt-0.5 shrink-0', 'text-emerald-200' => $variant === 'hero', 'text-brand' => $variant === 'card']) />
                <div class="min-w-0">
                    <dt @class(['text-[0.7rem] font-semibold', 'text-white/70' => $variant === 'hero', 'text-muted' => $variant === 'card'])>{{ $label }}</dt>
                    <dd class="text-sm font-bold leading-snug">{{ $value }}</dd>
                </div>
            </div>
        @endforeach
    </dl>
@endif
