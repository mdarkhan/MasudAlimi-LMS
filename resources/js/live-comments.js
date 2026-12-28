/*
 * Comments beside a live class (owner 2026-12-27). No WebSocket on this hosting, so the page asks every few seconds for what
 * changed since last time (`rev`), and less often while nobody writes. Bodies are plain text: shown with x-text only.
 */
const QUICK = 4000;
const CALM = 10000;      // after a quiet minute
const TROUBLE = 20000;   // the server said no, or there is no internet

/** Take in what the server sent: new, changed or removed comments. Pure, tested by `npm test`. */
export function merge(list, changes) {
    const byId = new Map(list.map((c) => [c.id, c]));
    changes.forEach((c) => (c.removed ? byId.delete(c.id) : byId.set(c.id, c)));
    return [...byId.values()].filter((c) => c.parent === null || byId.has(c.parent)).sort((a, b) => a.id - b.id);
}

/**
 * YouTube-like branches: `kids` = what stands under a comment, `at` = whom a deeper reply names, `total` = replies in a thread.
 * Two steps in, never more: an answer further down joins the same branch. If the reply it answers was removed, it moves up.
 */
export function branches(list) {
    const byId = new Map(list.map((c) => [c.id, c]));
    const kids = {};
    const at = {};
    const total = {};
    const target = (c) => { const t = byId.get(c.to); return t && t.parent === c.parent && t.id < c.id ? t : null; };
    list.filter((c) => c.parent !== null).forEach((c) => {
        let top = target(c);
        if (top) at[c.id] = top.name;
        while (top && target(top)) top = target(top);
        (kids[top ? top.id : c.parent] ??= []).push(c);
        total[c.parent] = (total[c.parent] ?? 0) + 1;
    });
    return { kids, at, total };
}

/** all | top (most liked first) | open (nobody has dealt with it yet; staff's own words are not questions). */
export function threads(list, view) {
    const top = list.filter((c) => c.parent === null);
    if (view === 'top') return top.filter((c) => c.likes > 0).sort((a, b) => b.likes - a.likes || a.id - b.id);
    if (view === 'open') return top.filter((c) => !c.answered && !c.staff);
    return top;
}

