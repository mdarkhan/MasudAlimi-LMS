/*
 * The sideways row behind <x-ui.scroll-row>: which side has more, wheel and mouse drag (a touch screen swipes by itself),
 * arrows, and the chosen item kept in view.
 */
const CHOSEN = '[aria-current="page"], [aria-pressed="true"], [aria-selected="true"]';
const glide = () => (window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth');

export function scrollRow() {
    let from = null; // where a mouse drag began
    let dragged = false;
    return {
        left: false,
        right: false,
        init() {
            this.observer = new ResizeObserver(() => this.measure());
            this.observer.observe(this.$refs.row);
            document.fonts?.ready.then(() => { this.measure(); this.reveal('auto'); });
            this.$nextTick(() => { this.measure(); this.reveal('auto'); });
        },
        destroy() { this.observer?.disconnect(); },
        measure() {
            const el = this.$refs.row;
            const x = Math.abs(el.scrollLeft);
            this.left = x > 2;
            this.right = el.scrollWidth - el.clientWidth - x > 2;
        },
        step(dir) { this.$refs.row.scrollBy({ left: dir * this.$refs.row.clientWidth * 0.7, behavior: glide() }); },
        reveal(behavior = glide()) {
            const el = this.$refs.row;
            const item = el.querySelector(CHOSEN);
            if (!item || !el.clientWidth) return;
            const box = el.getBoundingClientRect();
            const it = item.getBoundingClientRect();
            const room = 40; // the arrow's side
            if (it.left < box.left + room) el.scrollBy({ left: it.left - box.left - room, behavior });
            else if (it.right > box.right - room) el.scrollBy({ left: it.right - box.right + room, behavior });
        },
        /** An up-and-down wheel moves the row, until the row ends; then the page scrolls as usual. */
        wheel(e) {
            if (Math.abs(e.deltaX) >= Math.abs(e.deltaY) || !(e.deltaY > 0 ? this.right : this.left)) return;
            e.preventDefault();
            this.$refs.row.scrollLeft += e.deltaY * (e.deltaMode === 1 ? 32 : 1);
        },
        press(e) {
            dragged = false;
            if (e.pointerType === 'mouse' && e.button === 0) from = { x: e.clientX, at: this.$refs.row.scrollLeft };
        },
        drag(e) {
            if (!from) return;
            if (!dragged && Math.abs(e.clientX - from.x) < 6) return;
            dragged = true;
            e.preventDefault();
            this.$refs.row.scrollLeft = from.at - (e.clientX - from.x);
        },
        release() { from = null; },
        /** Letting go after a drag must not choose the chip under the mouse. */
        guard(e) {
            if (!dragged) return;
            dragged = false;
            e.preventDefault();
            e.stopPropagation();
        },
    };
}
