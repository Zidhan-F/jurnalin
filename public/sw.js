/*
 * Service worker Jurnalin.
 * Privasi dulu: halaman yang butuh login, foto (/media), tautan DUDI (/ttd), dan PDF tidak pernah
 * disimpan di cache, karena HP siswa sering dipinjam atau dipakai bergantian.
 * Yang disimpan hanya aset statis (CSS/JS ber-hash, ikon) dan halaman offline.
 */
const VERSION = 'jurnalin-v3';
const STATIC_CACHE = `${VERSION}-static`;
const OFFLINE_URL = '/offline.html';
const PRECACHE = [OFFLINE_URL, '/manifest.json', '/icons/icon-192.png', '/icons/icon-512.png', '/images/jurnalin-paraf.svg'];
const NEVER_CACHE = ['/media/', '/ttd/', '/reports/', '/admin/export', '/logout', '/sw.js'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(STATIC_CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => !k.startsWith(VERSION)).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (NEVER_CACHE.some((path) => url.pathname.startsWith(path))) return;

    // Halaman: selalu dari jaringan (data PKL harus terbaru). Bila offline, tampilkan halaman offline.
    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => caches.match(OFFLINE_URL)));
        return;
    }

    // Gambar dan ikon tanpa hash di nama berkas: tampilkan dari cache, lalu perbarui di latar belakang
    // supaya gambar yang diganti dengan nama sama tetap ikut berganti pada kunjungan berikutnya.
    if (url.pathname.startsWith('/icons/') || url.pathname.startsWith('/images/')) {
        event.respondWith((async () => {
            const cache = await caches.open(STATIC_CACHE);
            const cached = await cache.match(request);
            const fresh = fetch(request).then((response) => {
                if (response.ok) cache.put(request, response.clone());
                return response;
            });
            if (cached) {
                event.waitUntil(fresh.catch(() => {}));
                return cached;
            }
            return fresh;
        })());
        return;
    }

    // Aset build Vite punya hash di nama berkas, jadi aman diambil dari cache dulu.
    if (url.pathname.startsWith('/build/')) {
        event.respondWith(
            caches.match(request).then((cached) => cached || fetch(request).then((response) => {
                if (response.ok) {
                    const copy = response.clone();
                    caches.open(STATIC_CACHE).then((cache) => cache.put(request, copy));
                }
                return response;
            })),
        );
    }
});

// Notifikasi push: hanya judul singkat dan tautan dalam aplikasi.
self.addEventListener('push', (event) => {
    let data = {};
    try { data = event.data ? event.data.json() : {}; } catch (e) { data = {}; }
    const url = typeof data.url === 'string' && data.url.startsWith('/') && !data.url.startsWith('//') ? data.url : '/notifikasi';
    event.waitUntil(self.registration.showNotification(data.title || 'Jurnalin', {
        body: 'Ketuk untuk membuka Jurnalin.',
        icon: '/icons/icon-192.png',
        badge: '/icons/icon-192.png',
        data: { url },
        tag: url,
    }));
});

self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const target = new URL(event.notification.data?.url || '/notifikasi', self.location.origin);
    if (target.origin !== self.location.origin) return;
    event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
        const open = list.find((c) => c.url.startsWith(self.location.origin));
        return open ? open.navigate(target.href).then((c) => c && c.focus()) : self.clients.openWindow(target.href);
    }));
});
