/* Service Worker · MiStudio (PWA independiente Cliente / Admin + Notificaciones, Badge y Llamadas) */
const SW_VERSION = 'mistudio-pwa-v13';

async function syncSwAppBadge(explicitCount = null) {
    try {
        if (typeof self.navigator?.setAppBadge !== 'function') return;
        let count = typeof explicitCount === 'number' && Number.isFinite(explicitCount)
            ? Math.max(0, Math.floor(explicitCount))
            : null;
        if (count === null) {
            const list = await self.registration.getNotifications();
            count = Array.isArray(list) ? list.length : 0;
        }
        if (count > 0) {
            await self.navigator.setAppBadge(count);
        } else if (typeof self.navigator?.clearAppBadge === 'function') {
            await self.navigator.clearAppBadge();
        }
    } catch (_) {}
}

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== SW_VERSION).map((k) => caches.delete(k))))
            .catch(() => {})
            .then(() => self.clients.claim())
    );
});

/* Fetch passthrough sin mezclar caché entre /admin y portal público; manifiestos siempre directos a red */
self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') return;
    let url;
    try {
        url = new URL(event.request.url);
    } catch (_) {
        return;
    }
    if (url.origin !== self.location.origin) return;
    if (url.pathname.endsWith('manifest.webmanifest') || url.pathname.endsWith('manifest.json')) {
        return;
    }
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
        event.waitUntil(
            self.registration.showNotification(data.title, options).then(() => syncSwAppBadge())
        );
        return;
    }

    if (data.type === 'SHOW_CALL_NOTIFICATION' && data.title) {
        const options = {
            body: data.body || 'Toca para abrir MiStudio y contestar.',
            icon: data.icon || '/assets/brand/app-icon-192.png',
            badge: data.badge || '/assets/brand/app-icon-192.png',
            tag: 'mistudio-incoming-call',
            renotify: true,
            requireInteraction: true,
            silent: false,
            vibrate: [800, 300, 800, 300, 800, 300, 800],
            actions: [
                { action: 'answer', title: 'Contestar' },
                { action: 'decline', title: 'Rechazar' },
            ],
            data: {
                type: 'incoming_call',
                url: data.url || '/',
                callId: data.callId || null,
                declineUrl: data.declineUrl || null,
            },
        };
        event.waitUntil(
            self.registration.showNotification(data.title, options).then(() => syncSwAppBadge())
        );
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
    const icon = payload.icon || '/assets/brand/app-icon-192.png';
    const badge = payload.badge || '/assets/brand/app-icon-192.png';
    const isIncomingCall = payload.type === 'incoming_call' || Boolean(payload.callId);
    const options = {
        body: payload.body || '',
        icon,
        badge,
        tag: isIncomingCall ? 'mistudio-incoming-call' : (payload.tag || ('mistudio-push-' + Date.now())),
        renotify: true,
        silent: false,
        vibrate: isIncomingCall
            ? [800, 300, 800, 300, 800, 300, 800]
            : (Array.isArray(payload.vibrate) ? payload.vibrate : [250, 120, 250]),
        requireInteraction: isIncomingCall || Boolean(payload.requireInteraction),
        data: {
            type: isIncomingCall ? 'incoming_call' : (payload.type || 'general'),
            url: payload.url || '/',
            callId: payload.callId || null,
            declineUrl: payload.declineUrl || null,
            role: payload.role || null,
        },
        actions: isIncomingCall
            ? [
                { action: 'answer', title: 'Contestar' },
                { action: 'decline', title: 'Rechazar' },
            ]
            : (Array.isArray(payload.actions) ? payload.actions : [{ action: 'open', title: 'Abrir' }]),
    };
    const explicitBadge = typeof payload.badge_count === 'number' ? payload.badge_count : null;
    event.waitUntil(
        self.registration.showNotification(payload.title || 'MiStudio', options)
            .then(() => syncSwAppBadge(explicitBadge !== null ? explicitBadge : null))
    );
});

/* Al tocar la notificación o sus botones (Contestar / Rechazar) */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    const data = event.notification.data || {};
    const action = event.action || '';

    // Botón nativo "Rechazar": marca la llamada como rechazada en segundo plano sin abrir ventana
    if (action === 'decline' && data.callId) {
        const fallbackDecline = (data.role === 'admin' || String(data.url || '').includes('/admin'))
            ? `/api/admin/calls/${data.callId}/end`
            : `/api/public/me/calls/${data.callId}/end`;
        const declineEndpoint = data.declineUrl || fallbackDecline;
        event.waitUntil(
            fetch(new URL(declineEndpoint, self.location.origin).href, {
                method: 'POST',
                credentials: 'include',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                },
                body: JSON.stringify({ reason: 'rejected' }),
            }).catch(() => {})
        );
        return;
    }

    const isIncomingCall = data.type === 'incoming_call' || Boolean(data.callId);
    const target = new URL(data.url || '/', self.location.origin);
    if (isIncomingCall && data.callId) {
        target.searchParams.set('incoming_call_id', String(data.callId));
        target.searchParams.set('auto_answer', '1');
    }

    event.waitUntil(
        syncSwAppBadge().then(() => self.clients.matchAll({ type: 'window', includeUncontrolled: true })).then((clientList) => {
            const wantAdmin = target.pathname.startsWith('/admin') || target.pathname.includes('/admin');

            // Reutiliza ÚNICAMENTE una ventana ya abierta del mismo contexto (admin vs portal);
            // nunca mezcla ni secuestra una ventana de cliente para abrir /admin ni viceversa.
            const matched = clientList.find((c) => {
                try {
                    const u = new URL(c.url);
                    if (u.origin !== target.origin) return false;
                    const isAdminTab = u.pathname.startsWith('/admin') || u.pathname.includes('/admin');
                    return wantAdmin === isAdminTab;
                } catch (_) {
                    return false;
                }
            });

            if (matched && 'focus' in matched) {
                if (isIncomingCall && data.callId) {
                    matched.postMessage({ type: 'FOCUS_CALL', callId: data.callId, autoAnswer: true });
                    return matched.focus();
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
