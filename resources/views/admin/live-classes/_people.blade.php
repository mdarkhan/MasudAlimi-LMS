{{-- Who is in the class now, with "remove" (owner 2026-12-29). $class (open, mode audio), $people --}}
@php $peopleCfg = ['url' => route('admin.live-classes.listeners', $class), 'people' => $people, 'confirm' => __('live.p_remove_confirm')]; @endphp
<x-ui.avatar gender="male" class="!hidden" />{{-- brings the avatar drawings onto the page once --}}
<div x-data="livePeople(@js($peopleCfg))"><x-ui.card :padded="false">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line px-4 py-3">
        <h2 class="flex items-center gap-2 font-bold text-ink"><x-ui.icon name="students" class="w-5 h-5 text-brand" /> {{ __('live.p_title') }}
            <span class="text-sm font-semibold text-muted tabular-nums" x-text="num(here.length)">{{ bn(count($people['here'])) }}</span></h2>
        <span x-show="here.length" x-cloak class="text-sm text-muted" x-text="@js(__('live.p_listening_n')).replace(':n', num(listening))"></span>
    </div>
    <p x-show="failed" x-cloak role="alert" class="px-4 pt-3 text-sm font-semibold text-danger">{{ __('live.p_failed') }}</p>
    <p x-show="! here.length" @if ($people['here']) x-cloak @endif class="px-4 py-6 text-center text-sm text-muted">{{ __('live.p_none') }}</p>
    <ul x-show="here.length" x-cloak class="max-h-80 divide-y divide-line overflow-y-auto">
        <template x-for="p in here" :key="p.id">
            <li class="flex items-center gap-3 px-4 py-2.5">
                @include('admin.live-classes._person')
                <button type="button" x-show="! p.staff" class="row-action is-danger shrink-0" :disabled="busy !== null" @click="remove(p)" :aria-label="@js(__('live.p_remove')) + ': ' + p.name">{{ __('live.p_remove') }}</button>
            </li>
        </template>
    </ul>
    <div x-show="removed.length" x-cloak class="border-t border-line">
        <h3 class="px-4 pt-3 text-sm font-semibold text-muted">{{ __('live.p_removed') }}</h3>
        <ul class="divide-y divide-line">
            <template x-for="p in removed" :key="p.id">
                <li class="flex items-center gap-3 px-4 py-2.5">
                    @include('admin.live-classes._person', ['out' => true])
                    <button type="button" class="row-action shrink-0" :disabled="busy !== null" @click="change(p, false)" :aria-label="@js(__('live.p_readmit')) + ': ' + p.name">{{ __('live.p_readmit') }}</button>
                </li>
            </template>
        </ul>
    </div>
</x-ui.card></div>
