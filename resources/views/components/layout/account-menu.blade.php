@props(['context' => null])
{{-- Header account menu (sm and up): name + avatar open "my account" and logout. Phones have these in the drawer.
     Both designs use this file. --}}
@php
    $user = auth()->user();
    $isStudent = (bool) $user?->isStudent();
@endphp
@if ($user)
    <div class="relative hidden sm:block pl-2 ml-1 border-l border-line/70" x-data="{ open: false }" @keydown.escape="open = false; $refs.trigger.focus()">
        <button type="button" x-ref="trigger" @click="open = ! open" :aria-expanded="open.toString()" aria-expanded="false" aria-controls="account-menu"
                class="press flex min-h-11 items-center gap-2.5 rounded-full pl-3 pr-1 hover:bg-ink/5 transition-colors">
            <span class="text-right leading-tight">
                <span class="block text-sm font-semibold text-ink truncate max-w-[10rem] lg:max-w-[12rem] xl:max-w-[18rem]" title="{{ $user->display_name }}">{{ $user->display_name }}</span>
                @if (trim((string) $context) !== trim((string) $user->display_name))
                    <span class="block text-xs text-muted">{{ $context }}</span>
                @endif
            </span>
            {{-- Avatar: the man / woman icon by gender (x-ui.avatar), else the first letter on a gradient disc. --}}
            <x-ui.avatar :user="$user" />
            <x-ui.icon name="chevron" class="w-3.5 h-3.5 rotate-90 text-muted" />
        </button>
        <div id="account-menu" x-show="open" x-cloak @click.outside="open = false"
             x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
             x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
             class="glass-panel menu-panel absolute right-0 mt-2 w-56 z-30">
            <a href="{{ route($isStudent ? 'student.profile.edit' : 'admin.account.edit') }}" class="menu-item">
                <x-ui.icon name="profile" />{{ $isStudent ? __('nav.profile') : __('nav.account') }}
            </a>
            <div class="menu-sep"></div>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="menu-item is-danger w-full"><x-ui.icon name="logout" />{{ \App\Services\Students\StudentActing::active() ? __('students.acting_stop') : __('nav.logout') }}</button>
            </form>
        </div>
    </div>
@endif
