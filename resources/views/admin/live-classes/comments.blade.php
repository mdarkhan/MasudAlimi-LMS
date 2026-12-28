{{-- What the listeners write beside a class (owner 2026-12-27). $class --}}
<x-layout.admin :title="$class->title" :heading="$class->title">
    <div class="max-w-3xl">
        <p class="mb-4 flex flex-wrap items-center gap-2 text-sm text-muted">@include('live._state') {{ dt_label($class->starts_at) }} · {{ $class->audienceLabel() }}</p>
        @if ($class->showsComments())
            <div class="lc-tall">@include('live._comments')</div>
        @else
            <x-ui.card><x-ui.empty :title="__('live.c_none')" /></x-ui.card>
        @endif
    </div>
</x-layout.admin>
