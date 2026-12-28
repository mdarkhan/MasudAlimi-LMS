{{-- Logout at the foot of the phone menu; from sm up it is in the header's account menu. Both designs use this file. --}}
<form method="POST" action="{{ route('logout') }}" class="sm:hidden border-t border-line/70 px-4 py-2">
    @csrf
    <button class="press flex w-full min-h-11 items-center gap-3 rounded-xl text-sm font-semibold text-rose-700 dark:text-rose-300">
        <x-ui.logout-icon />{{ \App\Services\Students\StudentActing::active() ? __('students.acting_stop') : __('nav.logout') }}
    </button>
</form>
