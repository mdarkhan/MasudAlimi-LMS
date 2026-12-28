{{-- On every page while a staff member is inside a student's panel: whose it is, the mode, and the way back. --}}
@php
    $acting = \App\Services\Students\StudentActing::current();
    $student = auth()->user();
    $viewOnly = ($acting['mode'] ?? null) === \App\Services\Students\StudentActing::VIEW;
@endphp
@if ($acting)
    {{-- Fixed colours in both themes: this bar must never look like part of the student's own page. --}}
    <div id="acting-bar" role="status" @class(['sticky top-0 z-40 h-12 flex items-center justify-between gap-3 px-3 sm:px-6 text-sm text-white print:hidden', 'bg-[#234E8C]' => $viewOnly, 'bg-amber-800' => ! $viewOnly])>
        <p class="flex min-w-0 items-center gap-2">
            <x-ui.icon :name="$viewOnly ? 'eye' : 'edit'" class="w-5 h-5 shrink-0" />
            <span class="shrink-0 font-semibold">{{ __($viewOnly ? 'students.acting_view' : 'students.acting_edit') }}</span>
            <span class="truncate" data-acting-text>{{ $student->display_name }} · {{ __('dashboard.roll') }} {{ bn($student->roll) }}</span>
        </p>
        <form method="POST" action="{{ route('acting.stop') }}" class="shrink-0">
            @csrf
            <button class="press inline-flex min-h-9 items-center gap-1.5 rounded-full bg-white px-3.5 text-sm font-semibold text-[#1F2A26] hover:bg-white/90">
                <x-ui.icon name="logout" class="w-4 h-4" />{{ __('students.acting_stop') }}
            </button>
        </form>
    </div>
    @if ($viewOnly)
        <script>
            // View only: the server refuses every change; saying so at once is kinder than a control that seems to work.
            (function () {
                var text = document.querySelector('[data-acting-text]'), was = text.textContent, timer;
                var leave = [@json(route('acting.stop')), @json(route('logout'))];
                var say = function () { text.textContent = @json(__('students.acting_view_only')); clearTimeout(timer); timer = setTimeout(function () { text.textContent = was; }, 3500); };
                window.addEventListener('submit', function (e) {
                    var f = e.target;
                    if (f.getAttribute('method')?.toLowerCase() !== 'post' || leave.includes(f.getAttribute('action'))) return;
                    e.preventDefault(); e.stopImmediatePropagation(); say();
                }, true);
                var send = window.fetch;
                window.fetch = function (url, o) {
                    var changes = o && o.method && ! /^(get|head)$/i.test(o.method);
                    return send.apply(this, arguments).then(function (r) { if (changes && r.status === 403) say(); return r; });
                };
            })();
        </script>
    @endif
@endif
