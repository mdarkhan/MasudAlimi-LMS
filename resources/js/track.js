// Sends the site's events to the tools the super admin pasted in ডেভেলপার সেটিংস (App\Services\Tracking\Tracking decides
// where they run). Pages without #tracking-data (staff, private pages, tracking off) have a track() that does nothing.
// Never pass a name, roll, email, phone, score, answer, message or money typed by the visitor.
import { dispatch } from './track-map';

let config = null;
try { config = JSON.parse(document.getElementById('tracking-data')?.textContent || 'null'); } catch { /* tracking stays off */ }

const sentHere = new Set();
const newId = () => window.crypto?.randomUUID?.() ?? `${Date.now()}-${Math.random().toString(36).slice(2)}`;

/** track('share', { method: 'copy' }); { once: true } = at most once on this page. */
window.track = (name, params = {}, { once = false, id = newId() } = {}) => {
    if (!config || (once && sentHere.has(name))) return;
    sentHere.add(name);
    try { dispatch(window, config.to, { name, params, id }); } catch { /* an outside tool must never break the page */ }
};

if (config) {
    if (config.to.gtm || !config.to.ga4) (window.dataLayer = window.dataLayer || []).push({ user_type: config.user_type });
    if (config.to.ga4 && typeof window.gtag === 'function') window.gtag('set', 'user_properties', { user_type: config.user_type });

    // Events from the server carry an id; the ones already sent are remembered, so Back does not send them twice.
    let seen = [];
    try { seen = JSON.parse(sessionStorage.getItem('track:seen') || '[]'); } catch { /* none remembered */ }
    for (const e of config.events) {
        if (seen.includes(e.id)) continue;
        seen.push(e.id);
        window.track(e.name, e.params, { id: e.id });
    }
    try { sessionStorage.setItem('track:seen', JSON.stringify(seen.slice(-50))); } catch { /* storage blocked */ }

    // Links and buttons that only need a click counted: data-track="name" data-track-params='{"…":"…"}'.
    document.addEventListener('click', (e) => {
        const el = e.target.closest?.('[data-track]');
        if (!el) return;
        let params = {};
        try { params = JSON.parse(el.dataset.trackParams || '{}'); } catch { /* send it without details */ }
        window.track(el.dataset.track, params);
    }, true);
}
