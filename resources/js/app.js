import Alpine from 'alpinejs';
import './a11y';
import './track';
import './audio';
import './bulk-lessons';
import './datepicker';
import './image-shrink';
import './on-time';
import { quranIndex, quranReader } from './quran';
import { hadithBook, hadithChapter } from './hadith';
import { appPrompts, prayerReminders } from './pwa';
import { faqAdmin, faqHelp } from './faq';
import { scrollRow } from './scroll-row';
import { gameScreen } from './games';
import { studentEntry } from './student-entry';
import { courseFee } from './course-fee';
import { liveAudio, liveCountdown, liveForm, livePeople, liveStudio } from './live';
import { liveRecording } from './live-recorder';
import { liveComments } from './live-comments';
import { youtubeTracker } from './listen-tracker';
import { rollCall } from './roll-call';
import './fold';

// Theme: honour a stored choice, else the OS preference. Applied in the <head>
// inline script too, to avoid a flash before this module loads.
window.theme = {
    get current() {
        return localStorage.getItem('theme')
            ?? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    },
    apply(value) {
        document.documentElement.classList.toggle('dark', value === 'dark');
        localStorage.setItem('theme', value);
    },
    toggle() {
        this.apply(this.current === 'dark' ? 'light' : 'dark');
    },
};

// Shared background polling (notification bell, message thread). The server has no
// WebSockets or queue worker (cPanel), so the browser polls — which on shared hosting
// multiplies by every open tab. This keeps that cheap:
//   - nothing is fetched while the tab is hidden; coming back refreshes at once,
//   - while nothing changes the interval backs off (×1.5, up to `max`); a change or an
//     explicit reset() (e.g. the user just sent a message) returns it to `base`,
//   - ±10% jitter, so a classroom of students opened at the same moment does not hit the
//     server in lockstep.
// `task` returns true when it found something new. Must be defined before Alpine starts.
window.pollWhenVisible = function (task, { base, max = base * 4, backoff = 1.5 } = {}) {
    let delay = base;
    let timer = null;
    let stopped = false;

    const schedule = () => {
        if (stopped) return;
        clearTimeout(timer);
        timer = setTimeout(run, delay * (0.9 + Math.random() * 0.2));
    };

    const run = async () => {
        if (stopped || document.hidden) return;   // paused; onVisible resumes

        let changed = false;
        try { changed = (await task()) === true; } catch (e) { /* a failed poll just backs off */ }

        delay = changed ? base : Math.min(delay * backoff, max);
        schedule();
    };

    const onVisible = () => {
        if (stopped || document.hidden) return;
        delay = base;
        clearTimeout(timer);
        run();
    };

    document.addEventListener('visibilitychange', onVisible);
    schedule();

    return {
        reset() { delay = base; schedule(); },
        stop() { stopped = true; clearTimeout(timer); document.removeEventListener('visibilitychange', onVisible); },
    };
};

// Full emoji set for the chat picker: ~110 KB, so it is a separate chunk fetched on first open only.
window.loadEmojiData = () => import('./emoji-data.js').then((m) => m.default);
// Result share card renderer (results page only) — fetched on first use.
window.loadShareCard = () => import('./share-card.js').then((m) => m.default);

// Shared key behaviour for plain <textarea> comment boxes (the chat has its own, in thread.blade.php):
//   Enter -> onEnter() (submit)    Shift+Enter -> new line    Ctrl/Cmd+B -> wrap/unwrap the selection in *bold*
// Enter is ignored while an input method (e.g. Avro) is composing a word.
window.richKeys = function (e, onEnter) {
    const t = e.target;
    if ((e.ctrlKey || e.metaKey) && !e.altKey && (e.key === 'b' || e.key === 'B')) {
        e.preventDefault();
        const a = t.selectionStart, b = t.selectionEnd, v = t.value, sel = v.slice(a, b);
        let from, to;
        if (sel.length >= 2 && sel.startsWith('*') && sel.endsWith('*')) {
            t.value = v.slice(0, a) + sel.slice(1, -1) + v.slice(b); from = a; to = b - 2;
        } else {
            t.value = v.slice(0, a) + '*' + sel + '*' + v.slice(b); from = a + 1; to = b + 1;
        }
        t.setSelectionRange(from, to);
        t.dispatchEvent(new Event('input', { bubbles: true }));
    } else if (e.key === 'Enter' && !e.shiftKey && !e.ctrlKey && !e.altKey && !e.metaKey && !e.isComposing && e.keyCode !== 229) {
        e.preventDefault();
        onEnter();
    }
};

