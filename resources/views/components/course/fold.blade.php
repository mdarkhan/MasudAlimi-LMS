@props(['course' => null, 'note' => null, 'open' => false, 'name' => '', 'level' => 'h2'])
{{-- One course as a folder (owner 2027-01-02): closed it is one line, a press shows what is inside. Groups come from CourseFolds::of().
     fold.js remembers on this device which ones are open. --}}
<details {{ $attributes->class('group/fold mb-3 rounded-(--radius-card) border border-line bg-card shadow-(--shadow-soft)') }} data-fold="{{ $name }}{{ $course?->id ?? 0 }}" @if ($open) open @endif>
    <summary class="press flex cursor-pointer select-none list-none items-center gap-3 rounded-(--radius-card) px-4 py-3.5 transition-colors hover:bg-ink/5 [&::-webkit-details-marker]:hidden">
        <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-brand-tint text-brand"><x-ui.icon name="folder" class="w-5 h-5" /></span>
        <span class="min-w-0 flex-1">
            <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                <{{ $level }} class="min-w-0 font-bold text-ink wrap-anywhere">{{ $course?->title ?? __('courses.fold_none') }}</{{ $level }}>
                @if ($course)<x-course.kind :course="$course" />@endif
            </span>
            @if ($note)<span class="mt-0.5 block text-sm text-muted tabular-nums">{{ $note }}</span>@endif
        </span>
        <x-ui.icon name="chevron" class="w-5 h-5 shrink-0 text-muted transition-transform group-open/fold:rotate-90" />
    </summary>
    <div class="border-t border-line p-3 sm:p-4">{{ $slot }}</div>
</details>
