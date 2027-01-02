@props(['title' => null, 'heading' => null, 'crumbs' => []])

@php
    $user = auth()->user();
    $nav = [
        ['label' => __('nav.dashboard'), 'group' => 'main', 'href' => route('admin.dashboard'), 'icon' => 'home', 'active' => request()->routeIs('admin.dashboard')],
        ['label' => __('nav.students'), 'group' => 'academic', 'href' => route('admin.students.index'), 'icon' => 'students', 'active' => request()->routeIs('admin.students.*')],
        ['label' => __('nav.points'), 'group' => 'academic', 'href' => route('admin.points.index'), 'icon' => 'points', 'active' => request()->routeIs('admin.points.*')],
        ['label' => __('nav.courses'), 'group' => 'academic', 'href' => route('admin.courses.index'), 'icon' => 'courses', 'active' => request()->routeIs('admin.courses.*') && ! request()->routeIs('admin.courses.presence.*')],
        ['label' => __('nav.lessons'), 'group' => 'academic', 'href' => route('admin.lessons.index'), 'icon' => 'lessons', 'active' => request()->routeIs('admin.lessons.*')],
    ];

    if (\App\Support\Features::on('presence') && $user?->hasPermission('presence.manage')) {
        $nav[] = ['label' => __('nav.presence'), 'group' => 'academic', 'href' => route('admin.presence.index'), 'icon' => 'checklist', 'active' => request()->routeIs('admin.presence.*', 'admin.courses.presence.*')];
    }

    if (\App\Support\Features::on('live_classes') && $user?->hasPermission('lessons.manage')) {
        $nav[] = ['label' => __('nav.live_classes'), 'group' => 'academic', 'href' => route('admin.live-classes.index'), 'icon' => 'video', 'active' => request()->routeIs('admin.live-classes.*')];
    }

    // Students' name/guardian correction requests waiting for a decision.
    if ($user?->hasPermission('students.update')) {
        $pendingRequests = app(\App\Services\Profile\ProfileChangeService::class)->pendingCount();
        $nav[] = ['label' => __('nav.profile_requests'), 'group' => 'academic', 'href' => route('admin.profile-requests.index'), 'icon' => 'edit', 'active' => request()->routeIs('admin.profile-requests.*'), 'badge' => $pendingRequests ?: null];
    }

    // Self-signed-up students asking to join a course.
    if ($user?->hasPermission('courses.manage')) {
        $pendingEnrollments = \App\Models\CourseEnrollmentRequest::query()->pending()->count();
        $nav[] = ['label' => __('nav.enrollment_requests'), 'group' => 'academic', 'href' => route('admin.enrollment-requests.index'), 'icon' => 'user-plus', 'active' => request()->routeIs('admin.enrollment-requests.*'), 'badge' => $pendingEnrollments ?: null];
        $nav[] = ['label' => __('nav.payments'), 'group' => 'academic', 'href' => route('admin.payments.index'), 'icon' => 'points', 'active' => request()->routeIs('admin.payments.*')];
    }

    if ($user?->hasPermission('books.manage')) {
        $nav[] = ['label' => __('nav.books'), 'group' => 'content', 'href' => route('admin.books.index'), 'icon' => 'book', 'active' => request()->routeIs('admin.books.*')];
    }

    // Quiz section only for users who may view quizzes.
    if ($user?->hasPermission('quizzes.view')) {
        $nav[] = ['label' => __('nav.quizzes'), 'group' => 'academic', 'href' => route('admin.quizzes.index'), 'icon' => 'exam', 'active' => request()->routeIs('admin.quizzes.*')];
    }

    if ($user?->hasPermission('results.view')) {
        $nav[] = ['label' => __('nav.results'), 'group' => 'academic', 'href' => route('admin.results.index'), 'icon' => 'results', 'active' => request()->routeIs('admin.results.*')];
        $nav[] = ['label' => __('nav.leaderboard'), 'group' => 'academic', 'href' => route('admin.leaderboards.index'), 'icon' => 'leaderboard', 'active' => request()->routeIs('admin.leaderboards.*')];
    }

    if ($user?->hasPermission('posts.manage')) {
        $nav[] = ['label' => __('nav.posts'), 'group' => 'content', 'href' => route('admin.posts.index'), 'icon' => 'pen', 'active' => request()->routeIs('admin.posts.*')];
    }

    // Unread student messages across every thread — the shared-inbox badge.
    if ($user?->hasPermission('messages.view')) {
        $unreadMessages = app(\App\Services\Messaging\MessageService::class)->unreadCountFor($user);
        $nav[] = ['label' => __('nav.messages'), 'group' => 'content', 'href' => route('admin.messages.index'), 'icon' => 'message', 'active' => request()->routeIs('admin.messages.*'), 'badge' => $unreadMessages ?: null];
    }

    if ($user?->hasPermission('amol.view')) {
        $nav[] = ['label' => __('nav.amol'), 'group' => 'content', 'href' => route('admin.amol.index'), 'icon' => 'checklist', 'active' => request()->routeIs('admin.amol.*')];
    }

    $nav[] = ['label' => __('nav.site_stats'), 'group' => 'content', 'href' => route('admin.stats.index'), 'icon' => 'gauge', 'active' => request()->routeIs('admin.stats.*')];
    $nav[] = ['label' => __('nav.quran_stats'), 'group' => 'content', 'href' => route('admin.quran-stats.index'), 'icon' => 'quran', 'active' => request()->routeIs('admin.quran-stats.*')];
    if (\App\Support\Features::on('games')) {
        $nav[] = ['label' => __('nav.games'), 'group' => 'content', 'href' => route('admin.games.index'), 'icon' => 'game', 'active' => request()->routeIs('admin.games.*')];
    }

    if ($user?->hasPermission('feedback.manage')) {
        $nav[] = ['label' => __('nav.feedback'), 'group' => 'content', 'href' => route('admin.feedback.index'), 'icon' => 'checklist', 'active' => request()->routeIs('admin.feedback.*')];
    }

    if ($user?->hasPermission('notices.manage')) {
        $nav[] = ['label' => __('nav.notices'), 'group' => 'content', 'href' => route('admin.notices.index'), 'icon' => 'megaphone', 'active' => request()->routeIs('admin.notices.*')];
        if (\App\Support\Features::on('announcements')) $nav[] = ['label' => __('nav.announcements'), 'group' => 'content', 'href' => route('admin.announcements.index'), 'icon' => 'send', 'active' => request()->routeIs('admin.announcements.*')];
    }

    if ($user?->hasPermission('faqs.manage')) {
        $nav[] = ['label' => __('nav.faqs'), 'group' => 'content', 'href' => route('admin.faqs.index'), 'icon' => 'message', 'active' => request()->routeIs('admin.faqs.*')];
    }

    if ($user?->hasPermission('settings.manage')) {
        $nav[] = ['label' => __('nav.settings'), 'group' => 'system', 'href' => route('admin.settings.edit'), 'icon' => 'settings', 'active' => request()->routeIs('admin.settings.*')];
        $nav[] = ['label' => __('nav.zakat_admin'), 'group' => 'content', 'href' => route('admin.zakat.edit'), 'icon' => 'points', 'active' => request()->routeIs('admin.zakat.*')];
    }

    $nav[] = ['label' => __('nav.audit'), 'group' => 'system', 'href' => route('admin.audit.index'), 'icon' => 'audit', 'active' => request()->routeIs('admin.audit.*')];
    $nav[] = ['label' => __('nav.account'), 'group' => 'system', 'href' => route('admin.account.edit'), 'icon' => 'profile', 'active' => request()->routeIs('admin.account.*')];

    // The super admin's own pages, and those the ustaz's role shares (null = super admin only; see routes/web.php).
    $isSuper = (bool) $user?->hasRole(\App\Models\Role::SUPER_ADMIN);
    foreach ([
        [null, ['label' => __('nav.backups'), 'group' => 'system', 'href' => route('admin.backups.index'), 'icon' => 'archive', 'active' => request()->routeIs('admin.backups.*')]],
        ['features.manage', ['label' => __('nav.features'), 'group' => 'system', 'href' => route('admin.features.edit'), 'icon' => 'sparkles', 'active' => request()->routeIs('admin.features.*')]],
        ['appearance.manage', ['label' => __('nav.appearance'), 'group' => 'system', 'href' => route('admin.appearance.edit'), 'icon' => 'palette', 'active' => request()->routeIs('admin.appearance.*')]],
        [null, ['label' => __('nav.developer'), 'group' => 'system', 'href' => route('admin.developer.edit'), 'icon' => 'code', 'active' => request()->routeIs('admin.developer.*')]],
        ['payments.setup', ['label' => __('nav.payment_accounts'), 'group' => 'system', 'href' => route('admin.payment-accounts.index'), 'icon' => 'key', 'active' => request()->routeIs('admin.payment-accounts.*')]],
        [null, ['label' => __('nav.mail_settings'), 'group' => 'system', 'href' => route('admin.mail-settings.edit'), 'icon' => 'mail', 'active' => request()->routeIs('admin.mail-settings.*')]],
        ['mail_templates.manage', ['label' => __('nav.mail_templates'), 'group' => 'system', 'href' => route('admin.mail-templates.index'), 'icon' => 'document', 'active' => request()->routeIs('admin.mail-templates.*')]],
        ['audio_storage.manage', ['label' => __('nav.audio_storage'), 'group' => 'system', 'href' => route('admin.audio-storage.index'), 'icon' => 'volume', 'active' => request()->routeIs('admin.audio-storage.*')]],
        ['staff.manage', ['label' => __('nav.staff'), 'group' => 'system', 'href' => route('admin.staff.index'), 'icon' => 'students', 'active' => request()->routeIs('admin.staff.*')]],
        [null, ['label' => __('nav.roles'), 'group' => 'system', 'href' => route('admin.roles.index'), 'icon' => 'key', 'active' => request()->routeIs('admin.roles.*')]],
    ] as [$needs, $item]) {
        if ($needs === null ? $isSuper : $user?->hasPermission($needs)) {
            $nav[] = $item;
        }
    }

    // Sidebar sections (stable sort keeps each section's own order): overview, academic, content & communication, system.
    $groupOrder = ['main' => 0, 'academic' => 1, 'content' => 2, 'system' => 3];
    usort($nav, fn ($a, $b) => ($groupOrder[$a['group'] ?? 'system'] ?? 3) <=> ($groupOrder[$b['group'] ?? 'system'] ?? 3));

    // Phones: the staff's everyday destinations in the bottom tab bar — only those this person may open
    // (same permission checks as the sidebar), at most five.
    $bottomNav = array_values(array_filter([
        ['label' => __('nav.tab_home'), 'href' => route('admin.dashboard'), 'icon' => 'home', 'fill_active' => true, 'anim' => 'pop', 'active' => request()->routeIs('admin.dashboard')],
        ['label' => __('nav.tab_students'), 'href' => route('admin.students.index'), 'icon' => 'students', 'anim' => 'bounce', 'active' => request()->routeIs('admin.students.*')],
        $user?->hasPermission('quizzes.view') ? ['label' => __('nav.tab_exams'), 'href' => route('admin.quizzes.index'), 'icon' => 'exam', 'anim' => 'wiggle', 'active' => request()->routeIs('admin.quizzes.*')] : null,
        $user?->hasPermission('results.view') ? ['label' => __('nav.tab_results'), 'href' => route('admin.results.index'), 'icon' => 'results', 'anim' => 'swing', 'active' => request()->routeIs('admin.results.*') || request()->routeIs('admin.leaderboards.*')] : null,
        $user?->hasPermission('messages.view') ? ['label' => __('nav.tab_messages'), 'href' => route('admin.messages.index'), 'icon' => 'message', 'anim' => 'shake', 'active' => request()->routeIs('admin.messages.*'), 'badge' => $unreadMessages ?? null] : null,
    ]));
@endphp

<x-layout.app :title="$title" :heading="$heading" :crumbs="$crumbs" :nav="$nav" :bottom-nav="$bottomNav" :context="$user?->staffTitle()" :search-route="route('admin.search.index')">
    {{-- The page's own button(s), at the right end of its title row. --}}
    <x-slot:actions>{{ $actions ?? '' }}</x-slot:actions>
    {{ $slot }}
</x-layout.app>
