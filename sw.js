const CACHE = 'admin-v2';

// Solo se cachean estáticos. Nunca HTML de la aplicación: las vistas del panel
// contienen datos de clientes (nombres, teléfonos, direcciones) y no deben
// quedar en el disco del navegador después de cerrar sesión.
const CACHEABLE = /\.(?:css|js|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|mp3)(?:\?|$)/i;

self.addEventListener('install', e => {
    self.skipWaiting();
});

self.addEventListener('activate', e => {
    e.waitUntil(
        caches.keys()
            .then(keys => Promise.all(keys.filter(k => k !== CACHE).map(k => caches.delete(k))))
            .then(() => self.clients.claim())
    );
});

// Permite a la app vaciar la caché al cerrar sesión.
self.addEventListener('message', e => {
    if (e.data === 'clear-cache') {
        e.waitUntil(caches.keys().then(keys => Promise.all(keys.map(k => caches.delete(k)))));
    }
});

self.addEventListener('fetch', e => {
    if (e.request.method !== 'GET') return;

    const url = new URL(e.request.url);
    if (!CACHEABLE.test(url.pathname)) return; // se va a la red, sin tocar la caché

    e.respondWith(
        fetch(e.request)
            .then(res => {
                if (res.ok) {
                    const clone = res.clone();
                    caches.open(CACHE).then(c => c.put(e.request, clone));
                }
                return res;
            })
            .catch(() => caches.match(e.request))
    );
});

// ---------------------------------------------------------------------------------------------
// Avisos de pedidos nuevos (Web Push). El servidor manda el contenido cifrado; aquí ya llega
// descifrado: { tipo: 'pedido'|'prueba', id, titulo, cuerpo, icono, url, urlWa }.
// Cada aviso SIEMPRE se muestra (el navegador lo exige) y no guarda nada en caché.
// ---------------------------------------------------------------------------------------------
const aRuta = (ruta) => new URL(ruta, self.registration.scope).href;

self.addEventListener('push', e => {
    let d = {};
    try { d = e.data ? e.data.json() : {}; }
    catch (_) { d = { titulo: 'Tienda Promociones Colombia', cuerpo: e.data ? e.data.text() : '' }; }

    const esPedido = d.tipo === 'pedido' && d.id;
    const opciones = {
        body:  d.cuerpo || '',
        icon:  d.icono || aRuta('public/icons/tienda-192.png'),
        badge: aRuta('public/icons/badge-tienda.png'),
        tag:   esPedido ? 'pedido-' + d.id : 'prueba',
        data:  { url: d.url || '', urlWa: d.urlWa || '' },
    };
    // Android dibuja solo el texto de los botones (sin íconos)
    if (esPedido) opciones.actions = [
        { action: 'abrir', title: 'Abrir pedido' },
        { action: 'wa',    title: 'WhatsApp' },
    ];
    e.waitUntil(self.registration.showNotification(d.titulo || 'Tienda Promociones Colombia', opciones));
});

self.addEventListener('notificationclick', e => {
    e.notification.close();
    const dat = e.notification.data || {};
    let destino = (e.action === 'wa' && dat.urlWa) ? dat.urlWa : (dat.url || '');

    let abs;
    try {
        abs = new URL(destino || self.registration.scope, self.location.origin);
        if (abs.origin !== self.location.origin) abs = new URL(self.registration.scope);
    } catch (_) { abs = new URL(self.registration.scope); }

    e.waitUntil((async () => {
        const ventanas = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        for (const v of ventanas) {
            if (new URL(v.url).origin !== self.location.origin) continue;
            try {
                await v.focus();
                if ('navigate' in v) { await v.navigate(abs.href); return; }
            } catch (_) { /* ventana que no se deja navegar: se abre otra */ }
        }
        await self.clients.openWindow(abs.href);
    })());
});
