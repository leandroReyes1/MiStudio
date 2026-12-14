/* Service Worker · MiStudio (PWA instalable + Notificaciones y Llamadas) */
const SW_VERSION = 'mistudio-pwa-v9';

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
            icon: data.icon || '/pwa-icon-192.png',
            badge: data.badge || '/pwa-icon-192.png',
            tag: data.tag || 'mistudio-call',
            renotify: true,
            requireInteraction: true,
            silent: false,
            vibrate: [500, 200, 500, 200, 500, 200, 500],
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

/* Soporte completo para Web Push en segundo plano (VAPID · app cerrada o abierta) */
self.addEventListener('push', (event) => {
    let payload = { title: 'MiStudio', body: 'Tienes una actualización.', url: '/' };
    if (event.data) {
        try {
            payload = Object.assign(payload, event.data.json());
        } catch (_) {
            payload.body = event.data.text();
        }
    }
    const icon = payload.icon || '/pwa-icon-192.png';
    const badge = payload.badge || '/pwa-icon-192.png';
    const isCall = Boolean(payload.callId);
    const options = {
        body: payload.body || '',
        icon,
        badge,
        tag: payload.tag || ('mistudio-push-' + Date.now()),
        renotify: true,
        silent: false,
        vibrate: Array.isArray(payload.vibrate)
            ? payload.vibrate
            : (isCall ? [500, 200, 500, 200, 500, 200, 500] : [250, 120, 250]),
        requireInteraction: isCall || Boolean(payload.requireInteraction),
        data: {
            url: payload.url || '/',
            callId: payload.callId || null,
        },
        actions: Array.isArray(payload.actions) ? payload.actions : [
            { action: 'open', title: isCall ? 'Contestar' : 'Abrir' },
        ],
    };
    event.waitUntil(self.registration.showNotification(payload.title || 'MiStudio', options));
});

/* Al tocar la notificación, enfoca/navega la PWA en la ruta exacta o la abre desde cero */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const data = event.notification.data || {};
    const targetUrl = data.url || '/';

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((clientList) => {
            const target = new URL(targetUrl, self.location.origin);
            const wantAdmin = target.pathname.startsWith('/admin') || target.pathname.includes('/admin');

            // Prioriza una pestaña ya abierta del mismo contexto (admin vs portal)
            const matched = clientList.find((c) => {
                try {
                    const u = new URL(c.url);
                    if (u.origin !== target.origin) return false;
                    const isAdminTab = u.pathname.startsWith('/admin') || u.pathname.includes('/admin');
                    return wantAdmin === isAdminTab;
                } catch (_) {
                    return false;
                }
            }) || clientList.find((c) => {
                try { return new URL(c.url).origin === target.origin; } catch (_) { return false; }
            });

            if (matched && 'focus' in matched) {
                if (data.callId) {
                    matched.postMessage({ type: 'FOCUS_CALL', callId: data.callId });
                }
                matched.postMessage({ type: 'PUSH_NAVIGATE', url: target.href });
                if (matched.url !== target.href && 'navigate' in matched) {
                    return matched.navigate(target.href).then((c) => (c ? c.focus() : matched.focus())).catch(() => matched.focus());
                }
                return matched.focus();
            }
            if (self.clients.openWindow) {
                return self.clients.openWindow(target.href);
            }
            return undefined;
        })
    );
});