// Keep the reader's place when a control re-loads the same page with different parameters
// (the amol date / month navigation). There is no client-side routing, so a plain link would
// land at the top; instead the scroll offset is stashed just before leaving and restored on
// arrival. Links opt in with data-keep-scroll; other code can call window.keepScroll().
// The desktop sidebar remembers how far it was scrolled (restored pre-paint in the app layouts).
document.addEventListener('DOMContentLoaded', () => {
    const nav = document.querySelector('[data-sidebar-scroll]');
    if (!nav) return;
    // The pre-paint restore ran before the footer under the list existed, when the list was still taller and could
    // not scroll as far — so a menu scrolled to the very bottom came back one row short. Now the layout is final, set
    // it again (and once more after fonts/images settle) before anything is saved.
    let saved = 0;
    try { saved = +sessionStorage.getItem('sidebar-scroll') || 0; } catch (e) {}
    const restore = () => { if (Math.abs(nav.scrollTop - saved) > 1) nav.scrollTop = saved; };
    restore();
    requestAnimationFrame(restore);
    window.addEventListener('load', restore, { once: true });
    const save = () => { saved = nav.scrollTop; try { sessionStorage.setItem('sidebar-scroll', String(nav.scrollTop)); } catch (e) {} };
    nav.addEventListener('scroll', save, { passive: true });
    nav.addEventListener('click', save);
    window.addEventListener('pagehide', save);
});

window.keepScroll = () => {
    try { sessionStorage.setItem('keepScroll', JSON.stringify({ path: location.pathname, y: window.scrollY })); } catch (e) {}
};
document.addEventListener('click', (e) => {
    if (e.target.closest('a[data-keep-scroll]')) window.keepScroll();
});
try {
    const saved = JSON.parse(sessionStorage.getItem('keepScroll') || 'null');
    sessionStorage.removeItem('keepScroll');
    if (saved && saved.path === location.pathname) {
        history.scrollRestoration = 'manual';
        window.scrollTo({ top: saved.y, left: 0, behavior: 'instant' });
    }
} catch (e) {}

// Every navigation is a full page load, so on a slow connection a tap can look ignored. A thin line
// across the top shows the next page is on its way (only if it takes longer than a moment), and a
// submit button goes busy so a second tap cannot send the form twice.
(() => {
    const bar = document.createElement('div');
    bar.id = 'nav-progress';
    bar.setAttribute('aria-hidden', 'true');
    let timer = null;
    let safety = null;

    const start = () => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            if (! bar.isConnected) document.body.appendChild(bar);
            bar.style.transition = 'none';
            bar.style.width = '0';
            bar.offsetWidth;   // restart from zero
            bar.style.transition = '';
            bar.classList.add('is-on');
            bar.style.width = '85%';
        }, 150);
        // A response that never replaces the page (a file download, a 204) must not leave it spinning.
        clearTimeout(safety);
        safety = setTimeout(stop, 10000);
    };
    const stop = () => {
        clearTimeout(timer);
        clearTimeout(safety);
        bar.classList.remove('is-on');
        bar.style.width = '0';
        document.querySelectorAll('[data-busy]').forEach((el) => {
            el.disabled = false;
            el.removeAttribute('data-busy');
            el.removeAttribute('aria-busy');
        });
    };

    document.addEventListener('click', (e) => {
        const a = e.target.closest?.('a[href]');
        if (! a || e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        if (a.target && a.target !== '_self') return;
        if (a.hasAttribute('download') || a.hasAttribute('data-no-progress')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || ! /^https?:$/.test(url.protocol)) return;
        if (url.pathname === location.pathname && url.search === location.search && url.hash) return;   // in-page jump
        if (/\/export(\/|$)/.test(url.pathname)) return;   // CSV downloads stay on the page
        start();
    });

    document.addEventListener('submit', (e) => {
        const form = e.target;
        // data-confirm forms are intercepted (prevented) by the confirm dialog; fetch()-driven forms
        // prevent too — neither navigates, so neither gets the bar.
        if (e.defaultPrevented || form.target === '_blank' || form.hasAttribute('data-no-progress')) return;
        start();
        const btn = e.submitter;
        if (btn && btn.tagName === 'BUTTON') {
            // after this tick, so the clicked button's name/value is still part of the submission
            setTimeout(() => { btn.disabled = true; btn.setAttribute('data-busy', ''); btn.setAttribute('aria-busy', 'true'); }, 0);
        }
    });

    // Back/forward restores a frozen page from the cache — clear anything left running.
    window.addEventListener('pageshow', stop);
})();

