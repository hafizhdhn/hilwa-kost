/* Service worker Hilwa Kost: notifikasi push dan halaman luring. */
const VERSI = 'hilwa-v1';
const LURING = '/luring.html';

self.addEventListener('install', (e) => {
    e.waitUntil(caches.open(VERSI).then((c) => c.addAll([LURING, '/ikon/ikon-192.png'])).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
    e.waitUntil(
        caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== VERSI).map((k) => caches.delete(k)))).then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (e) => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== self.location.origin) return;
    if (req.mode === 'navigate') {
        e.respondWith(fetch(req).catch(() => caches.match(LURING)));
        return;
    }
    if (url.pathname.startsWith('/build/') || url.pathname.startsWith('/ikon/') || url.pathname.startsWith('/fonts/')) {
        e.respondWith(
            caches.match(req).then((hit) => hit || fetch(req).then((res) => {
                if (res.ok) { const salin = res.clone(); caches.open(VERSI).then((c) => c.put(req, salin)); }
                return res;
            })),
        );
    }
});

self.addEventListener('push', (e) => {
    let data = {};
    try { data = e.data ? e.data.json() : {}; } catch (_) { data = { title: 'Hilwa Kost', body: e.data ? e.data.text() : '' }; }
    const judul = data.title || 'Hilwa Kost';
    e.waitUntil(self.registration.showNotification(judul, {
        body: data.body || '',
        icon: data.icon || '/ikon/ikon-192.png',
        badge: data.badge || '/ikon/lencana-96.png',
        tag: data.tag || undefined,
        data: { url: (data.data && data.data.url) || data.url || '/' },
        lang: 'id',
    }));
});

self.addEventListener('notificationclick', (e) => {
    e.notification.close();
    const tujuan = new URL(e.notification.data?.url || '/', self.location.origin).href;
    e.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
            for (const c of list) {
                if (c.url === tujuan && 'focus' in c) return c.focus();
            }
            return self.clients.openWindow(tujuan);
        }),
    );
});
