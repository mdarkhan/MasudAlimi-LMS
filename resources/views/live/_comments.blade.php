{{-- Comments beside a live class (owner 2026-12-27): the same panel for listeners, guests (read only) and the ustaz. $class --}}
@php
    $viewer = auth()->user();
    $staff = \App\Services\Live\LiveCommentService::moderates($viewer);
    $commentCfg = [
        'url' => route('live.comments.index', $class), 'likeUrl' => route('live.comments.like', '__ID__'), 'answeredUrl' => route('live.comments.answered', '__ID__'),
        'removeUrl' => route('live.comments.destroy', '__ID__'), 'switchUrl' => route('live.comments.switch', $class),
        'open' => $class->isOpen(), 'on' => $class->comments_on, 'canWrite' => $viewer !== null, 'staff' => $staff,
        'anonymous' => app(\App\Services\Live\LiveCommentService::class)->anonymousAllowed(),
    ];
@endphp
<x-ui.avatar gender="male" class="!hidden" />{{-- brings the avatar drawings onto the page once --}}
<section x-data="liveComments(@js($commentCfg))" class="lc" aria-labelledby="lc-title">
    <header class="flex flex-wrap items-center gap-2 border-b border-line px-4 py-2.5">
        <h2 id="lc-title" class="flex items-center gap-2 font-bold text-ink"><x-ui.icon name="message" class="w-5 h-5 text-brand" /> {{ __('live.c_title') }}
            <span class="text-sm font-semibold text-muted tabular-nums" x-show="list.length" x-text="num(list.length)"></span></h2>
        @if ($staff)
            <button type="button" x-show="open" @click="flip()" class="ms-auto inline-flex items-center gap-2 text-sm font-semibold text-ink" role="switch" :aria-checked="on.toString()">
                <span x-text="on ? @js(__('live.c_on')) : @js(__('live.c_off'))"></span>
                <span class="lc-switch" :class="{ 'is-on': on }" aria-hidden="true"></span>
            </button>
        @endif
        <div class="segmented {{ $staff ? 'w-full' : 'ms-auto' }}" role="group" aria-label="{{ __('live.c_title') }}" x-show="list.length" x-cloak>
            <button type="button" class="segmented-item {{ $staff ? 'flex-1' : '!px-3' }}" :aria-current="(view === 'all').toString()" @click="look('all')">{{ __('live.c_all') }}</button>
            <button type="button" class="segmented-item {{ $staff ? 'flex-1' : '!px-3' }}" :aria-current="(view === 'top').toString()" @click="look('top')">{{ __('live.c_top') }}</button>
            @if ($staff)<button type="button" class="segmented-item flex-1" :aria-current="(view === 'open').toString()" @click="look('open')">{{ __('live.c_waiting') }} <span class="tabular-nums" x-text="num(waiting)"></span></button>@endif
        </div>
    </header>

    <div class="relative min-h-0 flex-1">
        <div x-ref="list" @scroll.passive="scrolled()" class="lc-list" tabindex="0" role="log" aria-label="{{ __('live.c_title') }}">
            <p x-show="! ready" class="m-auto text-sm text-muted">{{ __('live.c_loading') }}</p>
            <p x-show="ready && shown.length === 0" x-cloak class="m-auto max-w-56 text-center text-sm text-muted">
                <span x-show="list.length === 0">{{ __('live.c_none') }}</span><span x-show="list.length > 0">{{ __('live.c_none_here') }}</span></p>
            <template x-for="c in shown" :key="c.id">
                <div class="lc-thread">
                    @include('live._comment', ['reply' => false])
                    <div x-show="kids(c.id).length">
                        <template x-for="c in folded[c.id] ? [] : kids(c.id)" :key="c.id">
                            <div class="lc-branch">
                                @include('live._comment', ['reply' => true])
                                <div>
                                    <template x-for="c in kids(c.id)" :key="c.id">
                                        <div class="lc-branch is-deep">@include('live._comment', ['reply' => true])</div>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <div class="lc-branch is-fold">
                            <button type="button" class="lc-fold" @click="folded[c.id] = ! folded[c.id]" :aria-expanded="(! folded[c.id]).toString()">
                                <span x-text="folded[c.id] ? @js(__('live.c_replies')).replace(':n', num(tree.total[c.id] ?? 0)) : @js(__('live.c_fold'))"></span>
                                <span class="grid transition-transform" :class="folded[c.id] || 'rotate-180'"><x-ui.icon name="chevron-down" class="w-4 h-4" /></span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>
        </div>
        <div class="pointer-events-none absolute inset-x-0 bottom-2 flex flex-col items-center gap-1.5">
            <button type="button" x-show="answeredMine" x-cloak @click="show(answeredMine)" class="lc-pill">{{ __('live.c_got_reply') }}</button>
            <button type="button" x-show="fresh > 0 && view === 'all'" x-cloak @click="toEnd()" class="lc-pill"><span x-text="@js(__('live.c_new')).replace(':n', num(fresh))"></span> ↓</button>
        </div>
    </div>

    <footer class="border-t border-line p-2.5">
        <p x-show="! open" @if ($class->isOpen()) x-cloak @endif class="text-center text-sm text-muted">{{ __('live.c_closed') }}</p>
        @guest
            <div x-show="open" class="flex flex-wrap items-center justify-center gap-3 text-sm text-ink">{{ __('live.c_login') }}
                <x-ui.button size="sm" :href="route('student.live.show', $class)">{{ __('nav.login') }}</x-ui.button></div>
        @else
            <p x-show="open && ! on" x-cloak class="mb-1 text-center text-sm text-muted">{{ $staff ? __('live.c_off_staff') : __('live.c_off_note') }}</p>
            <form x-show="canWrite" @unless ($class->isOpen()) x-cloak @endunless @submit.prevent="send()"
                  @focusin="writing = true" @focusout="$event.relatedTarget && ! $el.contains($event.relatedTarget) && rest()" @click.outside="rest()">
                <div x-show="to" x-cloak class="mb-2 flex items-center gap-2 rounded-xl bg-brand-tint px-3 py-1.5 text-sm text-brand-strong">
                    <x-ui.icon name="reply" class="w-4 h-4 shrink-0" />
                    <span class="min-w-0 flex-1 truncate" x-text="to ? @js(__('live.c_replying')).replace(':name', to.name) : ''"></span>
                    <button type="button" class="tap grid place-items-center" @click="to = null" aria-label="{{ __('ui.cancel') }}"><x-ui.icon name="close" class="w-4 h-4" /></button>
                </div>
                @unless ($staff)
                    <div x-show="mayHide && (writing || to || body.trim())" x-cloak class="segmented mb-2 w-full" role="group" aria-label="{{ __('live.c_as') }}">
                        <button type="button" class="segmented-item flex-1" :aria-current="(! hidden).toString()" @click="hidden = false">{{ __('live.c_named') }}</button>
                        <button type="button" class="segmented-item flex-1" :aria-current="hidden.toString()" @click="hidden = true">{{ __('live.c_hidden') }}</button>
                    </div>
                @endunless
                <div class="flex items-end gap-2">
                    <textarea x-ref="body" x-model="body" @keydown.enter="enter($event)" rows="1" maxlength="{{ \App\Models\LiveComment::MAX_LENGTH }}" placeholder="{{ __('live.c_write') }}" aria-label="{{ __('live.c_write') }}" class="lc-write"></textarea>
                    <button type="submit" class="press grid size-11 shrink-0 place-items-center rounded-full bg-brand text-brand-ink transition-opacity disabled:opacity-75" :disabled="sending || ! body.trim()" aria-label="{{ __('live.c_send') }}"><x-ui.icon name="send" class="w-5 h-5" /></button>
                </div>
            </form>
            @foreach (['slow', 'gone', 'named', 'failed'] as $p)<p x-show="problem === '{{ $p }}'" x-cloak role="alert" class="mt-1.5 text-sm font-semibold text-danger">{{ __('live.c_problem_'.$p) }}</p>@endforeach
        @endguest
    </footer>
</section>
