{{-- The offer beside a course fee (owner 2027-01-01): the regular fee struck through and the percent off.
     Needs $course with discountPercent(); $class; $onPanel on the dark join card and hero. --}}
<span @class(['flex flex-wrap items-center gap-x-2 gap-y-1', $class ?? ''])>
    <del class="font-medium tabular-nums opacity-75"><span class="sr-only">{{ __('registration.regular_fee') }}</span> {{ __('registration.fee_amount', ['amount' => bn(number_format($course->regular_fee))]) }}</del>
    <span class="rounded-full bg-amber-300 px-2 py-0.5 text-xs font-bold text-amber-950">{{ __('registration.discount_off', ['p' => bn($course->discountPercent())]) }}</span>
</span>
