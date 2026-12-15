/**
 * Utilidades compartidas por el portal y el panel:
 *   Api   -> fetch JSON con manejo uniforme de errores { error: { code, message, details } }
 *   Fmt   -> formato de moneda, fechas, duración, teléfonos
 *   Theme -> aplica los colores del negocio como variables CSS
 */
(function () {
    'use strict';

    const APP = window.APP || {};

    // ------------------------------------------------------------------ Api
    const Api = {
        url(path, params = {}) {
            const url = new URL((APP.basePath || '') + path, window.location.origin);
            Object.entries(params).forEach(([key, value]) => {
                if (value !== null && value !== undefined && value !== '') url.searchParams.set(key, value);
            });
            // En desarrollo el negocio puede venir de ?tenant=slug: se propaga a cada llamada.
            if (APP.tenantParam) url.searchParams.set('tenant', APP.tenantParam);
            return url.toString();
        },

        async request(method, path, { params, body, formData } = {}) {
            const headers = { Accept: 'application/json' };
            if (body !== undefined) headers['Content-Type'] = 'application/json';
            if (APP.tenantSlug) headers['X-Tenant-Slug'] = APP.tenantSlug;

            const isPrivate = APP.scope === 'admin'
                || path.startsWith('/api/admin')
                || path.startsWith('/auth')
                || path.startsWith('/api/auth')
                || path.startsWith('/api/client-auth')
                || path.startsWith('/api/public/me')
                || path.startsWith('/api/public/auth');
            let response;
            try {
                response = await fetch(this.url(path, params), {
                    method,
                    headers,
                    credentials: 'same-origin',
                    cache: isPrivate ? 'no-store' : 'default',
                    // FormData: el navegador define Content-Type multipart con su boundary.
                    body: formData ?? (body !== undefined ? JSON.stringify(body) : undefined),
                });
            } catch (networkError) {
                const error = new Error('No hay conexión con el servidor. Intenta de nuevo.');
                error.status = 0;
                error.details = {};
                throw error;
            }

            let json = null;
            try { json = await response.json(); } catch (_) { /* respuesta sin JSON */ }

            const errCode = json?.error?.code || json?.code || null;
            if (['SUBSCRIPTION_SUSPENDED', 'SUBSCRIPTION_EXPIRED', 'STUDIO_SUSPENDED', 'STUDIO_EXPIRED'].includes(errCode)) {
                window.location.reload();
            }

            if (response.status === 401 && APP.scope === 'admin' && APP.authSource === 'id') {
                if (!options._retriedAfterRefresh && !String(path).includes('/auth/refresh')) {
                    try {
                        if (!window.__msRefreshPromise) {
                            window.__msRefreshPromise = fetch(`${APP.basePath || ''}/api/auth/refresh`, {
                                method: 'POST',
                                credentials: 'same-origin',
                                headers: { 'Accept': 'application/json' },
                            }).then((r) => r.ok).catch(() => false).finally(() => {
                                setTimeout(() => { window.__msRefreshPromise = null; }, 2000);
                            });
                        }
                        const refreshed = await window.__msRefreshPromise;
                        if (refreshed) {
                            return this.request(method, path, { ...options, _retriedAfterRefresh: true });
                        }
                    } catch (_) {}
                }
                const base = APP.basePath || '';
                const slug = APP.tenantSlug || '';
                const onSub = Boolean(APP.useSubdomains && APP.baseDomain && window.location.hostname.toLowerCase().endsWith('.' + APP.baseDomain.toLowerCase()));
                const loginUrl = onSub ? `${base}/admin/login` : (slug ? `${base}/${slug}/admin/login` : `${base}/admin/login`);
                window.location.replace(loginUrl);
            }

            if (!response.ok) {
                const error = new Error(json?.error?.message || json?.message || `Error ${response.status}`);
                error.status = response.status;
                error.code = json?.error?.code || null;
                error.details = json?.error?.details || {};
                throw error;
            }

            return json;
        },

        get(path, params) { return this.request('GET', path, { params }); },
        post(path, body) { return this.request('POST', path, { body }); },
        put(path, body) { return this.request('PUT', path, { body }); },
        patch(path, body) { return this.request('PATCH', path, { body }); },
        del(path) { return this.request('DELETE', path); },

        upload(path, fileOrFormData, field = 'file') {
            const formData = fileOrFormData instanceof FormData ? fileOrFormData : new FormData();
            if (!(fileOrFormData instanceof FormData)) formData.append(field, fileOrFormData);
            return this.request('POST', path, { formData });
        },
    };

    // ------------------------------------------------------------------ Fmt
    const locale = APP.locale || 'es-MX';
    const capitalize = (text) => (text ? text.charAt(0).toUpperCase() + text.slice(1) : '');

    const Fmt = {
        money(amount) {
            const value = Number(amount || 0);
            return new Intl.NumberFormat(locale, {
                style: 'currency',
                currency: APP.currency || 'MXN',
                minimumFractionDigits: value % 1 ? 2 : 0,
                maximumFractionDigits: 2,
            }).format(value);
        },

        duration(minutes) {
            const m = Number(minutes || 0);
            const h = Math.floor(m / 60);
            const r = m % 60;
            if (!h) return `${r} min`;
            return r ? `${h} h ${r} min` : `${h} h`;
        },

        iso(date) {
            return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
        },

        today() { return this.iso(new Date()); },

        addDays(iso, days) {
            const d = new Date(`${iso}T00:00:00`);
            d.setDate(d.getDate() + days);
            return this.iso(d);
        },

        date(iso, options) {
            return iso ? new Date(`${iso}T00:00:00`).toLocaleDateString(locale, options) : '';
        },

        dateLong(iso) {
            return capitalize(this.date(iso, { weekday: 'long', day: 'numeric', month: 'long' }));
        },

        dateShort(iso) {
            return this.date(iso, { day: 'numeric', month: 'short', year: 'numeric' });
        },

        weekdayShort(iso) {
            return capitalize(this.date(iso, { weekday: 'short' }).replace('.', ''));
        },

        monthShort(iso) {
            return capitalize(this.date(iso, { month: 'short' }).replace('.', ''));
        },

        /** "525512345678" -> "55 1234 5678" (México); otros países se dejan con +lada. */
        phone(phone) {
            if (!phone) return '';
            const p = String(phone);
            if (p.length === 12 && p.startsWith('52')) return `${p.slice(2, 4)} ${p.slice(4, 8)} ${p.slice(8)}`;
            return `+${p}`;
        },

        wa(phone, text) {
            return `https://wa.me/${phone}${text ? `?text=${encodeURIComponent(text)}` : ''}`;
        },

        initials(name) {
            return String(name || '?').trim().split(/\s+/).slice(0, 2).map((w) => w[0]).join('').toUpperCase();
        },

        /** Convierte un texto multilínea (ej. especialidades) en una lista ordenada limpia. */
        list(text) {
            return String(text || '')
                .split(/\r?\n/)
                .map((s) => s.trim())
                .filter(Boolean);
        },

        /**
         * Plural en español simple (para títulos/menú): Especialista -> Especialistas, Profesional -> Profesionales.
         * Si ya viene en plural (termina en s/x) se respeta tal cual.
         */
        plural(word) {
            const w = String(word || '').trim();
            if (!w) return '';
            const capitalized = w.charAt(0).toUpperCase() + w.slice(1);
            if (/[sx]$/i.test(capitalized)) return capitalized;
            return /[aeiouáéó]$/i.test(capitalized) ? `${capitalized}s` : `${capitalized}es`;
        },
    };

    // ------------------------------------------------------------------ Theme (Modo claro / nocturno opcional por usuario)
    const themeKey = () => `citas_theme_${APP.scope || 'portal'}_${APP.tenantSlug || 'default'}`;

    const Theme = {
        isDark() {
            return document.documentElement.classList.contains('dark');
        },

        mode() {
            return this.isDark() ? 'dark' : 'light';
        },

        setMode(mode, persist = true) {
            const dark = mode === 'dark';
            document.documentElement.classList.toggle('dark', dark);
            if (persist) {
                try { localStorage.setItem(themeKey(), dark ? 'dark' : 'light'); } catch (_) {}
            }
            return dark ? 'dark' : 'light';
        },

        toggle() {
            return this.setMode(this.isDark() ? 'light' : 'dark', true);
        },
    };

    // ------------------------------------------------------------------ Socials (íconos de marca)
    const SOCIAL_ICONS = {
        whatsapp: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.04 21.5h-.01a9.5 9.5 0 0 1-4.84-1.33l-.35-.2-3.6.94.96-3.5-.23-.36a9.46 9.46 0 0 1-1.45-5.05c0-5.24 4.27-9.5 9.52-9.5a9.46 9.46 0 0 1 6.72 2.79 9.43 9.43 0 0 1 2.78 6.72c0 5.24-4.27 9.5-9.5 9.5Z"/></svg>',
        instagram: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1.2" fill="currentColor" stroke="none"/></svg>',
        facebook: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M13.5 21v-8.2h2.76l.41-3.2H13.5V7.55c0-.93.26-1.56 1.59-1.56h1.7V3.13c-.3-.04-1.31-.13-2.49-.13-2.46 0-4.15 1.5-4.15 4.26V9.6H7.37v3.2h2.78V21h3.35Z"/></svg>',
        tiktok: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M19.59 6.69a4.83 4.83 0 0 1-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 0 1-5.2 1.74 2.89 2.89 0 0 1 2.31-4.64c.3 0 .59.04.88.13V9.4a6.33 6.33 0 0 0-.88-.07A6.34 6.34 0 0 0 3.14 15.67a6.34 6.34 0 0 0 10.86 4.48 6.3 6.3 0 0 0 1.86-4.48V8.76a8.26 8.26 0 0 0 4.83 1.56V6.87c-.38 0-.74-.06-1.1-.18Z"/></svg>',
        x: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231 5.45-6.231Zm-1.161 17.52h1.833L7.084 4.126H5.117L17.083 19.77Z"/></svg>',
        threads: '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12a7 7 0 1 0-2.5 5.4"/><path d="M16 11.5c0-2.2-1.5-3.5-3.8-3.5-1.5 0-2.7.6-3.2 1.7"/><path d="M15.8 12.2c-1-.6-2.2-.9-3.6-.9-2 0-3.4 1-3.4 2.4 0 1.3 1.1 2.3 2.8 2.3 2.2 0 4.2-1.4 4.2-4.2 0-3.4-2.1-5.8-5.5-5.8"/></svg>',
    };

    const Socials = {
        from(entity, includeWhatsapp = true) {
            if (!entity) return [];
            const items = [];
            const phone = entity.phone || entity.whatsapp_number;
            if (includeWhatsapp && phone) {
                items.push({
                    id: 'whatsapp', label: 'WhatsApp', url: Fmt.wa(phone),
                    cls: 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100',
                    icon: SOCIAL_ICONS.whatsapp,
                });
            }
            const defs = [
                { id: 'instagram', key: 'instagram_url', label: 'Instagram', cls: 'bg-pink-50 text-pink-700 hover:bg-pink-100' },
                { id: 'facebook', key: 'facebook_url', label: 'Facebook', cls: 'bg-blue-50 text-blue-700 hover:bg-blue-100' },
                { id: 'tiktok', key: 'tiktok_url', label: 'TikTok', cls: 'bg-slate-900 text-white hover:bg-slate-700' },
                { id: 'x', key: 'x_url', label: 'X', cls: 'bg-slate-100 text-slate-900 hover:bg-slate-200' },
                { id: 'threads', key: 'threads_url', label: 'Threads', cls: 'bg-slate-100 text-slate-900 hover:bg-slate-200' },
            ];
            defs.forEach((d) => {
                if (entity[d.key]) {
                    items.push({ ...d, url: entity[d.key], icon: SOCIAL_ICONS[d.id] });
                }
            });
            return items;
        },
    };

    const debounce = (fn, wait = 300) => {
        let timer;
        return (...args) => {
            clearTimeout(timer);
            timer = setTimeout(() => fn(...args), wait);
        };
    };

    // ------------------------------------------------------------------ AppUpdater (auto-detección de actualizaciones)
    const AppUpdater = (() => {
        const localVersion = String(APP.appVersion || '');
        const localCount = Number(APP.appCommitCount || 0);
        let pendingCount = 0;
        let remoteVersion = localVersion;
        let lastCheckedAt = 0;
        let started = false;

        // Limpia parámetro temporal ?_updated=... después de recargar
        try {
            const cur = new URL(window.location.href);
            if (cur.searchParams.has('_updated')) {
                cur.searchParams.delete('_updated');
                window.history.replaceState({}, '', cur.pathname + (cur.searchParams.toString() ? '?' + cur.searchParams.toString() : '') + cur.hash);
            }
        } catch (_) {}

        async function check(force = false) {
            if (!localVersion) return 0;
            const now = Date.now();
            if (!force && now - lastCheckedAt < 15000) return pendingCount;
            lastCheckedAt = now;

            try {
                const url = `${APP.basePath || ''}/api/app-version?_=${now}`;
                const res = await fetch(url, {
                    method: 'GET',
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return pendingCount;
                const json = await res.json();
                const remote = json?.data || {};
                const rVer = String(remote.version || '');
                const rCount = Number(remote.commit_count || 0);

                if (rVer && rVer !== localVersion) {
                    const diff = (rCount > localCount && localCount > 0) ? (rCount - localCount) : 1;
                    pendingCount = Math.min(99, Math.max(1, diff));
                    remoteVersion = rVer;
                    window.dispatchEvent(new CustomEvent('mistudio-update-available', {
                        detail: { count: pendingCount, version: remoteVersion },
                    }));
                }
            } catch (_) {
                // Silencioso si está sin conexión
            }

            return pendingCount;
        }

        function start() {
            if (started || !localVersion) return;
            started = true;
            setInterval(() => {
                if (!document.hidden) check(false);
            }, 60000);
            document.addEventListener('visibilitychange', () => {
                if (!document.hidden) check(false);
            });
            window.addEventListener('online', () => check(true));
            setTimeout(() => check(true), 8000);
        }

        async function applyUpdate() {
            try {
                if ('serviceWorker' in navigator) {
                    const regs = await navigator.serviceWorker.getRegistrations();
                    await Promise.all(regs.map((r) => r.update().catch(() => {})));
                }
                if ('caches' in window) {
                    const keys = await caches.keys();
                    await Promise.all(keys.map((k) => caches.delete(k).catch(() => {})));
                }
            } catch (_) {}

            try {
                const target = new URL(window.location.href);
                target.searchParams.set('_updated', remoteVersion || String(Date.now()));
                window.location.replace(target.toString());
            } catch (_) {
                window.location.reload();
            }
        }

        return {
            get pendingCount() { return pendingCount; },
            get remoteVersion() { return remoteVersion; },
            check,
            start,
            applyUpdate,
        };
    })();

    // ------------------------------------------------------------------ PushClient (Web Push VAPID)
    const PushClient = (() => {
        function urlBase64ToUint8Array(base64String) {
            const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
            const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
            const rawData = atob(base64);
            const output = new Uint8Array(rawData.length);
            for (let i = 0; i < rawData.length; ++i) {
                output[i] = rawData.charCodeAt(i);
            }
            return output;
        }

        async function ensureServiceWorker() {
            if (!window.isSecureContext || !('serviceWorker' in navigator)) return null;
            try {
                let reg = await navigator.serviceWorker.getRegistration();
                if (!reg) {
                    const base = window.APP?.basePath || '';
                    reg = await navigator.serviceWorker.register(base + '/sw.js', { scope: base + '/' });
                }
                return await navigator.serviceWorker.ready;
            } catch (_) {
                return null;
            }
        }

        async function subscribe(context = 'client', options = {}) {
            const sendToServer = options?.sendToServer !== false;
            if (!window.isSecureContext || !('serviceWorker' in navigator) || !('PushManager' in window)) {
                return false;
            }
            if (!('Notification' in window) || Notification.permission !== 'granted') {
                return false;
            }
            try {
                const { data } = await Api.get('/api/push/vapid-public-key');
                if (!data?.enabled || !data?.public_key) return false;

                const reg = await ensureServiceWorker();
                if (!reg?.pushManager) return false;

                let sub = await reg.pushManager.getSubscription();
                if (!sub) {
                    sub = await reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(data.public_key),
                    });
                }
                if (!sub) return false;

                if (!sendToServer) {
                    return true;
                }

                const jsonSub = sub.toJSON ? sub.toJSON() : JSON.parse(JSON.stringify(sub));
                const endpointPath = context === 'admin' ? '/api/admin/push/subscribe' : '/api/push/subscribe';
                await Api.post(endpointPath, { subscription: jsonSub, context });
                return true;
            } catch (_) {
                return false;
            }
        }

        return { subscribe };
    })();

    // ------------------------------------------------------------------ AppBadge (contador en el ícono de la PWA)
    const AppBadge = (() => {
        function set(count) {
            const n = Math.max(0, Math.floor(Number(count) || 0));
            try {
                if (n > 0 && typeof navigator.setAppBadge === 'function') {
                    navigator.setAppBadge(n).catch(() => {});
                } else if (n === 0 && typeof navigator.clearAppBadge === 'function') {
                    navigator.clearAppBadge().catch(() => {});
                }
            } catch (_) {}
        }

        function clear() {
            set(0);
        }

        return { set, clear };
    })();

    // ------------------------------------------------------------------ ScrollLock (bloquea el fondo al abrir cualquier modal)
    const ScrollLock = (() => {
        let isLocked = false;

        function findScrollableInOverlay(target) {
            let el = target instanceof Element ? target : null;
            let scrollable = null;
            let insideFixedOverlay = false;

            while (el && el !== document.body && el !== document.documentElement) {
                const style = window.getComputedStyle(el);
                if (!scrollable) {
                    const oy = style.overflowY;
                    if ((oy === 'auto' || oy === 'scroll' || oy === 'overlay') && el.scrollHeight > el.clientHeight + 1) {
                        scrollable = el;
                    }
                }
                if (style.position === 'fixed') {
                    insideFixedOverlay = true;
                    break;
                }
                el = el.parentElement;
            }

            return insideFixedOverlay ? scrollable : null;
        }

        function onWheel(event) {
            if (!isLocked) return;
            const scrollable = findScrollableInOverlay(event.target);
            if (!scrollable) {
                event.preventDefault();
                return;
            }
            const deltaY = event.deltaY || 0;
            if (deltaY < 0 && scrollable.scrollTop <= 0) {
                event.preventDefault();
            } else if (deltaY > 0 && scrollable.scrollTop + scrollable.clientHeight >= scrollable.scrollHeight - 1) {
                event.preventDefault();
            }
        }

        function set(locked) {
            const next = Boolean(locked);
            if (next === isLocked) return;
            isLocked = next;

            if (next) {
                const scrollbarWidth = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
                if (scrollbarWidth > 0) {
                    document.body.style.paddingRight = `${scrollbarWidth}px`;
                }
                document.documentElement.classList.add('modal-scroll-lock');
                document.body.classList.add('modal-scroll-lock');
                window.addEventListener('wheel', onWheel, { passive: false });
            } else {
                window.removeEventListener('wheel', onWheel);
                document.documentElement.classList.remove('modal-scroll-lock');
                document.body.classList.remove('modal-scroll-lock');
                document.body.style.paddingRight = '';
            }
        }

        return { set };
    })();

    Object.assign(window, { Api, Fmt, Theme, Socials, debounce, AppUpdater, PushClient, AppBadge, ScrollLock });
})();
