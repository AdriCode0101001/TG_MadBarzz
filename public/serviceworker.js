const CACHE_NAME = 'madbarzz-cache-v3';

const urlsToCache = [
  '/manifest.json',
  '/assets_private/images/favicon.png',
];

function esEstatico(url) {
  return url.pathname === '/manifest.json'
    || url.pathname.startsWith('/assets_private/')
    || url.pathname.startsWith('/assets_gymon/')
    || url.pathname.startsWith('/assets/')
    || url.pathname.startsWith('/build/')
    || url.pathname.startsWith('/css/')
    || url.pathname.startsWith('/js/')
    || /\.(?:css|js|png|jpe?g|gif|webp|svg|woff2?|ttf|ico)$/i.test(url.pathname);
}

function limpiarCaches() {
  return caches.keys().then((keys) => Promise.all(keys.map((k) => caches.delete(k))));
}

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(urlsToCache))
      .catch((err) => console.error('[SW] Error en caché:', err))
  );
  self.skipWaiting();
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => clients.claim())
  );
});

self.addEventListener('message', (event) => {
  if (event.data && event.data.type === 'LOGOUT') {
    event.waitUntil(limpiarCaches());
  }
});

// Solo GET. HTML autenticado y páginas con datos personales: siempre red,
// nunca caché. Assets estáticos: cache-first. El POST de logout vacía todo.
self.addEventListener('fetch', (event) => {
  const url = new URL(event.request.url);

  if (event.request.method !== 'GET') {
    if (url.origin === self.location.origin && url.pathname === '/logout') {
      event.waitUntil(limpiarCaches());
    }
    return;
  }

  if (url.origin !== self.location.origin) {
    return;
  }

  if (!esEstatico(url)) {
    event.respondWith(fetch(event.request));
    return;
  }

  event.respondWith(
    caches.match(event.request).then((cached) => cached || fetch(event.request).then((response) => {
      if (response && response.ok) {
        const clone = response.clone();
        caches.open(CACHE_NAME).then((cache) => cache.put(event.request, clone));
      }
      return response;
    }))
  );
});

self.addEventListener('push', (event) => {
  let data = {
    title: 'MadBarzz',
    body: 'Tienes una notificación nueva.',
    icon: '/assets_private/images/favicon.png',
  };

  if (event.data) {
    try { data = event.data.json(); } catch (_) {}
  }

  event.waitUntil(
    self.registration.showNotification(data.title, {
      body: data.body,
      icon: data.icon,
    })
  );
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  event.waitUntil(clients.openWindow('/dashboard/cliente'));
});
