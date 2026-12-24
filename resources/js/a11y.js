// Small accessibility helpers for every page.

/** Arrow keys, Home and End move along a tab row (role=tablist); the tab reached is opened, as a click would. */
document.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey || e.shiftKey) return;
    const tab = e.target.closest?.('[role=tab]');
    const list = tab?.closest('[role=tablist]');
    if (! list) return;
    const tabs = [...list.querySelectorAll('[role=tab]')].filter((t) => t.offsetParent && ! t.disabled);
    const at = tabs.indexOf(tab);
    const to = { ArrowRight: at + 1, ArrowDown: at + 1, ArrowLeft: at - 1, ArrowUp: at - 1, Home: 0, End: tabs.length - 1 }[e.key];
    if (to === undefined) return;
    e.preventDefault();
    const next = tabs[(to + tabs.length) % tabs.length];
    next.focus();
    next.click();
});

/** Mostly Bengali letters? ("Course: সীরাত" is not, "সীরাত-০১ (new)" is.) */
export function isBengali(text) {
    const bn = (text.match(/[\u0985-\u09b9\u09ce\u09dc-\u09e1]/g) || []).length;
    return bn > 1 && bn > (text.match(/[a-z]/gi) || []).length;
}

// English interface: names, titles and other content stay Bengali. Marking them lang="bn" lets a screen reader switch
// voice. Done here, once, because such text comes from hundreds of places (and later from Alpine).
if (document.documentElement.lang === 'en') {
    const mark = (root) => {
        const walk = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
        for (let n = walk.nextNode(); n; n = walk.nextNode()) {
            const el = n.parentElement;
            if (! el || el.closest('[lang]') !== document.documentElement || el.closest('script,style,textarea,[contenteditable]')) continue;
            if (isBengali(el.textContent)) el.lang = 'bn';
        }
    };
    const start = () => {
        mark(document.body);
        const waiting = new Set();
        new MutationObserver((changes) => {
            if (waiting.size === 0) setTimeout(() => { waiting.forEach((el) => el.isConnected && mark(el)); waiting.clear(); }, 200);
            changes.forEach((c) => waiting.add(c.target));
        }).observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
}