export const liveComments = (cfg) => {
    let timer = null;
    let rev = 0;
    let newsAt = Date.now();
    let polling = false;
    let stuck = true;        // reading the newest: stay there when the list's own size changes (tabs, a longer reply box)
    let sizes = null;

    return {
        list: [],
        tree: { kids: {}, at: {}, total: {} },
        folded: {},        // threads whose replies the reader has hidden
        ready: false,
        open: cfg.open,
        on: cfg.on,
        view: 'all',
        body: '',
        mayHide: cfg.anonymous,
        writing: false,    // the choice below shows only while writing, to leave the room to the comments
        hidden: false,     // write without one's name
        to: null,          // the comment being answered
        sending: false,
        problem: null,     // closed | off | gone | slow | failed
        asking: null,      // id of the comment whose removal is being confirmed
        fresh: 0,          // arrived below while the reader was further up
        answeredMine: null,
        lit: null,

        init() {
            this.poll();
            this.again = () => { if (!document.hidden) this.poll(); };
            document.addEventListener('visibilitychange', this.again);
            sizes = new ResizeObserver(() => { if (stuck && this.view === 'all') this.toEnd(); });
            sizes.observe(this.$refs.list);
        },
        destroy() {
            clearTimeout(timer);
            document.removeEventListener('visibilitychange', this.again);
            sizes?.disconnect();
        },
        get shown() { return threads(this.list, this.view); },
        get waiting() { return threads(this.list, 'open').length; },
        get canWrite() { return cfg.canWrite && this.open && (this.on || cfg.staff); },
        kids(id) { return this.tree.kids[id] ?? []; },
        put(changes) {
            this.list = merge(this.list, changes);
            this.tree = branches(this.list);
        },
        num(n) { return document.documentElement.lang.startsWith('en') ? String(n) : String(n).replace(/[0-9]/g, (d) => '০১২৩৪৫৬৭৮৯'[d]); },

        async call(method, url, data) {
            const r = await fetch(url, {
                method, credentials: 'same-origin', body: data ? JSON.stringify(data) : undefined,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
            });
            const got = await r.json().catch(() => ({}));
            if (!r.ok) throw Object.assign(new Error('live comments'), { status: r.status, reason: got.reason });
            return got;
        },
        async poll() {
            clearTimeout(timer);
            if (polling) return;
            polling = true;
            let wait = Date.now() - newsAt > 60000 ? CALM : QUICK;
            try {
                const got = await this.call('GET', `${cfg.url}?after=${rev}`);
                this.open = got.open;
                this.on = got.on;
                this.naming(got.anonymous);
                if (got.comments.length) {
                    newsAt = Date.now();
                    this.take(got.comments);
                }
                rev = got.rev;
                this.ready = true;
            } catch (e) {
                wait = TROUBLE;
            }
            polling = false;
            clearTimeout(timer);
            // A little apart, so a whole class never asks in the same moment.
            if (this.open && !document.hidden) timer = setTimeout(() => this.poll(), wait + Math.random() * 1500);
        },
        take(changes) {
            const known = new Set(this.list.map((c) => c.id));
            const stick = this.atEnd();
            const first = !this.ready;
            this.put(changes);
            const added = changes.filter((c) => !c.removed && !known.has(c.id) && !c.mine);
            if (!first) {
                const mine = added.find((c) => c.parent !== null && this.list.some((p) => p.mine && p.id === (c.to ?? c.parent)));
                if (mine) this.answeredMine = mine.id;
            }
            if (first || (stick && this.view === 'all')) this.settled(() => this.toEnd());
            else this.fresh += added.filter((c) => c.parent === null).length;
        },
        /** Once the new rows, and the replies inside them, have been drawn. */
        settled(then) { this.$nextTick(() => setTimeout(then, 30)); },
        atEnd() {
            const el = this.$refs.list;
            return el.scrollHeight - el.scrollTop - el.clientHeight < 60;
        },
        toEnd() {
            const el = this.$refs.list;
            el.scrollTop = el.scrollHeight;
            stuck = true;
            this.fresh = 0;
        },
        scrolled() {
            stuck = this.atEnd();
            if (this.view === 'all' && stuck) this.fresh = 0;
        },
        look(view) {
            this.view = view;
            this.$nextTick(() => (view === 'all' ? this.toEnd() : (this.$refs.list.scrollTop = 0)));
        },
        /** Scrolls only inside the panel: the page itself (and the video) stays where it is. */
        show(id) {
            this.view = 'all';
            this.answeredMine = null;
            this.folded[this.list.find((c) => c.id === id)?.parent] = false;
            this.$nextTick(() => {
                const el = this.$refs.list.querySelector(`[data-comment="${id}"]`);
                if (!el) return;
                this.$refs.list.scrollTop += el.getBoundingClientRect().top - this.$refs.list.getBoundingClientRect().top - 12;
                this.lit = id;
                setTimeout(() => { if (this.lit === id) this.lit = null; }, 1800);
            });
        },
        reply(c) {
            this.to = c;
            this.problem = null;
            this.$nextTick(() => this.$refs.body.focus());
        },
        rest() { if (!this.body.trim()) this.writing = false; },
        enter(e) {
            if (e.shiftKey || e.isComposing || matchMedia('(pointer: coarse)').matches) return;   // on a phone Enter is a new line
            e.preventDefault();
            this.send();
        },
        async send() {
            const body = this.body.trim();
            if (!body || this.sending) return;
            this.sending = true;
            this.problem = null;
            try {
                const { comment } = await this.call('POST', cfg.url, { body, to: this.to?.id ?? null, anonymous: this.hidden });
                this.put([comment]);
                this.body = '';
                this.to = null;
                newsAt = Date.now();
                this.view = 'all';
                this.settled(() => (comment.parent === null ? this.toEnd() : this.show(comment.id)));
                this.poll();
            } catch (e) {
                this.trouble(e);
            }
            this.sending = false;
        },
        /** Hiding one's name was switched off: say so before anything goes out under it. */
        naming(allowed) {
            this.mayHide = allowed;
            if (allowed || !this.hidden) return;
            this.hidden = false;
            if (this.body.trim()) this.problem = 'named';
        },
        trouble(e) {
            this.problem = e.status === 429 ? 'slow' : (['closed', 'off', 'gone', 'named', 'removed'].includes(e.reason) ? e.reason : 'failed');
            if (this.problem === 'gone') this.to = null;
            if (this.problem === 'named') this.naming(false);
            if (this.problem === 'closed') this.open = false;
            if (this.problem === 'off') this.on = false;
        },
        async like(c) {
            if (!this.canWrite || c.busy) return;
            const was = { liked: c.liked, likes: c.likes };
            c.busy = true;
            c.liked = !c.liked;
            c.likes += c.liked ? 1 : -1;
            try { await this.call('PUT', cfg.likeUrl.replace('__ID__', c.id), { liked: c.liked }); } catch (e) {
                Object.assign(c, was);
                this.trouble(e);
            }
            c.busy = false;
        },
        async answered(c) {
            c.answered = !c.answered;
            try { await this.call('PUT', cfg.answeredUrl.replace('__ID__', c.id), { answered: c.answered }); } catch (e) {
                c.answered = !c.answered;
                this.trouble(e);
            }
        },
        async remove(c) {
            this.asking = null;
            try {
                await this.call('DELETE', cfg.removeUrl.replace('__ID__', c.id));
                this.put([{ id: c.id, removed: true }]);
                if (this.to?.id === c.id) this.to = null;
            } catch (e) { this.trouble(e); }
        },
        async flip() {
            this.on = !this.on;
            try { await this.call('PUT', cfg.switchUrl, { on: this.on }); } catch (e) {
                this.on = !this.on;
                this.trouble(e);
            }
        },
    };
};