// Click-to-sort for SHORT tables that already hold every row (no pagination) — add data-sortable to the
// <table> and data-sort="text" or data-sort="num" to each sortable <th>. A cell may carry
// data-sort-value (a timestamp, a raw score, seconds…) when its visible text is not what should be compared.
// Paginated lists sort on the server instead (App\Support\TableSort), so a sort always covers every page.
(() => {
    const digits = { '০': '0', '১': '1', '২': '2', '৩': '3', '৪': '4', '৫': '5', '৬': '6', '৭': '7', '৮': '8', '৯': '9' };
    const latin = (t) => String(t).replace(/[০-৯]/g, (d) => digits[d]);
    const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: 'base' });
    const cellValue = (row, i) => {
        const cell = row.cells[i];
        if (! cell) return '';
        return (cell.dataset.sortValue ?? cell.innerText).trim();
    };

    function sortBy(table, th, dir) {
        const index = [...th.parentElement.children].indexOf(th);
        const numeric = th.dataset.sort === 'num';
        const body = table.tBodies[0];
        if (! body) return;
        const rows = [...body.rows].map((row, order) => ({ row, order, value: cellValue(row, index) }));
        const blank = (v) => v === '' || v === '—' || v === '-';
        rows.sort((a, b) => {
            const ab = blank(a.value), bb = blank(b.value);
            if (ab || bb) return ab === bb ? a.order - b.order : (ab ? 1 : -1);   // blanks always last
            let cmp;
            if (numeric) {
                // the first number in the cell ("২৩ / ৩৯" → 23); use data-sort-value when that is not enough
                const num = (v) => parseFloat((latin(v).match(/-?\d+(\.\d+)?/) || ['0'])[0]);
                cmp = num(a.value) - num(b.value);
            } else {
                cmp = collator.compare(latin(a.value), latin(b.value));
            }
            return (dir === 'desc' ? -cmp : cmp) || a.order - b.order;   // stable
        });
        rows.forEach(({ row }) => body.appendChild(row));

        table.querySelectorAll('th[data-sort]').forEach((other) => {
            const active = other === th;
            other.setAttribute('aria-sort', active ? (dir === 'asc' ? 'ascending' : 'descending') : 'none');
            const mark = other.querySelector('[data-sort-mark]');
            if (mark) {
                mark.textContent = active ? (dir === 'asc' ? '▲' : '▼') : '↕';
                mark.className = active ? 'text-brand text-xs leading-none' : 'text-muted text-xs leading-none';
            }
        });
        table.classList.add('is-sorted');
    }

    function enhance(root = document) {
        root.querySelectorAll('table[data-sortable]:not([data-sort-ready])').forEach((table) => {
            table.setAttribute('data-sort-ready', '');
            table.querySelectorAll('th[data-sort]').forEach((th) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'inline-flex items-center gap-1 hover:text-ink transition-colors font-inherit';
                button.title = th.closest('[data-sort-hint]')?.dataset.sortHint ?? '';
                button.innerHTML = th.innerHTML + ' <span data-sort-mark class="text-muted text-xs leading-none">↕</span>';
                th.innerHTML = '';
                th.appendChild(button);
                th.setAttribute('aria-sort', 'none');
                button.addEventListener('click', () => {
                    const next = th.getAttribute('aria-sort') === 'ascending' ? 'desc' : (th.getAttribute('aria-sort') === 'descending' ? 'asc' : (th.dataset.sortFirst || 'asc'));
                    sortBy(table, th, next);
                });
            });
        });
    }
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', () => enhance()) : enhance();
    document.addEventListener('on-time:fresh', (e) => enhance(e.detail));
})();

