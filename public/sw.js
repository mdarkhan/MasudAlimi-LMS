/* মাসউদ আলিমী — service worker (owner 2026-12-08).
 * 1. Push notifications: shows each push and opens its link when tapped.
 * 2. Offline: when a page cannot load at all, shows a small "no internet" page instead of the browser's error.
 *    Nothing else is cached — pages always come fresh from the site (exam, results, messages must never be stale). */
const OFFLINE = '/offline.html';
const CACHE = 'ma-offline-v1';

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((c) => c.addAll([OFFLINE, '/icons/icon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()));
});

self.addEventListener('fetch', (event) => {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(() => caches.match(OFFLINE)));
});

self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = { title: event.data && event.data.text() }; }
    const title = data.title || 'মাসউদ আলিমী';
    event.waitUntil(self.registration.showNotification(title, {
        body: data.body || '',
        icon: data.icon || '/icons/icon-192.png',
        badge: data.badge || '/icons/badge-96.png',
        tag: data.tag || undefined,
        renotify: !!data.tag,
        lang: 'bn',
        data: { url: data.url || '/' },
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const url = new URL((event.notification.data && event.notification.data.url) || '/', self.location.origin).href;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((wins) => {
        for (const w of wins) {
            if (new URL(w.url).origin === self.location.origin && 'focus' in w) { w.navigate(url); return w.focus(); }
        }
        return self.clients.openWindow(url);
    }));
});
