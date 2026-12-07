/* Service Worker · MiStudio (PWA instalable + Notificaciones y Llamadas) */
const SW_VERSION = 'mistudio-pwa-v6';

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(self.clients.claim());
});

/* Fetch passthrough SOLO para same-origin (requerido para instalabilidad PWA en Chromium sin tocar Mercado Pago/CDNs) */
self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    let url;
    try {
        url = new URL(event.request.url);
    } catch (_) {
        return;
    }
    if (url.origin !== self.location.origin) return;
    event.respondWith(fetch(event.request));
});

/* Mensajes desde la app para mostrar/cerrar notificaciones nativas y alertas de llamada */
self.addEventListener('message', (event) => {
    const data = event.data || {};
    if (data.type === 'SHOW_NOTIFICATION' && data.title) {
        const options = {
            body: data.body || '',
            icon: data.icon || '/assets/brand/app-icon-192.png',
            badge: data.badge || '/assets/brand/app-icon-192.png',
            tag: data.tag || ('mistudio-notif-' + Date.now()),
            renotify: false,
            silent: false,
            data: { url: data.url || '/' },
        };
        event.waitUntil(self.registration.showNotification(data.title, options));
        return;
    }

    if (data.type === 'SHOW_CALL_NOTIFICATION' && data.title) {
        const options = {
            body: data.body || 'Toca para abrir MiStudio y contestar.',
            icon: data.icon || '/assets/brand/app-icon-192.png',
            badge: data.badge || '/assets/brand/app-icon-192.png',
            tag: data.tag || 'mistudio-call',
            renotify: true,
            requireInteraction: true,
            vibrate: [400, 180, 400, 180, 500],
            data: { url: data.url || '/', callId: data.callId || null },
        };
        event.waitUntil(self.registration.showNotification(data.title, options));
        return;
    }

    if (data.type === 'CLOSE_CALL_NOTIFICATION' && data.tag) {
        event.waitUntil(
            self.registration.getNotifications({ tag: data.tag }).then((list) => {
                list.forEach((n) => n.close());
            })
        );
    }
});

/* Soporte listo para Web Push */
self.addEventListener('push', (event) => {
    let payload = { title: 'MiStudio', body: 'Tienes una actualización.', url: '/' };
    if (event.data) {
        try {
            payload = Object.assign(payload, event.data.json());
        } catch (_) {
            payload.body = event.data.text();
        }
    }
    event.waitUntil(
        self.registration.showNotification(payload.title, {
            body: payload.body,
            icon: payload.icon || '/assets/brand/app-icon-192.png',
            badge: payload.badge || '/assets/brand/app-icon-192.png',
            tag: payload.tag || 'citas-push',
            vibrate: payload.vibrate || [250, 120, 250],
            requireInteraction: Boolean(payload.requireInteraction),
            data: { url: payload.url || '/', callId: payload.callId || null },
        })
    );
});

/* Al tocar la notificación, enfoca la pestaña o abre la app */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const data = event.notification.data || {};
    const targetUrl = data.url || '/';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            for (const client of clientList) {
                if ('focus' in client) {
                    if (data.callId) {
                        client.postMessage({ type: 'FOCUS_CALL', callId: data.callId });
                    }
                    try {
                        const target = new URL(targetUrl, self.location.origin);
                        const current = new URL(client.url);
                        if (target.origin === current.origin && target.href !== current.href && 'navigate' in client) {
                            return client.navigate(target.href).then((c) => (c ? c.focus() : client.focus())).catch(() => client.focus());
                        }
                    } catch (_) {}
                    return client.focus();
                }
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(targetUrl);
            }
            return undefined;
        })
    );
});
