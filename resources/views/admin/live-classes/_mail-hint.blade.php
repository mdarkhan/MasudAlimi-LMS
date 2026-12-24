{{-- Under "remind by email" on both class forms: when the emails go, and where to change it. --}}
@php $mailTimes = app(\App\Services\Live\LiveReminderSchedule::class)->summary(); @endphp
<p class="text-xs text-muted">{{ $mailTimes ? __('live.mail_times', ['times' => $mailTimes]) : __('live.mail_none') }}
    <a href="{{ route('admin.live-classes.reminders') }}" class="font-semibold text-brand underline">{{ __('live.mail_change') }}</a></p>
