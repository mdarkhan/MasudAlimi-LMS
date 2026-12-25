{{-- The two ways to add a new student (owner 2026-12-25), on top of both pages. $on = direct | paper. --}}
@if (\App\Support\Features::on('paper_admission') && auth()->user()->hasPermission('students.create') && auth()->user()->hasPermission('courses.manage'))
    <div class="mb-5 flex flex-wrap items-center gap-2">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('students.new_student') }}">
            @foreach (['direct' => ['admin.students.create', 'edit'], 'paper' => ['admin.students.admission', 'document']] as $way => [$to, $icon])
                <a href="{{ route($to) }}" class="pay-choice press {{ $on === $way ? 'is-on' : '' }}" @if ($on === $way) aria-current="page" @endif>
                    <x-ui.icon :name="$icon" class="ml-2 w-4 h-4" /><span class="pr-1 text-sm font-semibold">{{ __('admission.way_'.$way) }}</span>
                </a>
            @endforeach
        </nav>
        @if ($on === 'paper')
            <x-ui.button :href="route('admin.students.admission.paper')" variant="secondary" class="btn-outline sm:ml-auto"><x-ui.icon name="printer" class="w-4 h-4" /> {{ __('admission.print_form') }}</x-ui.button>
        @endif
    </div>
@endif
