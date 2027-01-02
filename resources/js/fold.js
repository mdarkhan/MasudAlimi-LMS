// Course folders (<x-course.fold>, owner 2027-01-02): the ones a person opened stay open when they come back to the same page in this
// tab, and when a part of the page renews itself (on-time.js).
const key = (el) => `fold:${location.pathname}${location.search}:${el.dataset.fold}`;

export const restore = (root, store) => root.querySelectorAll('details[data-fold]').forEach((el) => {
    const was = store.getItem(key(el));
    if (was !== null) el.open = was === '1';
});

if (typeof document !== 'undefined') {
    try {
        const store = window.sessionStorage;
        restore(document, store);
        document.addEventListener('on-time:fresh', (e) => restore(e.detail, store));
        document.addEventListener('toggle', (e) => {   // does not bubble, so it is caught on the way down
            if (e.target.matches?.('details[data-fold]')) store.setItem(key(e.target), e.target.open ? '1' : '0');
        }, true);
    } catch { /* storage is blocked: the folders still open and close */ }
}