// Pull-down menu (iOS context-menu style) that is never clipped: the panel is fixed-positioned next to its
// trigger, opens upward when there is no room below, and closes on scroll/resize/Escape. Markup:
//   <div x-data="popMenu"> <button x-ref="trigger" @click="toggle()">…</button>
//     <div x-ref="panel" x-show="open" :style="style" @click.outside="close()" class="glass-panel menu-panel …">…</div></div>
Alpine.data('popMenu', () => ({
    open: false,
    style: '',
    toggle() { this.open ? this.close() : this.show(); },
    show() {
        this.place();
        this.open = true;
        this.$nextTick(() => this.place());
    },
    close() { this.open = false; },
    place() {
        const b = this.$refs.trigger.getBoundingClientRect();
        const h = this.$refs.panel ? this.$refs.panel.offsetHeight : 0;
        const up = h > 0 && window.innerHeight - b.bottom < h + 12 && b.top > h + 12;
        // Lined up with the button's right edge, but never past the left edge of a phone.
        const w = this.$refs.panel ? this.$refs.panel.offsetWidth : 0;
        const right = Math.max(8, Math.min(window.innerWidth - b.right, window.innerWidth - w - 8));
        this.style = 'position:fixed;z-index:60;right:' + right + 'px;'
            + (up ? 'bottom:' + (window.innerHeight - b.top + 6) + 'px;' : 'top:' + (b.bottom + 6) + 'px;')
            + '--menu-origin:' + (up ? 'bottom right' : 'top right');
    },
    init() {
        const close = (e) => { if (this.open && ! (e && this.$refs.panel && this.$refs.panel.contains(e.target))) this.close(); };
        window.addEventListener('scroll', close, { passive: true, capture: true });
        window.addEventListener('resize', () => this.close());
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape') this.close(); });
    },
}));

// Amol board (admin): write a day's comment straight on a student's card, without leaving the board.
Alpine.data('faqAdmin', faqAdmin);
Alpine.data('faqHelp', faqHelp);
Alpine.data('scrollRow', scrollRow);
Alpine.data('courseFee', courseFee);
Alpine.data('gameScreen', gameScreen);
Alpine.data('studentEntry', studentEntry);
Alpine.data('liveCountdown', liveCountdown);
Alpine.data('liveForm', liveForm);
Alpine.data('liveAudio', liveAudio);
Alpine.data('liveStudio', liveStudio);
Alpine.data('livePeople', livePeople);
Alpine.data('liveRecording', liveRecording);
Alpine.data('liveComments', liveComments);
Alpine.data('youtubeTracker', youtubeTracker);
Alpine.data('rollCall', rollCall);

Alpine.data('amolBoardNote', (cfg) => ({
    open: false,
    busy: false,
    error: '',
    flash: '',
    saved: cfg.note,
    draft: cfg.note,
    toggle() {
        this.open = !this.open;
        this.error = '';
        if (this.open) {
            this.draft = this.saved;
            this.$nextTick(() => this.$refs.box?.focus());
        }
    },
    async save() {
        if (this.busy || !this.draft.trim()) return;
        this.busy = true;
        this.error = '';
        try {
            const res = await fetch(cfg.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                },
                body: JSON.stringify({ date: cfg.date, note: this.draft }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                this.error = data.errors ? Object.values(data.errors).flat()[0] : cfg.failed;
                return;
            }
            this.saved = data.note;
            this.open = false;
            this.flash = data.message;
            setTimeout(() => { this.flash = ''; }, 2500);
        } catch {
            this.error = cfg.failed;
        } finally {
            this.busy = false;
        }
    },
}));

Alpine.data('appPrompts', appPrompts);
Alpine.data('prayerReminders', prayerReminders);
Alpine.data('quranIndex', quranIndex);
Alpine.data('quranReader', quranReader);
Alpine.data('hadithBook', hadithBook);
Alpine.data('hadithChapter', hadithChapter);

// Countdown to a closing time: seconds left by the server's clock, so the device's own clock does not matter.
Alpine.data('countdown', (left) => ({
    left,
    timer: null,
    init() {
        if (left <= 0) return;
        const end = Date.now() + left * 1000;   // not performance.now(): it stops while the device sleeps
        this.timer = setInterval(() => {
            this.left = Math.max(0, Math.ceil((end - Date.now()) / 1000));
            if (this.left > 0) return;
            clearInterval(this.timer);
            // inside x-ui.on-time only that part is renewed, by itself
            if (! this.$root.closest('[data-on-time]')) setTimeout(() => window.location.reload(), 1500);
        }, 250);
    },
    destroy() { clearInterval(this.timer); },
    two(n) {
        const s = String(n).padStart(2, '0');
        return document.documentElement.lang === 'bn' ? s.replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]) : s;
    },
    get days() { return this.two(Math.floor(this.left / 86400)); },
    get hours() { return this.two(Math.floor(this.left / 3600) % 24); },
    get minutes() { return this.two(Math.floor(this.left / 60) % 60); },
    get seconds() { return this.two(this.left % 60); },
}));

