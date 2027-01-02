@props(['title' => null, 'heading' => null, 'crumbs' => []])

@php
    // Unread ustaz replies / unseen amol comments — drive the sidebar badges so a
    // student sees on any page that something is waiting for them.
    $unreadMessages = auth()->check()
        ? app(\App\Services\Messaging\MessageService::class)->unreadCountFor(auth()->user())
        : 0;
    $unseenAmolNotes = auth()->check()
        ? app(\App\Services\Amol\AmolService::class)->unseenNoteCountFor(auth()->user())
        : 0;
    // Open feedback forms this student has not answered yet.
    $pendingFeedback = auth()->check()
        ? app(\App\Services\Feedback\FeedbackResponseService::class)->pendingCountFor(auth()->user())
        : 0;

    $nav = [
        ['label' => __('nav.dashboard'), 'group' => 'main', 'href' => route('student.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('student.dashboard')],
        ['label' => __('nav.courses'), 'group' => 'learning', 'href' => route('student.courses.index'), 'icon' => 'courses', 'active' => request()->routeIs('student.courses.index')],
        ['label' => __('nav.lessons'), 'group' => 'learning', 'href' => route('student.lessons.index'), 'icon' => 'lessons', 'active' => request()->routeIs('student.lessons.*') || request()->routeIs('student.courses.show')],
        ['label' => __('nav.exams'), 'group' => 'learning', 'href' => route('student.exams.index'), 'icon' => 'exam', 'active' => request()->routeIs('student.exams.*') || request()->routeIs('student.attempts.*')],
        ['label' => __('nav.results'), 'group' => 'learning', 'href' => route('student.results.index'), 'icon' => 'results', 'active' => request()->routeIs('student.results.*')],
        ['label' => __('nav.practice'), 'group' => 'learning', 'href' => route('student.practice.index'), 'icon' => 'practice', 'active' => request()->routeIs('student.practice.*')],
        ['label' => __('nav.leaderboard'), 'group' => 'progress', 'href' => route('student.leaderboards.overall'), 'icon' => 'leaderboard', 'active' => request()->routeIs('student.leaderboards.*')],
        ['label' => __('nav.point_history'), 'group' => 'progress', 'href' => route('student.points'), 'icon' => 'points', 'active' => request()->routeIs('student.points')],
        ['label' => __('nav.messages'), 'group' => 'connect', 'href' => route('student.messages.index'), 'icon' => 'message', 'active' => request()->routeIs('student.messages.*'), 'badge' => $unreadMessages ?: null],
        ['label' => __('nav.amol'), 'group' => 'progress', 'href' => route('student.amol.index'), 'icon' => 'checklist', 'active' => request()->routeIs('student.amol.*'), 'badge' => $unseenAmolNotes ?: null],
        ['label' => __('nav.feedback'), 'group' => 'connect', 'href' => route('student.feedback.index'), 'icon' => 'checklist', 'active' => request()->routeIs('student.feedback.*'), 'badge' => $pendingFeedback ?: null],
        ['label' => __('nav.profile'), 'group' => 'account', 'href' => route('student.profile.edit'), 'icon' => 'profile', 'active' => request()->routeIs('student.profile.*')],
    ];

    if (\App\Support\Features::on('live_classes')) {
        // The badge says a class can be joined right now.
        $openLive = auth()->check() ? app(\App\Services\Live\LiveClassService::class)->openCountFor(auth()->user()) : 0;
        $nav[] = ['label' => __('nav.live_classes'), 'group' => 'learning', 'href' => route('student.live.index'), 'icon' => 'video', 'active' => request()->routeIs('student.live.*'), 'badge' => $openLive ?: null];
    }
    if (\App\Support\Features::on('review')) {
        $nav[] = ['label' => __('nav.review'), 'group' => 'learning', 'href' => route('student.review.index'), 'icon' => 'review', 'active' => request()->routeIs('student.review.*')];
    }
    if (\App\Support\Features::on('quran_bookmarks')) {
        // Bookmarks + hifz progress (the page itself sits beside the public reader, /quran/mine).
        $nav[] = ['label' => __('nav.my_quran'), 'group' => 'learning', 'href' => route('quran.mine'), 'icon' => 'quran', 'active' => request()->routeIs('quran.mine')];
    }
    if (\App\Support\Features::on('zakat_reminders')) {
        $nav[] = ['label' => __('nav.zakat_day'), 'group' => 'account', 'href' => route('student.zakat-day'), 'icon' => 'calendar', 'active' => request()->routeIs('student.zakat-day')];
    }
    if (\App\Support\Features::on('games')) {
        $nav[] = ['label' => __('nav.games'), 'group' => 'learning', 'href' => route('games.index'), 'icon' => 'game', 'active' => request()->routeIs('games.*')];
    }
    if (\App\Support\Features::on('help')) {
        $nav[] = ['label' => __('nav.help'), 'group' => 'account', 'href' => route('student.help.index'), 'icon' => 'sparkles', 'active' => request()->routeIs('student.help.*')];
    }
    if (\App\Support\Features::on('presence') && auth()->user()?->enrolledCourses()->where('presence_on', true)->where('is_published', true)
        ->whereHas('lessons', fn ($l) => $l->where('is_published', true)->where('presence_on', true)->whereRaw('coalesce(held_on, date(created_at)) >= courses.presence_from'))->exists()) {
        $nav[] = ['label' => __('nav.presence'), 'group' => 'progress', 'href' => route('student.presence.index'), 'icon' => 'checklist', 'active' => request()->routeIs('student.presence.*')];
    }
    if (\App\Support\Features::on('certificates')) {
        $nav[] = ['label' => __('nav.certificates'), 'group' => 'progress', 'href' => route('student.certificates.index'), 'icon' => 'certificate', 'active' => request()->routeIs('student.certificates.*')];
    }
    if (\App\Support\Features::on('announcements')) {
        $nav[] = ['label' => __('nav.announcements'), 'group' => 'connect', 'href' => route('student.announcements.index'), 'icon' => 'megaphone', 'active' => request()->routeIs('student.announcements.*')];
    }

    // Sidebar sections, in this order (stable sort keeps each section's own order).
    $groupOrder = ['main' => 0, 'learning' => 1, 'progress' => 2, 'connect' => 3, 'account' => 4];
    usort($nav, fn ($a, $b) => ($groupOrder[$a['group'] ?? 'main'] ?? 9) <=> ($groupOrder[$b['group'] ?? 'main'] ?? 9));

    // Pending bonus-point rewards → the congratulations screen (shown after login).
    $pendingRewards = auth()->check()
        ? app(\App\Services\Rewards\RewardService::class)->pendingFor(auth()->user())
        : collect();
@endphp

@php
    // Phones: five everyday destinations in a bottom tab bar (the menu still lists everything).
    $bottomNav = [
        ['label' => __('nav.tab_home'), 'href' => route('student.dashboard'), 'icon' => 'home', 'fill_active' => true, 'anim' => 'pop', 'active' => request()->routeIs('student.dashboard')],
        ['label' => __('nav.tab_exams'), 'href' => route('student.exams.index'), 'icon' => 'exam', 'anim' => 'wiggle', 'active' => request()->routeIs('student.exams.*') || request()->routeIs('student.attempts.*') || request()->routeIs('student.results.*')],
        ['label' => __('nav.tab_amol'), 'href' => route('student.amol.index'), 'icon' => 'checklist', 'anim' => 'bounce', 'active' => request()->routeIs('student.amol.*'), 'badge' => $unseenAmolNotes ?: null],
        ['label' => __('nav.tab_leaderboard'), 'href' => route('student.leaderboards.overall'), 'icon' => 'leaderboard', 'anim' => 'swing', 'active' => request()->routeIs('student.leaderboards.*')],
        ['label' => __('nav.tab_messages'), 'href' => route('student.messages.index'), 'icon' => 'message', 'anim' => 'shake', 'active' => request()->routeIs('student.messages.*'), 'badge' => $unreadMessages ?: null],
    ];
@endphp

<x-layout.app :title="$title" :heading="$heading" :crumbs="$crumbs" :nav="$nav" :bottom-nav="$bottomNav" :context="__('nav.context_student')">
    {{ $slot }}

    @if ($pendingRewards->isNotEmpty())
        @include('student.partials.congrats', ['rewards' => $pendingRewards])
    @endif
</x-layout.app>
