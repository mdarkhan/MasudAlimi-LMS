@props(['course'])
{{-- Paid or free, beside a course's name in a mixed list (owner 2027-01-02). --}}
<x-ui.badge :color="$course->is_free ? 'neutral' : 'brand'" {{ $attributes->class('shrink-0') }}>{{ __($course->is_free ? 'courses.badge_free' : 'courses.badge_paid') }}</x-ui.badge>