window.Alpine = Alpine;
Alpine.start();

// Homepage scroll-reveal: each [data-reveal] section fades + rises into view the
// first time it enters the viewport, then stays revealed (no re-triggering on
// scroll-back). If IntersectionObserver is unavailable, everything is revealed
// immediately — content is never left permanently hidden waiting on JS.
document.documentElement.classList.add('reveal-ready');   // tells base.blade.php's failsafe that reveal is handled
const revealTargets = document.querySelectorAll('[data-reveal]');
if (revealTargets.length) {
    if ('IntersectionObserver' in window) {
        const revealObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-revealed');
                    revealObserver.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12, rootMargin: '0px 0px -10% 0px' });

        revealTargets.forEach((el) => revealObserver.observe(el));
    } else {
        revealTargets.forEach((el) => el.classList.add('is-revealed'));
    }
}

// Homepage stat counters: each [data-count-up] animates from 0 up to its real value
// (already server-rendered, correct, and locale-digit-formatted) the first time it
// scrolls into view — on page load if it's already visible, same as the reveal above.
// Digits are localized in JS the same way the bn() helper does it server-side, since
// every intermediate frame needs formatting, not just the final one.
const countTargets = document.querySelectorAll('[data-count-up]');
if (countTargets.length) {
    const BENGALI_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];
    const isBengaliLocale = document.documentElement.lang.startsWith('bn');
    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const formatCount = (n) => isBengaliLocale
        ? String(n).replace(/[0-9]/g, (digit) => BENGALI_DIGITS[Number(digit)])
        : String(n);

    const animateCount = (el) => {
        const target = parseInt(el.dataset.countUp, 10);
        if (! Number.isFinite(target) || target <= 0 || prefersReducedMotion) {
            return;   // already showing the correct server-rendered value
        }

        const duration = 1200;
        const start = performance.now();

        const step = (now) => {
            const progress = Math.min((now - start) / duration, 1);
            const eased = 1 - (1 - progress) ** 3;   // ease-out cubic
            el.textContent = formatCount(Math.round(target * eased));
            if (progress < 1) {
                requestAnimationFrame(step);
            }
        };

        requestAnimationFrame(step);
    };

    if ('IntersectionObserver' in window) {
        const countObserver = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    animateCount(entry.target);
                    countObserver.unobserve(entry.target);
                }
            });
        }, { threshold: 0.4 });

        countTargets.forEach((el) => countObserver.observe(el));
    }
    // No IntersectionObserver fallback needed: the server-rendered value is already
    // correct and visible, so skipping the animation there is a silent, safe no-op.
}

// After a failed form submit the page comes back with errors: put the cursor in the first invalid field
// (x-ui.input/select/textarea mark it aria-invalid and point aria-describedby at its message), so nobody
// has to hunt for what went wrong. Waits a tick so Alpine has shown the right tab/section first.
window.addEventListener('DOMContentLoaded', () => {
    setTimeout(() => {
        const bad = [...document.querySelectorAll('[aria-invalid="true"]')].find((el) => el.offsetParent !== null);
        if (bad) { bad.focus(); bad.scrollIntoView({ block: 'center' }); }
    }, 60);
});

// ── Motion polish ─────────────────────────────────────────────────────────────────────────────────
// Everything here is decoration: content is always server-rendered and correct first, so if any of this
// fails to run the page is simply still. prefers-reduced-motion is honoured globally by app.css.

// Loading overlay (x-ui.loading-overlay, guest pages): a form marked data-loading="message" shows the turning
// brand mark while the server works (sign in, sign up). data-loading-enter also leaves a flag so the first
// panel page after it plays the one-time welcome entrance (base.blade.php).
(() => {
    const overlay = document.getElementById('loading-overlay');
    if (! overlay) return;
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (! form.hasAttribute?.('data-loading')) return;
        // let any confirm/validation handler that prevents the submit run first
        setTimeout(() => {
            if (e.defaultPrevented) return;
            const text = form.getAttribute('data-loading');
            if (text) overlay.querySelector('[data-loading-text]').textContent = text;
            overlay.hidden = false;
            requestAnimationFrame(() => overlay.classList.add('is-on'));
            if (form.hasAttribute('data-loading-enter')) {
                try { sessionStorage.setItem('mal-enter', '1'); } catch (err) {}
            }
        }, 0);
    });
    // Back/forward cache restores the page as it was — never leave it covered.
    window.addEventListener('pageshow', () => { overlay.classList.remove('is-on'); overlay.hidden = true; });
})();

