@php
    $bellUser = auth()->user();
    $bellService = $bellUser ? app(\App\Services\Notifications\NotificationService::class) : null;
    $bellUnread = $bellService ? $bellService->unreadCountFor($bellUser) : 0;
    $bellRecent = $bellService ? \App\Support\NotificationPresenter::collection($bellService->recentFor($bellUser)) : [];
@endphp

{{-- The bell icon: shared by both roles (student and admin headers use the same
     x-layout.app), so its data is resolved from auth()->user() here rather than being
     passed in as a prop. Server-rendered on first paint, then kept live by polling —
     there is no queue worker / broadcast driver on this host (see CLAUDE.md), the same
     constraint the message thread and live exam screen already work within. --}}
<div class="relative" x-data="notificationBell({
        pollUrl: @js(route('notifications.poll')),
        markAllUrl: @js(route('notifications.read-all')),
        unread: {{ (int) $bellUnread }},
        notifications: @js($bellRecent),
        bengali: {{ app()->getLocale() !== 'en' ? 'true' : 'false' }},
     })">
    <button @click="toggle()" :aria-expanded="open.toString()" aria-haspopup="true" class="press relative size-11 grid place-items-center rounded-full text-muted hover:text-ink hover:bg-ink/5 transition-colors" :class="open && 'icon-fill text-ink bg-ink/5'" aria-label="{{ __('notifications.heading') }}">
        <span x-ref="bellIcon" class="grid place-items-center"><x-ui.icon name="bell" class="w-5 h-5" /></span>
        <span x-show="unread > 0" x-cloak x-text="badgeText()"
              class="absolute top-1 right-1 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-rose-500 text-white text-[10px] font-bold grid place-items-center leading-none ring-2 ring-surface"></span>
    </button>

    {{-- Glass pull-down, anchored under the bell; on phones it spans the screen width under the header. --}}
    <div x-show="open" x-cloak @click.outside="open = false" @keydown.escape.window="open = false"
         x-transition:enter="menu-enter" x-transition:enter-start="menu-from" x-transition:enter-end="menu-to"
         x-transition:leave="menu-leave" x-transition:leave-start="menu-to" x-transition:leave-end="menu-from"
         class="glass-panel menu-panel !p-0 absolute right-0 mt-2 w-[22rem] z-30 overflow-hidden max-sm:fixed max-sm:inset-x-3 max-sm:top-[4.25rem] max-sm:mt-0 max-sm:w-auto">
        <div class="flex items-center justify-between px-4 pt-3.5 pb-2.5">
            <p class="font-bold text-ink text-base">{{ __('notifications.heading') }}</p>
            <button type="button" x-show="unread > 0" x-cloak @click="markAllRead()" class="press text-xs font-semibold text-brand bg-brand/10 hover:bg-brand/15 rounded-full px-3 py-1">
                {{ __('notifications.mark_all_read') }}
            </button>
        </div>

        <div class="max-h-96 overflow-y-auto px-1.5 pb-1.5 space-y-0.5">
            <p x-show="notifications.length === 0" class="text-sm text-muted text-center py-8">{{ __('notifications.empty') }}</p>
            <template x-for="n in notifications" :key="n.id">
                <div class="group/n flex items-start rounded-xl hover:bg-ink/[0.05] transition-colors" :class="n.read ? '' : 'bg-brand/[0.07]'">
                    <a :href="n.openUrl" class="flex-1 min-w-0 flex gap-3 px-2.5 py-2.5" data-peek @click="n.read = true">
                        <span class="mt-1.5 size-2 shrink-0 rounded-full" :class="n.read ? 'bg-transparent' : 'bg-brand'" aria-hidden="true"></span>
                        <span class="min-w-0">
                        <p class="text-sm font-semibold text-ink truncate" data-peek-text x-text="n.title"></p>
                        <p class="text-xs text-muted line-clamp-2 mt-0.5" data-peek-text x-show="n.body" x-text="n.body"></p>
 
                        <p class="text-xs text-muted mt-1" x-text="n.at"></p>
                        </span>
                    </a>
                    <button type="button" @click="remove(n)" class="m-1.5 p-2 rounded-full text-muted hover:text-rose-600 hover:bg-rose-500/10 shrink-0" aria-label="{{ __('notifications.delete') }}">
                        <x-ui.icon name="trash" class="w-3.5 h-3.5" />
                    </button>
                </div>
            </template>
        </div>

        <a href="{{ route('notifications.index') }}" class="block text-center text-sm font-semibold text-brand hover:bg-ink/[0.04] px-4 py-3 border-t border-line/70">
            {{ __('notifications.see_all') }}
        </a>
    </div>
</div>

@once
    <script>
        window.notificationBell = function (config) {
            return {
                open: false,
                unread: config.unread,
                notifications: config.notifications,
                csrf: null,
                _poller: null,

                init() {
                    this.csrf = document.querySelector('meta[name="csrf-token"]')?.content;
                    // Pauses in a hidden tab and backs off while nothing new arrives (app.js).
                    this._poller = window.pollWhenVisible(() => this.refresh(), { base: 30000, max: 120000 });
                },

                localeNumber(n) {
                    if (!config.bengali) return String(n);
                    var digits = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
                    return String(n).replace(/[0-9]/g, function (d) { return digits[+d]; });
                },

                badgeText() {
                    return this.unread > 99 ? this.localeNumber(99) + '+' : this.localeNumber(this.unread);
                },

                toggle() {
                    this.open = !this.open;
                    if (this.open) {
                        this.refresh();
                        this._poller?.reset();   // someone is looking: poll at the fast rate again
                    }
                },

                // Resolves true when something changed (count or list), so the poller knows
                // whether to back off.
                async refresh() {
                    try {
                        const res = await fetch(config.pollUrl, { headers: { Accept: 'application/json' } });
                        if (!res.ok) return false;
                        const data = await res.json();
                        const signature = (list) => list.map((n) => n.id + ':' + (n.read ? 1 : 0)).join(',');
                        const changed = data.count !== this.unread || signature(data.notifications) !== signature(this.notifications);
                        if (data.count > this.unread) window.ringBell?.(this.$refs.bellIcon);   // something new arrived
                        this.unread = data.count;
                        this.notifications = data.notifications;
                        return changed;
                    } catch (e) {
                        // A dropped poll is harmless — the next tick catches up.
                        return false;
                    }
                },

                async markAllRead() {
                    this.notifications.forEach(function (n) { n.read = true; });
                    this.unread = 0;
                    try {
                        await fetch(config.markAllUrl, {
                            method: 'PUT',
                            headers: { 'X-CSRF-TOKEN': this.csrf, Accept: 'application/json' },
                        });
                    } catch (e) {}
                },

                async remove(n) {
                    this.notifications = this.notifications.filter(function (x) { return x.id !== n.id; });
                    if (!n.read) this.unread = Math.max(0, this.unread - 1);
                    try {
                        await fetch(n.deleteUrl, {
                            method: 'DELETE',
                            headers: { 'X-CSRF-TOKEN': this.csrf, Accept: 'application/json' },
                        });
                    } catch (e) {}
                },
            };
        };
    </script>
@endonce
