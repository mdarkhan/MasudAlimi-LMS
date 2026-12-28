{{-- One comment or reply in the panel (Alpine: `c`). $reply = it stands under another one. Words are always x-text. --}}
<div class="lc-item" :class="{ 'is-lit': lit === c.id, 'has-kids': kids(c.id).length }" :data-comment="c.id">
    <span class="lc-face" :class="{ 'is-staff': c.staff }" aria-hidden="true">
        <template x-if="c.gender"><svg viewBox="0 0 50 50" fill="currentColor"><use :href="'#av-' + c.gender"/></svg></template>
        <template x-if="c.anonymous"><x-ui.icon name="profile" class="w-4 h-4" /></template>
        <template x-if="! c.gender && ! c.anonymous"><span x-text="[...c.name][0]"></span></template>
    </span>
    <div class="min-w-0 flex-1">
        <p class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-muted">
            <span class="text-sm font-bold text-ink" x-text="c.name"></span>
            <span x-show="c.staff" class="lc-badge" x-text="c.ustaz ? @js(__('live.c_ustaz')) : @js(__('live.c_admin'))"></span>
            <span class="tabular-nums" x-text="c.time"></span>
        </p>
        <p class="lc-body">@if ($reply)<span class="lc-at" x-show="tree.at[c.id]" x-text="'@' + tree.at[c.id]"></span> @endif<span x-text="c.body"></span></p>
        <div class="lc-actions">
            <button type="button" class="lc-act" :class="{ 'is-on': c.liked }" :disabled="! canWrite" x-show="canWrite || c.likes > 0" @click="like(c)" :aria-pressed="c.liked.toString()" aria-label="{{ __('live.c_like') }}">
                <x-ui.icon name="thumb" class="w-4 h-4" /><span class="tabular-nums" x-show="c.likes > 0" x-text="num(c.likes)"></span>
            </button>
            <button type="button" class="lc-act" x-show="canWrite" @click="reply(c)"><x-ui.icon name="reply" class="w-4 h-4" /> {{ __('live.c_reply') }}</button>
            @if (! $reply && $staff)
                <button type="button" class="lc-act" :class="{ 'is-done': c.answered }" x-show="! c.staff" @click="answered(c)" :aria-pressed="c.answered.toString()" aria-label="{{ __('live.c_answered') }}"><x-ui.icon name="check" class="w-4 h-4" x-show="c.answered" /> <span x-text="c.answered ? @js(__('live.c_answered')) : @js(__('live.c_waiting'))"></span></button>
            @elseif (! $reply)
                <span class="lc-act is-done" x-show="c.answered"><x-ui.icon name="check" class="w-4 h-4" /> {{ __('live.c_answered') }}</span>
            @endif
            <button type="button" class="lc-act is-danger" x-show="{{ $staff ? 'true' : 'c.mine' }} && asking !== c.id" @click="asking = c.id" aria-label="{{ __('live.c_remove') }}"><x-ui.icon name="trash" class="w-4 h-4" /></button>
        </div>
        <div x-show="asking === c.id" x-cloak class="mt-1.5 flex flex-wrap items-center gap-2 text-sm text-ink">
            {{ __('live.c_remove_confirm') }}
            <x-ui.button type="button" size="sm" variant="danger" @click="remove(c)">{{ __('live.c_remove') }}</x-ui.button>
            <x-ui.button type="button" size="sm" variant="secondary" @click="asking = null">{{ __('live.c_no') }}</x-ui.button>
        </div>
    </div>
</div>
