// Phone app (PWA) + push notifications (owner 2026-12-08).
// The service worker (public/sw.js) is registered on every page when the meta[name=pwa] config is present; the
// Alpine component `appPrompts` drives the "install the app" and "turn on notifications" cards.
const cfg = (() => {
    try { return JSON.parse(document.querySelector('meta[name="pwa"]')?.content || 'null'); } catch { return null; }
})();

let installEvent = null;
window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    installEvent = e;
    window.dispatchEvent(new CustomEvent('pwa-installable'));
});
window.addEventListener('appinstalled', () => { installEvent = null; window.track('app_install'); window.dispatchEvent(new CustomEvent('pwa-installed')); });

const registration = (cfg && 'serviceWorker' in navigator)
    ? navigator.serviceWorker.register(cfg.sw, { scope: '/' }).catch(() => null)
    : Promise.resolve(null);

const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content || '';
const post = (url, body) => fetch(url, {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
    body: JSON.stringify(body),
});
const keyBytes = (b64) => {
    const pad = '='.repeat((4 - (b64.length % 4)) % 4);
    const raw = atob((b64 + pad).replace(/-/g, '+').replace(/_/g, '/'));
    return Uint8Array.from([...raw].map((c) => c.charCodeAt(0)));
};

export function appPrompts(opts = {}) {
    const ua = navigator.userAgent;
    return {
        standalone: matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
        ios: /iPhone|iPad|iPod/.test(ua) || (ua.includes('Macintosh') && 'ontouchend' in document),
        installable: !!installEvent,
        showIosHelp: false,
        installDismissed: false,
        pushSupported: 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
        permission: 'Notification' in window ? Notification.permission : 'unsupported',
        subscribed: false,
        busy: false,
        error: '',
        publicKey: opts.publicKey || '',
        canInstall: !!(cfg && cfg.pwa),
        canPush: !!(cfg && cfg.push && opts.publicKey),

        async init() {
            try { this.installDismissed = Number(localStorage.getItem('pwa:install-dismissed') || 0) > Date.now(); } catch { /* ignore */ }
            window.addEventListener('pwa-installable', () => { this.installable = true; });
            // The prayer-reminder switch asks for notifications through this component (it holds the push key).
            window.addEventListener('pwa-enable-push', (e) => { this.enablePush().finally(e.detail.done); });
            window.addEventListener('pwa-installed', () => { this.installable = false; this.standalone = true; });
            const reg = await registration;
            if (reg && this.pushSupported) {
                const sub = await reg.pushManager.getSubscription().catch(() => null);
                this.subscribed = !!sub && this.permission === 'granted';
                // Keep the server copy current (a browser may rotate its endpoint).
                if (sub && this.permission === 'granted' && this.canPush) post(cfg.subscribe, sub.toJSON()).catch(() => {});
            }
            window.dispatchEvent(new CustomEvent('pwa-push-state', { detail: { subscribed: this.subscribed } }));
        },

        get showInstall() { return this.canInstall && !this.standalone && !this.installDismissed && (this.installable || this.ios); },
        get pushMissing() { return this.canPush && this.pushSupported && !this.subscribed && (!this.ios || this.standalone); },
        get showPush() { return this.pushMissing && this.permission !== 'denied'; },
        get pushBlocked() { return this.pushMissing && this.permission === 'denied'; },

        async install() {
            if (installEvent) {
                installEvent.prompt();
                const choice = await installEvent.userChoice.catch(() => null);
                if (choice && choice.outcome === 'accepted') { this.standalone = true; }
                installEvent = null;
                this.installable = false;
            } else if (this.ios) {
                this.showIosHelp = !this.showIosHelp;
            }
        },
        dismissInstall() {
            this.installDismissed = true;
            try { localStorage.setItem('pwa:install-dismissed', String(Date.now() + 30 * 864e5)); } catch { /* ignore */ }
        },

        async enablePush() {
            this.error = '';
            this.busy = true;
            try {
                this.permission = await Notification.requestPermission();
                if (this.permission !== 'granted') { return; }
                const reg = await registration;
                if (!reg) throw new Error('no service worker');
                const sub = (await reg.pushManager.getSubscription())
                    || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(this.publicKey) });
                const res = await post(cfg.subscribe, sub.toJSON());
                if (!res.ok) throw new Error('server');
                this.subscribed = true;
                window.track('push_subscribe');
                window.dispatchEvent(new CustomEvent('pwa-push-state', { detail: { subscribed: true } }));
            } catch (e) {
                this.error = opts.errorText || 'error';
            } finally {
                this.busy = false;
            }
        },

        async disablePush() {
            this.busy = true;
            try {
                const reg = await registration;
                const sub = reg && await reg.pushManager.getSubscription();
                if (sub) {
                    await post(cfg.unsubscribe, { endpoint: sub.endpoint }).catch(() => {});
                    await sub.unsubscribe();
                }
                this.subscribed = false;
                window.dispatchEvent(new CustomEvent('pwa-push-state', { detail: { subscribed: false } }));
            } finally {
                this.busy = false;
            }
        },
    };
}

/**
 * The amol page's prayer-reminder switch. The choice belongs to the account, but a reminder only arrives where
 * notifications are on: here (`pushOn`) or on another device of the same account (`elsewhere`). `active` is what
 * really happens, so the switch never says "on" while nothing can arrive.
 */
export function prayerReminders(opts) {
    return {
        on: !!opts.on,
        elsewhere: !!opts.elsewhere,
        pushOn: false,
        busy: false,
        permission: 'Notification' in window ? Notification.permission : 'unsupported',
        init() {
            window.addEventListener('pwa-push-state', (e) => {
                this.pushOn = !!e.detail.subscribed;
                if ('Notification' in window) this.permission = Notification.permission;
            });
        },
        get reachable() { return this.pushOn || this.elsewhere; },
        get active() { return this.on && this.reachable; },
        get unavailable() {
            return !this.reachable && (['denied', 'unsupported'].includes(this.permission) || !('PushManager' in window));
        },
        async toggle() {
            const want = !this.active;
            this.busy = true;
            try {
                if (want && !this.reachable) {
                    await new Promise((done) => window.dispatchEvent(new CustomEvent('pwa-enable-push', { detail: { done } })));
                    this.permission = Notification.permission;
                    if (!this.pushOn) return;
                }
                if (this.on !== want) {
                    const res = await post(opts.url, { on: want });
                    if (res.ok) this.on = want;
                }
            } finally {
                this.busy = false;
            }
        },
    };
}
