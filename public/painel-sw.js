// Painel como aplicativo: só guarda a página "sem internet" e os ícones.
// Nada do painel fica em cache (os dados são sempre os do momento).
var CACHE = 'painel-app-v1';
var OFFLINE = '/painel-app/offline.html';

self.addEventListener('install', function (event) {
    event.waitUntil(caches.open(CACHE).then(function (c) {
        return c.addAll([OFFLINE, '/painel-app/icon-192.png']);
    }).then(function () { return self.skipWaiting(); }));
});

self.addEventListener('activate', function (event) {
    event.waitUntil(caches.keys().then(function (keys) {
        return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    }).then(function () { return self.clients.claim(); }));
});

self.addEventListener('fetch', function (event) {
    if (event.request.mode !== 'navigate') return;
    event.respondWith(fetch(event.request).catch(function () {
        return caches.match(OFFLINE);
    }));
});