// First look at a panel page in this browsing session: stat numbers count up and progress bars fill in.
// Later visits to the same page show the values straight away, so moving around never feels slowed down.
(() => {
    const root = document.documentElement;
    if (root.dataset.area !== 'app') return;
    let first = true;
    try {
        const key = 'mal-seen:' + location.pathname;
        first = ! sessionStorage.getItem(key);
        sessionStorage.setItem(key, '1');
    } catch (e) {}
    if (! first || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    const BN = '০১২৩৪৫৬৭৮৯';
    const bengali = root.lang.startsWith('bn');
    const fmt = (n) => (bengali ? String(n).replace(/[0-9]/g, (d) => BN[d]) : String(n));
    document.querySelectorAll('[data-stat-count]').forEach((el) => {
        const target = parseInt(el.dataset.statCount, 10);
        if (! Number.isFinite(target) || target <= 0) return;
        const t0 = performance.now();
        const dur = Math.min(1100, 500 + target * 8);
        const step = (now) => {
            const p = Math.min((now - t0) / dur, 1);
            el.textContent = fmt(Math.round(target * (1 - (1 - p) ** 3)));
            if (p < 1) requestAnimationFrame(step);
        };
        el.textContent = fmt(0);
        requestAnimationFrame(step);
    });

    // Bars: a filled <div style="width: N%"> inside a rounded, overflow-hidden track.
    document.querySelectorAll('#main .overflow-hidden > div[style*="width"]').forEach((bar, i) => {
        bar.classList.add('bar-grow');
        bar.style.animationDelay = Math.min(i, 12) * 40 + 'ms';
    });
})();

// Bell: a short ring when a NEW notification arrives while the page is open (called by notificationBell).
window.ringBell = (el) => {
    if (! el) return;
    el.classList.remove('bell-ring');
    void el.offsetWidth;   // restart the animation
    el.classList.add('bell-ring');
};


// Full text of a shortened row (the bell's notifications, owner 2026-12-22): resting the mouse on a `[data-peek]` element
// whose `[data-peek-text]` lines are cut shows them whole in a small card under the pointer; keyboard focus shows it under
// the row. It lives in <body>, because the bell's glass panel clips what is inside it. Touch screens show the text whole (CSS).
(() => {
    let tip = null;
    let row = null;

    const hide = () => { row = null; tip?.classList.remove('is-on'); };
    const cut = (el) => el.scrollWidth > el.clientWidth + 1 || el.scrollHeight > el.clientHeight + 2;
    const place = (x, y) => {
        const { offsetWidth: w, offsetHeight: h } = tip;
        const top = y + 20 + h > window.innerHeight - 8 ? y - h - 12 : y + 20;
        tip.style.left = Math.max(8, Math.min(x - 24, window.innerWidth - w - 8)) + 'px';
        tip.style.top = Math.max(8, top) + 'px';
    };
    const show = (el, x, y) => {
        const lines = [...el.querySelectorAll('[data-peek-text]')].filter((l) => l.textContent.trim() !== '');
        if (! lines.some(cut)) return hide();
        if (! tip) {
            tip = document.createElement('div');
            tip.className = 'peek-tip';
            tip.setAttribute('aria-hidden', 'true');   // the row itself already holds the whole text
            document.body.append(tip);
        }
        tip.replaceChildren(...lines.map((l) => Object.assign(document.createElement('p'), { textContent: l.textContent })));
        row = el;
        place(x, y);
        tip.classList.add('is-on');
    };

    document.addEventListener('pointermove', (e) => {
        if (e.pointerType !== 'mouse') return;
        const el = e.target.closest?.('[data-peek]');
        if (! el) { if (row) hide(); return; }
        if (el === row) place(e.clientX, e.clientY); else show(el, e.clientX, e.clientY);
    }, { passive: true });
    document.addEventListener('focusin', (e) => {
        if (! e.target.matches?.('[data-peek]:focus-visible')) return;
        const box = e.target.getBoundingClientRect();
        show(e.target, box.left + 24, box.bottom - 14);
    });
    document.addEventListener('focusout', hide);
    document.addEventListener('click', hide);
    document.addEventListener('scroll', hide, { capture: true, passive: true });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape') hide(); });
})();
