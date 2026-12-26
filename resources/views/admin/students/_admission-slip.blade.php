{{-- The result of one entry (flash 'admitted', shown once): roll and password on screen, a printable slip, and a ready-made
     message for WhatsApp / SMS opened in the staff member's own app (nothing is sent by the site). $a = the flash. --}}
@php
    $phone = \App\Services\Auth\StudentRegistrationService::cleanPhone($a['phone']);
    $intl = ltrim(preg_match('/^01\d{9}$/', $phone) ? '88'.$phone : $phone, '+');
    $text = __('admission.message', [
        'name' => $a['name'], 'roll' => $a['roll'], 'password' => $a['password'], 'url' => route('login'),
        'course' => $a['course'] && $a['status'] === 'approved' ? __('admission.message_course', ['course' => $a['course']], 'bn') : '',
        'change' => $a['temporary'] ? __('admission.message_change', [], 'bn') : '',
    ], 'bn');
@endphp
<x-ui.card class="mb-6 !border-brand/40">
    <div class="flex flex-wrap items-start gap-x-8 gap-y-4">
        <div class="min-w-0 w-full sm:w-auto sm:flex-1">
            <h2 class="flex items-center gap-2 font-bold text-brand"><x-ui.icon name="check" class="w-5 h-5" /> {{ __('admission.done_new') }}</h2>
            <p class="mt-1 text-ink">{{ $a['name'] }}@if ($a['course']) · {{ $a['course'] }}@endif</p>
            @if ($a['status'] === 'waitlisted')<p class="mt-1 text-sm text-danger">{{ __('admission.done_waitlisted') }}</p>
            @elseif ($a['status'] === 'payment_due')<p class="mt-1 text-sm text-ink">{{ __('admission.done_payment_due') }}</p>@endif
        </div>
        <dl class="flex gap-6">
            <div><dt class="text-xs text-muted">{{ __('students.roll_number') }}</dt><dd class="text-2xl font-black text-ink tabular-nums">{{ bn($a['roll']) }}</dd></div>
            <div><dt class="text-xs text-muted">{{ __('admission.password') }}</dt><dd class="font-mono text-2xl font-bold text-ink select-all">{{ $a['password'] }}</dd></div>
        </dl>
    </div>
    <p class="mt-3 text-sm text-muted">{{ __('admission.once') }}</p>
    <div class="mt-4 flex flex-wrap gap-2">
        <x-ui.button type="button" size="sm" onclick="window.print()"><x-ui.icon name="printer" class="w-4 h-4" /> {{ __('admission.print_slip') }}</x-ui.button>
        @if (strlen($intl) >= 10)
            <x-ui.button :href="'https://wa.me/'.$intl.'?text='.rawurlencode($text)" target="_blank" rel="noopener noreferrer" size="sm" variant="secondary" class="btn-outline">{{ __('admission.whatsapp') }}</x-ui.button>
            <x-ui.button :href="'sms:+'.$intl.'?body='.rawurlencode($text)" size="sm" variant="secondary" class="btn-outline">{{ __('admission.sms') }}</x-ui.button>
        @endif
        <x-ui.button :href="route('admin.students.show', $a['id'])" size="sm" variant="secondary" class="btn-outline">{{ __('admission.open_student') }}</x-ui.button>
    </div>
</x-ui.card>

    {{-- Paper: always Bengali, always light. --}}
    @push('head')
        <style>
            #admission-slip { display: none; }
            @media print {
                @page { size: A4 portrait; margin: 12mm; }
                html, body { background: #fff !important; min-height: 0 !important; }
                body > :not(#admission-slip) { display: none !important; }
                #admission-slip { display: block !important; width: 95mm; padding: 6mm; border: .4mm dashed #5d6b65; color: #1F2A26; font-size: 11pt; line-height: 1.5; }
                #admission-slip .as-head { display: flex; align-items: center; gap: 3mm; padding-bottom: 3mm; margin-bottom: 3mm; border-bottom: .3mm solid #0F6B4F; font-size: 13pt; font-weight: 800; color: #0F6B4F; }
                #admission-slip img { width: 10mm; height: 10mm; object-fit: contain; }
                #admission-slip td { padding: .6mm 0; vertical-align: top; }
                #admission-slip td:first-child { width: 24mm; color: #4b5753; }
                #admission-slip .as-big { font-size: 15pt; font-weight: 800; }
                #admission-slip .as-pass { font-family: ui-monospace, Menlo, Consolas, monospace; letter-spacing: .06em; }
                #admission-slip .as-note { margin-top: 3mm; font-size: 9.5pt; color: #374440; }
            }
        </style>
    @endpush
    <template x-data x-teleport="body">
        <div id="admission-slip" lang="bn">
            <div class="as-head"><img src="{{ logo_asset('icon-192.png') }}" alt=""> মাসউদ আলিমী</div>
            <table>
                <tr><td>নাম</td><td>{{ $a['name'] }}</td></tr>
                @if ($a['course'] && $a['status'] === 'approved')<tr><td>কোর্স</td><td>{{ $a['course'] }}</td></tr>@endif
                <tr><td>রোল</td><td class="as-big">{{ \App\Services\Import\BengaliText::toBengaliDigits((string) $a['roll']) }}</td></tr>
                <tr><td>পাসওয়ার্ড</td><td class="as-big as-pass">{{ $a['password'] }}</td></tr>
                <tr><td>লগইন</td><td>{{ preg_replace('#^https?://#', '', route('login')) }}</td></tr>
            </table>
            <p class="as-note">@if ($a['temporary'])প্রথম লগইনের পর নতুন পাসওয়ার্ড দিন। @endif পাসওয়ার্ড কাউকে জানাবেন না, ভুলে গেলে উস্তাযকে জানান।</p>
        </div>
    </template>
