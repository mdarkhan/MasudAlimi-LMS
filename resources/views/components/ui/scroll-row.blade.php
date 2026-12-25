{{-- One line of chips or tabs that scrolls sideways (owner 2026-12-25): swipe, mouse wheel, drag or the arrows. --}}
<div x-data="scrollRow" {{ $attributes->class('relative min-w-0') }}>
    <div x-ref="row" class="scroll-row hide-scrollbar flex gap-2 overflow-x-auto p-1" :class="{ 'has-left': left, 'has-right': right }"
         @scroll.passive="measure()" @wheel="wheel($event)" @pointerdown="press($event)" @pointermove.window="drag($event)"
         @pointerup.window="release()" @pointercancel.window="release()" @click.capture="guard($event)" @click="$nextTick(() => reveal())">
        {{ $slot }}
    </div>
    <button type="button" x-show="left" x-cloak @click="step(-1)" tabindex="-1" class="scroll-row-arrow start-0" aria-label="{{ __('ui.previous') }}"><x-ui.icon name="chevron" class="w-4 h-4 rotate-180" /></button>
    <button type="button" x-show="right" x-cloak @click="step(1)" tabindex="-1" class="scroll-row-arrow end-0" aria-label="{{ __('ui.next') }}"><x-ui.icon name="chevron" class="w-4 h-4" /></button>
</div>
