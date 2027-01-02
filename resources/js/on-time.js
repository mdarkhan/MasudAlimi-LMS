// A page that changes by itself when its time comes (owner 2027-01-02): an exam opens, a class may be joined, results come out.
// <x-ui.on-time> marks a part of the page with the time left until its next change. At that moment the same address is read
// again and only those parts are put in place, so scrolling, a playing sound or typed words elsewhere stay as they are.
// The server alone decides what the new part shows; nothing is opened early here.

const plans = new WeakMap();

/** When a part is due. `born` = when its HTML left the server, by this device's clock (so a wrong clock changes nothing). */
export const plan = (data, born, jitter = 0) => ({
    at: data.in ? born + Number(data.in) + jitter : null,
    look: data.every ? born + Number(data.every) * 1000 : null,
});

/** The set time comes even in a hidden tab; looking now and then waits until somebody sees the page. */
export const isDue = (p, now, hidden) => (p.at !== null && now >= p.at) || (p.look !== null && ! hidden && now >= p.look);

/** Seconds until the next try after n failures. */
export const pause = (n) => Math.min(60, 3 * 2 ** (n - 1));

const parts = () => [...document.querySelectorAll('[data-on-time]')];
const typing = (el) => el.contains(document.activeElement) && document.activeElement.matches('input, textarea, select');

let busy = false;
let failed = 0;
let notBefore = 0;

const mark = (el, born) => plans.set(el, plan(el.dataset, born, 200 + Math.random() * 1000));   // not a whole class in the same instant

async function refresh() {
    if (busy) return;
    busy = true;
    try {
        const res = await fetch(location.href.split('#')[0], { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'text/html' } });
        if (res.redirected) return location.reload();   // signed out meanwhile: show what the site shows then
        if (! res.ok) throw new Error(String(res.status));
        const born = Date.now();
        const page = new DOMParser().parseFromString(await res.text(), 'text/html');
        parts().forEach((old) => {
            const fresh = page.querySelector(`[data-on-time="${CSS.escape(old.dataset.onTime)}"]`);
            if (! fresh) return plans.set(old, { at: null, look: null });
            const el = document.importNode(fresh, true);
            el.querySelectorAll('[data-reveal]').forEach((r) => r.classList.add('is-revealed'));
            mark(el, born);
            old.replaceWith(el);   // Alpine starts the new part and ends the old one by itself
            document.dispatchEvent(new CustomEvent('on-time:fresh', { detail: el }));
        });
        failed = 0;
    } catch (e) {
        failed += 1;
        notBefore = Date.now() + pause(failed) * 1000;
    } finally {
        busy = false;
    }
}

function tick() {
    const now = Date.now();
    if (busy || now < notBefore) return;
    const all = parts();
    if (all.some(typing)) return;
    if (all.some((el) => plans.has(el) && isDue(plans.get(el), now, document.hidden))) refresh();
}

export function start() {
    if (! parts().length) return;
    const nav = performance.getEntriesByType('navigation')[0];
    const born = Date.now() - (performance.now() - (nav?.responseStart ?? 0));
    parts().forEach((el) => mark(el, born));
    setInterval(tick, 500);
    document.addEventListener('visibilitychange', () => document.hidden || tick());
    window.addEventListener('online', () => { notBefore = 0; tick(); });
    if (nav?.type === 'back_forward') refresh();   // the browser may show an old copy, whose time left is no longer true
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
}
