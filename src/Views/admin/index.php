<?php

/**
 * Panel administrativo del negocio.
 *
 * @var array<string, mixed> $tenant
 * @var string               $basePath
 * @var string               $tenantQuery
 * @var callable             $e
 */

?>
<!doctype html>
<html lang="es">
<head>
    <?php include __DIR__ . '/../layouts/head.php'; ?>
    <script>
    (function () {
        const APP = window.APP || {};
        if (APP.authSource !== 'id') return;
        const base = APP.basePath || '';
        const slug = APP.tenantSlug || '';
        const onSub = Boolean(APP.useSubdomains && APP.baseDomain && window.location.hostname.toLowerCase().endsWith('.' + APP.baseDomain.toLowerCase()));
        const loginUrl = onSub ? (base + '/login') : (slug ? (base + '/' + slug + '/login') : (base + '/login'));

        const verifySession = async (hideWhileChecking) => {
            if (hideWhileChecking) {
                document.documentElement.style.visibility = 'hidden';
            }
            try {
                const res = await fetch(base + '/auth/me', {
                    credentials: 'same-origin',
                    cache: 'no-store',
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) {
                    window.location.replace(loginUrl);
                    return;
                }
                if (hideWhileChecking) {
                    document.documentElement.style.visibility = '';
                }
            } catch (_) {
                window.location.replace(loginUrl);
            }
        };

        // Al pulsar Atrás/Adelante (bfcache o historial), nunca mostrar panel en caché sin revalidar en ID.
        window.addEventListener('pageshow', (e) => {
            const nav = performance.getEntriesByType && performance.getEntriesByType('navigation')[0];
            if (e.persisted || (nav && nav.type === 'back_forward')) {
                verifySession(true);
            }
        });

        // Si se cerró sesión en otra pestaña, expulsar esta pestaña de inmediato.
        window.addEventListener('storage', (e) => {
            if (e.key === 'mistudio_logout_ts') {
                document.documentElement.style.visibility = 'hidden';
                window.location.replace(loginUrl);
            }
        });
    })();
    </script>
</head>
<body class="admin-body antialiased">

<div x-data="admin()" x-effect="syncBodyScroll(); syncAppBadge()" x-cloak class="min-h-screen lg:flex">

    <!-- ================================================================ Sidebar -->
    <div x-show="sidebarOpen" x-transition.opacity class="fixed inset-0 z-30 bg-[#121214]/60 backdrop-blur-xs lg:hidden" @click="sidebarOpen = false"></div>

    <aside class="admin-sidebar fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r transition-transform duration-200 lg:sticky lg:top-0 lg:h-screen lg:translate-x-0"
           :class="sidebarOpen ? 'translate-x-0' : '-translate-x-full'">
        <div class="flex shrink-0 items-center gap-2.5 border-b border-slate-100 px-4 py-3.5">
            <img x-show="settings.logo_url" :src="settings.logo_url" alt="" class="h-9 w-9 rounded-xl object-cover ring-1 ring-black/5">
            <div x-show="!settings.logo_url" class="grid h-9 w-9 place-items-center rounded-xl bg-brand text-sm font-bold text-brand-contrast shadow-sm" x-text="Fmt.initials(settings.name)"></div>
            <div class="min-w-0">
                <p class="truncate text-sm font-bold text-slate-900" x-text="settings.name"><?= $e($tenant['name']) ?></p>
                <div class="flex items-center gap-1.5">
                    <p class="truncate text-[11px] text-slate-400" x-text="isStaffRole ? 'Panel operativo (Staff)' : 'Panel de control'"></p>
                    <span x-show="isMpSandbox" class="shrink-0 rounded-full bg-amber-100 px-1.5 py-0.5 text-[9px] font-bold uppercase tracking-wide text-amber-800" title="Mercado Pago operando con credenciales TEST-">Sandbox</span>
                </div>
            </div>
        </div>

        <nav class="no-scrollbar min-h-0 flex-1 space-y-0.5 overflow-y-auto p-2.5">
            <template x-for="item in navItems" :key="item.id">
                <button type="button" @click="nav(item.id)"
                        class="flex w-full items-center gap-2.5 rounded-xl px-3 py-2 text-[13px] font-semibold transition"
                        :class="section === item.id ? 'bg-brand text-brand-contrast shadow-sm' : 'text-slate-600 hover:bg-soft/80 hover:text-slate-900'">
                    <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" :d="item.icon"/></svg>
                    <span class="flex-1 text-left" x-text="item.label"></span>
                    <span x-show="item.id === 'orders' && (orders.summary.pending ?? 0) > 0"
                          class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-extrabold text-amber-800"
                          x-text="orders.summary.pending"></span>
                    <span x-show="item.id === 'messages' && chatUnreadTotal > 0"
                          class="rounded-full px-2 py-0.5 text-[10px] font-extrabold"
                          :class="section === 'messages' ? 'bg-[#1E1E1E] text-[#FAF8F5]' : 'bg-brand text-brand-contrast'"
                          x-text="chatUnreadTotal > 99 ? '99+' : chatUnreadTotal"></span>
                    <span x-show="item.id === 'closure' && settings.closure?.is_closed" class="h-2.5 w-2.5 rounded-full bg-amber-400 ring-2 ring-white" title="Cierre temporal activo"></span>
                    <span x-show="item.id === 'reviews' && reviewsUnrepliedCount > 0"
                          class="rounded-full px-2 py-0.5 text-[10px] font-extrabold"
                          :class="section === 'reviews' ? 'bg-[#1E1E1E] text-[#FAF8F5]' : 'bg-brand text-brand-contrast'"
                          x-text="reviewsUnrepliedCount > 99 ? '99+' : reviewsUnrepliedCount"></span>
                </button>
            </template>
        </nav>

        <div class="shrink-0 space-y-2 border-t border-slate-100 p-3">
            <button type="button" x-show="permBannerDismissed && callNotifPermission === 'default' && (canAccess('messages') || canAccess('clients'))" @click="enableCallNotifications()"
                    class="btn-light w-full justify-between px-3 py-2 text-xs">
                <span class="inline-flex items-center gap-2">
                    <svg class="h-3.5 w-3.5 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.28a1 1 0 0 1 .948.684l1.498 4.493a1 1 0 0 1-.502 1.21l-2.257 1.13a11.042 11.042 0 0 0 5.516 5.516l1.13-2.257a1 1 0 0 1 1.21-.502l4.493 1.498a1 1 0 0 1 .684.949V19a2 2 0 0 1-2 2h-1C9.716 21 3 14.284 3 6V5Z"/></svg>
                    <span>Alertas de llamadas</span>
                </span>
                <span class="h-2 w-2 rounded-full bg-brand"></span>
            </button>
            <div class="flex items-center gap-1.5">
                <a :href="portalUrl" target="_blank" rel="noopener noreferrer" class="btn-light h-10 flex-1 justify-center px-2.5 py-0 text-xs" title="Abrir portal público en el navegador">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                    <span class="truncate">Ver portal</span>
                </a>
                <button type="button" @click="openPublicShare()"
                        class="btn-light h-10 w-10 shrink-0 justify-center p-0 text-brand-ink hover:bg-soft"
                        title="Compartir portal público y QR" aria-label="Compartir portal público y QR">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg>
                </button>
                <button type="button" @click="applyAppUpdate()"
                        :disabled="applyingUpdate"
                        class="relative btn-light h-10 w-10 shrink-0 justify-center p-0 transition"
                        :class="appUpdateCount > 0 ? 'text-emerald-700 ring-emerald-300 bg-emerald-50 hover:bg-emerald-100' : 'text-slate-600'"
                        :title="appUpdateCount > 0 ? `Hay ${appUpdateCount} actualización(es) disponible(s). Toca para actualizar.` : 'Buscar actualizaciones de MiStudio'"
                        aria-label="Actualizar aplicación">
                    <svg class="h-4 w-4" :class="applyingUpdate && 'animate-spin'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                    <span x-show="appUpdateCount > 0"
                          class="absolute -right-1 -top-1 grid min-w-[17px] h-[17px] place-items-center rounded-full bg-emerald-600 px-1 text-[10px] font-extrabold text-white shadow-sm"
                          x-text="appUpdateCount > 9 ? '9+' : appUpdateCount"></span>
                </button>
                <button type="button" @click="toggleTheme()"
                        class="btn-light h-10 w-10 shrink-0 justify-center p-0"
                        :title="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'"
                        :aria-label="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'">
                    <svg x-show="!darkMode" class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                    <svg x-show="darkMode" class="h-4 w-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </button>
            </div>
            <div class="grid grid-cols-2 gap-1.5">
                <button type="button" @click="openAccountSecurity()" class="btn-light h-10 justify-center px-2 py-0 text-xs" title="Mi cuenta, perfil, pagos y seguridad">
                    <svg class="h-4 w-4 shrink-0 text-brand-ink" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"/></svg>
                    <span class="truncate">Mi cuenta</span>
                </button>
                <button type="button" @click="logoutOwner()" class="btn-light h-10 justify-center px-2 py-0 text-xs text-rose-600 hover:bg-rose-50 hover:text-rose-700" title="Cerrar sesión">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0-4-4m4 4H7m6 4v1a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v1"/></svg>
                    <span class="truncate">Salir</span>
                </button>
            </div>
            <div class="border-t border-slate-100 pt-2 text-center">
                <a href="https://nagualstudio.tech/" target="_blank" rel="noopener noreferrer"
                   class="group inline-flex flex-col items-center gap-1 opacity-80 hover:opacity-100 transition">
                    <span class="text-[10px] font-medium tracking-wide text-slate-400 group-hover:text-brand-ink transition">Desarrollado por</span>
                    <img x-show="!darkMode" src="<?= $e($basePath) ?>/assets/brand/nagual-footer-light.png" alt="Nagual Tech Studio" class="h-3.5 w-auto object-contain">
                    <img x-show="darkMode" src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png" alt="Nagual Tech Studio" class="h-3.5 w-auto object-contain">
                </a>
            </div>
        </div>
    </aside>

    <!-- ================================================================ Contenido -->
    <div class="min-w-0 flex-1">
        <header class="glass-header sticky top-0 z-20 flex items-center gap-3 border-b px-4 py-3 lg:hidden">
            <button type="button" class="relative rounded-lg p-2 text-slate-600 hover:bg-slate-100" @click="sidebarOpen = true" aria-label="Menú">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                <span x-show="chatUnreadTotal > 0 || appUpdateCount > 0"
                      class="absolute right-1.5 top-1.5 h-2.5 w-2.5 rounded-full ring-2 ring-white"
                      :class="appUpdateCount > 0 ? 'bg-emerald-500' : 'bg-brand'"></span>
            </button>
            <p class="flex-1 font-bold text-slate-900" x-text="navItems.find(i => i.id === section)?.label"></p>
        </header>

        <main class="mx-auto max-w-6xl p-4 sm:p-6 lg:p-8">
            <!-- Banner discreto de cambio de contraseña temporal recomendado (ID recommendPasswordChange) -->
            <div x-show="showPwBanner" x-transition
                 class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-300 bg-amber-50 px-4 py-3 text-xs sm:text-sm text-amber-900 shadow-xs">
                <div class="flex items-center gap-2.5">
                    <svg class="h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                    <span>Estás usando una contraseña temporal. Te recomendamos cambiarla por tu seguridad.</span>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="openAccountSecurity('password')"
                            class="rounded-xl bg-amber-600 px-3 py-1.5 text-xs font-bold text-white hover:bg-amber-700 transition">Cambiar ahora</button>
                    <button type="button" @click="dismissPwBanner()"
                            class="rounded-xl border border-amber-400 px-3 py-1.5 text-xs font-semibold text-amber-900 hover:bg-amber-100 transition">Más tarde</button>
                </div>
            </div>

            <!-- Banner breve y cerrable: Periodo de prueba (1 día antes o 2 días de gracia) -->
            <div x-show="!booting && isAdmin && !subBannerDismissed && settings.subscription_info?.trial_expiring_soon" x-transition
                 class="mb-4 flex flex-wrap items-center justify-between gap-2.5 rounded-2xl border px-4 py-3 text-xs sm:text-sm shadow-xs"
                 :class="settings.subscription_info?.in_grace_period ? 'border-rose-300 bg-rose-50 text-rose-950' : 'border-amber-300 bg-amber-50 text-amber-950'">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    <svg class="h-4 w-4 shrink-0" :class="settings.subscription_info?.in_grace_period ? 'text-rose-600' : 'text-amber-600'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z"/></svg>
                    <p class="font-semibold leading-snug">
                        <span x-show="settings.subscription_info?.in_grace_period">
                            Tu prueba terminó ·
                            <span x-text="settings.subscription_info?.grace_days_left <= 0 ? '¡Aún puedes activar tu plan hoy!' : (settings.subscription_info?.grace_days_left === 1 ? 'Te queda 1 día de cortesía para activar tu plan.' : ('Te quedan ' + settings.subscription_info?.grace_days_left + ' días de cortesía para activar tu plan.'))"></span>
                        </span>
                        <span x-show="!settings.subscription_info?.in_grace_period">
                            <span x-text="settings.subscription_info?.days_left <= 0 ? 'Tu prueba termina hoy.' : 'Te queda 1 día de prueba.'"></span>
                            Activa tu plan cuando gustes sin perder días.
                        </span>
                    </p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <a :href="settings.subscription_info?.renew_url || 'https://mistudio.style/?renew=1'"
                       class="rounded-xl bg-[#1E1E1E] px-3.5 py-1.5 text-xs font-extrabold text-[#FAF8F5] shadow-sm hover:bg-brand hover:text-brand-contrast transition">
                        Activar plan →
                    </a>
                    <button type="button" @click="dismissSubBanner()" aria-label="Cerrar aviso"
                            class="rounded-lg p-1.5 opacity-60 hover:opacity-100 hover:bg-black/5 transition">✕</button>
                </div>
            </div>

            <!-- Banner breve y cerrable: Renovación (1 día antes o 3 días de gracia) -->
            <div x-show="!booting && isAdmin && !subBannerDismissed && settings.subscription_info?.renewal_expiring_soon && !settings.subscription_info?.trial_expiring_soon" x-transition
                 class="mb-4 flex flex-wrap items-center justify-between gap-2.5 rounded-2xl border px-4 py-3 text-xs sm:text-sm shadow-xs"
                 :class="settings.subscription_info?.is_expired ? 'border-rose-300 bg-rose-50 text-rose-950' : 'border-amber-300 bg-amber-50 text-amber-950'">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    <svg class="h-4 w-4 shrink-0" :class="settings.subscription_info?.is_expired ? 'text-rose-600' : 'text-amber-600'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z"/></svg>
                    <p class="font-semibold leading-snug">
                        <span x-show="settings.subscription_info?.in_grace_period">
                            Tu periodo venció ·
                            <span x-text="settings.subscription_info?.grace_days_left <= 0 ? '¡Aún puedes renovar hoy sin pausas!' : (settings.subscription_info?.grace_days_left === 1 ? 'Te queda 1 día de cortesía para renovar.' : ('Te quedan ' + settings.subscription_info?.grace_days_left + ' días de cortesía para renovar.'))"></span>
                        </span>
                        <span x-show="!settings.subscription_info?.in_grace_period">
                            <span x-text="settings.subscription_info?.days_left <= 0 ? 'Tu plan vence hoy.' : 'Tu plan vence mañana.'"></span>
                            Renueva en 1 clic para seguir sin pausas.
                        </span>
                    </p>
                </div>
                <div class="flex items-center gap-1.5 shrink-0">
                    <a :href="settings.subscription_info?.renew_url || 'https://mistudio.style/?renew=1'"
                       class="rounded-xl bg-[#1E1E1E] px-3.5 py-1.5 text-xs font-extrabold text-[#FAF8F5] shadow-sm hover:bg-brand hover:text-brand-contrast transition">
                        Renovar ahora →
                    </a>
                    <button type="button" @click="dismissSubBanner()" aria-label="Cerrar aviso"
                            class="rounded-lg p-1.5 opacity-60 hover:opacity-100 hover:bg-black/5 transition">✕</button>
                </div>
            </div>

            <!-- Banner de permisos de notificaciones y llamadas en el dispositivo -->
            <div x-show="!booting && !permBannerDismissed && !firstLaunchPermsModal && callNotifPermission === 'default'" x-transition
                 class="mb-4 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-brand/35 bg-soft/60 px-4 py-3 text-xs sm:text-sm text-slate-800 shadow-xs">
                <div class="flex items-center gap-2.5">
                    <svg class="h-5 w-5 shrink-0 text-brand-ink" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
                    <span>Activa los permisos de <strong>notificaciones y micrófono</strong> para recibir alertas de mensajes y llamadas en este dispositivo.</span>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="requestDevicePermissions()"
                            class="rounded-xl bg-brand px-3.5 py-1.5 text-xs font-extrabold text-brand-contrast hover:bg-brand-hover transition">Activar permisos</button>
                    <button type="button" @click="dismissPermBanner()"
                            class="rounded-xl border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-white transition">Ahora no</button>
                </div>
            </div>

            <div x-show="booting" class="grid gap-4 sm:grid-cols-4">
                <template x-for="i in 4" :key="i"><div class="h-24 animate-pulse rounded-2xl bg-slate-200/60"></div></template>
            </div>

            <!-- ======================================================== AGENDA -->
            <section x-show="!booting && section === 'agenda'">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Agenda</h1>
                        <p class="text-slate-500" x-text="Fmt.dateLong(agenda.date) + (agenda.date === Fmt.today() ? ' · Hoy' : '')"></p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="btn-light" @click="openCalendarExport()">
                            <svg class="h-4 w-4 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg>
                            <span>Compartir calendario</span>
                        </button>
                        <button type="button" class="btn-primary" @click="openAppointment()">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                            Nueva cita
                        </button>
                    </div>
                </div>

                <!-- Filtros + Mini Calendario personalizado -->
                <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                    <div class="flex items-center gap-2">
                        <div class="relative flex-1 sm:flex-none" @click.outside="calendar.open = false" @keydown.escape.window="calendar.open = false">
                            <div class="flex items-center justify-between rounded-xl bg-white ring-1 ring-slate-200 shadow-xs">
                                <button type="button" class="rounded-l-xl px-3 py-2 text-slate-500 hover:bg-soft/70 hover:text-slate-900 transition" @click="shiftDate(-1)" aria-label="Día anterior">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                                </button>
                                <button type="button" @click="toggleCalendar()"
                                        class="inline-flex flex-1 sm:flex-none items-center justify-center gap-2 px-3 py-2 text-sm font-semibold text-slate-900 hover:bg-soft/60 transition"
                                        :aria-expanded="calendar.open">
                                    <svg class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z"/></svg>
                                    <span x-text="Fmt.dateShort(agenda.date)"></span>
                                    <svg class="h-3.5 w-3.5 text-slate-400 transition-transform duration-150" :class="calendar.open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <button type="button" class="rounded-r-xl px-3 py-2 text-slate-500 hover:bg-soft/70 hover:text-slate-900 transition" @click="shiftDate(1)" aria-label="Día siguiente">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                                </button>
                            </div>

                            <!-- Popover Mini Calendario Editorial -->
                            <div x-show="calendar.open" x-transition.origin.top.left
                                 class="card absolute left-0 top-full z-30 mt-2 w-[min(312px,calc(100vw-2rem))] overflow-hidden shadow-2xl">
                            <!-- Cabecera mes y año -->
                            <div class="flex items-center justify-between border-b border-slate-100 bg-slate-50 px-3.5 py-3">
                                <button type="button" @click="shiftCalendarMonth(-1)"
                                        class="grid h-8 w-8 place-items-center rounded-xl text-slate-600 hover:bg-soft hover:text-slate-900 transition"
                                        aria-label="Mes anterior">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                                </button>
                                <div class="text-center">
                                    <p class="text-sm font-extrabold tracking-tight text-slate-900" x-text="calendarMonthLabel"></p>
                                    <p class="text-[10px] font-semibold uppercase tracking-widest text-brand">Selecciona un día</p>
                                </div>
                                <button type="button" @click="shiftCalendarMonth(1)"
                                        class="grid h-8 w-8 place-items-center rounded-xl text-slate-600 hover:bg-soft hover:text-slate-900 transition"
                                        aria-label="Mes siguiente">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                                </button>
                            </div>

                            <!-- Días de la semana -->
                            <div class="grid grid-cols-7 gap-1 px-3 pt-3 pb-1 text-center text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                <span>Lu</span><span>Ma</span><span>Mi</span><span>Ju</span><span>Vi</span><span>Sá</span><span>Do</span>
                            </div>

                            <!-- Grilla de días -->
                            <div class="grid grid-cols-7 gap-1 px-3 pb-3">
                                <template x-for="cell in calendarCells" :key="cell.iso">
                                    <button type="button" @click="pickAgendaDate(cell.iso)"
                                            class="group relative flex h-10 flex-col items-center justify-center rounded-xl text-xs transition"
                                            :class="cell.isSelected
                                                ? 'bg-brand text-brand-contrast font-extrabold shadow-sm'
                                                : (cell.isToday
                                                    ? 'bg-soft text-soft-contrast font-bold ring-1 ring-brand/60'
                                                    : (cell.inMonth
                                                        ? 'font-semibold text-slate-800 hover:bg-soft/80 hover:text-slate-900'
                                                        : 'font-normal text-slate-400/60 hover:bg-slate-100'))">
                                        <span x-text="cell.day" class="leading-none"></span>
                                        <!-- Indicadores de citas del día -->
                                        <span class="mt-1 flex h-1.5 items-center justify-center gap-0.5">
                                            <span x-show="cell.hasConfirmed" class="h-1.5 w-1.5 rounded-full"
                                                  :class="cell.isSelected ? 'bg-[#1E1E1E]/80' : 'bg-emerald-500'"></span>
                                            <span x-show="cell.hasPending" class="h-1.5 w-1.5 rounded-full"
                                                  :class="cell.isSelected ? 'bg-[#1E1E1E]/50' : 'bg-amber-400'"></span>
                                        </span>
                                    </button>
                                </template>
                            </div>

                            <!-- Pie del mini calendario: accesos rápidos y leyenda -->
                            <div class="flex items-center justify-between gap-2 border-t border-slate-100 bg-slate-50 px-3.5 py-2.5 text-[11px]">
                                <div class="flex items-center gap-2.5 text-slate-500">
                                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-emerald-500"></span>Citas</span>
                                    <span class="inline-flex items-center gap-1"><span class="h-2 w-2 rounded-full bg-amber-400"></span>Pendientes</span>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button type="button" @click="pickAgendaDate(Fmt.today())"
                                            class="rounded-lg bg-soft px-2.5 py-1 font-bold text-soft-contrast hover:opacity-85 transition">Hoy</button>
                                    <button type="button" @click="pickAgendaDate(Fmt.addDays(Fmt.today(), 1))"
                                            class="rounded-lg px-2 py-1 font-semibold text-slate-600 hover:bg-slate-200/60 transition">Mañana</button>
                                </div>
                            </div>
                        </div>
                        </div>
                        <button type="button" class="btn-light shrink-0 py-2" @click="goToday()">Hoy</button>
                    </div>

                    <div class="grid grid-cols-2 gap-2 sm:flex sm:items-center">
                    <!-- Dropdown personalizado: Equipo -->
                    <div class="relative min-w-0 sm:min-w-[175px]" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" class="dropdown-trigger bg-white">
                            <span class="truncate" x-text="selectedAgendaStaffLabel"></span>
                            <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                        </button>
                        <div x-show="open" x-transition.origin.top class="dropdown-panel min-w-[200px]">
                            <div class="max-h-60 overflow-y-auto p-1.5 space-y-0.5">
                                <button type="button" @click="agenda.staffId = ''; calendar.loadedKey = ''; loadAgenda(); open = false"
                                        class="dropdown-item"
                                        :class="!agenda.staffId ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                    <span>Todo el equipo</span>
                                    <svg x-show="!agenda.staffId" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </button>
                                <template x-for="m in staff" :key="m.id">
                                    <button type="button" @click="agenda.staffId = String(m.id); calendar.loadedKey = ''; loadAgenda(); open = false"
                                            class="dropdown-item"
                                            :class="String(agenda.staffId) === String(m.id) ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                        <span class="truncate" x-text="m.name + (m.is_active ? '' : ' (inactivo)')"></span>
                                        <svg x-show="String(agenda.staffId) === String(m.id)" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Dropdown personalizado: Estado -->
                    <div class="relative min-w-0 sm:min-w-[175px]" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" class="dropdown-trigger bg-white">
                            <span class="inline-flex items-center gap-2 truncate">
                                <span x-show="agenda.status && STATUS[agenda.status]" class="h-2 w-2 rounded-full shrink-0" :class="STATUS[agenda.status]?.dot"></span>
                                <span class="truncate" x-text="agenda.status ? STATUS[agenda.status]?.label : 'Todos los estados'"></span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                        </button>
                        <div x-show="open" x-transition.origin.top class="dropdown-panel left-auto right-0 sm:left-0 sm:right-auto min-w-[200px]">
                            <div class="p-1.5 space-y-0.5">
                                <button type="button" @click="agenda.status = ''; loadAgenda(); open = false"
                                        class="dropdown-item"
                                        :class="!agenda.status ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                    <span>Todos los estados</span>
                                    <svg x-show="!agenda.status" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </button>
                                <template x-for="(s, key) in STATUS" :key="key">
                                    <button type="button" @click="agenda.status = key; loadAgenda(); open = false"
                                            class="dropdown-item"
                                            :class="agenda.status === key ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                        <span class="inline-flex items-center gap-2">
                                            <span class="h-2 w-2 rounded-full shrink-0" :class="s.dot"></span>
                                            <span x-text="s.label"></span>
                                        </span>
                                        <svg x-show="agenda.status === key" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                    </div>
                </div>

                <!-- KPIs -->
                <div class="mt-5 grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-4">
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Citas del día</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-slate-900" x-text="agenda.summary.active ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400"><span x-text="agenda.summary.cancelled ?? 0"></span> canceladas · <span x-text="agenda.summary.no_show ?? 0"></span> sin asistir</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Ingresos estimados</p>
                        <p class="mt-1 truncate text-2xl sm:text-3xl font-extrabold text-slate-900" x-text="Fmt.money(agenda.summary.estimated_revenue)"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400"><span x-text="Fmt.money(agenda.summary.completed_revenue)"></span> ya cobrados</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Pendientes</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-amber-600" x-text="agenda.summary.pending ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400">por confirmar</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Completadas</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-emerald-600" x-text="agenda.summary.completed ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400">
                            <span x-text="agenda.summary.confirmed ?? 0"></span> confirmadas
                            <span x-show="(agenda.summary.in_progress ?? 0) > 0"> · <strong class="text-brand" x-text="agenda.summary.in_progress"></strong> en proceso</span>
                        </p>
                    </div>
                </div>

                <!-- Línea de tiempo -->
                <div class="mt-6 space-y-3">
                    <div x-show="agenda.loading" class="space-y-3">
                        <template x-for="i in 3" :key="i"><div class="h-28 animate-pulse rounded-2xl bg-slate-200/60"></div></template>
                    </div>

                    <template x-for="a in agenda.items" :key="a.id">
                        <article x-show="!agenda.loading" class="card flex flex-col gap-3 p-4 transition hover:shadow-md sm:flex-row sm:gap-4" :class="['cancelled', 'no_show'].includes(a.status) && 'opacity-60'">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-2 sm:w-14 sm:shrink-0 sm:flex-col sm:justify-start sm:border-b-0 sm:pb-0 sm:text-center">
                                <div class="flex items-baseline gap-2 sm:block">
                                    <p class="text-lg font-extrabold text-slate-900" x-text="a.start_time"></p>
                                    <p class="text-xs text-slate-400" x-text="a.end_time"></p>
                                </div>
                                <span class="h-2.5 w-2.5 rounded-full sm:mx-auto sm:mt-2 sm:block sm:h-2 sm:w-2" :class="STATUS[a.status].dot"></span>
                            </div>
                            <div class="hidden w-px shrink-0 bg-slate-100 sm:block"></div>
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center gap-2.5">
                                    <div x-data="{ broken: false }" class="grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-full bg-soft text-xs font-extrabold text-soft-contrast ring-1 ring-black/5">
                                        <img x-show="a.client_avatar_url && !broken" :src="a.client_avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                        <span x-show="!a.client_avatar_url || broken" x-text="Fmt.initials(a.client_name)"></span>
                                    </div>
                                    <div class="min-w-0 flex flex-wrap items-center gap-1.5">
                                        <p class="truncate font-semibold text-slate-900" x-text="a.client_name"></p>
                                        <span class="badge" :class="STATUS[a.status].cls" x-text="STATUS[a.status].label"></span>
                                        <span x-show="a.client_no_show_count > 0" class="badge bg-rose-50 text-rose-600" x-text="a.client_no_show_count + ' inasistencia(s)'"></span>
                                    </div>
                                </div>
                                <p class="mt-0.5 text-sm text-slate-600 flex flex-wrap items-center gap-1.5">
                                    <span x-show="a.has_active_membership || a.payment_method === 'membership'" class="badge bg-violet-100 text-violet-800">Membresía activa</span>
                                    <span x-show="a.is_retouch" class="badge bg-amber-100 text-amber-800">Retoque</span>
                                    <span x-show="a.payment_method === 'cash_on_site'" class="badge bg-amber-100 text-amber-800">Efectivo al llegar</span>
                                    <span x-show="a.payment_method === 'transfer_on_site'" class="badge bg-sky-100 text-sky-800">Transferencia al llegar</span>
                                    <span x-show="a.payment_status === 'paid' && a.payment_method === 'transfer'" class="badge bg-emerald-100 text-emerald-700">Transferencia</span>
                                    <span x-show="a.payment_status === 'paid' && a.payment_method === 'external'" class="badge bg-emerald-100 text-emerald-700">Pago externo</span>
                                    <span x-show="a.is_retouch && a.payment_status === 'paid' && !a.payment_method" class="badge bg-emerald-100 text-emerald-700">Pagado</span>
                                    <span x-show="a.is_retouch && a.payment_status !== 'paid'" class="badge bg-rose-100 text-rose-700">Por pagar</span>
                                    <span class="font-medium" x-text="a.service_name"></span> ·
                                    <span x-text="a.staff_name"></span> ·
                                    <span x-text="a.payment_method === 'membership' ? 'Cubierta por membresía' : Fmt.money(a.total_price)"></span>
                                </p>
                                <p x-show="a.client_technical_notes" class="mt-2 inline-flex max-w-full items-start gap-1.5 rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs text-slate-600">
                                    <svg class="mt-px h-3.5 w-3.5 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5.586a1 1 0 0 1 .707.293l5.414 5.414a1 1 0 0 1 .293.707V19a2 2 0 0 1-2 2Z"/></svg>
                                    <span class="line-clamp-2" x-text="a.client_technical_notes"></span>
                                </p>
                                <p x-show="a.client_notes" class="mt-1 text-xs italic text-slate-500" x-text="'“' + a.client_notes + '”'"></p>

                                <div class="mt-3 flex flex-wrap items-center gap-1.5">
                                    <template x-for="to in availableActions(a)" :key="to">
                                        <button type="button" class="btn-xs" :class="ACTION[to].cls" @click="changeStatus(a, to)" x-text="ACTION[to].label"></button>
                                    </template>
                                    <a x-show="['pending', 'confirmed', 'in_progress'].includes(a.status)"
                                       :href="Fmt.wa(a.client_phone, whatsappReminder(a))" target="_blank" rel="noopener"
                                       class="btn-xs ring-emerald-200 text-emerald-700 hover:bg-emerald-50">WhatsApp</a>
                                    <span x-show="a.status === 'completed'" class="inline-flex items-center gap-1 text-xs font-medium text-slate-400">
                                        <svg class="h-3.5 w-3.5 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        Servicio finalizado
                                    </span>
                                </div>
                            </div>
                        </article>
                    </template>

                    <div x-show="!agenda.loading && !agenda.items.length" class="card p-10 text-center">
                        <p class="font-semibold text-slate-700">No hay citas para este día</p>
                        <p class="mt-1 text-sm text-slate-500">Comparte el enlace de tu portal o agenda una cita manual.</p>
                        <button type="button" class="btn-primary mt-4" @click="openAppointment()">Nueva cita</button>
                    </div>
                </div>
            </section>

            <!-- ======================================================== SERVICIOS -->
            <section x-show="!booting && section === 'services'">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Servicios</h1>
                        <p class="text-slate-500">Organiza tus categorías, precios, duración y tiempo de limpieza entre citas.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" class="btn-light" @click="openCategoryModal(false)">+ Nueva categoría</button>
                        <button type="button" class="btn-primary" @click="openService()">+ Nuevo servicio</button>
                    </div>
                </div>

                <!-- Chips de categorías existentes (filtro rápido y administración) -->
                <div x-show="serviceCategories.length" class="mt-4 flex flex-wrap items-center gap-2">
                    <button type="button" @click="activeServiceCategory = 'ALL'"
                            class="rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                            :class="activeServiceCategory === 'ALL' ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-soft'">
                        Todas (<span x-text="services.length"></span>)
                    </button>
                    <template x-for="cat in serviceCategories" :key="cat.id">
                        <div class="inline-flex items-center rounded-full text-xs font-semibold transition"
                             :class="activeServiceCategory === cat.name ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-white text-slate-700 ring-1 ring-slate-200 hover:bg-soft'">
                            <button type="button" @click="activeServiceCategory = cat.name" class="py-1.5 pl-3.5 pr-2.5">
                                <span x-text="cat.name"></span>
                                <span class="ml-1 opacity-70" x-text="'(' + cat.services_count + ')'"></span>
                            </button>
                            <button type="button" x-show="cat.services_count === 0" @click.stop="deleteCategory(cat)"
                                    class="mr-1.5 grid h-5 w-5 place-items-center rounded-full opacity-70 hover:bg-rose-100 hover:text-rose-700 hover:opacity-100 transition"
                                    title="Eliminar categoría sin servicios" aria-label="Eliminar categoría">
                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </template>
                </div>

                <div class="card mt-4 overflow-hidden">
                    <!-- Vista escritorio: tabla completa -->
                    <div class="hidden md:block overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-100 text-sm">
                            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-4 py-3">Servicio</th>
                                    <th class="px-4 py-3">Categoría</th>
                                    <th class="px-4 py-3 text-right">Precio</th>
                                    <th class="px-4 py-3 text-right">Duración</th>
                                    <th class="px-4 py-3 text-right">Limpieza</th>
                                    <th class="px-4 py-3 text-center">Activo</th>
                                    <th class="px-4 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                <template x-for="s in filteredServices" :key="s.id">
                                    <tr class="hover:bg-slate-50/60" :class="!s.is_active && 'text-slate-400'">
                                        <td class="px-4 py-3">
                                            <p class="font-semibold" :class="s.is_active ? 'text-slate-900' : 'text-slate-400'" x-text="s.name"></p>
                                            <p class="line-clamp-1 max-w-xs text-xs text-slate-400" x-text="s.description"></p>
                                        </td>
                                        <td class="px-4 py-3" x-text="s.category"></td>
                                        <td class="px-4 py-3 text-right font-semibold">
                                            <span x-text="Fmt.money(s.price)"></span>
                                            <span x-show="settings.enable_retouch && s.retouch_price !== null && s.retouch_price !== undefined" class="block text-[11px] font-medium text-amber-700" x-text="'Retoque: ' + Fmt.money(s.retouch_price)"></span>
                                        </td>
                                        <td class="px-4 py-3 text-right" x-text="Fmt.duration(s.duration_minutes)"></td>
                                        <td class="px-4 py-3 text-right" x-text="s.buffer_minutes + ' min'"></td>
                                        <td class="px-4 py-3 text-center">
                                            <button type="button" @click="toggleService(s)" class="relative inline-flex h-6 w-11 items-center rounded-full transition" :class="s.is_active ? 'bg-brand' : 'bg-slate-200'" :aria-label="s.is_active ? 'Desactivar' : 'Activar'">
                                                <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="s.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                            </button>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3 text-right">
                                            <button type="button" class="btn-xs ring-slate-200 text-slate-600 hover:bg-slate-50" @click="openService(s)">Editar</button>
                                            <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deleteService(s)">Eliminar</button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <!-- Vista móvil: tarjetas adaptadas sin scroll horizontal -->
                    <div x-show="filteredServices.length" class="divide-y divide-slate-100 md:hidden">
                        <template x-for="s in filteredServices" :key="'mob-' + s.id">
                            <div class="p-4 space-y-2.5" :class="!s.is_active && 'opacity-65'">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <span class="badge bg-soft text-soft-contrast text-[10px] uppercase tracking-wide" x-text="s.category"></span>
                                        <p class="mt-1 font-bold text-slate-900 leading-snug" x-text="s.name"></p>
                                        <p x-show="s.description" class="mt-0.5 line-clamp-2 text-xs text-slate-500" x-text="s.description"></p>
                                    </div>
                                    <div class="shrink-0 text-right">
                                        <p class="text-base font-extrabold text-brand" x-text="Fmt.money(s.price)"></p>
                                        <p x-show="settings.enable_retouch && s.retouch_price !== null && s.retouch_price !== undefined" class="text-[11px] font-semibold text-amber-700" x-text="'Retoque: ' + Fmt.money(s.retouch_price)"></p>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
                                    <span>Duración: <strong class="text-slate-700" x-text="Fmt.duration(s.duration_minutes)"></strong></span>
                                    <span>Limpieza: <strong class="text-slate-700" x-text="s.buffer_minutes + ' min'"></strong></span>
                                </div>
                                <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2.5">
                                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-600">
                                        <button type="button" @click="toggleService(s)" class="relative inline-flex h-6 w-11 items-center rounded-full transition" :class="s.is_active ? 'bg-brand' : 'bg-slate-200'" :aria-label="s.is_active ? 'Desactivar' : 'Activar'">
                                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="s.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                        </button>
                                        <span x-text="s.is_active ? 'Activo' : 'Oculto'"></span>
                                    </label>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="btn-xs ring-slate-200 text-slate-600 hover:bg-slate-50" @click="openService(s)">Editar</button>
                                        <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deleteService(s)">Eliminar</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <p x-show="!filteredServices.length" class="p-10 text-center text-sm text-slate-500"
                       x-text="services.length ? 'No hay servicios en esta categoría todavía.' : 'Aún no tienes servicios. Crea el primero.'"></p>
                </div>
            </section>

            <!-- ======================================================== EQUIPO -->
            <section x-show="!booting && section === 'staff'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900" x-text="staffLabelPlural"></h1>
                        <p class="text-slate-500">Tu equipo y su horario semanal.</p>
                    </div>
                    <button type="button" class="btn-primary w-full sm:w-auto" @click="openStaff()">+ Agregar <span class="lowercase" x-text="staffLabel"></span></button>
                </div>

                <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                    <template x-for="m in staff" :key="m.id">
                        <div class="card p-5" :class="!m.is_active && 'opacity-60'">
                            <div class="flex items-center gap-4">
                                <img x-show="m.avatar_url" :src="m.avatar_url" alt="" class="h-14 w-14 rounded-full object-cover">
                                <div x-show="!m.avatar_url" class="grid h-14 w-14 place-items-center rounded-full bg-soft text-lg font-bold text-soft-contrast" x-text="Fmt.initials(m.name)"></div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate font-bold text-slate-900" x-text="m.name"></p>
                                    <ul x-show="Fmt.list(m.specialty).length" class="mt-1 space-y-0.5 text-xs text-slate-500">
                                        <template x-for="(spec, idx) in Fmt.list(m.specialty)" :key="idx">
                                            <li class="flex items-start gap-1.5">
                                                <span class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-slate-400"></span>
                                                <span x-text="spec"></span>
                                            </li>
                                        </template>
                                    </ul>
                                    <p x-show="!Fmt.list(m.specialty).length" class="truncate text-sm text-slate-500" x-text="staffLabel"></p>
                                    <div class="mt-1.5 flex flex-wrap gap-1.5">
                                        <span class="badge" :class="m.is_active ? 'bg-emerald-50 text-emerald-700' : 'bg-slate-100 text-slate-500'" x-text="m.is_active ? 'Activo' : 'Inactivo'"></span>
                                        <span class="badge" :class="m.use_business_schedule ? 'bg-sky-50 text-sky-700' : 'bg-violet-50 text-violet-700'" x-text="m.use_business_schedule ? 'Horario completo' : 'Personalizado'"></span>
                                        <span x-show="m.auth_user_id" class="badge"
                                              :class="m.auth_active ? 'bg-soft text-soft-contrast' : 'bg-amber-100 text-amber-800'"
                                              x-text="m.auth_active ? 'Acceso ID activo' : 'Acceso suspendido'"></span>
                                    </div>
                                    <p x-show="m.auth_email" class="mt-1 truncate text-[11px] font-mono text-slate-400" x-text="m.auth_email"></p>
                                </div>
                            </div>
                            <dl class="mt-4 space-y-1.5 text-sm">
                                <div class="flex justify-between"><dt class="text-slate-500">Comisión</dt><dd class="font-semibold" x-text="m.commission_rate + '%'"></dd></div>
                                <div class="flex justify-between gap-3"><dt class="shrink-0 text-slate-500">Días</dt><dd class="truncate text-right font-medium" x-text="scheduleSummary(m)"></dd></div>
                            </dl>
                            <div x-show="Socials.from(m).length" class="mt-3 flex flex-wrap items-center gap-1.5">
                                <template x-for="social in Socials.from(m)" :key="social.id">
                                    <a :href="social.url" target="_blank" rel="noopener" :title="social.label" :aria-label="social.label"
                                       class="grid h-8 w-8 place-items-center rounded-full transition" :class="social.cls" x-html="social.icon"></a>
                                </template>
                            </div>
                            <div class="mt-4 flex flex-wrap gap-2">
                                <button type="button" class="btn-light flex-1 py-2" @click="openSchedule(m)">Horario</button>
                                <button type="button" class="btn-light py-2" @click="openStaff(m)">Editar</button>
                                <button type="button" class="btn-light py-2 text-rose-600" @click="deleteStaff(m)" aria-label="Eliminar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 7-.867 12.142A2 2 0 0 1 16.138 21H7.862a2 2 0 0 1-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                            <!-- Gestión de cuenta Staff en ID · Access & Identity -->
                            <div class="mt-2.5 border-t border-slate-100 pt-2.5 space-y-2">
                                <button type="button" x-show="!m.auth_user_id" @click="openStaffAccess(m)"
                                        class="btn-xs w-full justify-center py-2 ring-brand/40 text-brand-ink hover:bg-soft">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 0 1 3 3m3 0a6 6 0 0 1-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1 1 21.75 8.25Z"/></svg>
                                    Dar acceso al panel (Staff · ID)
                                </button>
                                <div x-show="m.auth_user_id" class="space-y-2">
                                    <div x-show="Array.isArray(m.auth_permissions) && m.auth_permissions.length" class="flex flex-wrap gap-1">
                                        <template x-for="perm in (m.auth_permissions || [])" :key="'st-perm-' + m.id + '-' + perm">
                                            <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600" x-text="permLabel(perm)"></span>
                                        </template>
                                    </div>
                                    <div class="grid grid-cols-2 gap-1.5">
                                        <button type="button" @click="openEditStaffPermissions(m)"
                                                class="btn-xs justify-center py-2 ring-brand/40 text-brand-ink hover:bg-soft">
                                            Permisos
                                        </button>
                                        <button type="button" @click="toggleStaffAccess(m)"
                                                class="btn-xs justify-center py-2"
                                                :class="m.auth_active ? 'ring-amber-200 text-amber-800 hover:bg-amber-50' : 'ring-emerald-200 text-emerald-700 hover:bg-emerald-50'"
                                                x-text="m.auth_active ? 'Suspender' : 'Reactivar'"></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
                <p x-show="!staff.length" class="card mt-6 p-10 text-center text-sm text-slate-500">Agrega a tu equipo para empezar a recibir reservas.</p>
            </section>

            <!-- ======================================================== CLIENTES -->
            <section x-show="!booting && section === 'clients'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Clientes</h1>
                        <p class="text-sm text-slate-500">Directorio, actividad e historial de tus clientes.</p>
                    </div>
                    <div class="relative w-full sm:w-80">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="m21 21-4.35-4.35M17 11A6 6 0 1 1 5 11a6 6 0 0 1 12 0Z"/></svg>
                        <input type="search" class="input pl-9" placeholder="Buscar por nombre o teléfono" x-model="clients.q" @input="searchClientsDebounced()">
                    </div>
                </div>

                <div class="card mt-5 overflow-hidden">
                    <!-- Esqueleto de carga -->
                    <div x-show="clients.loading && !clients.items.length" class="divide-y divide-slate-100">
                        <template x-for="i in 5" :key="'cl-sk-' + i">
                            <div class="flex items-center gap-3.5 px-4 py-3.5 sm:px-5 animate-pulse">
                                <div class="h-11 w-11 rounded-2xl bg-slate-200/70 shrink-0"></div>
                                <div class="flex-1 space-y-2">
                                    <div class="h-3.5 w-40 rounded bg-slate-200/70"></div>
                                    <div class="h-3 w-28 rounded bg-slate-100"></div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Listado unificado y responsivo (móvil, tablet y escritorio) -->
                    <div x-show="clients.items.length" class="divide-y divide-slate-100">
                        <template x-for="c in clients.items" :key="'cl-row-' + c.id">
                            <div @click="openClient(c)"
                                 class="group flex min-h-[78px] cursor-pointer items-center justify-between gap-2.5 px-3.5 py-3.5 sm:gap-4 sm:px-5 sm:py-4 transition hover:bg-soft/35 active:bg-soft/50">
                                <!-- Izquierda: Avatar + Nombre + Teléfono + Insignias activas compactas -->
                                <div class="flex min-w-0 flex-1 items-center gap-3 sm:gap-3.5">
                                    <div x-data="{ broken: false }"
                                         class="grid h-11 w-11 sm:h-12 sm:w-12 shrink-0 place-items-center overflow-hidden rounded-2xl bg-soft text-sm font-extrabold text-soft-contrast shadow-2xs ring-1 ring-black/5">
                                        <img x-show="c.avatar_url && !broken" :src="c.avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                        <span x-show="!c.avatar_url || broken" x-text="Fmt.initials(c.name)"></span>
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm sm:text-[15px] font-extrabold text-slate-900 leading-snug" x-text="c.name"></p>
                                        <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-500">
                                            <span class="font-medium tabular-nums" x-text="Fmt.phone(c.phone)"></span>
                                            <span x-show="c.last_visit" class="hidden sm:inline text-slate-400" x-text="'· Última visita ' + Fmt.dateShort(c.last_visit)"></span>
                                        </p>
                                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                                            <span class="badge bg-slate-100 text-slate-700 text-[10px] leading-tight"
                                                  x-text="c.appointments_count + (c.appointments_count === 1 ? ' cita' : ' citas')"></span>
                                            <span x-show="c.has_active_membership"
                                                  class="badge bg-violet-100 text-violet-800 text-[10px] leading-tight">Membresía activa</span>
                                            <span x-show="c.loyalty_badge"
                                                  class="badge bg-emerald-100 text-emerald-800 text-[10px] leading-tight"
                                                  x-text="'Lealtad ' + c.loyalty_badge"></span>
                                            <span x-show="c.no_show_count > 0"
                                                  class="badge bg-rose-50 text-rose-600 text-[10px] leading-tight"
                                                  x-text="c.no_show_count + (c.no_show_count === 1 ? ' inasistencia' : ' inasistencias')"></span>
                                        </div>
                                    </div>
                                </div>

                                <!-- Derecha: Acciones rápidas compactas (Retoque opcional · Chat · WhatsApp · Ver detalle >) -->
                                <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
                                    <button type="button" x-show="settings.enable_retouch" @click.stop="openNewRetouch(c)"
                                            class="hidden sm:inline-flex h-9 items-center rounded-xl border border-amber-200 bg-amber-50 px-2.5 text-xs font-bold text-amber-800 hover:bg-amber-100 transition"
                                            :title="'Agendar retoque para ' + c.name">
                                        Retoque
                                    </button>
                                    <button type="button" @click.stop="openClientChat(c)"
                                            class="relative grid h-9 w-9 place-items-center rounded-xl transition"
                                            :class="c.unread_chat_count > 0 ? 'bg-brand text-brand-contrast shadow-sm hover:opacity-95' : 'bg-slate-100 text-slate-600 hover:bg-soft hover:text-brand'"
                                            :title="'Chatear con ' + c.name"
                                            :aria-label="'Chatear con ' + c.name">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                                        <span x-show="c.unread_chat_count > 0"
                                              class="absolute -right-1.5 -top-1.5 grid h-4 min-w-[16px] place-items-center rounded-full bg-[#1E1E1E] px-1 text-[10px] font-extrabold leading-none text-[#FAF8F5] ring-2 ring-white"
                                              x-text="c.unread_chat_count > 99 ? '99+' : c.unread_chat_count"></span>
                                    </button>
                                    <a :href="Fmt.wa(c.phone)" target="_blank" rel="noopener" @click.stop
                                       class="grid h-9 w-9 place-items-center rounded-xl bg-emerald-50 text-emerald-700 hover:bg-emerald-100 transition"
                                       :title="'WhatsApp de ' + c.name"
                                       :aria-label="'Abrir WhatsApp de ' + c.name">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.28a1 1 0 0 1 .948.684l1.498 4.493a1 1 0 0 1-.502 1.21l-2.257 1.13a11.042 11.042 0 0 0 5.516 5.516l1.13-2.257a1 1 0 0 1 1.21-.502l4.493 1.498a1 1 0 0 1 .684.949V19a2 2 0 0 1-2 2h-1C9.716 21 3 14.284 3 6V5Z"/></svg>
                                    </a>
                                    <span class="grid h-8 w-7 place-items-center rounded-lg text-slate-400 group-hover:text-slate-700 transition" aria-hidden="true">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <p x-show="!clients.loading && !clients.items.length" class="p-10 text-center text-sm text-slate-500">No se encontraron clientes.</p>
                    <div class="flex flex-col gap-2.5 border-t border-slate-100 px-4 py-3 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
                        <span><span x-text="clients.meta.total ?? 0"></span> clientes</span>
                        <div class="flex items-center justify-between gap-2 sm:justify-end">
                            <button type="button" class="btn-light py-1.5 px-3 text-xs" :disabled="clients.page <= 1" @click="clientsPage(-1)">Anterior</button>
                            <span class="text-xs font-semibold" x-text="clients.page + ' / ' + (clients.meta.last_page || 1)"></span>
                            <button type="button" class="btn-light py-1.5 px-3 text-xs" :disabled="clients.page >= (clients.meta.last_page || 1)" @click="clientsPage(1)">Siguiente</button>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================================================== MENSAJES (BANDEJA DE CHATS) -->
            <section x-show="!booting && section === 'messages'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Mensajes</h1>
                        <p class="text-sm text-slate-500">Bandeja centralizada de conversaciones con tus clientes en tiempo real.</p>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" @click="loadInbox()" class="btn-light min-h-[42px] px-3 text-xs" title="Actualizar bandeja">
                            <svg class="h-4 w-4" :class="inbox.loading && 'animate-spin'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/></svg>
                            <span class="hidden sm:inline">Actualizar</span>
                        </button>
                        <button type="button" @click="openNewChatPicker()" class="btn-primary min-h-[42px] text-xs sm:text-sm">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                            Nuevo chat
                        </button>
                    </div>
                </div>

                <!-- Barra de búsqueda instantánea y filtros Todos / Sin leer -->
                <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="relative flex-1 sm:max-w-md">
                        <svg class="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z"/></svg>
                        <input type="search"
                               class="input pl-10"
                               x-model="inbox.q"
                               @input="searchInboxDebounced()"
                               placeholder="Buscar por nombre o teléfono del cliente…">
                    </div>

                    <div class="inline-flex rounded-2xl bg-slate-100 p-1 text-xs font-bold self-start sm:self-auto">
                        <button type="button" @click="setInboxFilter('all')"
                                class="rounded-xl px-3.5 py-2 transition"
                                :class="inbox.filter === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Todos
                        </button>
                        <button type="button" @click="setInboxFilter('unread')"
                                class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 transition"
                                :class="inbox.filter === 'unread' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            <span>Sin leer</span>
                            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-extrabold leading-none"
                                  :class="chatUnreadTotal > 0 ? 'bg-brand text-brand-contrast' : 'bg-slate-200 text-slate-600'"
                                  x-text="chatUnreadTotal"></span>
                        </button>
                    </div>
                </div>

                <!-- Lista de conversaciones -->
                <div class="card mt-4 overflow-hidden">
                    <div x-show="inbox.loading && !inbox.items.length" class="divide-y divide-slate-100">
                        <template x-for="i in 4" :key="'inb-sk-' + i">
                            <div class="flex items-center gap-3.5 p-4 animate-pulse">
                                <div class="h-11 w-11 rounded-2xl bg-slate-200/70 shrink-0"></div>
                                <div class="flex-1 space-y-2">
                                    <div class="h-3.5 w-36 rounded bg-slate-200/70"></div>
                                    <div class="h-3 w-64 max-w-full rounded bg-slate-100"></div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="inbox.items.length" class="divide-y divide-slate-100">
                        <template x-for="conv in inbox.items" :key="'conv-' + conv.client_id">
                            <button type="button"
                                    @click="openInboxConversation(conv)"
                                    class="flex w-full items-center gap-3.5 px-4 py-3.5 text-left transition hover:bg-soft/45"
                                    :class="conv.unread_count > 0 ? 'bg-soft/30' : ''">
                                <!-- Avatar / Iniciales con punto indicador de no leído -->
                                <div class="relative shrink-0" x-data="{ broken: false }">
                                    <div class="grid h-11 w-11 place-items-center overflow-hidden rounded-2xl text-sm font-extrabold shadow-xs ring-1 ring-black/5"
                                         :class="conv.unread_count > 0 ? 'bg-brand text-brand-contrast' : 'bg-slate-100 text-slate-700'">
                                        <img x-show="conv.client_avatar_url && !broken" :src="conv.client_avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                        <span x-show="!conv.client_avatar_url || broken" x-text="Fmt.initials(conv.client_name)"></span>
                                    </div>
                                    <span x-show="conv.unread_count > 0"
                                          class="absolute -right-0.5 -top-0.5 h-3 w-3 rounded-full bg-emerald-500 ring-2 ring-white"></span>
                                </div>

                                <!-- Nombre + Vista previa truncada del último mensaje -->
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <p class="truncate text-sm"
                                           :class="conv.unread_count > 0 ? 'font-extrabold text-slate-900' : 'font-semibold text-slate-800'"
                                           x-text="conv.client_name"></p>
                                        <span class="shrink-0 text-[11px]"
                                              :class="conv.unread_count > 0 ? 'font-bold text-brand-ink' : 'text-slate-400'"
                                              x-text="formatChatTime(conv.last_message_at)"></span>
                                    </div>
                                    <div class="mt-0.5 flex items-center justify-between gap-2">
                                        <p class="truncate text-xs"
                                           :class="conv.unread_count > 0 ? 'font-bold text-slate-800' : 'text-slate-500'">
                                            <span x-show="conv.last_sender_type === 'admin'" class="font-semibold text-slate-400">Tú: </span>
                                            <span x-text="conv.last_message"></span>
                                        </p>
                                        <span x-show="conv.unread_count > 0"
                                              class="grid h-5 min-w-[20px] shrink-0 place-items-center rounded-full bg-brand px-1.5 text-[10px] font-extrabold leading-none text-brand-contrast shadow-xs"
                                              x-text="conv.unread_count > 99 ? '99+' : conv.unread_count"></span>
                                    </div>
                                </div>
                            </button>
                        </template>
                    </div>

                    <!-- Estados vacíos -->
                    <div x-show="!inbox.loading && !inbox.items.length" class="p-10 text-center space-y-3">
                        <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-soft text-brand">
                            <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                        </div>
                        <div>
                            <p class="text-sm font-bold text-slate-800"
                               x-text="inbox.filter === 'unread' ? '¡Todo al día! No tienes mensajes sin leer.' : (inbox.q ? 'No se encontraron conversaciones.' : 'Aún no hay conversaciones recientes.')"></p>
                            <p class="mt-0.5 text-xs text-slate-500">
                                <span x-show="inbox.filter === 'unread'">Cambia a "Todos" para revisar tus conversaciones anteriores.</span>
                                <span x-show="inbox.filter !== 'unread'">Inicia un chat directo con cualquier cliente de tu estudio.</span>
                            </p>
                        </div>
                        <button type="button" x-show="inbox.filter !== 'unread'" @click="openNewChatPicker()" class="btn-primary text-xs">
                            + Nuevo chat
                        </button>
                    </div>
                </div>
            </section>

            <!-- ======================================================== GALERÍA DE TRABAJOS -->
            <section x-show="!booting && section === 'gallery'">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Galería de trabajos</h1>
                        <p class="text-slate-500">Estas fotos se muestran en el carrusel de tu portal público para mostrar la calidad de tu trabajo.</p>
                    </div>
                </div>

                <!-- Formulario de subida con vista previa y botón Guardar -->
                <form class="mt-6 rounded-2xl border border-dashed border-slate-300 bg-white p-6 shadow-sm space-y-4" @submit.prevent="submitGalleryPhoto()">
                    <div class="flex flex-col gap-5 sm:flex-row sm:items-start">
                        <div class="flex items-center gap-4">
                            <div class="grid h-24 w-28 shrink-0 place-items-center overflow-hidden rounded-2xl border border-slate-200 bg-slate-50">
                                <img x-show="gallery.preview" :src="gallery.preview" alt="Vista previa" class="h-full w-full object-cover">
                                <span x-show="!gallery.preview" class="px-2 text-center text-xs text-slate-400">Sin foto</span>
                            </div>
                            <div class="space-y-1.5">
                                <label class="btn-light cursor-pointer py-2">
                                    <input type="file" accept="image/*" class="sr-only" @change="onGalleryFileChange($event)" :disabled="gallery.uploading">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-8-4-4m0 0L8 8m4-4v12"/></svg>
                                    <span x-text="gallery.file ? 'Cambiar foto' : 'Elegir foto'"></span>
                                </label>
                                <button type="button" x-show="gallery.file" class="block text-xs font-medium text-rose-600 hover:underline" @click="clearGalleryDraft()">Quitar selección</button>
                                <p class="text-[11px] text-slate-400">JPG, PNG, WEBP, GIF, AVIF… máx. 5 MB.</p>
                            </div>
                        </div>

                        <div class="flex-1 space-y-3">
                            <div>
                                <label class="label mb-1">Título o descripción corta <span class="normal-case text-slate-400">(opcional)</span></label>
                                <input type="text" class="input" x-model="gallery.title" placeholder="Ej. Sesión completa, Diseño especial, Tratamiento..." maxlength="120">
                            </div>
                            <div class="flex flex-wrap justify-end gap-2">
                                <button type="button" x-show="gallery.file || gallery.title" class="btn-light py-2" @click="clearGalleryDraft()">Cancelar</button>
                                <button type="submit" class="btn-primary py-2" :disabled="!gallery.file || gallery.uploading">
                                    <span x-text="gallery.uploading ? 'Guardando…' : 'Guardar foto'"></span>
                                </button>
                            </div>
                        </div>
                    </div>
                </form>

                <!-- Lista / Cuadrícula de fotos con reordenamiento -->
                <div class="mt-6">
                    <div x-show="gallery.loading" class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-4">
                        <template x-for="i in 4" :key="i"><div class="aspect-square animate-pulse rounded-2xl bg-slate-200"></div></template>
                    </div>

                    <div x-show="!gallery.loading && gallery.items.length" class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        <template x-for="(item, idx) in gallery.items" :key="item.id">
                            <div class="group relative overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm transition hover:shadow-md">
                                <div class="aspect-[4/3] w-full overflow-hidden bg-slate-100">
                                    <img :src="item.image_url" :alt="item.title || 'Trabajo'" class="h-full w-full object-cover transition group-hover:scale-105">
                                </div>
                                <div class="p-3">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-bold text-slate-800" x-text="item.title || 'Sin título'"></p>
                                            <p class="text-[11px] text-slate-400">Posición <span x-text="idx + 1"></span> en carrusel</p>
                                        </div>
                                        <button type="button" @click="deleteGalleryPhoto(item)" class="rounded-lg p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600" title="Eliminar foto">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 7-.867 12.142A2 2 0 0 1 16.138 21H7.862a2 2 0 0 1-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v3M4 7h16"/></svg>
                                        </button>
                                    </div>
                                    <div class="mt-2.5 flex items-center justify-between border-t border-slate-100 pt-2 text-xs">
                                        <span class="text-slate-400">Mover:</span>
                                        <div class="flex items-center gap-1">
                                            <button type="button" @click="moveGalleryPhoto(idx, -1)" :disabled="idx === 0" class="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-25" title="Mover antes">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                                            </button>
                                            <button type="button" @click="moveGalleryPhoto(idx, 1)" :disabled="idx === gallery.items.length - 1" class="rounded p-1 text-slate-500 hover:bg-slate-100 disabled:opacity-25" title="Mover después">
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!gallery.loading && !gallery.items.length" class="rounded-2xl bg-white p-12 text-center text-slate-400 shadow-sm ring-1 ring-slate-200">
                        <svg class="mx-auto h-12 w-12 text-slate-300" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"/></svg>
                        <p class="mt-3 font-semibold text-slate-600">Aún no has agregado fotos de tus trabajos</p>
                        <p class="mt-1 text-sm">Sube fotos de tus mejores trabajos, resultados o servicios para que tus clientes las vean en el carrusel de tu portal.</p>
                    </div>
                </div>
            </section>

            <!-- ======================================================== PRODUCTOS -->
            <section x-show="!booting && section === 'products'">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Productos</h1>
                        <p class="text-slate-500">Catálogo de productos en venta visibles en el menú de tu portal público.</p>
                    </div>
                    <button type="button" class="btn-primary" @click="openProduct()">+ Nuevo producto</button>
                </div>

                <div class="mt-6">
                    <div x-show="products.loading" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <template x-for="i in 3" :key="i"><div class="h-64 animate-pulse rounded-2xl bg-slate-200/60"></div></template>
                    </div>

                    <div x-show="!products.loading && products.items.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <template x-for="p in products.items" :key="p.id">
                            <div class="card overflow-hidden flex flex-col" :class="!p.is_active && 'opacity-60'">
                                <div class="aspect-[4/3] w-full overflow-hidden bg-slate-100">
                                    <img x-show="p.image_url" :src="p.image_url" :alt="p.name" class="h-full w-full object-cover">
                                    <div x-show="!p.image_url" class="grid h-full w-full place-items-center text-slate-400">
                                        <svg class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                                    </div>
                                </div>
                                <div class="flex flex-1 flex-col p-4">
                                    <div class="flex items-start justify-between gap-2">
                                        <p class="font-bold text-slate-900" x-text="p.name"></p>
                                        <p class="whitespace-nowrap font-extrabold text-slate-900" x-text="Fmt.money(p.price)"></p>
                                    </div>
                                    <div class="mt-1.5 flex items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[11px] font-bold"
                                              :class="(p.stock_quantity || 0) <= 0 ? 'bg-rose-50 text-rose-700' : ((p.stock_quantity || 0) <= 3 ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700')"
                                              x-text="(p.stock_quantity || 0) <= 0 ? 'Agotado (0)' : ('Disponibles: ' + p.stock_quantity)"></span>
                                    </div>
                                    <p x-show="p.description" class="mt-1.5 line-clamp-2 text-xs text-slate-500" x-text="p.description"></p>
                                    <div class="mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-3 mt-4">
                                        <button type="button" @click="toggleProduct(p)" class="relative inline-flex h-6 w-11 items-center rounded-full transition" :class="p.is_active ? 'bg-brand' : 'bg-slate-200'" :aria-label="p.is_active ? 'Desactivar' : 'Activar'">
                                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="p.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                        </button>
                                        <div class="flex items-center gap-1.5">
                                            <button type="button" class="btn-xs ring-slate-200 text-slate-600 hover:bg-slate-50" @click="openProduct(p)">Editar</button>
                                            <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deleteProduct(p)">Eliminar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!products.loading && !products.items.length" class="card p-12 text-center text-slate-400">
                        <p class="font-semibold text-slate-600">Aún no tienes productos registrados</p>
                        <p class="mt-1 text-sm">Sube foto, nombre, precio y descripción de los productos que vendes en tu local.</p>
                    </div>
                </div>
            </section>

            <!-- ======================================================== PEDIDOS -->
            <section x-show="!booting && section === 'orders'">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Pedidos</h1>
                        <p class="text-slate-500">Pedidos de tienda pagados en línea (recoger en sucursal o entrega a domicilio).</p>
                    </div>
                    <button type="button" class="btn-light" @click="loadOrders()">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                        Actualizar
                    </button>
                </div>

                <!-- KPIs de Pedidos -->
                <div class="mt-5 grid grid-cols-2 gap-2.5 sm:gap-3 lg:grid-cols-4">
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Pedidos activos</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-slate-900" x-text="orders.summary.active ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400"><span x-text="orders.summary.total ?? 0"></span> pedidos totales</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Pendientes</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-amber-600" x-text="orders.summary.pending ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400">por preparar</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Listos para recoger</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-brand" x-text="orders.summary.ready ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400">esperando en sucursal</p>
                    </div>
                    <div class="card p-3.5 sm:p-4">
                        <p class="text-[11px] sm:text-xs font-semibold uppercase tracking-wide text-slate-500">Entregados</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-extrabold text-emerald-600" x-text="orders.summary.delivered ?? 0"></p>
                        <p class="text-[11px] sm:text-xs text-slate-400"><span x-text="Fmt.money(orders.summary.delivered_revenue)"></span> cobrados</p>
                    </div>
                </div>

                <!-- Buscador por folio/cliente + Filtro de estado personalizado -->
                <div class="mt-5 flex flex-col gap-2.5 sm:flex-row sm:items-center">
                    <input type="search" class="input w-full sm:flex-1 sm:max-w-md"
                           x-model="orders.q" @input="searchOrdersDebounced()"
                           placeholder="Buscar por folio (P-000001), cliente o teléfono…">

                    <div class="relative w-full sm:w-auto sm:min-w-[195px]" x-data="{ open: false }" @click.outside="open = false" @keydown.escape.window="open = false">
                        <button type="button" @click="open = !open" class="dropdown-trigger bg-white">
                            <span class="inline-flex items-center gap-2 truncate">
                                <span x-show="orders.status && ORDER_STATUS[orders.status]" class="h-2 w-2 rounded-full shrink-0" :class="ORDER_STATUS[orders.status]?.dot"></span>
                                <span class="truncate" x-text="orders.status ? ORDER_STATUS[orders.status]?.label : 'Todos los estados'"></span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                        </button>
                        <div x-show="open" x-transition.origin.top class="dropdown-panel min-w-[215px]">
                            <div class="p-1.5 space-y-0.5">
                                <button type="button" @click="orders.status = ''; loadOrders(); open = false"
                                        class="dropdown-item"
                                        :class="!orders.status ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                    <span>Todos los estados</span>
                                    <svg x-show="!orders.status" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </button>
                                <template x-for="(s, key) in ORDER_STATUS" :key="key">
                                    <button type="button" @click="orders.status = key; loadOrders(); open = false"
                                            class="dropdown-item"
                                            :class="orders.status === key ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                        <span class="inline-flex items-center gap-2">
                                            <span class="h-2 w-2 rounded-full shrink-0" :class="s.dot"></span>
                                            <span x-text="s.label"></span>
                                        </span>
                                        <svg x-show="orders.status === key" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Lista de pedidos -->
                <div class="mt-6 space-y-3">
                    <div x-show="orders.loading" class="space-y-3">
                        <template x-for="i in 3" :key="i"><div class="h-32 animate-pulse rounded-2xl bg-slate-200/60"></div></template>
                    </div>

                    <template x-for="o in orders.items" :key="o.id">
                        <article x-show="!orders.loading" class="card p-5 transition hover:shadow-md" :class="o.status === 'cancelled' && 'opacity-65'">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-lg bg-soft px-2.5 py-1 font-mono text-sm font-extrabold text-soft-contrast" x-text="o.order_code"></span>
                                        <span class="badge" :class="ORDER_STATUS[o.status]?.cls" x-text="o.status_label || ORDER_STATUS[o.status]?.label"></span>
                                        <span class="badge"
                                              :class="o.pickup_method === 'home_delivery' ? 'bg-sky-50 text-sky-800 ring-1 ring-sky-200' : 'bg-slate-100 text-slate-600'"
                                              x-text="o.pickup_label"></span>
                                        <span class="badge"
                                              :class="o.payment_status === 'paid' ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' : (o.payment_status === 'refunded' ? 'bg-violet-50 text-violet-700 ring-1 ring-violet-200' : (o.payment_method === 'cash' ? 'bg-amber-100/90 text-amber-900 ring-1 ring-amber-300 font-bold' : 'bg-amber-50 text-amber-800 ring-1 ring-amber-200'))"
                                              x-text="o.payment_status === 'paid' ? (o.payment_method === 'cash' ? 'Pagado en efectivo ✓' : 'Pagado en línea ✓') : (o.payment_status === 'refunded' ? 'Reembolsado ↩' : (o.payment_method === 'cash' ? ((o.pickup_method === 'home_delivery' ? 'Efectivo · Cobrar a domicilio · ' : 'Efectivo · Cobrar en sucursal · ') + Fmt.money(o.total_amount)) : 'Pago pendiente'))"></span>
                                    </div>
                                    <p class="mt-2 text-base font-bold text-slate-900">
                                        <span x-text="o.client_name"></span>
                                        <span class="ml-2 text-xs font-medium text-slate-500" x-text="Fmt.phone(o.client_phone)"></span>
                                    </p>
                                    <p class="text-xs text-slate-400">
                                        <span x-text="formatDateTime(o.created_at) + ' · ' + o.payment_label"></span>
                                        <span x-show="o.client_email" x-text="' · ' + o.client_email"></span>
                                    </p>
                                </div>
                                <div class="sm:text-right shrink-0">
                                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Total</p>
                                    <p class="text-2xl font-extrabold text-brand" x-text="Fmt.money(o.total_amount)"></p>
                                </div>
                            </div>

                            <!-- Dirección completa de entrega a domicilio -->
                            <div x-show="o.pickup_method === 'home_delivery' && o.delivery_address"
                                 class="mt-3.5 rounded-2xl border border-sky-200/80 bg-sky-50/55 p-3.5 text-xs text-slate-700 space-y-2">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="inline-flex items-center gap-1.5 font-extrabold text-sky-900">
                                        <svg class="h-4 w-4 text-sky-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17.657 16.657 13.414 20.9a2 2 0 0 1-2.827 0l-4.244-4.243a8 8 0 1 1 11.314 0Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 11a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                        Dirección de entrega a domicilio
                                    </span>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" @click="copyOrderAddress(o)"
                                                class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50 transition">
                                            Copiar dirección
                                        </button>
                                        <a :href="'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(o.delivery_address_text || '')"
                                           target="_blank" rel="noopener"
                                           class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-sky-700 ring-1 ring-sky-200 hover:bg-sky-50 transition">
                                            Abrir mapa ↗
                                        </a>
                                    </div>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1">
                                    <p><strong class="text-slate-900">Calle y número:</strong> <span x-text="(o.delivery_address?.street || '') + ' #' + (o.delivery_address?.ext_number || '') + (o.delivery_address?.int_number ? (' · Int. ' + o.delivery_address.int_number) : '')"></span></p>
                                    <p><strong class="text-slate-900">Tipo:</strong> <span x-text="deliveryPropertyLabel(o.delivery_address?.property_type)"></span></p>
                                    <p><strong class="text-slate-900">Colonia / Fracc.:</strong> <span x-text="o.delivery_address?.neighborhood || '—'"></span></p>
                                    <p><strong class="text-slate-900">Ciudad / Municipio:</strong> <span x-text="(o.delivery_address?.city || '') + (o.delivery_address?.state ? (', ' + o.delivery_address.state) : '') + (o.delivery_address?.postal_code ? (' · C.P. ' + o.delivery_address.postal_code) : '')"></span></p>
                                    <p x-show="o.delivery_address?.cross_streets" class="sm:col-span-2"><strong class="text-slate-900">Entre calles / Referencias:</strong> <span x-text="o.delivery_address?.cross_streets"></span></p>
                                </div>
                            </div>

                            <!-- Artículos del pedido -->
                            <div class="mt-4 divide-y divide-slate-100 rounded-2xl border border-slate-100 bg-slate-50/70 px-4 py-1 text-sm">
                                <template x-for="item in o.items" :key="item.id">
                                    <div class="flex items-center justify-between gap-3 py-2">
                                        <span class="text-slate-700"><strong class="text-slate-900" x-text="item.quantity + ' ×'"></strong> <span x-text="item.product_name"></span></span>
                                        <span class="font-semibold text-slate-900" x-text="Fmt.money(item.line_total)"></span>
                                    </div>
                                </template>
                            </div>

                            <p x-show="o.notes" class="mt-2.5 text-xs italic text-slate-500" x-text="'Nota: “' + o.notes + '”'"></p>

                            <!-- Acciones -->
                            <div class="mt-4 flex flex-wrap items-center gap-1.5">
                                <template x-for="to in (ORDER_TRANSITIONS[o.status] || [])" :key="to">
                                    <button type="button" class="btn-xs" :class="ORDER_ACTION[to].cls" @click="changeOrderStatus(o, to)"
                                            x-text="(to === 'ready' && o.pickup_method === 'home_delivery') ? 'Listo para envío' : ORDER_ACTION[to].label"></button>
                                </template>
                                <a x-show="['pending', 'ready'].includes(o.status)"
                                   :href="Fmt.wa(o.client_phone, orderWhatsappMessage(o))" target="_blank" rel="noopener"
                                   class="btn-xs ring-emerald-200 text-emerald-700 hover:bg-emerald-50">WhatsApp</a>
                                <span x-show="o.status === 'delivered'" class="inline-flex items-center gap-1 text-xs font-medium text-emerald-700">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    Pedido entregado y pagado
                                </span>
                            </div>
                        </article>
                    </template>

                    <div x-show="!orders.loading && !orders.items.length" class="card p-12 text-center text-slate-400">
                        <p class="font-semibold text-slate-600">Aún no hay pedidos registrados</p>
                        <p class="mt-1 text-sm">Cuando tus clientes agreguen productos al carrito y confirmen su pedido para recoger en sucursal, aparecerán aquí con su folio.</p>
                    </div>
                </div>
            </section>

            <!-- ======================================================== PROMOCIONES (3 PESTAÑAS) -->
            <section x-show="!booting && section === 'promotions'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Promociones</h1>
                        <p class="text-slate-500">Gestiona anuncios, tarjetas de lealtad con QR y membresías prepagadas para tus clientes.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" x-show="promoSubTab === 'loyalty'" @click="openQrScanner()"
                                class="btn-light ring-brand/40 text-brand hover:bg-soft text-xs font-bold">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7V5a2 2 0 0 1 2-2h2m10 0h2a2 2 0 0 1 2 2v2m0 10v2a2 2 0 0 1-2 2h-2M7 21H5a2 2 0 0 1-2-2v-2M7 7h3v3H7V7Zm7 0h3v3h-3V7ZM7 14h3v3H7v-3Zm7 3h.01M14 14h3v3"/></svg>
                            Escanear QR
                        </button>
                        <button type="button" x-show="promoSubTab === 'loyalty'" @click="openLoyaltyCard()" class="btn-primary text-xs">
                            + Nueva tarjeta
                        </button>
                        <button type="button" x-show="promoSubTab === 'memberships'" @click="openMembership()" class="btn-primary text-xs">
                            + Nueva membresía
                        </button>
                    </div>
                </div>

                <!-- 3 Sub-pestañas de Promociones -->
                <div class="mt-5 inline-flex flex-wrap gap-1.5 rounded-2xl border border-slate-200 bg-slate-100/80 p-1">
                    <button type="button" @click="switchPromoSubTab('ads')"
                            class="rounded-xl px-4 py-2 text-xs sm:text-sm font-bold transition"
                            :class="promoSubTab === 'ads' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                        Anuncios
                    </button>
                    <button type="button" @click="switchPromoSubTab('loyalty')"
                            class="rounded-xl px-4 py-2 text-xs sm:text-sm font-bold transition"
                            :class="promoSubTab === 'loyalty' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                        Tarjetas de Lealtad
                    </button>
                    <button type="button" @click="switchPromoSubTab('memberships')"
                            class="rounded-xl px-4 py-2 text-xs sm:text-sm font-bold transition"
                            :class="promoSubTab === 'memberships' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                        Membresías
                    </button>
                </div>

                <!-- SUB-TAB 1: ANUNCIOS -->
                <div x-show="promoSubTab === 'ads'">
                <!-- Crear promoción -->
                <div class="card mt-5 p-5">
                    <div class="flex flex-wrap gap-2 border-b border-slate-100 pb-3">
                        <button type="button" @click="promotions.tab = 'upload'; errors = {}"
                                class="rounded-xl px-4 py-2 text-sm font-semibold transition"
                                :class="promotions.tab === 'upload' ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            Subir foto o video
                        </button>
                        <button type="button" @click="promotions.tab = 'link'; errors = {}"
                                class="rounded-xl px-4 py-2 text-sm font-semibold transition"
                                :class="promotions.tab === 'link' ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            Link de YouTube o red social
                        </button>
                    </div>

                    <!-- Tab 1: Subir archivo foto o video (con vista previa y botón Guardar) -->
                    <form x-show="promotions.tab === 'upload'" class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="submitPromotionUpload()">
                        <div class="sm:col-span-2 flex flex-col sm:flex-row items-start gap-4">
                            <div class="grid h-28 w-40 shrink-0 place-items-center overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50">
                                <template x-if="promotions.preview && !promotions.fileIsVideo">
                                    <img :src="promotions.preview" alt="Vista previa" class="h-full w-full object-cover">
                                </template>
                                <template x-if="promotions.preview && promotions.fileIsVideo">
                                    <video :src="promotions.preview" controls class="h-full w-full bg-black object-cover"></video>
                                </template>
                                <span x-show="!promotions.preview" class="px-2 text-center text-xs text-slate-400">Sin archivo</span>
                            </div>
                            <div class="space-y-1.5">
                                <label class="btn-light cursor-pointer py-2">
                                    <input type="file" accept="image/*,video/*" class="sr-only" @change="onPromotionFileChange($event)" :disabled="promotions.uploading">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-8-4-4m0 0L8 8m4-4v12"/></svg>
                                    <span x-text="promotions.file ? 'Cambiar foto o video' : 'Elegir foto o video'"></span>
                                </label>
                                <button type="button" x-show="promotions.file" class="block text-xs font-medium text-rose-600 hover:underline" @click="clearPromotionFile()">Quitar archivo</button>
                                <p class="text-xs text-slate-400">Imágenes (JPG, PNG, WEBP, GIF, máx. 5 MB) o videos (MP4, WEBM, MOV, máx. 25 MB).</p>
                            </div>
                        </div>
                        <div>
                            <label class="label">Título del anuncio <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="promotions.title" maxlength="140" placeholder="Ej. 20% de descuento este mes">
                        </div>
                        <div>
                            <label class="label">Link al hacer clic <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="promotions.link_url" placeholder="https://...">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Descripción corta <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="promotions.description" maxlength="500" placeholder="Detalles o vigencia de la promoción...">
                        </div>
                        <div class="sm:col-span-2 flex justify-end gap-2 pt-1">
                            <button type="button" x-show="promotions.file || promotions.title || promotions.description" class="btn-light" @click="clearPromotionFile(); promotions.title=''; promotions.description=''; promotions.link_url=''">Limpiar</button>
                            <button type="submit" class="btn-primary" :disabled="!promotions.file || promotions.uploading">
                                <span x-text="promotions.uploading ? 'Guardando…' : 'Guardar promoción'"></span>
                            </button>
                        </div>
                    </form>

                    <!-- Tab 2: Link externo (YouTube / redes) -->
                    <form x-show="promotions.tab === 'link'" class="mt-4 grid gap-4 sm:grid-cols-2" @submit.prevent="savePromotionLink()">
                        <div class="sm:col-span-2">
                            <label class="label">Link de YouTube, TikTok, Instagram o Facebook</label>
                            <input type="text" class="input" x-model="promotions.media_url" placeholder="https://www.youtube.com/watch?v=... o link de tu red social" required>
                            <p class="field-error" x-show="errors.media_url" x-text="errors.media_url"></p>
                        </div>
                        <div>
                            <label class="label">Título del anuncio <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="promotions.title" maxlength="140" placeholder="Ej. Mira nuestra nueva promo">
                        </div>
                        <div>
                            <label class="label">Descripción corta <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="promotions.description" maxlength="500" placeholder="Texto breve del anuncio">
                        </div>
                        <div class="sm:col-span-2 flex justify-end">
                            <button type="submit" class="btn-primary" :disabled="promotions.uploading" x-text="promotions.uploading ? 'Publicando…' : 'Publicar anuncio'"></button>
                        </div>
                    </form>
                </div>

                <!-- Lista de promociones -->
                <div class="mt-6">
                    <div x-show="promotions.loading" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <template x-for="i in 3" :key="i"><div class="h-60 animate-pulse rounded-2xl bg-slate-200/60"></div></template>
                    </div>

                    <div x-show="!promotions.loading && promotions.items.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <template x-for="promo in promotions.items" :key="promo.id">
                            <div class="card overflow-hidden flex flex-col" :class="!promo.is_active && 'opacity-60'">
                                <div class="bg-slate-100">
                                    <template x-if="promo.media_type === 'image'">
                                        <img :src="promo.media_url" :alt="promo.title || 'Promoción'" class="aspect-[4/3] w-full object-cover">
                                    </template>
                                    <template x-if="promo.media_type === 'video'">
                                        <video :src="promo.media_url" controls class="aspect-video w-full bg-black"></video>
                                    </template>
                                    <template x-if="promo.media_type === 'link' && videoEmbed(promo.media_url)">
                                        <iframe :src="videoEmbed(promo.media_url).src"
                                                :class="videoEmbed(promo.media_url).vertical ? 'aspect-[9/16] max-h-80 w-full bg-[#121214]' : 'aspect-video w-full bg-[#121214]'"
                                                frameborder="0" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen loading="lazy"></iframe>
                                    </template>
                                    <template x-if="promo.media_type === 'link' && !videoEmbed(promo.media_url)">
                                        <a :href="promo.media_url" target="_blank" rel="noopener" class="flex aspect-video flex-col items-center justify-center gap-2 p-4 text-center hover:bg-slate-200/60">
                                            <svg class="h-8 w-8 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 0 0-5.656 0l-4 4a4 4 0 1 0 5.656 5.656l1.102-1.101m-.758-4.899a4 4 0 0 0 5.656 0l4-4a4 4 0 0 0-5.656-5.656l-1.1 1.1"/></svg>
                                            <span class="max-w-full truncate text-xs font-semibold text-slate-700" x-text="promo.media_url"></span>
                                            <span class="text-[11px] text-slate-400">Abrir enlace externo →</span>
                                        </a>
                                    </template>
                                </div>
                                <div class="flex flex-1 flex-col p-4">
                                    <p class="font-bold text-slate-900" x-text="promo.title || 'Anuncio promocional'"></p>
                                    <p x-show="promo.description" class="mt-1 text-xs text-slate-500" x-text="promo.description"></p>
                                    <div class="mt-auto flex items-center justify-between gap-2 border-t border-slate-100 pt-3 mt-4">
                                        <button type="button" @click="togglePromotion(promo)" class="relative inline-flex h-6 w-11 items-center rounded-full transition" :class="promo.is_active ? 'bg-brand' : 'bg-slate-200'" :aria-label="promo.is_active ? 'Desactivar' : 'Activar'">
                                            <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition" :class="promo.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                        </button>
                                        <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deletePromotion(promo)">Eliminar</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!promotions.loading && !promotions.items.length" class="card p-12 text-center text-slate-400">
                        <p class="font-semibold text-slate-600">Aún no hay promociones publicadas</p>
                        <p class="mt-1 text-sm">Sube una imagen promocional, un video o pega un link de YouTube / redes sociales.</p>
                    </div>
                </div>
                </div><!-- /SUB-TAB 1: ANUNCIOS -->

                <!-- SUB-TAB 2: TARJETAS DE LEALTAD -->
                <div x-show="promoSubTab === 'loyalty'" class="mt-5 space-y-5">
                    <div x-show="loyaltyLoading" class="grid gap-4 sm:grid-cols-2">
                        <div class="h-40 animate-pulse rounded-2xl bg-slate-200/60"></div>
                        <div class="h-40 animate-pulse rounded-2xl bg-slate-200/60"></div>
                    </div>

                    <div x-show="!loyaltyLoading && loyaltyCards.length" class="grid gap-4 sm:grid-cols-2">
                        <template x-for="card in loyaltyCards" :key="card.id">
                            <div class="card p-5 flex flex-col justify-between gap-3" :class="!card.is_active && 'opacity-60'">
                                <div>
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <span class="badge" :class="card.validation_mode === 'auto' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'"
                                                  x-text="card.validation_mode === 'auto' ? 'Sello automático' : 'Sello manual (QR)'"></span>
                                            <h3 class="mt-1.5 text-base font-extrabold text-slate-900" x-text="card.title"></h3>
                                            <p class="text-xs text-slate-500">Servicio: <strong class="text-slate-700" x-text="card.service_name"></strong></p>
                                        </div>
                                        <span class="badge bg-soft text-soft-contrast shrink-0" x-text="card.stamps_required + ' sellos'"></span>
                                    </div>
                                    <p class="mt-2.5 rounded-xl bg-slate-50 px-3 py-2 text-xs text-slate-700">
                                        <strong>Recompensa:</strong> <span x-text="card.reward_description"></span>
                                    </p>
                                    <p class="mt-2 text-[11px] text-slate-500">
                                        Reinicio de tarjeta: <strong x-text="card.max_redemptions ? ('Puede llenarla hasta ' + card.max_redemptions + (card.max_redemptions === 1 ? ' vez' : ' veces')) : 'Puede volver a iniciarla de nuevo (sin límite)'"></strong>
                                    </p>
                                </div>
                                <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                    <button type="button" @click="toggleLoyaltyCard(card)"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition"
                                            :class="card.is_active ? 'bg-brand' : 'bg-slate-200'">
                                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                              :class="card.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                    </button>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="btn-xs ring-slate-200 text-slate-700 hover:bg-slate-50" @click="openLoyaltyCard(card)">Editar</button>
                                        <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deleteLoyaltyCard(card)">Eliminar</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!loyaltyLoading && !loyaltyCards.length" class="card p-10 text-center text-slate-400">
                        <p class="font-semibold text-slate-600">Aún no tienes tarjetas de lealtad</p>
                        <p class="mt-1 text-sm">Crea tu primera tarjeta (ej. «5 cortes y el 6to gratis») para fidelizar a tus clientes.</p>
                        <button type="button" @click="openLoyaltyCard()" class="btn-primary mt-4 text-xs">+ Crear tarjeta de lealtad</button>
                    </div>
                </div>

                <!-- SUB-TAB 3: MEMBRESÍAS -->
                <div x-show="promoSubTab === 'memberships'" class="mt-5 space-y-5">
                    <div x-show="membershipsLoading" class="grid gap-4 sm:grid-cols-2">
                        <div class="h-36 animate-pulse rounded-2xl bg-slate-200/60"></div>
                        <div class="h-36 animate-pulse rounded-2xl bg-slate-200/60"></div>
                    </div>

                    <div x-show="!membershipsLoading && membershipsList.length" class="grid gap-4 sm:grid-cols-2">
                        <template x-for="m in membershipsList" :key="m.id">
                            <div class="card p-5 flex flex-col justify-between gap-3" :class="!m.is_active && 'opacity-60'">
                                <div>
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <span class="badge bg-violet-100 text-violet-800" x-text="m.sessions_count + ' sesiones · ' + m.validity_days + ' días'"></span>
                                            <h3 class="mt-1.5 text-base font-extrabold text-slate-900" x-text="m.name"></h3>
                                            <p class="text-xs text-slate-500">Incluye: <strong class="text-slate-700" x-text="m.service_name"></strong></p>
                                        </div>
                                        <p class="text-lg font-extrabold text-brand shrink-0" x-text="Fmt.money(m.price)"></p>
                                    </div>
                                    <p x-show="m.description" class="mt-2 text-xs text-slate-500" x-text="m.description"></p>
                                </div>
                                <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-3">
                                    <button type="button" @click="toggleMembership(m)"
                                            class="relative inline-flex h-6 w-11 items-center rounded-full transition"
                                            :class="m.is_active ? 'bg-brand' : 'bg-slate-200'">
                                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                              :class="m.is_active ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                    </button>
                                    <div class="flex items-center gap-1.5">
                                        <button type="button" class="btn-xs ring-slate-200 text-slate-700 hover:bg-slate-50" @click="openMembership(m)">Editar</button>
                                        <button type="button" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50" @click="deleteMembership(m)">Eliminar</button>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!membershipsLoading && !membershipsList.length" class="card p-10 text-center text-slate-400">
                        <p class="font-semibold text-slate-600">Aún no tienes membresías creadas</p>
                        <p class="mt-1 text-sm">Crea paquetes prepagados (ej. «4 sesiones con vigencia de 30 días») para que tus clientes reserven sin volver a pagar.</p>
                        <button type="button" @click="openMembership()" class="btn-primary mt-4 text-xs">+ Crear membresía</button>
                    </div>
                </div>
            </section>

            <!-- ======================================================== CONFIGURACIÓN -->
            <section x-show="!booting && section === 'settings'">
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Configuración</h1>
                <p class="text-slate-500">Administra la apariencia, espacios adicionales, redes y horarios generales de tu portal.</p>

                <div class="mt-6 space-y-6">
                    <!-- Espacios opcionales del portal (Productos y Promociones) -->
                    <div class="card p-5">
                        <h2 class="text-base font-bold text-slate-900">Espacios adicionales del portal</h2>
                        <p class="text-xs text-slate-500">Activa las secciones que necesita tu negocio. Al habilitarlas aparecen automáticamente en tu menú lateral y en tu portal público.</p>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            <div class="rounded-2xl border border-slate-200 p-4 space-y-3">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <p class="font-bold text-slate-900">Productos</p>
                                        <p class="mt-0.5 text-xs text-slate-500">Habilita <strong>Productos</strong> con inventario y pago en línea con Mercado Pago.</p>
                                    </div>
                                    <button type="button" @click="toggleModule('enable_products')"
                                            class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                            :class="settings.enable_products ? 'bg-brand' : 'bg-slate-200'"
                                            aria-label="Activar espacio Productos">
                                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                              :class="settings.enable_products ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                    </button>
                                </div>

                                <!-- Modalidades de entrega (aparecen al habilitar Productos; puede elegir una o ambas) -->
                                <div x-show="settings.enable_products" x-transition class="border-t border-slate-100 pt-3 space-y-2.5">
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Modalidades de entrega (elige una o ambas)</p>
                                    <div class="grid grid-cols-1 gap-2">
                                        <label class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 cursor-pointer transition"
                                               :class="settings.products_pickup_enabled ? 'border-brand/60 bg-soft/45' : 'border-slate-200 bg-slate-50/50'">
                                            <span class="text-xs font-semibold text-slate-800">Recoger en tienda / sucursal</span>
                                            <input type="checkbox" :checked="settings.products_pickup_enabled"
                                                   @change="toggleProductDeliveryMode('products_pickup_enabled')"
                                                   class="rounded border-slate-300 text-brand focus:ring-brand/30">
                                        </label>
                                        <label class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 cursor-pointer transition"
                                               :class="settings.products_delivery_enabled ? 'border-brand/60 bg-soft/45' : 'border-slate-200 bg-slate-50/50'">
                                            <span class="text-xs font-semibold text-slate-800">Entrega a domicilio (pide dirección completa al cliente)</span>
                                            <input type="checkbox" :checked="settings.products_delivery_enabled"
                                                   @change="toggleProductDeliveryMode('products_delivery_enabled')"
                                                   class="rounded border-slate-300 text-brand focus:ring-brand/30">
                                        </label>
                                    </div>

                                    <!-- Pago en efectivo configurable para tienda (desactivado por defecto) -->
                                    <div class="border-t border-slate-100 pt-3 space-y-2">
                                        <div>
                                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Pago en efectivo en tienda (opcional)</p>
                                            <p class="mt-0.5 text-[11px] text-slate-400">Si ambos están desactivados, tu tienda cobrará únicamente en línea con Mercado Pago.</p>
                                        </div>
                                        <div class="grid grid-cols-1 gap-2">
                                            <label class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 cursor-pointer transition"
                                                   :class="settings.store_cash_pickup_enabled ? 'border-emerald-300 bg-emerald-50/55' : 'border-slate-200 bg-slate-50/50'">
                                                <div>
                                                    <span class="block text-xs font-semibold text-slate-800">Aceptar pago en efectivo al recoger en sucursal</span>
                                                    <span x-show="!settings.products_pickup_enabled" class="block text-[10px] text-amber-700">Activa primero «Recoger en tienda / sucursal» para mostrarlo en el portal.</span>
                                                </div>
                                                <input type="checkbox" :checked="settings.store_cash_pickup_enabled"
                                                       @change="toggleStoreCashOption('store_cash_pickup_enabled')"
                                                       class="rounded border-slate-300 text-brand focus:ring-brand/30">
                                            </label>
                                            <label class="flex items-center justify-between gap-3 rounded-xl border px-3 py-2.5 cursor-pointer transition"
                                                   :class="settings.store_cash_delivery_enabled ? 'border-emerald-300 bg-emerald-50/55' : 'border-slate-200 bg-slate-50/50'">
                                                <div>
                                                    <span class="block text-xs font-semibold text-slate-800">Aceptar pago en efectivo en entrega a domicilio</span>
                                                    <span x-show="!settings.products_delivery_enabled" class="block text-[10px] text-amber-700">Activa primero «Entrega a domicilio» para mostrarlo en el portal.</span>
                                                </div>
                                                <input type="checkbox" :checked="settings.store_cash_delivery_enabled"
                                                       @change="toggleStoreCashOption('store_cash_delivery_enabled')"
                                                       class="rounded border-slate-300 text-brand focus:ring-brand/30">
                                            </label>
                                        </div>
                                    </div>

                                    <p x-show="!settings.mp_connected && !settings.store_cash_pickup_enabled && !settings.store_cash_delivery_enabled" class="rounded-xl bg-amber-50 px-3 py-2 text-[11px] font-medium text-amber-800">
                                        Recuerda vincular tu cuenta de <strong>Mercado Pago</strong> abajo o habilitar <strong>pago en efectivo</strong> para que tus clientes puedan confirmar pedidos.
                                    </p>
                                    <p x-show="!settings.mp_connected && (settings.store_cash_pickup_enabled || settings.store_cash_delivery_enabled)" class="rounded-xl bg-slate-50 px-3 py-2 text-[11px] font-medium text-slate-600">
                                        Actualmente tu tienda recibe pedidos <strong>en efectivo</strong>. También puedes vincular <strong>Mercado Pago</strong> abajo para aceptar pagos con tarjeta en línea.
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-start justify-between gap-4 rounded-2xl border border-slate-200 p-4">
                                <div>
                                    <p class="font-bold text-slate-900">Promociones</p>
                                    <p class="mt-0.5 text-xs text-slate-500">Habilita <strong>Promociones</strong> en tu menú lateral para subir fotos, videos o links de YouTube/redes que se muestran como anuncios del lado derecho del portal.</p>
                                </div>
                                <button type="button" @click="toggleModule('enable_promotions')"
                                        class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                        :class="settings.enable_promotions ? 'bg-brand' : 'bg-slate-200'"
                                        aria-label="Activar espacio Promociones">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                          :class="settings.enable_promotions ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </button>
                            </div>

                            <!-- Comentarios y estrellas -->
                            <div class="flex items-start justify-between gap-4 rounded-2xl border border-slate-200 p-4 sm:col-span-2">
                                <div>
                                    <p class="font-bold text-slate-900">Comentarios y estrellas</p>
                                    <p class="mt-0.5 text-xs text-slate-500">Muestra la opción <strong>Comentarios</strong> con promedio de estrellas en el footer del portal para que clientes con cita completada califiquen tu estudio y puedas responderles desde el panel.</p>
                                </div>
                                <button type="button" @click="toggleModule('enable_reviews')"
                                        class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                        :class="settings.enable_reviews !== false ? 'bg-brand' : 'bg-slate-200'"
                                        aria-label="Activar Comentarios y estrellas">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                          :class="settings.enable_reviews !== false ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </button>
                            </div>

                            <!-- Retoques -->
                            <div class="rounded-2xl border border-slate-200 p-4 sm:col-span-2">
                                <div class="flex items-start justify-between gap-4">
                                    <div>
                                        <p class="font-bold text-slate-900">Retoques (Touch-up)</p>
                                        <p class="mt-0.5 text-xs text-slate-500">Permite definir un <strong>precio de retoque</strong> por servicio, agendar retoques desde Clientes (Pagado o Por pagar) y mostrar la pestaña <strong>Retoque</strong> a clientes que ya tuvieron una cita previa.</p>
                                    </div>
                                    <button type="button" @click="toggleModule('enable_retouch')"
                                            class="relative mt-0.5 inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                            :class="settings.enable_retouch ? 'bg-brand' : 'bg-slate-200'"
                                            aria-label="Activar Retoques">
                                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                              :class="settings.enable_retouch ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                    </button>
                                </div>
                                <div x-show="settings.enable_retouch" x-transition class="mt-3.5 flex flex-wrap items-end gap-3 border-t border-slate-100 pt-3.5">
                                    <div class="flex-1 min-w-[200px]">
                                        <label class="label">Días antes de la cita para pagar el retoque</label>
                                        <input type="number" min="0" max="30" class="input" x-model.number="settingsForm.retouch_payment_days_before">
                                        <p class="mt-1 text-[11px] text-slate-400">Si el cliente no paga antes de esa fecha límite, la cita de retoque se cancela automáticamente y libera el horario.</p>
                                    </div>
                                    <button type="button" @click="saveRetouchDays()" class="btn-primary py-2.5 text-xs">Guardar plazo</button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Confirmación de citas (Automática vs Manual) -->
                    <div class="card p-5">
                        <h2 class="text-base font-bold text-slate-900">Confirmación de citas</h2>
                        <p class="text-xs text-slate-500">Elige si las citas reservadas en horarios libres se confirman solas o si tú y tu encargado las aprueban desde la Agenda.</p>

                        <div class="mt-4 grid gap-3 sm:grid-cols-2">
                            <button type="button" @click="setAutoConfirm(true)"
                                    class="flex items-start gap-3 rounded-2xl border p-4 text-left transition"
                                    :class="settings.auto_confirm_appointments ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                                <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl"
                                      :class="settings.auto_confirm_appointments ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500'">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </span>
                                <span>
                                    <span class="flex items-center gap-2">
                                        <span class="text-sm font-bold text-slate-900">Confirmación automática</span>
                                        <span x-show="settings.auto_confirm_appointments" class="badge bg-emerald-100 text-emerald-700">Activa</span>
                                    </span>
                                    <span class="mt-1 block text-xs text-slate-500">Se aceptan al instante en los horarios disponibles. El cliente ve <strong>«¡Cita confirmada!»</strong> y recibe avisos 2 h y 15 min antes.</span>
                                </span>
                            </button>

                            <button type="button" @click="setAutoConfirm(false)"
                                    class="flex items-start gap-3 rounded-2xl border p-4 text-left transition"
                                    :class="!settings.auto_confirm_appointments ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                                <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl"
                                      :class="!settings.auto_confirm_appointments ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-500'">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                </span>
                                <span>
                                    <span class="flex items-center gap-2">
                                        <span class="text-sm font-bold text-slate-900">Confirmación manual</span>
                                        <span x-show="!settings.auto_confirm_appointments" class="badge bg-amber-100 text-amber-800">Activa</span>
                                    </span>
                                    <span class="mt-1 block text-xs text-slate-500">El cliente ve <strong>«Se confirmará tu cita en un momento»</strong>. Al confirmarla en tu Agenda, le llega la notificación de cita confirmada.</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Cobros en línea con Mercado Pago (OAuth Marketplace por estética) -->
                    <div class="card p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-bold text-slate-900">Cobros en línea con Mercado Pago</h2>
                                    <span x-show="settings.mp_connected" class="badge bg-emerald-100 text-emerald-700">Conectada</span>
                                    <span x-show="!settings.mp_connected" class="badge bg-slate-100 text-slate-500">Sin vincular</span>
                                    <span x-show="isMpSandbox" class="badge bg-amber-100 text-amber-800">Modo Pruebas / Sandbox</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">Vincula tu propia cuenta de Mercado Pago para recibir directamente en tu saldo el dinero de anticipos de citas y compras de productos.</p>
                            </div>
                            <button type="button" x-show="!settings.mp_connected" @click="connectMercadoPago()" class="btn-primary py-2 text-xs">
                                Conectar mi cuenta de Mercado Pago
                            </button>
                            <button type="button" x-show="settings.mp_connected" @click="disconnectMercadoPago()" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50">
                                Desconectar
                            </button>
                        </div>

                        <!-- Aviso informativo sobre comisiones estándar de Mercado Pago -->
                        <div class="mt-3.5 flex items-start gap-2.5 rounded-2xl border border-amber-200/90 bg-amber-50/75 px-3.5 py-3 text-xs leading-relaxed text-amber-950">
                            <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg>
                            <p>
                                <strong>Comisiones de Mercado Pago (0% para MiStudio):</strong> cada venta aprobada en línea está sujeta a la comisión estándar que cobra directamente <strong>Mercado Pago México</strong> (aprox. <strong>2.95% – 3.49% + $4.00 MXN + 16% de IVA</strong> sobre la comisión según tu plazo de liberación), descontada antes de acreditar el saldo en tu cuenta. <strong>MiStudio ni Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio) cobran ni retienen comisión alguna por tus ventas.</strong> Contempla el cargo de Mercado Pago al definir tus precios.
                                <button type="button" @click="modal = 'admin_terms'" class="ml-1 font-bold text-amber-900 underline hover:text-amber-950">Ver Términos y Condiciones</button>
                            </p>
                        </div>

                        <div x-show="settings.mp_connected" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                            <div class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 p-3.5">
                                <div>
                                    <p class="text-sm font-bold text-slate-900">Solicitar anticipo en citas en línea</p>
                                    <p class="text-xs text-slate-500">Al aprobarse el pago con Mercado Pago, la cita se confirma automáticamente.</p>
                                </div>
                                <button type="button" @click="toggleDepositEnabled()"
                                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                        :class="settings.deposit_enabled ? 'bg-brand' : 'bg-slate-200'"
                                        aria-label="Activar anticipo en citas">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                          :class="settings.deposit_enabled ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </button>
                            </div>

                            <div x-show="settings.deposit_enabled" class="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-slate-50 p-3 text-xs">
                                <span class="font-semibold text-slate-700">Porcentaje de anticipo a cobrar:</span>
                                <div class="flex items-center gap-1.5">
                                    <template x-for="pct in [25, 50, 100]" :key="pct">
                                        <button type="button" @click="setDepositPercent(pct)"
                                                class="rounded-xl px-3 py-1.5 font-bold transition"
                                                :class="Number(settings.deposit_percent || 50) === pct ? 'bg-brand text-brand-contrast shadow-xs' : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:bg-soft'"
                                                x-text="pct === 100 ? '100% (Total)' : pct + '%'"></button>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- Métodos de pago aceptados en el portal público -->
                        <div class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Métodos de pago habilitados en tu portal público</p>

                            <div class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 p-3.5" :class="!settings.mp_connected && 'opacity-60'">
                                <div>
                                    <p class="text-sm font-bold text-slate-900">Pago con tarjeta en línea (Mercado Pago)</p>
                                    <p class="text-xs text-slate-500">Disponible automáticamente cuando tu cuenta de Mercado Pago está vinculada.</p>
                                </div>
                                <button type="button" @click="togglePaymentMethod('accept_online_card')" :disabled="!settings.mp_connected"
                                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                        :class="(settings.mp_connected && settings.accept_online_card) ? 'bg-brand' : 'bg-slate-200'">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                          :class="(settings.mp_connected && settings.accept_online_card) ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </button>
                            </div>

                            <div class="flex items-center justify-between gap-4 rounded-2xl border border-slate-200 p-3.5">
                                <div>
                                    <p class="text-sm font-bold text-slate-900">Pago en efectivo en sucursal</p>
                                    <p class="text-xs text-slate-500">El cliente puede agendar eligiendo pagar en efectivo al llegar (sin pasar por Mercado Pago).</p>
                                </div>
                                <button type="button" @click="togglePaymentMethod('accept_cash')"
                                        class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                        :class="settings.accept_cash ? 'bg-brand' : 'bg-slate-200'">
                                    <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                          :class="settings.accept_cash ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                </button>
                            </div>

                            <div class="rounded-2xl border border-slate-200 p-3.5 space-y-3">
                                <div class="flex items-center justify-between gap-4">
                                    <div>
                                        <p class="text-sm font-bold text-slate-900">Transferencia bancaria</p>
                                        <p class="text-xs text-slate-500">Permite agendar eligiendo transferencia directa y muestra tus datos bancarios al cliente.</p>
                                    </div>
                                    <button type="button" @click="togglePaymentMethod('accept_transfer')"
                                            class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition"
                                            :class="settings.accept_transfer ? 'bg-brand' : 'bg-slate-200'">
                                        <span class="inline-block h-5 w-5 transform rounded-full bg-white shadow transition"
                                              :class="settings.accept_transfer ? 'translate-x-5' : 'translate-x-0.5'"></span>
                                    </button>
                                </div>
                                <div x-show="settings.accept_transfer" x-transition class="grid gap-3 border-t border-slate-100 pt-3 sm:grid-cols-3">
                                    <div>
                                        <label class="label">Banco <span class="normal-case text-slate-400">(opcional)</span></label>
                                        <input type="text" class="input" x-model="settingsForm.transfer_bank" maxlength="100" placeholder="Ej. BBVA / Nu / STP">
                                    </div>
                                    <div>
                                        <label class="label">CLABE / Cuenta <span class="normal-case text-slate-400">(opcional)</span></label>
                                        <input type="text" class="input font-mono" x-model="settingsForm.transfer_clabe" maxlength="64" placeholder="18 dígitos">
                                    </div>
                                    <div>
                                        <label class="label">Titular <span class="normal-case text-slate-400">(opcional)</span></label>
                                        <input type="text" class="input" x-model="settingsForm.transfer_holder" maxlength="120" placeholder="Nombre del titular">
                                    </div>
                                    <div class="sm:col-span-3 flex justify-end">
                                        <button type="button" @click="saveTransferDetails()" class="btn-primary py-2 text-xs">Guardar datos de transferencia</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Cuentas de personal (Staff · ID) y permisos de acceso -->
                    <div x-show="!isStaffRole" class="card p-5">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-base font-bold text-slate-900">Cuentas de personal (Staff) y permisos</h2>
                                    <span class="badge bg-soft text-soft-contrast" x-text="staffAccounts.length + (staffAccounts.length === 1 ? ' cuenta' : ' cuentas')"></span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">Crea cuentas de personal vinculadas a <strong>ID · Access &amp; Identity</strong> y define exactamente qué módulos podrá ver y usar cada persona al iniciar sesión.</p>
                            </div>
                            <button type="button" @click="openCreateStaffAccount()" class="btn-primary py-2 text-xs shrink-0">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M18 7.5v3m0 0v3m0-3h3m-3 0h-3m-2.25-4.125a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0ZM3 19.235v-.11a6.375 6.375 0 0 1 12.75 0v.109A12.318 12.318 0 0 1 9.374 21c-2.331 0-4.512-.645-6.374-1.766Z"/></svg>
                                Crear cuenta Staff
                            </button>
                        </div>

                        <div x-show="staffAccounts.length" class="mt-4 space-y-2.5">
                            <template x-for="m in staffAccounts" :key="'cfg-staff-acc-' + m.id">
                                <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 p-3.5 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex min-w-0 items-start gap-3">
                                        <img x-show="m.avatar_url" :src="m.avatar_url" alt="" class="h-10 w-10 shrink-0 rounded-full object-cover ring-1 ring-black/5">
                                        <div x-show="!m.avatar_url" class="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-soft text-xs font-extrabold text-soft-contrast" x-text="Fmt.initials(m.name)"></div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <p class="truncate text-sm font-bold text-slate-900" x-text="m.name"></p>
                                                <span class="badge"
                                                      :class="m.auth_active ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-100 text-amber-800'"
                                                      x-text="m.auth_active ? 'Activo en ID' : 'Suspendido'"></span>
                                            </div>
                                            <p class="truncate font-mono text-[11px] text-slate-500" x-text="m.auth_email || 'Sin correo'"></p>
                                            <div class="mt-2 flex flex-wrap gap-1">
                                                <template x-for="perm in (m.auth_permissions || [])" :key="'cfg-perm-' + m.id + '-' + perm">
                                                    <span class="rounded-lg bg-soft/70 px-2 py-0.5 text-[11px] font-semibold text-soft-contrast" x-text="permLabel(perm)"></span>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5 sm:self-center">
                                        <button type="button" @click="openEditStaffPermissions(m)"
                                                class="btn-xs ring-brand/40 text-brand-ink hover:bg-soft">
                                            Editar permisos
                                        </button>
                                        <button type="button" @click="toggleStaffAccess(m)"
                                                class="btn-xs"
                                                :class="m.auth_active ? 'ring-amber-200 text-amber-800 hover:bg-amber-50' : 'ring-emerald-200 text-emerald-700 hover:bg-emerald-50'"
                                                x-text="m.auth_active ? 'Suspender' : 'Reactivar'"></button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="!staffAccounts.length" class="mt-4 rounded-2xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-5 text-center">
                            <p class="text-sm font-semibold text-slate-700">Aún no has creado cuentas para tu personal</p>
                            <p class="mt-1 text-xs text-slate-500">Agrega cuentas de recepción, caja o especialistas para que entren con su propio usuario en ID y vean únicamente los módulos que autorices.</p>
                        </div>

                        <p class="mt-3 text-[11px] text-slate-400">
                            Por seguridad, <strong>Configuración general</strong>, <strong>Mercado Pago</strong> y la <strong>gestión de personal y permisos</strong> siempre son exclusivos del administrador.
                        </p>
                    </div>

                    <!-- Chat temporal con clientes (Vigencia automática) -->
                    <div class="card p-5">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <h2 class="text-base font-bold text-slate-900">Mensajes temporales del chat</h2>
                                <p class="text-xs text-slate-500">Los mensajes enviados entre tu estudio y tus clientes se eliminan automáticamente al cumplirse este plazo.</p>
                            </div>
                            <span class="badge shrink-0 bg-soft text-soft-contrast" x-text="(settings.chat_retention_days || 7) + ' días'"></span>
                        </div>

                        <div class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                            <template x-for="opt in chatRetentionOptions" :key="opt.days">
                                <button type="button" @click="setChatRetention(opt.days)"
                                        class="flex flex-col items-start rounded-2xl border px-3.5 py-3 text-left transition"
                                        :class="Number(settings.chat_retention_days || 7) === opt.days ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                                    <span class="text-sm font-extrabold text-slate-900" x-text="opt.label"></span>
                                    <span class="mt-0.5 text-[11px] font-medium"
                                          :class="Number(settings.chat_retention_days || 7) === opt.days ? 'text-brand' : 'text-slate-500'"
                                          x-text="opt.hint"></span>
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Datos del negocio, logo y redes (Desplegable) -->
                    <div class="card overflow-hidden">
                        <button type="button" @click="settingsOpen.business = !settingsOpen.business"
                                class="flex w-full items-center justify-between gap-3 p-5 text-left hover:bg-slate-50/70 transition"
                                :aria-expanded="settingsOpen.business">
                            <div class="flex min-w-0 items-center gap-3.5">
                                <img x-show="settings.logo_url" :src="settings.logo_url" alt="" class="h-10 w-10 shrink-0 rounded-xl object-cover ring-1 ring-black/5">
                                <div x-show="!settings.logo_url" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-sm font-extrabold text-brand" x-text="Fmt.initials(settings.name)"></div>
                                <div class="min-w-0">
                                    <h2 class="text-base font-bold text-slate-900">Nombre del negocio, estudio o local</h2>
                                    <p class="truncate text-xs text-slate-500">
                                        <span class="font-semibold text-slate-700" x-text="settings.name || 'Sin nombre'"></span>
                                        <span> · Logo, dirección, WhatsApp, redes y políticas</span>
                                    </p>
                                </div>
                            </div>
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition">
                                <svg class="h-4 w-4 transition-transform duration-200" :class="settingsOpen.business && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                            </span>
                        </button>

                        <form x-show="settingsOpen.business" x-transition class="space-y-5 border-t border-slate-100 p-5" @submit.prevent="saveSettings()">
                        <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5">
                            <span class="text-xs font-semibold text-slate-600" x-text="editMode.settings ? 'Editando datos del negocio' : 'Modo solo lectura · Pulsa Editar para modificar'"></span>
                            <button type="button" x-show="!editMode.settings" @click="startEdit('settings', 'settingsForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-white text-brand-ink hover:bg-soft inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                        </div>
                        <fieldset :disabled="!editMode.settings" class="space-y-5 min-w-0">
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label class="label">Nombre del negocio, estudio o local</label>
                                <input class="input text-base font-semibold" x-model="settingsForm.name" maxlength="120" placeholder="Ej. Estudio Luna">
                                <p class="mt-1 text-xs text-slate-400">Es el nombre que ven tus clientes en el portal de reservas.</p>
                                <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">Frase / subtítulo</label>
                                <input class="input" x-model="settingsForm.tagline" maxlength="160" placeholder="Ej. Tu espacio de cuidado personal">
                                <p class="field-error" x-show="errors.tagline" x-text="errors.tagline"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">¿Cómo llamas a cada miembro del equipo?</label>
                                <input class="input" x-model="settingsForm.staff_label" maxlength="50" placeholder="Ej. Especialista, Profesional, Terapeuta">
                                <p class="mt-1 text-xs text-slate-400">Escríbelo en <strong>singular</strong>: se usa como “Elige tu especialista”.</p>
                                <p class="field-error" x-show="errors.staff_label" x-text="errors.staff_label"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">Dirección</label>
                                <input class="input" x-model="settingsForm.address" maxlength="255" placeholder="Calle, número, colonia, ciudad">
                                <p class="field-error" x-show="errors.address" x-text="errors.address"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">Link del mapa <span class="normal-case text-slate-400">(Google Maps, Waze…)</span></label>
                                <input class="input" x-model="settingsForm.maps_url" placeholder="https://maps.app.goo.gl/…">
                                <p class="mt-1 text-xs text-slate-400">En Google Maps busca tu local → Compartir → Copiar vínculo, y pégalo aquí.</p>
                                <p class="field-error" x-show="errors.maps_url" x-text="errors.maps_url"></p>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div class="sm:col-span-2">
                                <label class="label">Logo del negocio</label>
                                <div class="flex items-center gap-4">
                                    <div class="grid h-24 w-24 shrink-0 place-items-center overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50">
                                        <img x-show="logoPreview || (!logoRemoved && settingsForm.logo_url)" :src="logoPreview || settingsForm.logo_url" alt="Logo" class="h-full w-full object-contain">
                                        <span x-show="!logoPreview && (logoRemoved || !settingsForm.logo_url)" class="px-2 text-center text-xs text-slate-400">Sin logo</span>
                                    </div>
                                    <div class="space-y-2">
                                        <label class="btn-light cursor-pointer py-2">
                                            <input type="file" accept="image/*" class="sr-only" @change="onLogoChange($event)">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-8-4-4m0 0L8 8m4-4v12"/></svg>
                                            <span x-text="(logoPreview || (!logoRemoved && settingsForm.logo_url)) ? 'Cambiar logo' : 'Elegir logo'"></span>
                                        </label>
                                        <button type="button" x-show="logoPreview || (!logoRemoved && settingsForm.logo_url)" class="block text-xs font-medium text-rose-600 hover:underline" @click="removeLogoPending()">Quitar logo</button>
                                        <p class="text-xs text-slate-400">JPG, PNG, WEBP, GIF, SVG… máx. 5 MB. Se aplica al presionar <strong>Guardar cambios</strong>.</p>
                                    </div>
                                </div>
                                <p class="field-error" x-show="errors.file_logo" x-text="errors.file_logo"></p>
                            </div>
                            <div class="border-t border-slate-100 pt-4 sm:col-span-2">
                                <p class="text-sm font-bold text-slate-900">Contacto y redes sociales</p>
                                <p class="text-xs text-slate-400">Solo se muestran en tu portal las que llenes. En redes puedes escribir tu usuario (<strong>@minegocio</strong>) o pegar el link.</p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">WhatsApp del local</label>
                                <input class="input" x-model="settingsForm.whatsapp_number" inputmode="tel" placeholder="10 dígitos">
                                <p class="mt-1 text-xs text-slate-400">Opcional: muestra un botón de contacto directo en tu portal para dudas de tus clientes.</p>
                                <p class="field-error" x-show="errors.whatsapp_number" x-text="errors.whatsapp_number"></p>
                            </div>
                            <template x-for="social in socialNetworks" :key="social.key">
                                <div>
                                    <label class="label" x-text="social.label"></label>
                                    <input class="input" x-model="settingsForm[social.key]" :placeholder="social.placeholder">
                                    <p class="field-error" x-show="errors[social.key]" x-text="errors[social.key]"></p>
                                </div>
                            </template>
                            <div class="sm:col-span-2">
                                <label class="label">Aviso / políticas antes de confirmar</label>
                                <textarea rows="3" class="input" x-model="settingsForm.booking_notice" maxlength="2000" placeholder="Ej. Tolerancia máxima de 10 minutos."></textarea>
                                <p class="field-error" x-show="errors.booking_notice" x-text="errors.booking_notice"></p>
                            </div>
                        </div>
                        </fieldset>

                        <div x-show="editMode.settings" class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                            <button type="button" class="btn-light min-h-[44px]" @click="cancelEdit('settings', 'settingsForm')">Cancelar edición</button>
                            <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                        </div>
                        </form>
                    </div>

                    <!-- Horario general de trabajo y descanso (Desplegable) -->
                    <div class="card overflow-hidden">
                        <button type="button" @click="settingsOpen.schedule = !settingsOpen.schedule"
                                class="flex w-full items-center justify-between gap-3 p-5 text-left hover:bg-slate-50/70 transition"
                                :aria-expanded="settingsOpen.schedule">
                            <div class="flex min-w-0 items-center gap-3.5">
                                <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-brand">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                </div>
                                <div class="min-w-0">
                                    <h2 class="text-base font-bold text-slate-900">Horario general de trabajo y descanso</h2>
                                    <p class="truncate text-xs text-slate-500" x-text="businessScheduleSummary"></p>
                                </div>
                            </div>
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-600 transition">
                                <svg class="h-4 w-4 transition-transform duration-200" :class="settingsOpen.schedule && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                            </span>
                        </button>

                        <form x-show="settingsOpen.schedule" x-transition class="space-y-4 border-t border-slate-100 p-5" @submit.prevent="saveBusinessSchedule()">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-2xl border border-slate-200/80 bg-slate-50/70 px-3.5 py-2.5">
                                <span class="text-xs font-semibold text-slate-600" x-text="editMode.schedule ? 'Editando horario general' : 'Modo solo lectura · Pulsa Editar para modificar'"></span>
                                <div class="flex items-center gap-2">
                                    <button type="button" x-show="editMode.schedule" class="btn-xs shrink-0 ring-slate-200 text-slate-600 hover:bg-slate-50" @click="applyDefaultBusinessHours()">Lunes a Sábado 9–19</button>
                                    <button type="button" x-show="!editMode.schedule" @click="startEdit('schedule')"
                                            class="btn-xs min-h-[36px] border-brand/40 bg-white text-brand-ink hover:bg-soft inline-flex items-center gap-1.5">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                        Editar
                                    </button>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500 max-w-xl">Define el horario habitual de tu local. Quienes tengan <strong>Horario completo</strong> en tu equipo lo usarán automáticamente (si aún no hay equipo registrado, se habilitará atención de planta).</p>
                        <fieldset :disabled="!editMode.schedule" class="space-y-4 min-w-0">

                        <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200">
                            <template x-for="day in businessScheduleDays" :key="day.day_of_week">
                                <div class="p-3 space-y-2.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <label class="flex items-center gap-2 text-sm font-semibold">
                                            <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.enabled">
                                            <span x-text="day.label"></span>
                                        </label>
                                        <span x-show="!day.enabled" class="text-xs font-medium text-slate-400">Cerrado</span>
                                        <button type="button" x-show="day.enabled" class="text-xs font-semibold text-brand hover:underline" @click="copyDayToList(businessScheduleDays, day)" title="Copiar a los demás días activos">Copiar a todos</button>
                                    </div>
                                    <template x-if="day.enabled">
                                        <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center text-sm">
                                            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                                <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.start_time">
                                                <span class="text-center text-xs text-slate-400">a</span>
                                                <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.end_time">
                                            </div>
                                            <label class="flex items-center gap-1.5 text-xs font-medium text-slate-500 sm:ml-2">
                                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.has_break"> Descanso
                                            </label>
                                            <template x-if="day.has_break">
                                                <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                                    <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_start">
                                                    <span class="text-center text-xs text-slate-400">a</span>
                                                    <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_end">
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                    <p class="field-error" x-show="dayFieldError(businessScheduleErrors, _businessScheduleIndex, day.day_of_week)" x-text="dayFieldError(businessScheduleErrors, _businessScheduleIndex, day.day_of_week)"></p>
                                </div>
                            </template>
                        </div>
                        <p class="field-error" x-show="businessScheduleErrors.schedules" x-text="businessScheduleErrors.schedules"></p>
                        </fieldset>

                        <div x-show="editMode.schedule" class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                            <button type="button" class="btn-light min-h-[44px]" @click="cancelEdit('schedule')">Cancelar edición</button>
                            <button type="submit" class="btn-primary min-h-[44px]" :disabled="savingBusinessSchedule" x-text="savingBusinessSchedule ? 'Guardando…' : 'Guardar cambios'"></button>
                        </div>
                        </form>
                    </div>

                    <!-- Membresía MiStudio Plus: Cancelar membresía (solo dueño/admin) -->
                    <div x-show="isAdmin" class="mt-6 rounded-3xl border border-rose-200/80 bg-white p-5 sm:p-6 shadow-xs">
                        <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <p class="text-xs font-extrabold uppercase tracking-wider text-rose-600">Membresía MiStudio Plus</p>
                                <h3 class="mt-1 text-base font-extrabold text-slate-900">Cancelar membresía</h3>
                                <p class="mt-1 max-w-xl text-xs leading-relaxed text-slate-500">
                                    Al cancelar se detendrán los cobros automáticos y tu panel y portal quedarán deshabilitados.
                                    Conservaremos todos tus servicios, clientes, historial y configuraciones para que puedas reanudar tu cuenta cuando quieras volviendo a suscribirte con tus mismas credenciales.
                                </p>
                            </div>
                            <button type="button"
                                    @click="cancelOwnMembership()"
                                    :disabled="cancellingMembership"
                                    class="shrink-0 rounded-2xl border border-rose-300 bg-rose-50 px-4 py-2.5 text-xs font-extrabold text-rose-700 hover:bg-rose-100 transition disabled:opacity-50">
                                <span x-text="cancellingMembership ? 'Cancelando…' : 'Cancelar membresía'"></span>
                            </button>
                        </div>
                    </div>

                    <!-- Recursos, Manual de Uso y Dossier Comercial -->
                    <div class="card p-5 space-y-4">
                        <div>
                            <h2 class="text-base font-bold text-slate-900">Recursos y guías de MiStudio</h2>
                            <p class="mt-0.5 text-xs text-slate-500">Consulta la guía operativa paso a paso o el dossier comercial actualizado. Ambos incluyen descarga directa en PDF.</p>
                        </div>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <a href="<?= $e($basePath) ?>/manual/admin?from=admin<?= $e($tenantQuery ? '&' . ltrim($tenantQuery, '?') : '') ?>"
                               class="group flex items-start justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 transition hover:border-brand/60 hover:bg-soft/50">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand text-brand-contrast shadow-xs">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25"/></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-extrabold text-slate-900 group-hover:text-brand-ink transition">Manual de uso (Panel Admin y Equipo)</p>
                                        <p class="mt-0.5 text-xs text-slate-500">Guía operativa completa con descarga en PDF.</p>
                                    </div>
                                </div>
                                <svg class="mt-1 h-4 w-4 shrink-0 text-slate-400 group-hover:translate-x-0.5 group-hover:text-brand transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </a>

                            <a href="<?= $e($basePath) ?>/dossier?from=admin<?= $e($tenantQuery ? '&' . ltrim($tenantQuery, '?') : '') ?>"
                               class="group flex items-start justify-between gap-3 rounded-2xl border border-slate-200 bg-slate-50/70 p-4 transition hover:border-brand/60 hover:bg-soft/50">
                                <div class="flex min-w-0 items-start gap-3">
                                    <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-[#161616] text-[#C8AA7E] shadow-xs">
                                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z"/></svg>
                                    </span>
                                    <div class="min-w-0">
                                        <p class="text-sm font-extrabold text-slate-900 group-hover:text-brand-ink transition">Dossier comercial de MiStudio</p>
                                        <p class="mt-0.5 text-xs text-slate-500">Presentación actualizada de funciones y PDF descargable.</p>
                                    </div>
                                </div>
                                <svg class="mt-1 h-4 w-4 shrink-0 text-slate-400 group-hover:translate-x-0.5 group-hover:text-brand transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </a>
                        </div>
                    </div>

                    <!-- Footer exclusivo de Configuración: Términos para administradores · Soporte · Nagual -->
                    <footer class="mt-8 rounded-3xl border border-[#C5A880]/25 bg-[#1E1E1E] px-5 py-6 text-[11px] text-[#9CA3AF] shadow-sm sm:px-6">
                        <div class="flex flex-col items-center justify-between gap-3 border-b border-white/10 pb-4 text-center md:flex-row md:text-left">
                            <p>
                                © <?= date('Y') ?> <strong class="font-semibold text-[#FAF8F5]">MiStudio</strong> · Panel para administradores
                            </p>
                            <div class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2 md:justify-end">
                                <a href="mailto:contacto@mistudio.style" class="inline-flex items-center gap-1.5 font-semibold text-[#C5A880] hover:text-white transition">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21.75 6.75v10.5a2.25 2.25 0 0 1-2.25 2.25h-15a2.25 2.25 0 0 1-2.25-2.25V6.75m19.5 0A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25m19.5 0v.243a2.25 2.25 0 0 1-1.07 1.916l-7.5 4.615a2.25 2.25 0 0 1-2.36 0L3.32 8.91a2.25 2.25 0 0 1-1.07-1.916V6.75"/></svg>
                                    <span>contacto@mistudio.style</span>
                                </a>
                                <button type="button" @click="modal = 'admin_terms'" class="text-[#D1D5DB] hover:text-[#C5A880] transition">
                                    Términos y condiciones (Admin)
                                </button>
                                <button type="button" @click="modal = 'admin_privacy'" class="text-[#D1D5DB] hover:text-[#C5A880] transition">
                                    Política de privacidad
                                </button>
                            </div>
                        </div>
                        <div class="flex flex-col items-center justify-between gap-2.5 pt-4 text-center md:flex-row md:text-left">
                            <p class="leading-relaxed">
                                Operado tecnológicamente por
                                <strong class="font-semibold text-[#FAF8F5]">DESARROLLO TECNOLÓGICO DE ANTEQUERA S.A.S. DE C.V.</strong>
                                <span>(NAGUAL TECH STUDIO)</span>
                            </p>
                            <a href="https://nagualstudio.tech/" target="_blank" rel="noopener noreferrer"
                               class="group inline-flex shrink-0 items-center justify-center gap-2 opacity-85 hover:opacity-100 transition">
                                <span class="tracking-wide text-[#9CA3AF] group-hover:text-[#C5A880] transition">Desarrollado por</span>
                                <img src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png" alt="Nagual Tech Studio" class="h-4 w-auto object-contain">
                            </a>
                        </div>
                    </footer>
                </div>
            </section>

            <!-- ======================================================== CERRAR TEMPORALMENTE -->
            <section x-show="!booting && section === 'closure'">
                <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Cerrar temporalmente</h1>
                <p class="text-slate-500">Pausa la atención por unas horas, hasta mañana o hasta una fecha específica. Tus clientes verán el aviso de reapertura y podrán seguir reservando citas para horarios posteriores.</p>

                <!-- Estado actual -->
                <div class="mt-6 rounded-2xl border p-5 shadow-sm"
                     :class="settings.closure?.is_closed ? 'border-amber-300 bg-amber-50' : 'border-emerald-200 bg-emerald-50/70'">
                    <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 grid h-10 w-10 shrink-0 place-items-center rounded-xl"
                                  :class="settings.closure?.is_closed ? 'bg-amber-200 text-amber-900' : 'bg-emerald-200 text-emerald-800'">
                                <svg x-show="settings.closure?.is_closed" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z"/></svg>
                                <svg x-show="!settings.closure?.is_closed" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                            </span>
                            <div>
                                <p class="font-extrabold" :class="settings.closure?.is_closed ? 'text-amber-950' : 'text-emerald-900'"
                                   x-text="settings.closure?.is_closed ? 'Cierre temporal activo' : 'Tu local está abierto normalmente'"></p>
                                <p x-show="settings.closure?.is_closed" class="mt-0.5 text-sm text-amber-900">
                                    El servicio se reanuda <strong x-text="closureLabel(settings.closure?.date, settings.closure?.time)"></strong>.
                                    <span x-show="settings.closure?.reason" class="block text-xs text-amber-800 mt-0.5" x-text="'Motivo: ' + settings.closure?.reason"></span>
                                </p>
                                <p x-show="!settings.closure?.is_closed" class="mt-0.5 text-sm text-emerald-800">
                                    Los clientes pueden reservar en todos los horarios disponibles habituales.
                                </p>
                            </div>
                        </div>
                        <button type="button" x-show="settings.closure?.is_closed" @click="saveClosure(false)" :disabled="savingClosure"
                                class="btn bg-emerald-600 text-white hover:bg-emerald-700 shrink-0">
                            Reabrir ahora
                        </button>
                    </div>
                </div>

                <!-- Configurar cierre -->
                <div class="mt-6 grid gap-6 lg:grid-cols-5 items-start">
                    <form class="card space-y-5 p-5 lg:col-span-3" @submit.prevent="saveClosure(true)">
                        <div>
                            <label class="label">¿Hasta cuándo estará cerrado?</label>
                            <div class="mt-2 grid gap-2 sm:grid-cols-3">
                                <button type="button" @click="setClosureMode('today')"
                                        class="rounded-xl border px-3 py-2.5 text-left text-sm font-semibold transition"
                                        :class="closureForm.mode === 'today' ? 'border-brand bg-soft/60 text-slate-900 ring-2 ring-brand/20' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                                    <span class="block">Unas horas hoy</span>
                                    <span class="block text-[11px] font-normal text-slate-500">Reabre más tarde hoy</span>
                                </button>
                                <button type="button" @click="setClosureMode('tomorrow')"
                                        class="rounded-xl border px-3 py-2.5 text-left text-sm font-semibold transition"
                                        :class="closureForm.mode === 'tomorrow' ? 'border-brand bg-soft/60 text-slate-900 ring-2 ring-brand/20' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                                    <span class="block">Hasta mañana</span>
                                    <span class="block text-[11px] font-normal text-slate-500">Al abrir el otro día</span>
                                </button>
                                <button type="button" @click="setClosureMode('custom')"
                                        class="rounded-xl border px-3 py-2.5 text-left text-sm font-semibold transition"
                                        :class="closureForm.mode === 'custom' ? 'border-brand bg-soft/60 text-slate-900 ring-2 ring-brand/20' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                                    <span class="block">Otra fecha y hora</span>
                                    <span class="block text-[11px] font-normal text-slate-500">Varios días o horario libre</span>
                                </button>
                            </div>
                        </div>

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <label class="label">Fecha de reapertura</label>
                                <input type="date" class="input" x-model="closureForm.date" :min="Fmt.today()" @change="closureForm.mode = (closureForm.date === Fmt.today() ? 'today' : (closureForm.date === Fmt.addDays(Fmt.today(), 1) ? 'tomorrow' : 'custom'))" required>
                                <p class="field-error" x-show="errors.date" x-text="errors.date"></p>
                            </div>
                            <div>
                                <label class="label">Hora en que se reanuda el servicio</label>
                                <input type="time" class="input" x-model="closureForm.time" required>
                                <p class="field-error" x-show="errors.time" x-text="errors.time"></p>
                            </div>
                        </div>

                        <div>
                            <label class="label">Motivo o mensaje adicional <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="text" class="input" x-model="closureForm.reason" maxlength="255" placeholder="Ej. Cerrado por mantenimiento, día festivo o evento privado">
                            <p class="field-error" x-show="errors.reason" x-text="errors.reason"></p>
                        </div>

                        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                            <button type="submit" class="btn bg-amber-600 text-white hover:bg-amber-700 shadow-sm" :disabled="savingClosure">
                                <span x-text="savingClosure ? 'Guardando…' : (settings.closure?.is_closed ? 'Actualizar horario de cierre' : 'Cerrar temporalmente')"></span>
                            </button>
                        </div>
                    </form>

                    <!-- Vista previa del aviso público -->
                    <div class="lg:col-span-2">
                        <p class="label">Así lo verán tus clientes</p>
                        <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-950 shadow-sm">
                            <div class="flex items-start gap-3">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                <div>
                                    <p class="font-bold">Cerrado temporalmente</p>
                                    <p class="mt-0.5">
                                        El servicio se reanuda <strong x-text="closureLabel(closureForm.date, closureForm.time) || 'próximamente'"></strong>.
                                    </p>
                                    <p x-show="closureForm.reason" class="mt-1 text-xs text-amber-800" x-text="closureForm.reason"></p>
                                    <p class="mt-2 text-xs text-amber-800/90">
                                        Puedes agendar tu cita normalmente para horarios a partir de la reapertura.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- ======================================================== COMENTARIOS Y CALIFICACIONES -->
            <section x-show="!booting && section === 'reviews'">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Comentarios</h1>
                        <p class="text-sm text-slate-500">Reseñas verificadas de clientes con cita completada en tu estudio.</p>
                    </div>
                    <button type="button" @click="loadAdminReviews()" class="btn-light min-h-[42px] px-3.5 text-xs self-start sm:self-auto">
                        <svg class="h-4 w-4" :class="reviewsAdmin.loading && 'animate-spin'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/></svg>
                        Actualizar
                    </button>
                </div>

                <!-- Tarjetas resumen + distribución por estrellas -->
                <div class="mt-5 grid gap-4 md:grid-cols-3">
                    <div class="card p-5 flex items-center gap-4">
                        <div class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-soft text-2xl font-extrabold" style="color: #C8AA7E;">★</div>
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Calificación promedio</p>
                            <p class="mt-0.5 text-3xl font-extrabold text-slate-900" x-text="reviewsAdmin.summary.total > 0 ? Number(reviewsAdmin.summary.average || 0).toFixed(1) : '—'"></p>
                            <div class="mt-0.5 flex items-center gap-0.5 text-xs" style="color: #C8AA7E;">
                                <template x-for="st in 5" :key="'adm-avg-' + st">
                                    <span x-text="st <= Math.round(reviewsAdmin.summary.average || 0) ? '★' : '☆'"></span>
                                </template>
                            </div>
                        </div>
                    </div>

                    <div class="card p-5 flex flex-col justify-center space-y-2">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Total de reseñas</p>
                            <span class="text-2xl font-extrabold text-slate-900" x-text="reviewsAdmin.summary.total"></span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span>Sin responder</span>
                            <span class="badge" :class="(reviewsAdmin.summary.unreplied_count || 0) > 0 ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'"
                                  x-text="reviewsAdmin.summary.unreplied_count || 0"></span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-slate-500">
                            <span>Visibles en el portal</span>
                            <strong class="text-slate-800" x-text="reviewsAdmin.summary.visible_total ?? reviewsAdmin.summary.total"></strong>
                        </div>
                    </div>

                    <div class="card p-5 space-y-1.5">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Distribución por estrellas</p>
                        <template x-for="s in [5, 4, 3, 2, 1]" :key="'adm-dist-' + s">
                            <div class="flex items-center gap-2 text-xs">
                                <span class="w-8 shrink-0 font-bold text-slate-600" x-text="s + ' ★'"></span>
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full transition-all"
                                         :style="'width:' + (reviewsAdmin.summary.total > 0 ? Math.round(((reviewsAdmin.summary.distribution?.[s] || 0) / reviewsAdmin.summary.total) * 100) : 0) + '%; background-color:#C8AA7E;'"></div>
                                </div>
                                <span class="w-6 shrink-0 text-right font-semibold text-slate-500" x-text="reviewsAdmin.summary.distribution?.[s] || 0"></span>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Filtros: Todos · Sin responder · Por estrellas -->
                <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
                    <div class="inline-flex rounded-2xl bg-slate-100 p-1 text-xs font-bold">
                        <button type="button" @click="setReviewsFilter('all')"
                                class="rounded-xl px-3.5 py-2 transition"
                                :class="reviewsAdmin.filter === 'all' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Todos
                        </button>
                        <button type="button" @click="setReviewsFilter('unreplied')"
                                class="inline-flex items-center gap-1.5 rounded-xl px-3.5 py-2 transition"
                                :class="reviewsAdmin.filter === 'unreplied' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            <span>Sin responder</span>
                            <span class="rounded-full px-1.5 py-0.5 text-[10px] font-extrabold leading-none"
                                  :class="(reviewsAdmin.summary.unreplied_count || 0) > 0 ? 'bg-brand text-brand-contrast' : 'bg-slate-200 text-slate-600'"
                                  x-text="reviewsAdmin.summary.unreplied_count || 0"></span>
                        </button>
                    </div>

                    <div class="no-scrollbar flex items-center gap-1.5 overflow-x-auto text-xs font-bold">
                        <button type="button" @click="setReviewsRatingFilter('')"
                                class="shrink-0 rounded-xl border px-3 py-1.5 transition"
                                :class="reviewsAdmin.rating === '' ? 'border-brand bg-soft text-soft-contrast' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'">
                            Todas ★
                        </button>
                        <template x-for="st in [5, 4, 3, 2, 1]" :key="'rf-' + st">
                            <button type="button" @click="setReviewsRatingFilter(String(st))"
                                    class="shrink-0 rounded-xl border px-3 py-1.5 transition"
                                    :class="reviewsAdmin.rating === String(st) ? 'border-brand bg-soft text-soft-contrast' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                    x-text="st + ' ★'"></button>
                        </template>
                    </div>
                </div>

                <!-- Lista de reseñas -->
                <div class="mt-4 space-y-3">
                    <div x-show="reviewsAdmin.loading && !reviewsAdmin.items.length" class="card p-8 text-center text-xs text-slate-400">
                        Cargando comentarios…
                    </div>

                    <template x-for="rev in reviewsAdmin.items" :key="'adm-rev-' + rev.id">
                        <div class="card p-4 sm:p-5 space-y-3 transition" :class="!rev.is_visible && 'opacity-70'">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-extrabold text-slate-900" x-text="rev.client_name"></p>
                                        <span class="flex items-center gap-0.5 text-sm leading-none" style="color: #C8AA7E;">
                                            <template x-for="st in 5" :key="'ar-' + rev.id + '-' + st">
                                                <span x-text="st <= rev.rating ? '★' : '☆'"></span>
                                            </template>
                                        </span>
                                        <span class="badge text-[10px]"
                                              :class="rev.is_visible ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600'"
                                              x-text="rev.is_visible ? 'Visible' : 'Oculto'"></span>
                                        <span x-show="!rev.owner_reply" class="badge bg-amber-100 text-amber-800 text-[10px]">Sin responder</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        <span x-text="rev.service_name"></span> ·
                                        <span x-text="formatDateTime(rev.created_at)"></span>
                                    </p>
                                </div>

                                <!-- Controles: Responder + Visibilidad -->
                                <div class="flex flex-wrap items-center gap-2 shrink-0">
                                    <button type="button" @click="startReviewReply(rev)"
                                            class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft">
                                        <span x-text="rev.owner_reply ? 'Editar respuesta' : 'Responder'"></span>
                                    </button>
                                    <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs font-semibold text-slate-700">
                                        <span x-text="rev.is_visible ? 'Mostrar' : 'Oculto'"></span>
                                        <button type="button" @click="toggleReviewVisibility(rev)"
                                                class="relative inline-flex h-5 w-9 shrink-0 items-center rounded-full transition"
                                                :class="rev.is_visible ? 'bg-brand' : 'bg-slate-300'"
                                                :aria-label="rev.is_visible ? 'Ocultar comentario' : 'Mostrar comentario'">
                                            <span class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition"
                                                  :class="rev.is_visible ? 'translate-x-4' : 'translate-x-0.5'"></span>
                                        </button>
                                    </label>
                                </div>
                            </div>

                            <p class="text-sm leading-relaxed text-slate-700 whitespace-pre-line" x-text="rev.comment"></p>

                            <!-- Respuesta guardada -->
                            <div x-show="rev.owner_reply && reviewsAdmin.replyingId !== rev.id"
                                 class="rounded-2xl border border-brand/25 bg-soft/45 px-4 py-3 text-xs space-y-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="font-extrabold text-brand-ink">Tu respuesta pública</p>
                                    <span x-show="rev.replied_at" class="text-[11px] text-slate-400" x-text="formatDateTime(rev.replied_at)"></span>
                                </div>
                                <p class="text-slate-700 whitespace-pre-line" x-text="rev.owner_reply"></p>
                            </div>

                            <!-- Editor de respuesta -->
                            <form x-show="reviewsAdmin.replyingId === rev.id" x-transition
                                  @submit.prevent="saveReviewReply(rev)"
                                  class="rounded-2xl border border-brand/35 bg-slate-50/80 p-3.5 space-y-2.5">
                                <label class="label">Respuesta pública del estudio</label>
                                <textarea rows="3" class="input bg-white" x-model="reviewsAdmin.replyDraft" maxlength="1500"
                                          placeholder="Agradece a tu cliente o responde a su comentario…"></textarea>
                                <div class="flex justify-end gap-2">
                                    <button type="button" class="btn-light min-h-[38px] text-xs" @click="reviewsAdmin.replyingId = null">Cancelar</button>
                                    <button type="submit" class="btn-primary min-h-[38px] text-xs" :disabled="reviewsAdmin.savingReply"
                                            x-text="reviewsAdmin.savingReply ? 'Guardando…' : 'Guardar respuesta'"></button>
                                </div>
                            </form>
                        </div>
                    </template>

                    <div x-show="!reviewsAdmin.loading && !reviewsAdmin.items.length" class="card p-10 text-center space-y-2">
                        <div class="mx-auto grid h-12 w-12 place-items-center rounded-2xl bg-soft text-xl" style="color: #C8AA7E;">★</div>
                        <p class="text-sm font-bold text-slate-800">No hay comentarios para este filtro</p>
                        <p class="text-xs text-slate-500">Cuando tus clientes completen una cita podrán calificar tu servicio desde el portal.</p>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- ================================================================ MODALES -->
    <div x-show="modal" x-transition.opacity class="fixed inset-0 z-50 flex items-end justify-center bg-[#121214]/65 backdrop-blur-sm md:items-center md:p-4"
         @keydown.escape.window="closeModal()">
        <div class="bg-white shadow-2xl"
             :class="modal === 'chat' ? 'ms-chat-dialog' : 'ms-modal-dialog'"
             @click.outside="closeModal()">
            <div x-show="modal !== 'chat' && modal !== 'calendar_export' && modal !== 'public_qr'" class="flex min-h-0 flex-1 flex-col overflow-y-auto">

            <!-- ---------------------------------------------------- Modal de Bienvenida (una sola vez · has_seen_welcome) -->
            <template x-if="modal === 'welcome'">
                <div class="p-6 sm:p-7">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <span class="badge bg-soft text-soft-contrast">¡Bienvenido a MiStudio!</span>
                            <h2 class="mt-2 text-2xl font-extrabold tracking-tight text-slate-900">Todo listo para <span class="text-brand" x-text="settings.name"></span></h2>
                            <p class="mt-1 text-sm text-slate-500">Esto es todo lo que puedes lograr desde tu nuevo Panel Administrativo:</p>
                        </div>
                        <button type="button" @click="dismissWelcome()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar bienvenida">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2 text-sm">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                            <p class="font-bold text-slate-900">Agenda inteligente 24/7</p>
                            <p class="mt-1 text-xs text-slate-500 leading-relaxed">Configura tus horarios y servicios para recibir citas sin traslapes y compartir tu disponibilidad en historias.</p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                            <p class="font-bold text-slate-900">Cobros con Mercado Pago</p>
                            <p class="mt-1 text-xs text-slate-500 leading-relaxed">Conecta tu propia cuenta en Configuración para cobrar anticipos y productos directo a tu saldo.</p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                            <p class="font-bold text-slate-900">Tienda y pedidos</p>
                            <p class="mt-1 text-xs text-slate-500 leading-relaxed">Activa Productos y Promociones para vender artículos con folio de recolección o pago en línea.</p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                            <p class="font-bold text-slate-900">Enlace público, QR y Chat</p>
                            <p class="mt-1 text-xs text-slate-500 leading-relaxed">Comparte tu link único o código QR desde el botón Compartir del menú y atiende dudas directo por chat o llamada.</p>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-col gap-2 sm:flex-row sm:justify-end">
                        <button type="button" @click="dismissWelcome(); nav('settings')" class="btn-light">Ir a Configuración</button>
                        <button type="button" @click="dismissWelcome()" class="btn-primary px-6">¡Entendido, comenzar ahora!</button>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Términos y condiciones para Administradores -->
            <template x-if="modal === 'admin_terms'">
                <div class="p-6 sm:p-7">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <h2 class="text-lg font-extrabold text-slate-900">Términos y condiciones para administradores</h2>
                            <p class="text-xs text-slate-500">MiStudio · Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V.</p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="mt-4 space-y-3 text-xs sm:text-sm leading-relaxed text-slate-600">
                        <p><strong>1. Licencia y suscripción:</strong> El acceso al Panel Administrativo y Portal Público de <strong class="text-slate-800">MiStudio</strong> se otorga bajo suscripción mensual activa (o cortesía autorizada). La falta de pago, cancelación o contracargo puede suspender temporalmente el acceso hasta regularizar la cuenta.</p>
                        <p><strong>2. Responsabilidad del establecimiento:</strong> El titular del negocio es el único responsable de los servicios ofrecidos, precios, disponibilidad de agenda, calidad de atención, políticas de cancelación, entrega de productos y cumplimiento fiscal ante sus clientes finales.</p>
                        <p><strong>3. Cobros en línea (Mercado Pago) y pagos presenciales:</strong> Al vincular su cuenta propia mediante OAuth, los anticipos y pagos de productos se procesan directamente hacia la cuenta de Mercado Pago del establecimiento. Los pagos en efectivo o por transferencia directa en sucursal son acordados exclusivamente entre el cliente y el establecimiento; ante inasistencia o impuntualidad en reservas con pago en efectivo, el establecimiento podrá cancelar o liberar el turno conforme a sus políticas internas, sin responsabilidad para MiStudio.</p>
                        <div class="rounded-2xl border border-amber-200 bg-amber-50/75 p-3.5 text-amber-950 space-y-2">
                            <p class="font-extrabold text-slate-900">4. Procesamiento de Pagos en Línea y Comisiones de Terceros</p>
                            <ul class="ml-4 list-disc space-y-1.5">
                                <li><strong>Intermediación tecnológica:</strong> MiStudio proporciona la infraestructura tecnológica para gestionar reservas y ventas, pero no retiene ni procesa directamente los fondos de las ventas del Estudio; los pagos en línea se acreditan directamente en la cuenta de <strong>Mercado Pago</strong> vinculada por el Administrador.</li>
                                <li><strong>Comisiones exclusivas de Mercado Pago (0% para MiStudio / Nagual Tech Studio):</strong> Cada transacción aprobada en línea está sujeta a las tarifas y comisiones vigentes establecidas y cobradas <strong>única y exclusivamente por Mercado Pago México</strong> (como referencia estándar de Checkout Pro: entre <strong>2.95% y 3.49% + $4.00 MXN + 16% de IVA</strong> sobre la comisión según el plazo de liberación de dinero elegido en la cuenta del Estudio, más las sobretasas aplicables en caso de activar Meses Sin Intereses). <strong>Ni MiStudio ni Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio) cobran, retienen ni perciben comisión o porcentaje alguno sobre las ventas del Estudio.</strong></li>
                                <li><strong>Responsabilidad en fijación de precios:</strong> Es responsabilidad exclusiva del Administrador del Estudio contemplar dichas comisiones y retenciones fiscales aplicables al establecer los precios al público de sus servicios, membresías y productos dentro de la plataforma.</li>
                            </ul>
                        </div>
                        <p><strong>5. Política de reembolsos:</strong></p>
                        <ul class="ml-4 list-disc space-y-1.5">
                            <li><strong>Servicios y citas — sin reembolso:</strong> los anticipos y pagos completos de servicios <strong>no son reembolsables</strong>, ya que el horario, espacio y personal quedan apartados para el cliente. Cancelar una cita en el panel no genera ninguna devolución automática; cualquier excepción queda a criterio del establecimiento y debe gestionarse manualmente desde su cuenta de Mercado Pago.</li>
                            <li><strong>Productos — reembolso automático:</strong> al cancelar un pedido pagado en línea (por el cliente mientras esté <em>Pendiente</em>, o por el establecimiento en <em>Pendiente</em> o <em>Listo</em>), MiStudio solicita a Mercado Pago el <strong>reembolso total automático</strong> desde la cuenta del establecimiento y regresa las existencias al inventario. Si Mercado Pago rechaza el reembolso (por ejemplo, saldo insuficiente en la cuenta), el pedido <strong>no se cancela</strong> hasta resolverlo. El establecimiento es responsable de contar con saldo disponible para cubrir los reembolsos.</li>
                        </ul>
                        <p><strong>6. Cuentas de personal (Staff) y seguridad:</strong> El administrador es responsable de asignar y revocar oportunamente el acceso del personal desde la sección de Equipo. La autenticación y sesiones se gestionan de forma centralizada mediante <strong>ID · Access &amp; Identity</strong>.</p>
                        <p><strong>7. Uso aceptable y soporte:</strong> El chat directo, llamadas en la app y material multimedia deben utilizarse exclusivamente para fines lícitos del negocio. Para soporte técnico, facturación o aclaraciones escribe a <a href="mailto:contacto@mistudio.style" class="font-bold text-brand-ink hover:underline">contacto@mistudio.style</a>.</p>
                    </div>
                    <div class="mt-6 flex justify-end">
                        <button type="button" class="btn-primary px-6" @click="closeModal()">Entendido</button>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Política de privacidad (Admin) -->
            <template x-if="modal === 'admin_privacy'">
                <div class="p-6 sm:p-7">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                        <div>
                            <h2 class="text-lg font-extrabold text-slate-900">Política de privacidad</h2>
                            <p class="text-xs text-slate-500">MiStudio · Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V.</p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="mt-4 space-y-3 text-xs sm:text-sm leading-relaxed text-slate-600">
                        <p><strong>Aislamiento por estudio:</strong> Los expedientes de clientes, citas, pedidos, notas técnicas y conversaciones de chat de cada negocio se almacenan estrictamente aislados por identificador de establecimiento.</p>
                        <p><strong>Protección de credenciales:</strong> Los tokens OAuth de Mercado Pago se guardan encriptados (AES-256-GCM) en el servidor y nunca se exponen al navegador. Las contraseñas de administradores y personal se administran exclusivamente en <strong>ID · Access &amp; Identity</strong>.</p>
                        <p><strong>Contacto de privacidad:</strong> Para ejercer derechos de acceso, rectificación o eliminación de datos de tu cuenta comercial, contáctanos en <a href="mailto:contacto@mistudio.style" class="font-bold text-brand-ink hover:underline">contacto@mistudio.style</a>.</p>
                    </div>
                    <div class="mt-6 flex justify-end">
                        <button type="button" class="btn-primary px-6" @click="closeModal()">Entendido</button>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Mi cuenta y seguridad (ID · contraseña, cambio de correo OTP y respaldo) -->
            <template x-if="modal === 'account_security'">
                <div class="p-6">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-extrabold text-slate-900">Mi cuenta y seguridad</h2>
                                <span class="badge bg-soft text-soft-contrast" x-text="isStaffRole ? 'Personal (Staff)' : 'Administrador'"></span>
                            </div>
                            <p class="mt-0.5 truncate text-xs text-slate-500">
                                <span x-text="authUser?.email || 'Sesión local'"></span>
                                <span x-show="authUser?.recoveryEmail" x-text="' · Respaldo: ' + authUser.recoveryEmail"></span>
                            </p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Pestañas principales (Admin: Perfil | Pagos y plan) -->
                    <div x-show="!isStaffRole" class="mt-4 grid grid-cols-2 gap-1.5 rounded-2xl bg-slate-100 p-1 text-xs font-bold">
                        <button type="button" @click="account.tab = 'profile'; account.error = ''; account.success = ''"
                                class="rounded-xl px-2 py-2 transition"
                                :class="account.tab === 'profile' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Perfil
                        </button>
                        <button type="button" @click="account.tab = 'billing'; account.error = ''; account.success = ''; loadPaymentMethods()"
                                class="rounded-xl px-2 py-2 transition"
                                :class="account.tab === 'billing' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Pagos y plan
                        </button>
                    </div>

                    <!-- Sub-pestañas solo para Staff -->
                    <div x-show="isStaffRole" class="mt-3 grid grid-cols-3 gap-1.5 rounded-xl bg-slate-50 p-1 text-[11px] font-bold border border-slate-100">
                        <button type="button" @click="account.tab = 'password'; account.error = ''; account.success = ''"
                                class="rounded-lg px-2 py-1.5 transition"
                                :class="account.tab === 'password' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Actualizar contraseña
                        </button>
                        <button type="button" @click="account.tab = 'email'; account.error = ''; account.success = ''"
                                class="rounded-lg px-2 py-1.5 transition"
                                :class="account.tab === 'email' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Cambiar correo
                        </button>
                        <button type="button" @click="account.tab = 'recovery'; account.error = ''; account.success = ''; account.recovery.recoveryEmail = authUser?.recoveryEmail || account.recovery.recoveryEmail"
                                class="rounded-lg px-2 py-1.5 transition"
                                :class="account.tab === 'recovery' ? 'bg-white text-slate-900 shadow-2xs' : 'text-slate-500 hover:text-slate-800'">
                            Correo respaldo
                        </button>
                    </div>

                    <div x-show="account.error" class="mt-4 rounded-2xl bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700" x-text="account.error"></div>
                    <div x-show="account.success" class="mt-4 rounded-2xl bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800" x-text="account.success"></div>

                    <!-- TAB PERFIL: Vista resumen -> al dar "Editar datos" muestra Datos, Cambiar correo, Correo respaldo y Actualizar contraseña -->
                    <div x-show="!isStaffRole && account.tab === 'profile'" class="mt-4 space-y-4">
                        <div x-show="!account.profileEditing" class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 text-xs">
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Nombre del negocio</p>
                                    <p class="mt-0.5 text-sm font-bold text-slate-900" x-text="settings.name || '—'"></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Nombre del dueño</p>
                                    <p class="mt-0.5 text-sm font-bold text-slate-900" x-text="settings.owner_name || authUser?.name || '—'"></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Correo de la cuenta</p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-800 break-all" x-text="settings.owner_email || authUser?.email || '—'"></p>
                                </div>
                                <div>
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Teléfono / WhatsApp</p>
                                    <p class="mt-0.5 text-sm font-semibold text-slate-800" x-text="settings.owner_phone || settings.whatsapp_number || 'Sin registrar'"></p>
                                </div>
                            </div>
                            <div class="flex justify-end border-t border-slate-200/80 pt-3">
                                <button type="button" @click="account.profile = { name: settings.name || '', owner_name: settings.owner_name || authUser?.name || '', owner_phone: settings.owner_phone || settings.whatsapp_number || '' }; account.editSection = 'basic'; account.profileEditing = true; account.error = ''; account.success = ''"
                                        class="btn-primary py-2 px-4 text-xs">
                                    Editar datos
                                </button>
                            </div>
                        </div>

                        <!-- Modo edición del perfil: Datos · Cambiar correo · Correo respaldo · Actualizar contraseña -->
                        <div x-show="account.profileEditing" class="space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5 text-[11px] font-bold">
                                    <button type="button" @click="account.editSection = 'basic'; account.error = ''; account.success = ''"
                                            class="rounded-xl border px-2.5 py-1.5 transition"
                                            :class="account.editSection === 'basic' ? 'border-brand bg-soft/70 text-slate-900' : 'border-slate-200 text-slate-500 hover:bg-slate-50'">
                                        Datos
                                    </button>
                                    <button type="button" @click="account.editSection = 'email'; account.error = ''; account.success = ''"
                                            class="rounded-xl border px-2.5 py-1.5 transition"
                                            :class="account.editSection === 'email' ? 'border-brand bg-soft/70 text-slate-900' : 'border-slate-200 text-slate-500 hover:bg-slate-50'">
                                        Cambiar correo
                                    </button>
                                    <button type="button" @click="account.editSection = 'recovery'; account.recovery.recoveryEmail = authUser?.recoveryEmail || account.recovery.recoveryEmail; account.error = ''; account.success = ''"
                                            class="rounded-xl border px-2.5 py-1.5 transition"
                                            :class="account.editSection === 'recovery' ? 'border-brand bg-soft/70 text-slate-900' : 'border-slate-200 text-slate-500 hover:bg-slate-50'">
                                        Correo respaldo
                                    </button>
                                    <button type="button" @click="account.editSection = 'password'; account.error = ''; account.success = ''"
                                            class="rounded-xl border px-2.5 py-1.5 transition"
                                            :class="account.editSection === 'password' ? 'border-brand bg-soft/70 text-slate-900' : 'border-slate-200 text-slate-500 hover:bg-slate-50'">
                                        Actualizar contraseña
                                    </button>
                                </div>
                                <button type="button" @click="account.profileEditing = false; account.error = ''; account.success = ''"
                                        class="shrink-0 text-xs font-semibold text-slate-500 hover:text-slate-800">← Volver</button>
                            </div>

                            <form x-show="account.editSection === 'basic'" class="space-y-3" @submit.prevent="saveAccountProfile()">
                                <div>
                                    <label class="label">Nombre del negocio</label>
                                    <input type="text" class="input" x-model="account.profile.name" required maxlength="120">
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="label">Nombre del dueño</label>
                                        <input type="text" class="input" x-model="account.profile.owner_name" maxlength="120" placeholder="Tu nombre completo">
                                    </div>
                                    <div>
                                        <label class="label">Teléfono / WhatsApp</label>
                                        <input type="tel" class="input" x-model="account.profile.owner_phone" maxlength="30" placeholder="5215512345678">
                                    </div>
                                </div>
                                <div class="flex justify-end gap-2 pt-1">
                                    <button type="button" @click="account.profileEditing = false" class="btn-light py-2 text-xs">Cancelar</button>
                                    <button type="submit" class="btn-primary py-2 text-xs" :disabled="account.saving" x-text="account.saving ? 'Guardando…' : 'Guardar cambios'"></button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- TAB PAGOS Y PLAN: 1) Datos bancarios (desvincular MP con OTP) · 2) Suscripción · 3) Métodos de pago -->
                    <div x-show="!isStaffRole && account.tab === 'billing'" class="mt-4 space-y-4">
                        <!-- 1. Datos bancarios (Mercado Pago - Desvinculación segura con código por correo) -->
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <div class="flex items-center gap-2">
                                        <h3 class="text-sm font-extrabold text-slate-900">Datos bancarios (Mercado Pago)</h3>
                                        <span x-show="settings.mp_connected" class="badge bg-emerald-100 text-emerald-700">Vinculada</span>
                                        <span x-show="!settings.mp_connected" class="badge bg-slate-100 text-slate-500">Sin vincular</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500" x-show="settings.mp_connected">
                                        Cuenta conectada para cobrar citas y productos (ID: <span class="font-mono font-semibold text-slate-700" x-text="settings.mp_user_id || 'MP'"></span>).
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-500" x-show="!settings.mp_connected">
                                        Vincula tu cuenta de Mercado Pago desde Configuración para recibir cobros en línea.
                                    </p>
                                </div>
                                <button type="button" x-show="!settings.mp_connected" @click="closeModal(); nav('settings')"
                                        class="btn-light py-1.5 px-3 text-xs">
                                    Ir a vincular
                                </button>
                            </div>

                            <!-- Flujo seguro de desvinculación con código por correo -->
                            <div x-show="settings.mp_connected" class="border-t border-slate-100 pt-3">
                                <div x-show="account.mpDisconnect.step === 0" class="flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-[11px] text-slate-500">Por seguridad, para desvincular tu cuenta enviaremos un código de 6 dígitos a tu correo.</p>
                                    <button type="button" @click="requestMpDisconnectCode()" :disabled="account.mpDisconnect.busy"
                                            class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50">
                                        <span x-text="account.mpDisconnect.busy ? 'Enviando código…' : 'Desvincular cuenta'"></span>
                                    </button>
                                </div>
                                <form x-show="account.mpDisconnect.step === 1" @submit.prevent="confirmMpDisconnectCode()" class="space-y-2.5">
                                    <p class="text-xs text-slate-600">
                                        Ingresa el código de 6 dígitos enviado a <strong x-text="account.mpDisconnect.sentEmail"></strong>:
                                    </p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <input type="text" inputmode="numeric" maxlength="6" x-model="account.mpDisconnect.code"
                                               placeholder="000000" required
                                               class="input w-36 text-center font-mono text-base font-extrabold tracking-widest">
                                        <button type="submit" :disabled="account.mpDisconnect.busy"
                                                class="rounded-xl bg-rose-600 px-3.5 py-2 text-xs font-bold text-white hover:bg-rose-700 transition">
                                            <span x-text="account.mpDisconnect.busy ? 'Verificando…' : 'Confirmar desvinculación'"></span>
                                        </button>
                                        <button type="button" @click="account.mpDisconnect.step = 0" class="btn-light py-2 text-xs">Cancelar</button>
                                    </div>
                                </form>
                            </div>

                            <div x-show="account.mpDisconnect.step === 2" class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-xs text-amber-900 space-y-1.5">
                                <p class="font-bold">Cuenta desvinculada de MiStudio.</p>
                                <p>Si deseas revocar también el permiso desde tu panel de Mercado Pago:</p>
                                <a :href="account.mpDisconnect.mpAppsUrl" target="_blank" rel="noopener noreferrer"
                                   class="inline-flex items-center font-bold text-amber-950 underline">
                                    Abrir Aplicaciones conectadas en Mercado Pago ↗
                                </a>
                            </div>
                        </div>

                        <!-- 2. Apartado de Suscripción (periodos separados: Cortesía X días + Y días de suscripción) -->
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-extrabold text-slate-900">Suscripción</h3>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        Plan: <strong class="text-slate-800" x-text="settings.subscription_info?.plan_label || 'MiStudio Plus'"></strong> ·
                                        <span x-text="settings.subscription_info?.billing_label || ''"></span>
                                    </p>
                                </div>
                                <a :href="settings.subscription_info?.renew_url || 'https://mistudio.style/?renew=1'"
                                   target="_blank" rel="noopener noreferrer"
                                   class="btn-primary py-1.5 px-3 text-xs">
                                    Renovar / Cambiar plan ↗
                                </a>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5 text-center">
                                <div class="rounded-xl bg-amber-50/80 border border-amber-200/70 p-2.5">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-amber-700">Cortesía / Prueba</p>
                                    <p class="mt-0.5 text-base font-extrabold text-amber-950"
                                       x-text="(settings.subscription_info?.courtesy_days_left ?? 0) + ' días'"></p>
                                </div>
                                <div class="rounded-xl bg-emerald-50/80 border border-emerald-200/70 p-2.5">
                                    <p class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">Suscripción pagada</p>
                                    <p class="mt-0.5 text-base font-extrabold text-emerald-950"
                                       x-text="(settings.subscription_info?.paid_days_left ?? 0) + ' días'"></p>
                                </div>
                            </div>

                            <p class="text-[11px] text-slate-500 flex flex-wrap items-center justify-between gap-2">
                                <span>Próximo corte / vencimiento: <strong class="text-slate-700" x-text="settings.subscription_info?.expires_date_label || 'Sin vencimiento'"></strong></span>
                                <span class="font-semibold text-slate-700"
                                      x-text="'Total restante: ' + (settings.subscription_info?.days_left ?? '∞') + (settings.subscription_info?.days_left !== null ? ' días' : '')"></span>
                            </p>
                        </div>

                        <!-- 3. Método de pago (cuenta guardada + agregar otra; no permite quitar la única cuenta) -->
                        <div class="rounded-2xl border border-slate-200 p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-sm font-extrabold text-slate-900">Método de pago</h3>
                                    <p class="mt-0.5 text-[11px] text-slate-500">Cuenta registrada para tu membresía. Para quitar un método debes agregar otro primero.</p>
                                </div>
                                <button type="button" @click="account.pmAddOpen = !account.pmAddOpen"
                                        class="btn-light py-1.5 px-3 text-xs font-bold">
                                    <span x-text="account.pmAddOpen ? 'Cerrar' : '+ Agregar otra cuenta'"></span>
                                </button>
                            </div>

                            <div x-show="account.pmLoading" class="py-3 text-center text-xs text-slate-400">Cargando métodos de pago…</div>

                            <div x-show="!account.pmLoading" class="space-y-2">
                                <template x-for="pm in account.paymentMethods" :key="pm.id">
                                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-slate-200 bg-slate-50/70 px-3 py-2.5 text-xs">
                                        <div class="min-w-0">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-bold text-slate-900 truncate" x-text="pm.label"></span>
                                                <span x-show="pm.is_primary" class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Principal</span>
                                            </div>
                                            <p x-show="pm.account_hint" class="text-[11px] text-slate-500 truncate" x-text="pm.account_hint"></p>
                                        </div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <button type="button" x-show="!pm.is_primary" @click="setPrimaryPaymentMethod(pm.id)" :disabled="account.pmBusy"
                                                    class="btn-xs ring-slate-200 text-slate-700 hover:bg-white">
                                                Hacer principal
                                            </button>
                                            <button type="button" @click="removePaymentMethod(pm)"
                                                    :disabled="account.pmBusy || account.paymentMethods.length <= 1"
                                                    :title="account.paymentMethods.length <= 1 ? 'Registra otra cuenta o tarjeta antes de quitar la actual' : 'Quitar método de pago'"
                                                    class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50 disabled:opacity-40 disabled:cursor-not-allowed">
                                                Quitar
                                            </button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Formulario inline para agregar otro método de pago -->
                            <form x-show="account.pmAddOpen" @submit.prevent="submitAddPaymentMethod()"
                                  class="rounded-xl border border-brand/30 bg-soft/40 p-3 space-y-2.5 text-xs">
                                <div class="grid gap-2.5 sm:grid-cols-2">
                                    <div>
                                        <label class="label">Tipo de método</label>
                                        <select class="input py-2 text-xs" x-model="account.pmForm.method_type">
                                            <option value="mp_account">Cuenta Mercado Pago</option>
                                            <option value="card">Tarjeta (Débito / Crédito)</option>
                                            <option value="spei">Transferencia SPEI</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="label">Nombre / Etiqueta *</label>
                                        <input type="text" class="input py-2 text-xs" x-model="account.pmForm.label" required placeholder="Ej. Tarjeta BBVA o MP Personal">
                                    </div>
                                </div>
                                <div>
                                    <label class="label">Referencia (correo MP o últimos 4 dígitos)</label>
                                    <input type="text" class="input py-2 text-xs" x-model="account.pmForm.account_hint" placeholder="Ej. correo@ejemplo.com o •••• 4242">
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                    <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-700 cursor-pointer">
                                        <input type="checkbox" x-model="account.pmForm.set_primary" class="rounded border-slate-300 text-brand focus:ring-brand">
                                        <span>Marcar como principal</span>
                                    </label>
                                    <button type="submit" :disabled="account.pmBusy" class="btn-primary py-1.5 px-3.5 text-xs">
                                        <span x-text="account.pmBusy ? 'Guardando…' : 'Guardar método'"></span>
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Actualizar contraseña (solo Contraseña actual y Nueva contraseña) -->
                    <form x-show="(isStaffRole && account.tab === 'password') || (!isStaffRole && account.tab === 'profile' && account.profileEditing && account.editSection === 'password')" class="mt-4 space-y-3.5" @submit.prevent="submitAccountPassword()">
                        <div>
                            <label class="label">Contraseña actual</label>
                            <div class="relative">
                                <input :type="account.pw.showCurrent ? 'text' : 'password'" class="input pr-10" x-model="account.pw.currentPassword" required autocomplete="current-password" placeholder="••••••••">
                                <button type="button" @click="account.pw.showCurrent = !account.pw.showCurrent" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Mostrar u ocultar">
                                    <svg x-show="!account.pw.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="account.pw.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                        </div>
                        <div>
                            <label class="label">Nueva contraseña</label>
                            <div class="relative">
                                <input :type="account.pw.showNew ? 'text' : 'password'" class="input pr-10" x-model="account.pw.newPassword" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                                <button type="button" @click="account.pw.showNew = !account.pw.showNew" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Mostrar u ocultar">
                                    <svg x-show="!account.pw.showNew" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="account.pw.showNew" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3">
                            <button type="button" @click="logoutAllDevices()" class="btn-xs ring-rose-200 text-rose-600 hover:bg-rose-50">
                                Cerrar sesión en todos los dispositivos
                            </button>
                            <button type="submit" class="btn-primary py-2 text-xs" :disabled="account.saving" x-text="account.saving ? 'Actualizando…' : 'Actualizar contraseña'"></button>
                        </div>
                    </form>

                    <!-- TAB 2: Cambiar correo en 2 pasos (OTP de 6 dígitos) -->
                    <div x-show="(isStaffRole && account.tab === 'email') || (!isStaffRole && account.tab === 'profile' && account.profileEditing && account.editSection === 'email')" class="mt-4">
                        <form x-show="account.email.step === 1" class="space-y-3.5" @submit.prevent="submitRequestEmailChange()">
                            <div>
                                <label class="label">Nuevo correo electrónico</label>
                                <input type="email" class="input" x-model="account.email.newEmail" required placeholder="nuevo@tu-estudio.com">
                            </div>
                            <div>
                                <label class="label">Contraseña actual</label>
                                <div class="relative">
                                    <input :type="account.email.showCurrent ? 'text' : 'password'" class="input pr-10" x-model="account.email.currentPassword" required autocomplete="current-password" placeholder="••••••••">
                                    <button type="button" @click="account.email.showCurrent = !account.email.showCurrent" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Mostrar u ocultar">
                                        <svg x-show="!account.email.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                        <svg x-show="account.email.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                    </button>
                                </div>
                            </div>
                            <div>
                                <label class="label">¿Dónde quieres recibir el código de 6 dígitos?</label>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    <button type="button" @click="account.email.sendTo = 'new_email'"
                                            class="rounded-xl border p-2.5 text-left text-xs transition"
                                            :class="account.email.sendTo === 'new_email' ? 'border-brand bg-soft/60 font-bold text-slate-900 ring-1 ring-brand/25' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                                        En el nuevo correo
                                    </button>
                                    <button type="button" @click="account.email.sendTo = 'recovery_email'"
                                            :disabled="!authUser?.recoveryEmail"
                                            class="rounded-xl border p-2.5 text-left text-xs transition disabled:opacity-45"
                                            :class="account.email.sendTo === 'recovery_email' ? 'border-brand bg-soft/60 font-bold text-slate-900 ring-1 ring-brand/25' : 'border-slate-200 text-slate-600 hover:bg-slate-50'">
                                        <span class="block">En mi correo de respaldo</span>
                                        <span class="block truncate text-[10px] font-normal text-slate-400" x-text="authUser?.recoveryEmail || 'Configúralo primero'"></span>
                                    </button>
                                </div>
                            </div>
                            <div class="flex justify-end pt-1">
                                <button type="submit" class="btn-primary py-2 text-xs" :disabled="account.saving" x-text="account.saving ? 'Enviando código…' : 'Enviar código de verificación'"></button>
                            </div>
                        </form>

                        <form x-show="account.email.step === 2" class="space-y-3.5" @submit.prevent="submitConfirmEmailChange()">
                            <div class="rounded-2xl border border-brand/30 bg-soft/50 p-3.5 text-xs text-soft-contrast">
                                Ingresa el código de 6 dígitos enviado a <strong x-text="account.email.sentTo"></strong> para confirmar el cambio a <strong x-text="account.email.pendingEmail"></strong>. Válido por <span x-text="account.email.expiresInMinutes"></span> min (máximo 3 intentos).
                            </div>
                            <div>
                                <label class="label">Código de verificación (6 dígitos)</label>
                                <input type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code"
                                       class="input text-center font-mono text-xl font-extrabold tracking-[0.4em]"
                                       x-model="account.email.code" required placeholder="000000">
                            </div>
                            <div class="flex items-center justify-between gap-2 pt-1">
                                <button type="button" @click="account.email.step = 1; account.error = ''; account.success = ''" class="btn-light py-2 text-xs">
                                    Solicitar nuevo código
                                </button>
                                <button type="submit" class="btn-primary py-2 text-xs" :disabled="account.saving" x-text="account.saving ? 'Confirmando…' : 'Confirmar cambio de correo'"></button>
                            </div>
                        </form>
                    </div>

                    <!-- TAB 3: Correo de recuperación -->
                    <form x-show="(isStaffRole && account.tab === 'recovery') || (!isStaffRole && account.tab === 'profile' && account.profileEditing && account.editSection === 'recovery')" class="mt-4 space-y-3.5" @submit.prevent="submitRecoveryEmail()">
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                            Correo de recuperación actual: <strong class="text-slate-900" x-text="authUser?.recoveryEmail || 'Aún no configurado'"></strong>
                        </div>
                        <div>
                            <label class="label">Nuevo correo de recuperación</label>
                            <input type="email" class="input" x-model="account.recovery.recoveryEmail" required placeholder="respaldo@gmail.com">
                        </div>
                        <div>
                            <label class="label">Contraseña actual</label>
                            <div class="relative">
                                <input :type="account.recovery.showCurrent ? 'text' : 'password'" class="input pr-10" x-model="account.recovery.currentPassword" required autocomplete="current-password" placeholder="••••••••">
                                <button type="button" @click="account.recovery.showCurrent = !account.recovery.showCurrent" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Mostrar u ocultar">
                                    <svg x-show="!account.recovery.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="account.recovery.showCurrent" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                        </div>
                        <div class="flex justify-end pt-1">
                            <button type="submit" class="btn-primary py-2 text-xs" :disabled="account.saving" x-text="account.saving ? 'Guardando…' : 'Guardar correo de respaldo'"></button>
                        </div>
                    </form>
                </div>
            </template>

            <!-- ---------------------------------------------------- Alta y permisos de cuenta Staff en ID -->
            <template x-if="modal === 'staff_access'">
                <form class="p-6" @submit.prevent="submitStaffAccess()">
                    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-4">
                        <div class="min-w-0">
                            <h2 class="text-lg font-extrabold text-slate-900"
                                x-text="staffAccess.mode === 'permissions'
                                    ? 'Permisos de acceso · ' + (staffAccess.member?.name || '')
                                    : (staffAccess.mode === 'link'
                                        ? 'Acceso operativo para ' + (staffAccess.member?.name || '')
                                        : 'Crear cuenta de personal (Staff)')"></h2>
                            <p class="mt-0.5 text-xs text-slate-500"
                               x-text="staffAccess.mode === 'permissions'
                                    ? 'El personal solo verá en su menú y podrá operar los módulos marcados abajo.'
                                    : 'La cuenta se guarda en ID · Access & Identity con rol staff y acceso únicamente a los módulos que selecciones.'"></p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <div x-show="!staffAccess.tempPassword" class="mt-5 space-y-4">
                        <!-- Selector de miembro existente o nuevo colaborador (solo en modo 'create') -->
                        <div x-show="staffAccess.mode === 'create' && staffWithoutAccount.length > 0"
                             x-data="{ open: false }" @click.outside="open = false">
                            <label class="label">¿A quién se asignará esta cuenta?</label>
                            <div class="relative">
                                <button type="button" @click="open = !open" class="dropdown-trigger">
                                    <span class="truncate" x-text="selectedStaffAccountTargetLabel"></span>
                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.top class="dropdown-panel">
                                    <div class="max-h-52 overflow-y-auto p-1.5 space-y-0.5">
                                        <button type="button" @click="staffAccess.staff_id = ''; open = false"
                                                class="dropdown-item"
                                                :class="!staffAccess.staff_id ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                            <span>Nuevo colaborador (ej. Recepción / Caja)</span>
                                            <svg x-show="!staffAccess.staff_id" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        </button>
                                        <template x-for="m in staffWithoutAccount" :key="'st-pick-' + m.id">
                                            <button type="button" @click="staffAccess.staff_id = String(m.id); open = false"
                                                    class="dropdown-item"
                                                    :class="String(staffAccess.staff_id) === String(m.id) ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="truncate" x-text="m.name"></span>
                                                <svg x-show="String(staffAccess.staff_id) === String(m.id)" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Nombre del nuevo colaborador (solo cuando no se eligió un miembro existente) -->
                        <div x-show="staffAccess.mode === 'create' && !staffAccess.staff_id">
                            <label class="label">Nombre del colaborador</label>
                            <input type="text" class="input" x-model="staffAccess.name"
                                   :required="staffAccess.mode === 'create' && !staffAccess.staff_id"
                                   maxlength="120" placeholder="Ej. Sofía · Recepción">
                            <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                        </div>

                        <!-- Correo (en modos 'create' y 'link') -->
                        <div x-show="staffAccess.mode !== 'permissions'" class="space-y-3">
                            <div>
                                <label class="label">Correo electrónico del personal</label>
                                <input type="email" class="input" x-model="staffAccess.email"
                                       :required="staffAccess.mode !== 'permissions'"
                                       placeholder="recepcion@tu-estudio.com">
                                <p class="mt-1 text-xs text-slate-400">ID generará una contraseña temporal segura y le enviará un correo de bienvenida automáticamente.</p>
                                <p class="field-error" x-show="errors.email" x-text="errors.email"></p>
                            </div>
                            <div>
                                <label class="label">Correo de recuperación <span class="normal-case text-slate-400">(opcional)</span></label>
                                <input type="email" class="input" x-model="staffAccess.recovery_email"
                                       placeholder="respaldo@gmail.com">
                                <p class="field-error" x-show="errors.recovery_email" x-text="errors.recovery_email"></p>
                            </div>
                        </div>

                        <!-- Permisos granulares por módulo -->
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label class="label mb-0">Módulos permitidos en su panel</label>
                                <span class="text-[11px] font-semibold text-slate-400" x-text="(staffAccess.permissions?.length || 0) + ' seleccionados'"></span>
                            </div>
                            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                                <template x-for="opt in staffPermissionOptions" :key="'perm-opt-' + opt.key">
                                    <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition select-none"
                                           :class="(staffAccess.permissions || []).includes(opt.key) ? 'border-brand bg-soft/60 ring-1 ring-brand/25' : 'border-slate-200 hover:bg-slate-50'">
                                        <input type="checkbox"
                                               class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30"
                                               :checked="(staffAccess.permissions || []).includes(opt.key)"
                                               @change="toggleStaffPerm(opt.key)">
                                        <span class="min-w-0">
                                            <span class="block text-xs font-bold text-slate-900" x-text="opt.label"></span>
                                            <span class="block text-[11px] leading-snug text-slate-500" x-text="opt.hint"></span>
                                        </span>
                                    </label>
                                </template>
                            </div>
                            <p class="mt-2 text-[11px] text-slate-400">Configuración general, Mercado Pago y la gestión de personal/permisos nunca se otorgan a cuentas staff.</p>
                            <p class="field-error" x-show="errors.permissions" x-text="errors.permissions"></p>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" class="btn-light" @click="closeModal()">Cancelar</button>
                            <button type="submit" class="btn-primary" :disabled="staffAccess.saving"
                                    x-text="staffAccess.saving
                                        ? (staffAccess.mode === 'permissions' ? 'Guardando…' : 'Creando cuenta en ID…')
                                        : (staffAccess.mode === 'permissions' ? 'Guardar permisos' : 'Crear cuenta Staff')"></button>
                        </div>
                    </div>

                    <div x-show="staffAccess.tempPassword" class="mt-5 space-y-4">
                        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900">
                            <p class="font-bold">¡Cuenta Staff creada correctamente en ID!</p>
                            <p class="mt-1" x-show="staffAccess.emailSent">Se envió el correo de bienvenida con sus credenciales. También puedes compartirle esta contraseña temporal:</p>
                            <p class="mt-1" x-show="!staffAccess.emailSent">Comparte estas credenciales temporales con tu colaborador para que inicie sesión:</p>
                        </div>
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-2">
                            <div>
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Correo de acceso</p>
                                <p class="mt-0.5 font-mono text-sm font-semibold text-slate-800 select-all" x-text="staffAccess.email"></p>
                            </div>
                            <div class="border-t border-slate-200/80 pt-2">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Contraseña temporal</p>
                                <p class="mt-0.5 font-mono text-lg font-extrabold text-slate-900 select-all" x-text="staffAccess.tempPassword"></p>
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="button" class="btn-primary" @click="closeModal()">Listo</button>
                        </div>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Nueva cita / Retoque -->
            <template x-if="modal === 'appointment'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveAppointment()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="flex items-center gap-2 min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="apptForm.is_retouch ? 'Agendar retoque' : 'Nueva cita manual'"></h2>
                            <span x-show="apptForm.is_retouch" class="badge bg-amber-100 text-amber-800 shrink-0">Retoque</span>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div class="min-w-0 sm:col-span-2" x-data="{ open: false }" @click.outside="open = false">
                            <label class="label" x-text="apptForm.is_retouch ? 'Servicio al que se le hará retoque' : 'Servicio'"></label>
                            <div class="relative">
                                <button type="button" @click="open = !open" class="dropdown-trigger">
                                    <span class="truncate" x-text="selectedApptService ? `${selectedApptService.name} · ${Fmt.duration(selectedApptService.duration_minutes)} · ${Fmt.money(apptForm.is_retouch && selectedApptService.retouch_price != null ? selectedApptService.retouch_price : selectedApptService.price)}` : 'Selecciona un servicio…'"></span>
                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.top class="dropdown-panel">
                                            <div class="max-h-56 overflow-y-auto p-1.5 space-y-0.5">
                                        <template x-for="s in activeServices" :key="s.id">
                                            <button type="button" @click="onApptServiceSelect(s); open = false"
                                                    class="dropdown-item"
                                                    :class="Number(apptForm.service_id) === Number(s.id) ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="min-w-0 truncate">
                                                    <span class="block truncate" x-text="s.name"></span>
                                                    <span class="block text-[11px] font-normal opacity-75" x-text="s.category + ' · ' + Fmt.duration(s.duration_minutes)"></span>
                                                </span>
                                                <span class="inline-flex items-center gap-1.5 shrink-0">
                                                    <span class="text-xs font-bold text-brand" x-text="Fmt.money(apptForm.is_retouch && s.retouch_price != null ? s.retouch_price : s.price)"></span>
                                                    <svg x-show="Number(apptForm.service_id) === Number(s.id)" class="h-4 w-4 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                                </span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <p class="field-error" x-show="errors.service_id" x-text="errors.service_id"></p>
                        </div>
                        <div class="min-w-0 sm:col-span-2" x-data="{ open: false }" @click.outside="open = false">
                            <label class="label" x-text="staffLabel"></label>
                            <div class="relative">
                                <button type="button" @click="open = !open" class="dropdown-trigger">
                                    <span class="truncate" x-text="selectedApptStaffLabel"></span>
                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.top class="dropdown-panel">
                                            <div class="max-h-52 overflow-y-auto p-1.5 space-y-0.5">
                                        <button type="button" @click="apptForm.staff_id = ''; loadApptSlots(); open = false"
                                                class="dropdown-item"
                                                :class="!apptForm.staff_id ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                            <span>Cualquiera disponible</span>
                                            <svg x-show="!apptForm.staff_id" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        </button>
                                        <template x-for="m in activeStaff" :key="m.id">
                                            <button type="button" @click="apptForm.staff_id = String(m.id); loadApptSlots(); open = false"
                                                    class="dropdown-item"
                                                    :class="String(apptForm.staff_id) === String(m.id) ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="truncate" x-text="m.name"></span>
                                                <svg x-show="String(apptForm.staff_id) === String(m.id)" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                            <p class="field-error" x-show="errors.staff_id" x-text="errors.staff_id"></p>
                        </div>

                        <!-- Fila horizontal de fechas (misma estructura que agendar cita en cliente) -->
                        <div class="min-w-0 max-w-full sm:col-span-2">
                            <label class="label">Elige la fecha</label>
                            <div class="no-scrollbar flex w-full max-w-full gap-2 overflow-x-auto pb-2">
                                <template x-for="day in apptDays" :key="day">
                                    <button type="button" @click="selectApptDate(day)"
                                            class="flex w-16 shrink-0 flex-col items-center rounded-2xl border py-2.5 transition"
                                            :class="apptForm.date === day ? 'border-brand bg-brand text-brand-contrast shadow-md' : 'border-slate-200 bg-white hover:border-brand/50'">
                                        <span class="text-[11px] font-semibold uppercase opacity-85" x-text="day === today ? 'Hoy' : Fmt.weekdayShort(day)"></span>
                                        <span class="text-xl font-extrabold leading-tight my-0.5" x-text="Number(day.slice(8))"></span>
                                        <span class="text-[11px] opacity-85" x-text="Fmt.monthShort(day)"></span>
                                    </button>
                                </template>
                            </div>
                            <p class="field-error" x-show="errors.date" x-text="errors.date"></p>
                        </div>

                        <!-- Tabla de horarios libres (misma estructura que agendar cita en cliente) -->
                        <div class="min-w-0 sm:col-span-2 border-t border-slate-100 pt-3">
                            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-bold text-slate-800" x-text="apptForm.date ? Fmt.dateLong(apptForm.date) : 'Selecciona una fecha'"></p>
                                <span x-show="!apptSlotsLoading && apptSlots.length" class="text-xs text-slate-500" x-text="apptSlots.length + ' horario(s) disponible(s)'"></span>
                            </div>

                            <div x-show="apptSlotsLoading" class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                <template x-for="i in 8" :key="'as-' + i"><div class="h-10 animate-pulse rounded-xl bg-slate-100"></div></template>
                            </div>

                            <div x-show="!apptSlotsLoading && apptSlots.length" class="grid grid-cols-3 sm:grid-cols-4 gap-2 max-h-52 overflow-y-auto pr-0.5">
                                <template x-for="slot in apptSlots" :key="slot.start">
                                    <button type="button"
                                            @click="apptForm.start_time = slot.start"
                                            class="rounded-xl border py-2 text-xs sm:text-sm font-semibold transition active:scale-95"
                                            :class="apptForm.start_time === slot.start ? 'border-brand bg-brand text-brand-contrast shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:border-brand hover:bg-soft/50'"
                                            x-text="slot.start"></button>
                                </template>
                            </div>

                            <div x-show="!apptSlotsLoading && !apptSlots.length" class="rounded-2xl bg-slate-50 p-4 text-center text-xs text-slate-500">
                                <p class="font-bold text-slate-700" x-text="!apptForm.service_id ? 'Elige primero un servicio para ver horarios libres' : 'Sin horarios disponibles este día'"></p>
                                <p x-show="apptForm.service_id" class="mt-0.5">Prueba seleccionando otra fecha u otro especialista.</p>
                            </div>
                            <p class="field-error" x-show="errors.start_time" x-text="errors.start_time"></p>
                        </div>

                        <div class="relative sm:col-span-2">
                            <label class="label">Cliente</label>
                            <input class="input" x-model="apptForm.client_name" placeholder="Nombre (busca clientes existentes)" @input="suggestClientsDebounced(apptForm.client_name)" autocomplete="off">
                            <div x-show="clientSuggestions.length" class="absolute z-10 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg">
                                <template x-for="c in clientSuggestions" :key="c.id">
                                    <button type="button" class="flex w-full justify-between px-3 py-2 text-left text-sm hover:bg-slate-50" @click="pickClient(c)">
                                        <span class="font-medium" x-text="c.name"></span><span class="text-slate-400" x-text="Fmt.phone(c.phone)"></span>
                                    </button>
                                </template>
                            </div>
                            <p class="field-error" x-show="errors.client_name" x-text="errors.client_name"></p>
                        </div>
                        <!-- Precio editable y estado de pago (solo en modo Retoque) -->
                        <template x-if="apptForm.is_retouch">
                            <div class="sm:col-span-2 grid gap-4 sm:grid-cols-2 rounded-2xl border border-amber-200 bg-amber-50/50 p-4">
                                <div>
                                    <label class="label">Precio del retoque (MXN)</label>
                                    <input type="number" step="0.01" min="0" class="input bg-white" x-model="apptForm.custom_price" placeholder="0.00">
                                    <p class="mt-1 text-[11px] text-slate-500">Editable: es el monto que aplicará para esta cita.</p>
                                    <p class="field-error" x-show="errors.custom_price" x-text="errors.custom_price"></p>
                                </div>
                                <div>
                                    <label class="label">Estado de pago</label>
                                    <div class="mt-1 grid grid-cols-2 gap-2">
                                        <button type="button" @click="apptForm.payment_mode = 'paid'"
                                                class="rounded-xl border py-2.5 text-xs font-bold transition"
                                                :class="apptForm.payment_mode === 'paid' ? 'border-emerald-500 bg-emerald-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                            Pagado
                                        </button>
                                        <button type="button" @click="apptForm.payment_mode = 'unpaid'"
                                                class="rounded-xl border py-2.5 text-xs font-bold transition"
                                                :class="apptForm.payment_mode === 'unpaid' ? 'border-amber-500 bg-amber-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                            Por pagar
                                        </button>
                                    </div>
                                    <p class="mt-1 text-[11px] text-slate-500"
                                       x-text="apptForm.payment_mode === 'paid' ? 'Cita confirmada sin saldo pendiente.' : 'El cliente verá el retoque por pagar con su fecha límite.'"></p>
                                </div>
                            </div>
                        </template>

                        <div>
                            <label class="label">WhatsApp</label>
                            <input class="input" x-model="apptForm.client_phone" placeholder="10 dígitos">
                            <p class="field-error" x-show="errors.client_phone" x-text="errors.client_phone"></p>
                        </div>
                        <div x-show="!apptForm.is_retouch" x-data="{ open: false }" @click.outside="open = false">
                            <label class="label">Estado inicial</label>
                            <div class="relative">
                                <button type="button" @click="open = !open" class="dropdown-trigger">
                                    <span class="inline-flex items-center gap-2">
                                        <span class="h-2 w-2 rounded-full" :class="STATUS[apptForm.status]?.dot"></span>
                                        <span x-text="STATUS[apptForm.status]?.label || 'Confirmada'"></span>
                                    </span>
                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.bottom class="dropdown-panel bottom-full top-auto mt-0 mb-1.5">
                                            <div class="p-1.5 space-y-0.5">
                                        <template x-for="st in ['confirmed', 'pending', 'completed']" :key="st">
                                            <button type="button" @click="apptForm.status = st; open = false"
                                                    class="dropdown-item"
                                                    :class="apptForm.status === st ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="inline-flex items-center gap-2">
                                                    <span class="h-2 w-2 rounded-full" :class="STATUS[st].dot"></span>
                                                    <span x-text="STATUS[st].label"></span>
                                                </span>
                                                <svg x-show="apptForm.status === st" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <!-- Registro de pago manual (sin cobro en línea) para cita normal -->
                        <div x-show="!apptForm.is_retouch" class="min-w-0 sm:col-span-2 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5">
                            <label class="label">Pago de la cita <span class="normal-case text-slate-400">(solo registro, sin cobro en línea)</span></label>
                            <div class="mt-1.5 grid grid-cols-1 sm:grid-cols-3 gap-2">
                                <button type="button" @click="apptForm.payment_method = 'unpaid'"
                                        class="rounded-xl border py-2 px-3 text-xs font-bold transition"
                                        :class="(apptForm.payment_method || 'unpaid') === 'unpaid' ? 'border-slate-800 bg-slate-900 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                    Por pagar
                                </button>
                                <button type="button" @click="apptForm.payment_method = 'external'"
                                        class="rounded-xl border py-2 px-3 text-xs font-bold transition"
                                        :class="apptForm.payment_method === 'external' ? 'border-emerald-600 bg-emerald-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                    Pago externo / Efectivo
                                </button>
                                <button type="button" @click="apptForm.payment_method = 'transfer'"
                                        class="rounded-xl border py-2 px-3 text-xs font-bold transition"
                                        :class="apptForm.payment_method === 'transfer' ? 'border-emerald-600 bg-emerald-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'">
                                    Transferencia
                                </button>
                            </div>
                        </div>

                        <div class="min-w-0 sm:col-span-2">
                            <label class="label">Notas</label>
                            <textarea rows="2" class="input" x-model="apptForm.client_notes" maxlength="500"></textarea>
                        </div>
                        <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-2">
                            <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="apptForm.ignore_schedule">
                            Permitir fuera del horario laboral (requiere elegir <span class="lowercase" x-text="staffLabel"></span>)
                        </label>
                    </div>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cancelar</button>
                        <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Agendando…' : (apptForm.is_retouch ? 'Agendar retoque' : 'Agendar cita')"></button>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Producto -->
            <template x-if="modal === 'product'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveProduct()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="productForm.id ? (editMode.product ? 'Editar producto' : 'Detalle del producto') : 'Nuevo producto'"></h2>
                            <p x-show="productForm.id && !editMode.product" class="text-[11px] text-slate-400">Modo solo lectura</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="productForm.id && !editMode.product" @click="startEdit('product', 'productForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <fieldset :disabled="!editMode.product" class="grid gap-4 sm:grid-cols-2 min-w-0">
                        <div class="sm:col-span-2">
                            <label class="label">Foto del producto <span class="normal-case text-slate-400">(opcional)</span></label>
                            <div class="flex items-center gap-4">
                                <div class="grid h-20 w-24 shrink-0 place-items-center overflow-hidden rounded-2xl border border-dashed border-slate-300 bg-slate-50">
                                    <img x-show="productImagePreview || (!productImageRemoved && productForm.image_url)" :src="productImagePreview || productForm.image_url" alt="" class="h-full w-full object-cover">
                                    <span x-show="!productImagePreview && (productImageRemoved || !productForm.image_url)" class="text-xs text-slate-400">Sin foto</span>
                                </div>
                                <div class="space-y-1.5">
                                    <label class="btn-light cursor-pointer py-2">
                                        <input type="file" accept="image/*" class="sr-only" @change="onProductImageChange($event)">
                                        <span x-text="(productImagePreview || (!productImageRemoved && productForm.image_url)) ? 'Cambiar foto' : 'Elegir foto'"></span>
                                    </label>
                                    <button type="button" x-show="productImagePreview || (!productImageRemoved && productForm.image_url)" class="block text-xs font-medium text-rose-600 hover:underline" @click="removeProductImage()">Quitar foto</button>
                                    <p class="text-[11px] text-slate-400">Se guarda al presionar <strong>Guardar producto</strong>.</p>
                                </div>
                            </div>
                            <p class="field-error" x-show="errors.file_product" x-text="errors.file_product"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Nombre del producto</label>
                            <input class="input" x-model="productForm.name" maxlength="120" required>
                            <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                        </div>
                        <div>
                            <label class="label">Precio</label>
                            <input type="number" step="0.01" min="0" class="input" x-model="productForm.price" required>
                            <p class="mt-1 text-[11px] leading-snug text-slate-500">Recuerda contemplar la comisión de Mercado Pago (~3.49% + $4 + IVA) si vendes en línea.</p>
                            <p class="field-error" x-show="errors.price" x-text="errors.price"></p>
                        </div>
                        <div>
                            <label class="label">Cantidad disponible (stock)</label>
                            <input type="number" step="1" min="0" max="999999" class="input" x-model="productForm.stock_quantity" required placeholder="Ej. 10">
                            <p class="field-error" x-show="errors.stock_quantity" x-text="errors.stock_quantity"></p>
                        </div>
                        <div class="sm:col-span-2 flex items-center">
                            <label class="flex items-center gap-2 text-sm text-slate-600">
                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="productForm.is_active"> Visible en el portal
                            </label>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Descripción</label>
                            <textarea rows="3" class="input" x-model="productForm.description" maxlength="2000" placeholder="Características, presentación o uso del producto..."></textarea>
                            <p class="field-error" x-show="errors.description" x-text="errors.description"></p>
                        </div>
                    </fieldset>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <template x-if="editMode.product">
                            <div class="flex w-full sm:w-auto justify-end gap-2">
                                <button type="button" class="btn-light min-h-[44px]" @click="productForm.id ? cancelEdit('product', 'productForm') : closeModal()">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!editMode.product">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                        </template>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Nueva Categoría -->
            <template x-if="modal === 'category'">
                <form class="p-6" @submit.prevent="saveCategory()">
                    <h2 class="text-lg font-bold text-slate-900">Nueva categoría de servicios</h2>
                    <p class="mt-0.5 text-xs text-slate-500">Aparecerá en la lista desplegable al crear o editar tus servicios.</p>
                    <div class="mt-5">
                        <label class="label">Nombre de la categoría</label>
                        <input class="input" x-model="categoryForm.name" maxlength="80" placeholder="Ej. Cortes, Barba, Faciales, Tratamientos…" required autofocus>
                        <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                    </div>
                    <div x-show="serviceCategories.length" class="mt-4">
                        <p class="label">Categorías actuales</p>
                        <div class="mt-1.5 flex flex-wrap gap-1.5">
                            <template x-for="cat in serviceCategories" :key="cat.id">
                                <span class="badge bg-soft text-soft-contrast" x-text="cat.name + ' (' + cat.services_count + ')'"></span>
                            </template>
                        </div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="btn-light" @click="closeCategoryModal()">Cancelar</button>
                        <button type="submit" class="btn-primary" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar categoría'"></button>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Servicio -->
            <template x-if="modal === 'service'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveService()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="serviceForm.id ? (editMode.service ? 'Editar servicio' : 'Detalle del servicio') : 'Nuevo servicio'"></h2>
                            <p x-show="serviceForm.id && !editMode.service" class="text-[11px] text-slate-400">Modo solo lectura</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="serviceForm.id && !editMode.service" @click="startEdit('service', 'serviceForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <fieldset :disabled="!editMode.service" class="grid gap-4 sm:grid-cols-2 min-w-0">
                        <div class="sm:col-span-2">
                            <label class="label">Nombre</label>
                            <input class="input" x-model="serviceForm.name" maxlength="120">
                            <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                        </div>
                        <div class="sm:col-span-2" x-data="{ open: false }" @click.outside="open = false">
                            <label class="label">Categoría</label>
                            <div class="relative">
                                <button type="button" @click="open = !open" class="dropdown-trigger">
                                    <span class="truncate" :class="!serviceForm.category && 'text-slate-400'" x-text="serviceForm.category || 'Selecciona una categoría…'"></span>
                                    <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.top class="dropdown-panel">
                                            <div class="max-h-52 overflow-y-auto p-1.5 space-y-0.5">
                                        <template x-for="c in categories" :key="c">
                                            <button type="button" @click="serviceForm.category = c; open = false"
                                                    class="dropdown-item"
                                                    :class="serviceForm.category === c ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="truncate" x-text="c"></span>
                                                <svg x-show="serviceForm.category === c" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                            </button>
                                        </template>
                                        <p x-show="!categories.length" class="px-3 py-2.5 text-xs text-slate-400">Aún no hay categorías creadas.</p>
                                    </div>
                                </div>
                            </div>
                            <p class="field-error" x-show="errors.category" x-text="errors.category"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Descripción</label>
                            <textarea rows="2" class="input" x-model="serviceForm.description" maxlength="2000"></textarea>
                            <p class="field-error" x-show="errors.description" x-text="errors.description"></p>
                        </div>
                        <div>
                            <label class="label">Precio del servicio</label>
                            <input type="number" step="0.01" min="0" class="input" x-model="serviceForm.price">
                            <p class="field-error" x-show="errors.price" x-text="errors.price"></p>
                        </div>
                        <div x-show="settings.enable_retouch">
                            <label class="label">Precio del retoque <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="number" step="0.01" min="0" class="input" x-model="serviceForm.retouch_price" placeholder="Ej. 250.00">
                            <p class="field-error" x-show="errors.retouch_price" x-text="errors.retouch_price"></p>
                        </div>
                        <div>
                            <label class="label">Duración (min)</label>
                            <input type="number" min="5" max="720" step="5" class="input" x-model.number="serviceForm.duration_minutes">
                            <p class="field-error" x-show="errors.duration_minutes" x-text="errors.duration_minutes"></p>
                        </div>
                        <div>
                            <label class="label">Limpieza / buffer (min)</label>
                            <input type="number" min="0" max="240" step="5" class="input" x-model.number="serviceForm.buffer_minutes">
                            <p class="field-error" x-show="errors.buffer_minutes" x-text="errors.buffer_minutes"></p>
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 pb-2.5 text-sm text-slate-600">
                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="serviceForm.is_active"> Visible en el portal
                            </label>
                        </div>
                        <p class="rounded-xl bg-slate-50 p-3 text-xs text-slate-500 sm:col-span-2">
                            Bloque ocupado en agenda: <strong x-text="Fmt.duration((+serviceForm.duration_minutes || 0) + (+serviceForm.buffer_minutes || 0))"></strong>
                            (servicio + limpieza). El cliente ve solo la duración del servicio.
                        </p>
                    </fieldset>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <template x-if="editMode.service">
                            <div class="flex w-full sm:w-auto justify-end gap-2">
                                <button type="button" class="btn-light min-h-[44px]" @click="serviceForm.id ? cancelEdit('service', 'serviceForm') : closeModal()">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!editMode.service">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                        </template>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Profesional -->
            <template x-if="modal === 'staff'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveStaff()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="staffForm.id ? (editMode.staff ? 'Editar ' + staffLabel.toLowerCase() : 'Detalle de ' + staffLabel.toLowerCase()) : ('Nuevo ' + staffLabel.toLowerCase())"></h2>
                            <p x-show="staffForm.id && !editMode.staff" class="text-[11px] text-slate-400">Modo solo lectura</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="staffForm.id && !editMode.staff" @click="startEdit('staff', 'staffForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <fieldset :disabled="!editMode.staff" class="grid gap-4 sm:grid-cols-2 min-w-0">
                        <div class="sm:col-span-2">
                            <label class="label">Nombre</label>
                            <input class="input" x-model="staffForm.name" maxlength="120">
                            <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Especialidades <span class="normal-case text-slate-400">(en orden de lista)</span></label>
                            <div class="space-y-2">
                                <template x-for="(spec, idx) in staffForm.specialties" :key="idx">
                                    <div class="flex items-center gap-2">
                                        <span class="w-5 shrink-0 text-right text-xs font-bold text-slate-400" x-text="(idx + 1) + '.'"></span>
                                        <input type="text" class="input flex-1" x-model="staffForm.specialties[idx]"
                                               @keydown.enter.prevent="addSpecialty()"
                                               maxlength="120" placeholder="Ej. Atención personalizada, Tratamientos, Diseño...">
                                        <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-25"
                                                :disabled="idx === 0" @click="moveSpecialty(idx, -1)" title="Subir" aria-label="Subir">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 15 7-7 7 7"/></svg>
                                        </button>
                                        <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-100 hover:text-slate-700 disabled:opacity-25"
                                                :disabled="idx === staffForm.specialties.length - 1" @click="moveSpecialty(idx, 1)" title="Bajar" aria-label="Bajar">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                        </button>
                                        <button type="button" class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600"
                                                @click="removeSpecialty(idx)" title="Quitar" aria-label="Quitar">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>
                            <button type="button" class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-slate-600 hover:text-slate-900" @click="addSpecialty()">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" d="M12 5v14M5 12h14"/></svg>
                                Agregar otra especialidad
                            </button>
                            <p class="field-error" x-show="errors.specialty" x-text="errors.specialty"></p>
                        </div>
                        <!-- Foto de perfil (archivo de imagen) -->
                        <div class="sm:col-span-2">
                            <label class="label">Foto de perfil <span class="normal-case text-slate-400">(opcional)</span></label>
                            <div class="flex items-center gap-4">
                                <div class="grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-full border border-dashed border-slate-300 bg-slate-50">
                                    <img x-show="staffAvatarPreview || (!staffAvatarRemoved && staffForm.avatar_url)" :src="staffAvatarPreview || staffForm.avatar_url" alt="Foto de perfil" class="h-full w-full object-cover">
                                    <span x-show="!staffAvatarPreview && (staffAvatarRemoved || !staffForm.avatar_url)" class="text-base font-bold text-slate-400" x-text="Fmt.initials(staffForm.name)"></span>
                                </div>
                                <div class="space-y-1.5">
                                    <label class="btn-light cursor-pointer py-2">
                                        <input type="file" accept="image/*" class="sr-only" @change="onStaffAvatarChange($event)">
                                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-8-4-4m0 0L8 8m4-4v12"/></svg>
                                        <span x-text="(staffAvatarPreview || (!staffAvatarRemoved && staffForm.avatar_url)) ? 'Cambiar foto' : 'Elegir foto'"></span>
                                    </label>
                                    <button type="button" x-show="staffAvatarPreview || (!staffAvatarRemoved && staffForm.avatar_url)" class="block text-xs font-medium text-rose-600 hover:underline" @click="removeStaffAvatar()">Quitar foto</button>
                                    <p class="text-xs text-slate-400">JPG, PNG, WEBP, GIF, AVIF, SVG… máx. 5 MB. Se aplica al presionar <strong>Guardar</strong>.</p>
                                </div>
                            </div>
                            <p class="field-error" x-show="errors.file_staff" x-text="errors.file_staff"></p>
                        </div>

                        <div>
                            <label class="label">Comisión (%)</label>
                            <input type="number" min="0" max="100" step="0.5" class="input" x-model="staffForm.commission_rate">
                            <p class="field-error" x-show="errors.commission_rate" x-text="errors.commission_rate"></p>
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 pb-2.5 text-sm text-slate-600">
                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="staffForm.is_active"> Recibe reservas
                            </label>
                        </div>

                        <!-- Contacto y redes sociales opcionales -->
                        <div class="border-t border-slate-100 pt-4 sm:col-span-2">
                            <p class="text-sm font-bold text-slate-900">Contacto y redes sociales <span class="font-normal text-slate-400">(opcional)</span></p>
                            <p class="text-xs text-slate-400">Solo se mostrarán los íconos de las redes que llenes. Puedes escribir <strong>@usuario</strong> o pegar el link.</p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">WhatsApp / Teléfono <span class="normal-case text-slate-400">(opcional)</span></label>
                            <input type="tel" class="input" x-model="staffForm.phone" inputmode="tel" placeholder="10 dígitos">
                            <p class="field-error" x-show="errors.phone" x-text="errors.phone"></p>
                        </div>
                        <template x-for="social in socialNetworks" :key="social.key">
                            <div>
                                <label class="label" x-text="social.label"></label>
                                <input class="input" x-model="staffForm[social.key]" :placeholder="social.placeholder">
                                <p class="field-error" x-show="errors[social.key]" x-text="errors[social.key]"></p>
                            </div>
                        </template>

                        <!-- Tipo de horario: Completo vs Personalizado -->
                        <div class="border-t border-slate-100 pt-4 sm:col-span-2">
                            <label class="label">Horario de trabajo</label>
                            <div class="mt-1.5 grid gap-2.5 sm:grid-cols-2">
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                                       :class="staffForm.use_business_schedule ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                                    <input type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30"
                                           :checked="staffForm.use_business_schedule"
                                           @change="staffForm.use_business_schedule = true">
                                    <span class="text-sm">
                                        <span class="block font-semibold text-slate-900">Horario completo</span>
                                        <span class="block text-xs text-slate-500">Usa el horario general del negocio</span>
                                    </span>
                                </label>
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                                       :class="!staffForm.use_business_schedule ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                                    <input type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30"
                                           :checked="!staffForm.use_business_schedule"
                                           @change="staffForm.use_business_schedule = false">
                                    <span class="text-sm">
                                        <span class="block font-semibold text-slate-900">Horario personalizado</span>
                                        <span class="block text-xs text-slate-500">Define sus propios días y descansos</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- Editor de horario personalizado inline -->
                        <div x-show="!staffForm.use_business_schedule" class="sm:col-span-2">
                            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200">
                                <template x-for="day in staffForm.days" :key="day.day_of_week">
                                    <div class="p-3 space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <label class="flex items-center gap-2 text-sm font-semibold">
                                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.enabled">
                                                <span x-text="day.label"></span>
                                            </label>
                                            <span x-show="!day.enabled" class="text-xs font-medium text-slate-400">No labora</span>
                                            <button type="button" x-show="day.enabled" class="text-xs font-semibold text-brand hover:underline" @click="copyDayToList(staffForm.days, day)" title="Copiar a los demás días activos">Copiar a todos</button>
                                        </div>
                                        <template x-if="day.enabled">
                                            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center text-sm">
                                                <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                                    <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.start_time">
                                                    <span class="text-center text-xs text-slate-400">a</span>
                                                    <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.end_time">
                                                </div>
                                                <label class="flex items-center gap-1.5 text-xs font-medium text-slate-500 sm:ml-2">
                                                    <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.has_break"> Descanso
                                                </label>
                                                <template x-if="day.has_break">
                                                    <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                                        <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_start">
                                                        <span class="text-center text-xs text-slate-400">a</span>
                                                        <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_end">
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                        <p class="field-error" x-show="dayFieldError(errors, _staffScheduleIndex, day.day_of_week)" x-text="dayFieldError(errors, _staffScheduleIndex, day.day_of_week)"></p>
                                    </div>
                                </template>
                            </div>
                            <p class="field-error" x-show="errors.schedules" x-text="errors.schedules"></p>
                        </div>
                    </fieldset>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <template x-if="editMode.staff">
                            <div class="flex w-full sm:w-auto justify-end gap-2">
                                <button type="button" class="btn-light min-h-[44px]" @click="staffForm.id ? cancelEdit('staff', 'staffForm') : closeModal()">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!editMode.staff">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                        </template>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Horario semanal -->
            <template x-if="modal === 'schedule'">
                <form class="p-6" @submit.prevent="saveSchedule()">
                    <h2 class="text-lg font-bold text-slate-900">Horario de <span x-text="scheduleForm.staff?.name"></span></h2>
                    <p class="text-sm text-slate-500">Elige si sigue el horario general del negocio o define su horario personalizado.</p>

                    <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                               :class="scheduleForm.use_business_schedule ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                            <input type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30"
                                   :checked="scheduleForm.use_business_schedule"
                                   @change="scheduleForm.use_business_schedule = true">
                            <span class="text-sm">
                                <span class="block font-semibold text-slate-900">Horario completo</span>
                                <span class="block text-xs text-slate-500">Usa el horario general del negocio</span>
                            </span>
                        </label>
                        <label class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition"
                               :class="!scheduleForm.use_business_schedule ? 'border-brand bg-soft/60 ring-2 ring-brand/20' : 'border-slate-200 hover:bg-slate-50'">
                            <input type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30"
                                   :checked="!scheduleForm.use_business_schedule"
                                   @change="scheduleForm.use_business_schedule = false">
                            <span class="text-sm">
                                <span class="block font-semibold text-slate-900">Horario personalizado</span>
                                <span class="block text-xs text-slate-500">Configura días y descansos propios</span>
                            </span>
                        </label>
                    </div>

                    <div x-show="scheduleForm.use_business_schedule" class="mt-4 rounded-2xl bg-sky-50 p-4 text-sm text-sky-900">
                        Este miembro usará automáticamente el <strong>horario general del negocio</strong> configurado en <strong>Apariencia</strong>.
                    </div>

                    <div x-show="!scheduleForm.use_business_schedule" class="mt-5 divide-y divide-slate-100 rounded-2xl border border-slate-200">
                        <template x-for="day in scheduleForm.days" :key="day.day_of_week">
                            <div class="p-3 space-y-2.5">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="flex items-center gap-2 text-sm font-semibold">
                                        <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.enabled">
                                        <span x-text="day.label"></span>
                                    </label>
                                    <span x-show="!day.enabled" class="text-xs font-medium text-slate-400">No labora</span>
                                    <button type="button" x-show="day.enabled" class="text-xs font-semibold text-brand hover:underline" @click="copyScheduleToAll(day)" title="Copiar a los demás días activos">Copiar a todos</button>
                                </div>
                                <template x-if="day.enabled">
                                    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center text-sm">
                                        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                            <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.start_time">
                                            <span class="text-center text-xs text-slate-400">a</span>
                                            <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.end_time">
                                        </div>
                                        <label class="flex items-center gap-1.5 text-xs font-medium text-slate-500 sm:ml-2">
                                            <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="day.has_break"> Descanso
                                        </label>
                                        <template x-if="day.has_break">
                                            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-2 sm:inline-flex">
                                                <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_start">
                                                <span class="text-center text-xs text-slate-400">a</span>
                                                <input type="time" class="input w-full sm:w-28 py-1.5" x-model="day.break_end">
                                            </div>
                                        </template>
                                    </div>
                                </template>
                                <p class="field-error" x-show="scheduleError(day)" x-text="scheduleError(day)"></p>
                            </div>
                        </template>
                    </div>
                    <p class="field-error" x-show="errors.schedules" x-text="errors.schedules"></p>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="btn-light" @click="closeModal()">Cancelar</button>
                        <button type="submit" class="btn-primary" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar horario'"></button>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Expediente integral del cliente -->
            <template x-if="modal === 'client' && clientForm">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveClient()">
                    <!-- Cabecera fija + pestañas -->
                    <div class="ms-modal-header border-b border-slate-100 px-4 sm:px-5 pt-4 pb-3 space-y-3">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex min-w-0 items-center gap-3">
                                <div x-data="{ broken: false }"
                                     class="grid h-11 w-11 sm:h-12 sm:w-12 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-sm font-extrabold text-brand-contrast shadow-xs ring-1 ring-black/5">
                                    <img x-show="clientForm.avatar_url && !broken" :src="clientForm.avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                    <span x-show="!clientForm.avatar_url || broken" x-text="Fmt.initials(clientForm.name)"></span>
                                </div>
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="text-base sm:text-lg font-extrabold text-slate-900 truncate" x-text="clientForm.name || 'Detalle del cliente'"></h2>
                                        <span x-show="clientForm.has_active_membership" class="badge bg-violet-100 text-violet-800 shrink-0">Membresía activa</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-500">
                                        <span x-text="clientForm.appointments_count"></span> citas ·
                                        <span x-text="clientForm.no_show_count"></span> inasistencias ·
                                        desde <span x-text="Fmt.dateShort(clientForm.created_at?.slice(0, 10))"></span>
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button type="button" x-show="clientDossierTab === 'summary' && !editMode.client" @click="startEdit('client', 'clientForm')"
                                        class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                    Editar
                                </button>
                                <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" x-show="settings.enable_retouch" @click="openNewRetouch(clientForm)" class="btn-xs min-h-[34px] ring-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100">
                                Retoque
                            </button>
                            <button type="button" @click="openClientChat(clientForm)" class="btn-xs min-h-[34px] ring-brand/40 text-brand hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                                Chat
                            </button>
                            <a :href="Fmt.wa(clientForm.phone.replace(/\D/g, '').length === 10 ? '52' + clientForm.phone.replace(/\D/g, '') : clientForm.phone.replace(/\D/g, ''))" target="_blank" rel="noopener" class="btn-xs min-h-[34px] inline-flex items-center ring-emerald-200 text-emerald-700 hover:bg-emerald-50">WhatsApp</a>
                        </div>

                        <!-- Pestañas del expediente integral (5 pestañas) -->
                        <div class="no-scrollbar flex gap-1 overflow-x-auto rounded-2xl bg-slate-100 p-1 text-xs font-bold">
                            <button type="button" @click="clientDossierTab = 'summary'"
                                    class="shrink-0 rounded-xl py-2 px-3 transition"
                                    :class="clientDossierTab === 'summary' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                                Datos y notas
                            </button>
                            <button type="button" @click="clientDossierTab = 'appointments'"
                                    class="shrink-0 rounded-xl py-2 px-3 transition"
                                    :class="clientDossierTab === 'appointments' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                                Citas (<span x-text="(clientForm.appointments || []).length"></span>)
                            </button>
                            <button type="button" @click="clientDossierTab = 'loyalty'"
                                    class="shrink-0 rounded-xl py-2 px-3 transition"
                                    :class="clientDossierTab === 'loyalty' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                                Tarjetas de lealtad
                            </button>
                            <button type="button" @click="clientDossierTab = 'memberships'"
                                    class="shrink-0 rounded-xl py-2 px-3 transition"
                                    :class="clientDossierTab === 'memberships' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                                Membresías
                            </button>
                            <button type="button" x-show="settings.enable_products" @click="clientDossierTab = 'orders'"
                                    class="shrink-0 rounded-xl py-2 px-3 transition"
                                    :class="clientDossierTab === 'orders' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                                Compras (<span x-text="(clientForm.orders || []).length"></span>)
                            </button>
                        </div>
                    </div>

                    <!-- Cuerpo desplazable de altura fija -->
                    <div class="ms-modal-body px-4 sm:px-5 py-4 space-y-4">
                    <!-- TAB 1: DATOS Y NOTAS TÉCNICAS (limpio, sin tarjetas encima) -->
                    <div x-show="clientDossierTab === 'summary'" class="space-y-4">
                        <fieldset :disabled="!editMode.client" class="grid grid-cols-1 gap-4 sm:grid-cols-2 min-w-0">
                            <div>
                                <label class="label">Nombre</label>
                                <input class="input" x-model="clientForm.name" maxlength="120">
                                <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                            </div>
                            <div>
                                <label class="label">WhatsApp</label>
                                <input class="input" x-model="clientForm.phone">
                                <p class="field-error" x-show="errors.phone" x-text="errors.phone"></p>
                            </div>
                            <div class="sm:col-span-2">
                                <label class="label">Notas técnicas internas</label>
                                <textarea rows="5" class="input" x-model="clientForm.technical_notes" maxlength="5000" placeholder="Ej. Preferencias del cliente, indicaciones especiales, alergias o notas de servicio…"></textarea>
                                <p class="mt-1 text-xs text-slate-400">Solo visible para tu equipo. Aparece en la agenda junto a cada cita.</p>
                                <p class="field-error" x-show="errors.technical_notes" x-text="errors.technical_notes"></p>
                            </div>
                        </fieldset>
                    </div>

                    <!-- TAB 2: HISTORIAL DE CITAS Y SERVICIOS -->
                    <div x-show="clientDossierTab === 'appointments'" class="divide-y divide-slate-100 rounded-2xl border border-slate-200 text-sm">
                        <template x-for="h in (clientForm.appointments || [])" :key="h.id">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 px-3.5 py-2.5">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <p class="truncate font-bold text-slate-900" x-text="h.service_name"></p>
                                        <span x-show="h.is_retouch" class="badge bg-amber-100 text-amber-800 text-[10px]">Retoque</span>
                                        <span x-show="h.payment_method === 'membership'" class="badge bg-violet-100 text-violet-800 text-[10px]">Membresía</span>
                                        <span x-show="h.payment_method === 'cash_on_site'" class="badge bg-amber-50 text-amber-700 text-[10px]">Efectivo</span>
                                        <span x-show="h.payment_method === 'transfer_on_site' || h.payment_method === 'transfer'" class="badge bg-sky-50 text-sky-700 text-[10px]">Transferencia</span>
                                    </div>
                                    <p class="text-xs text-slate-500" x-text="Fmt.dateShort(h.appointment_date) + ' · ' + h.start_time + ' – ' + h.end_time + ' · ' + h.staff_name"></p>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span class="text-xs font-extrabold text-slate-800" x-text="h.payment_method === 'membership' ? '$0 (Membresía)' : Fmt.money(h.total_price)"></span>
                                    <span class="badge shrink-0" :class="STATUS[h.status]?.cls" x-text="h.status_label"></span>
                                </div>
                            </div>
                        </template>
                        <p x-show="!(clientForm.appointments || []).length" class="p-6 text-center text-xs text-slate-400">Sin citas registradas.</p>
                    </div>

                    <!-- TAB 3: TARJETAS DE LEALTAD (RESUMEN VERDE + BITÁCORA DE SELLOS Y CANJES) -->
                    <div x-show="clientDossierTab === 'loyalty'" class="space-y-4">
                        <div x-show="(clientForm.loyalty_cards || []).length" class="grid gap-3 sm:grid-cols-2">
                            <template x-for="lc in (clientForm.loyalty_cards || [])" :key="'tab-lc-' + lc.loyalty_card_id">
                                <div class="rounded-2xl border border-emerald-200 bg-emerald-50/50 p-3.5 text-xs space-y-1.5">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="badge bg-emerald-600 text-white text-[10px]" x-text="lc.ready_to_redeem ? 'Lista para canjear' : 'Tarjeta de lealtad'"></span>
                                        <span class="font-extrabold text-emerald-800" x-text="lc.current_stamps + ' de ' + lc.stamps_required"></span>
                                    </div>
                                    <p class="font-extrabold text-sm text-slate-900" x-text="lc.title"></p>
                                    <p class="text-slate-600" x-text="lc.service_name + ' · ' + lc.reward_description"></p>
                                    <p class="text-slate-600">Canjes acumulados: <strong x-text="lc.redemptions_count"></strong></p>
                                </div>
                            </template>
                        </div>
                        <p x-show="!(clientForm.loyalty_cards || []).length" class="rounded-2xl border border-slate-200 bg-slate-50/60 p-5 text-center text-xs text-slate-400">Sin tarjetas de lealtad activas.</p>

                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Bitácora de sellos y canjes</h3>
                            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 text-xs">
                                <template x-for="ev in (clientForm.loyalty_events || [])" :key="'ev-' + ev.id">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1 px-3.5 py-2.5">
                                        <div>
                                            <span class="badge mr-1.5" :class="ev.event_type === 'redeem' ? 'bg-emerald-600 text-white' : 'bg-soft text-soft-contrast'"
                                                  x-text="ev.event_type === 'redeem' ? 'Canje' : 'Sello'"></span>
                                            <strong class="text-slate-900" x-text="ev.card_title"></strong>
                                            <span class="text-slate-400" x-text="' · ' + ev.service_name"></span>
                                            <p class="mt-0.5 text-slate-500" x-text="ev.notes || (ev.source === 'auto' ? 'Automático' : 'Manual')"></p>
                                        </div>
                                        <span class="text-slate-400 shrink-0" x-text="formatDateTime(ev.created_at)"></span>
                                    </div>
                                </template>
                                <p x-show="!(clientForm.loyalty_events || []).length" class="p-4 text-center text-slate-400">Sin movimientos de lealtad aún.</p>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 4: MEMBRESÍAS (RESUMEN + HISTORIAL DE CITAS CON MEMBRESÍA) -->
                    <div x-show="clientDossierTab === 'memberships'" class="space-y-4">
                        <div x-show="(clientForm.memberships || []).length" class="grid gap-3">
                            <template x-for="m in (clientForm.memberships || [])" :key="'tab-m-' + m.id">
                                <div class="rounded-2xl border p-3.5 text-xs space-y-1.5"
                                     :class="m.status === 'active' ? 'border-violet-200 bg-violet-50/50' : 'border-slate-200 bg-slate-50/70'">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="badge text-[10px]"
                                              :class="m.status === 'active' ? 'bg-violet-600 text-white' : 'bg-slate-200 text-slate-700'"
                                              x-text="m.status === 'active' ? 'Membresía activa' : (m.status === 'exhausted' ? 'Agotada' : 'Vencida')"></span>
                                        <span class="font-extrabold text-violet-800" x-text="m.sessions_remaining + ' de ' + m.sessions_total + ' disponibles'"></span>
                                    </div>
                                    <p class="font-extrabold text-sm text-slate-900" x-text="m.membership_name"></p>
                                    <p class="text-slate-600">Servicio incluido: <strong class="text-slate-800" x-text="m.service_name"></strong> · Usadas: <strong x-text="m.sessions_used + ' / ' + m.sessions_total"></strong></p>
                                    <p class="text-slate-600">
                                        <span x-show="membershipDurationInfo(m).totalDays">Vigencia: <strong x-text="membershipDurationInfo(m).totalDays + ' días'"></strong> · </span>
                                        <strong class="text-slate-800" x-text="membershipDurationInfo(m).remainingLabel"></strong>
                                    </p>
                                </div>
                            </template>
                        </div>
                        <p x-show="!(clientForm.memberships || []).length" class="rounded-2xl border border-slate-200 bg-slate-50/60 p-5 text-center text-xs text-slate-400">Sin membresías registradas.</p>

                        <div>
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 mb-2">Citas agendadas con membresía</h3>
                            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 text-xs">
                                <template x-for="mh in (clientForm.appointments || []).filter(x => x.client_membership_id || x.payment_method === 'membership')" :key="'m-appt-' + mh.id">
                                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 px-3.5 py-2.5">
                                        <div class="min-w-0">
                                            <p class="truncate font-bold text-slate-900" x-text="mh.service_name"></p>
                                            <p class="text-slate-500" x-text="Fmt.dateShort(mh.appointment_date) + ' · ' + mh.start_time + ' – ' + mh.end_time + ' · ' + mh.staff_name"></p>
                                        </div>
                                        <span class="badge shrink-0" :class="STATUS[mh.status]?.cls" x-text="mh.status_label"></span>
                                    </div>
                                </template>
                                <p x-show="!(clientForm.appointments || []).some(x => x.client_membership_id || x.payment_method === 'membership')" class="p-4 text-center text-slate-400">Sin citas agendadas con membresía aún.</p>
                            </div>
                        </div>
                    </div>

                    <!-- TAB 5: COMPRAS DE PRODUCTOS -->
                    <div x-show="clientDossierTab === 'orders' && settings.enable_products" class="divide-y divide-slate-100 rounded-2xl border border-slate-200 text-xs">
                        <template x-for="o in (clientForm.orders || [])" :key="'co-' + o.id">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-1.5 px-3.5 py-2.5">
                                <div>
                                    <p class="font-mono font-bold text-slate-900" x-text="o.order_code"></p>
                                    <p class="text-slate-500" x-text="formatDateTime(o.created_at)"></p>
                                </div>
                                <div class="flex items-center gap-2">
                                    <span class="font-extrabold text-slate-900" x-text="Fmt.money(o.total_amount)"></span>
                                    <span class="badge" :class="ORDER_STATUS[o.status]?.cls || 'bg-slate-100 text-slate-600'" x-text="ORDER_STATUS[o.status]?.label || o.status"></span>
                                </div>
                            </div>
                        </template>
                        <p x-show="!(clientForm.orders || []).length" class="p-6 text-center text-slate-400">Sin compras registradas.</p>
                    </div>
                    </div>

                    <!-- Pie fijo (sin duplicar botón Editar) -->
                    <div class="ms-modal-footer flex flex-col-reverse sm:flex-row sm:justify-end gap-2 border-t border-slate-100 px-4 sm:px-5 py-3.5">
                        <template x-if="clientDossierTab === 'summary' && editMode.client">
                            <div class="flex flex-col-reverse sm:flex-row gap-2 w-full sm:w-auto justify-end">
                                <button type="button" class="btn-light min-h-[44px]" @click="cancelEdit('client', 'clientForm')">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!(clientDossierTab === 'summary' && editMode.client)">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()" x-text="chatReturnClient ? '← Volver al chat' : 'Cerrar'"></button>
                        </template>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Tarjeta de Lealtad -->
            <template x-if="modal === 'loyalty_card'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveLoyaltyCard()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="loyaltyForm.id ? (editMode.loyalty ? 'Editar tarjeta de lealtad' : 'Detalle de tarjeta de lealtad') : 'Nueva tarjeta de lealtad'"></h2>
                            <p x-show="loyaltyForm.id && !editMode.loyalty" class="text-[11px] text-slate-400">Modo solo lectura</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="loyaltyForm.id && !editMode.loyalty" @click="startEdit('loyalty', 'loyaltyForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <fieldset :disabled="!editMode.loyalty" class="grid gap-4 sm:grid-cols-2 min-w-0">
                        <div class="sm:col-span-2">
                            <label class="label">Título de la tarjeta</label>
                            <input class="input" x-model="loyaltyForm.title" maxlength="140" required placeholder="Ej. Club de Cortes Frecuentes">
                            <p class="field-error" x-show="errors.title" x-text="errors.title"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Servicio participante</label>
                            <select class="input" x-model="loyaltyForm.service_id" required>
                                <option value="">Selecciona un servicio…</option>
                                <template x-for="s in activeServices" :key="'lsvc-' + s.id">
                                    <option :value="s.id" x-text="s.name + ' · ' + Fmt.money(s.price)"></option>
                                </template>
                            </select>
                            <p class="field-error" x-show="errors.service_id" x-text="errors.service_id"></p>
                        </div>
                        <div>
                            <label class="label">Servicios para llenar tarjeta</label>
                            <input type="number" min="1" max="50" class="input" x-model.number="loyaltyForm.stamps_required" required>
                        </div>
                        <div>
                            <label class="label">Modo de validación del sello</label>
                            <select class="input" x-model="loyaltyForm.validation_mode">
                                <option value="auto">Automático (al completar cita)</option>
                                <option value="manual">Manual (escaneando QR en sucursal)</option>
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Recompensa al completarla</label>
                            <input class="input" x-model="loyaltyForm.reward_description" maxlength="200" required placeholder="Ej. 6to corte totalmente gratis">
                            <p class="field-error" x-show="errors.reward_description" x-text="errors.reward_description"></p>
                        </div>
                        <div class="sm:col-span-2 rounded-2xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                            <label class="flex items-center gap-2 text-sm font-semibold text-slate-800">
                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="loyaltyForm.unlimited_redemptions">
                                El cliente puede volver a iniciar su tarjeta de nuevo al canjearla (sin límite)
                            </label>
                            <div x-show="!loyaltyForm.unlimited_redemptions">
                                <label class="label">¿Cuántas veces puede completar y canjear esta tarjeta cada cliente?</label>
                                <input type="number" min="1" max="1000" class="input bg-white" x-model.number="loyaltyForm.max_redemptions" placeholder="Ej. 1 (solo una vez), 2, 3…">
                            </div>
                        </div>
                        <div class="sm:col-span-2 rounded-2xl border border-slate-200 p-3.5 space-y-3">
                            <label class="label">Estilo del sello al completarse cada servicio</label>
                            <div class="grid grid-cols-3 gap-2">
                                <button type="button" @click="loyaltyForm.stamp_icon_type = 'check'"
                                        class="inline-flex items-center justify-center gap-1.5 rounded-xl border py-2 px-2 text-xs font-bold transition"
                                        :class="loyaltyForm.stamp_icon_type === 'check' ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-600'">
                                    <span class="grid h-5 w-5 shrink-0 place-items-center rounded-full bg-emerald-500 text-white">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="#FFFFFF" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    </span>
                                    <span>Palomita verde</span>
                                </button>
                                <button type="button" @click="loyaltyForm.stamp_icon_type = 'preset'; if (!loyaltyForm.stamp_icon_value) loyaltyForm.stamp_icon_value = 'star'"
                                        class="rounded-xl border py-2 text-xs font-bold transition"
                                        :class="loyaltyForm.stamp_icon_type === 'preset' ? 'border-brand bg-soft text-soft-contrast' : 'border-slate-200 bg-white text-slate-600'">
                                    Ícono predefinido
                                </button>
                                <button type="button" @click="loyaltyForm.stamp_icon_type = 'custom'"
                                        class="rounded-xl border py-2 text-xs font-bold transition"
                                        :class="loyaltyForm.stamp_icon_type === 'custom' ? 'border-brand bg-soft text-soft-contrast' : 'border-slate-200 bg-white text-slate-600'">
                                    Imagen / Logo
                                </button>
                            </div>
                            <div x-show="loyaltyForm.stamp_icon_type === 'preset'" class="flex flex-wrap gap-2">
                                <template x-for="ic in [{k:'star',l:'★ Estrella'},{k:'heart',l:'♥ Corazón'},{k:'crown',l:'♛ Corona'},{k:'sparkles',l:'✦ Brillo'},{k:'scissors',l:'✂ Tijeras'},{k:'diamond',l:'◆ Diamante'},{k:'flower',l:'✿ Flor'}]" :key="ic.k">
                                    <button type="button" @click="loyaltyForm.stamp_icon_value = ic.k"
                                            class="rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                                            :class="loyaltyForm.stamp_icon_value === ic.k ? 'border-brand bg-brand text-brand-contrast' : 'border-slate-200 bg-white text-slate-700'"
                                            x-text="ic.l"></button>
                                </template>
                            </div>
                            <div x-show="loyaltyForm.stamp_icon_type === 'custom'" class="flex items-center gap-3">
                                <img x-show="loyaltyForm.stamp_icon_value && loyaltyForm.stamp_icon_value.startsWith('/')" :src="loyaltyForm.stamp_icon_value" alt="Sello" class="h-12 w-12 rounded-full object-cover ring-2 ring-brand/40">
                                <label class="btn-light cursor-pointer py-2 text-xs">
                                    <input type="file" accept="image/png,image/jpeg,image/webp" class="sr-only" @change="uploadLoyaltyStampIcon($event)">
                                    <span>Subir imagen de sello</span>
                                </label>
                            </div>
                        </div>
                    </fieldset>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <template x-if="editMode.loyalty">
                            <div class="flex w-full sm:w-auto justify-end gap-2">
                                <button type="button" class="btn-light min-h-[44px]" @click="loyaltyForm.id ? cancelEdit('loyalty', 'loyaltyForm') : closeModal()">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!editMode.loyalty">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                        </template>
                    </div>
                </form>
            </template>

            <!-- ---------------------------------------------------- Escáner QR de Lealtad -->
            <template x-if="modal === 'loyalty_scanner'">
                <div class="flex h-full min-h-0 flex-col">
                    <div class="ms-modal-header flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900">Escanear QR de Lealtad</h2>
                            <p class="text-xs text-slate-500">Apunta al código QR del cliente para validar un sello o confirmar un canje.</p>
                        </div>
                        <button type="button" @click="closeQrScanner()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="ms-modal-body px-5 py-4 space-y-4">

                    <div x-show="!qrScan.result" class="space-y-3">
                        <div id="loyalty-qr-reader" class="w-full overflow-hidden rounded-2xl border border-slate-200 bg-slate-950 min-h-[240px]"></div>
                        <p x-show="qrScan.cameraError" class="rounded-xl bg-amber-50 p-3 text-xs text-amber-800" x-text="qrScan.cameraError"></p>
                        <form @submit.prevent="inspectQrToken(qrScan.manualToken)" class="flex gap-2">
                            <input type="text" class="input flex-1 text-xs font-mono" x-model="qrScan.manualToken" placeholder="O pega el código QR (MS-LOY-…)">
                            <button type="submit" class="btn-primary text-xs shrink-0" :disabled="qrScan.loading">Buscar</button>
                        </form>
                    </div>

                    <div x-show="qrScan.result" class="space-y-4">
                        <div class="rounded-2xl border p-4 space-y-2" :class="qrScan.result?.ready_to_redeem ? 'border-emerald-300 bg-emerald-50/70' : 'border-slate-200 bg-slate-50'">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-400" x-text="qrScan.result?.card?.title"></p>
                                    <p class="text-base font-extrabold text-slate-900" x-text="qrScan.result?.client?.name"></p>
                                    <p class="text-xs text-slate-500" x-text="Fmt.phone(qrScan.result?.client?.phone || '')"></p>
                                </div>
                                <span class="badge" :class="qrScan.result?.ready_to_redeem ? 'bg-emerald-600 text-white' : 'bg-soft text-soft-contrast'"
                                      x-text="qrScan.result?.ready_to_redeem ? 'Listo para canjear' : ((qrScan.result?.current_stamps || 0) + ' / ' + (qrScan.result?.stamps_required || 0) + ' sellos')"></span>
                            </div>
                            <p class="text-xs text-slate-700"><strong>Recompensa:</strong> <span x-text="qrScan.result?.card?.reward_description"></span></p>
                        </div>

                        <div>
                            <p class="text-xs font-bold text-slate-700 mb-1.5">Historial de sellos del ciclo actual</p>
                            <div class="max-h-40 overflow-y-auto divide-y divide-slate-100 rounded-xl border border-slate-200 text-xs">
                                <template x-for="(ev, idx) in (qrScan.result?.history || [])" :key="ev.id">
                                    <div class="flex items-center justify-between px-3 py-2">
                                        <span class="font-semibold text-slate-700" x-text="'Sello #' + (idx + 1) + ' (' + (ev.source === 'auto' ? 'Automático' : 'Manual') + ')'"></span>
                                        <span class="text-slate-500" x-text="formatDateTime(ev.created_at)"></span>
                                    </div>
                                </template>
                                <p x-show="!(qrScan.result?.history || []).length" class="p-3 text-center text-slate-400">Aún sin sellos en este ciclo.</p>
                            </div>
                        </div>

                        <!-- Confirmación única tras sellar o canjear (evita doble clic) -->
                        <div x-show="qrScan.actionDone"
                             class="rounded-2xl border border-emerald-300 bg-emerald-50 p-3.5 text-center text-xs text-emerald-900 space-y-1">
                            <p class="font-extrabold text-sm" x-text="qrScan.actionMessage"></p>
                            <p class="text-[11px] text-emerald-800">Acción registrada correctamente en el historial del cliente.</p>
                        </div>
                    </div>
                    </div>
                    <div x-show="qrScan.result" class="ms-modal-footer flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 border-t border-slate-100 px-5 py-3.5">
                        <button type="button" class="btn-light min-h-[44px] text-xs" @click="resetQrScanner()">Escanear otro QR</button>
                        <div class="flex flex-col sm:flex-row gap-2">
                            <button type="button" x-show="qrScan.actionDone" @click="closeQrScanner()" class="btn-primary min-h-[44px] text-xs">
                                Listo · Cerrar
                            </button>
                            <button type="button" x-show="!qrScan.actionDone && qrScan.result?.can_stamp" @click="confirmQrStamp()" :disabled="qrScan.busy"
                                    class="btn-primary min-h-[44px] text-xs">
                                <span x-text="qrScan.busy ? 'Validando…' : 'Validar sello (+1)'"></span>
                            </button>
                            <button type="button" x-show="!qrScan.actionDone && qrScan.result?.can_redeem" @click="confirmQrRedeem()" :disabled="qrScan.busy"
                                    class="btn-primary min-h-[44px] bg-emerald-600 hover:bg-emerald-700 text-xs">
                                <span x-text="qrScan.busy ? 'Canjeando…' : 'Confirmar canje'"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Membresía -->
            <template x-if="modal === 'membership'">
                <form class="flex h-full min-h-0 flex-col" @submit.prevent="saveMembership()">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900" x-text="membershipForm.id ? (editMode.membership ? 'Editar membresía' : 'Detalle de membresía') : 'Nueva membresía'"></h2>
                            <p x-show="membershipForm.id && !editMode.membership" class="text-[11px] text-slate-400">Modo solo lectura</p>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <button type="button" x-show="membershipForm.id && !editMode.membership" @click="startEdit('membership', 'membershipForm')"
                                    class="btn-xs min-h-[36px] border-brand/40 bg-soft/60 text-brand-ink hover:bg-soft inline-flex items-center gap-1">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Z"/></svg>
                                Editar
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>
                    <div class="ms-modal-body px-5 py-4">
                    <fieldset :disabled="!editMode.membership" class="grid gap-4 sm:grid-cols-2 min-w-0">
                        <div class="sm:col-span-2">
                            <label class="label">Nombre de la membresía</label>
                            <input class="input" x-model="membershipForm.name" maxlength="140" required placeholder="Ej. Membresía Mensual 4 Cortes">
                            <p class="field-error" x-show="errors.name" x-text="errors.name"></p>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Servicio incluido</label>
                            <select class="input" x-model="membershipForm.service_id" required>
                                <option value="">Selecciona un servicio…</option>
                                <template x-for="s in activeServices" :key="'msvc-' + s.id">
                                    <option :value="s.id" x-text="s.name + ' · ' + Fmt.money(s.price)"></option>
                                </template>
                            </select>
                            <p class="field-error" x-show="errors.service_id" x-text="errors.service_id"></p>
                        </div>
                        <div>
                            <label class="label">Sesiones incluidas</label>
                            <input type="number" min="1" max="100" class="input" x-model.number="membershipForm.sessions_count" required>
                        </div>
                        <div>
                            <label class="label">Precio total (MXN)</label>
                            <input type="number" step="0.01" min="1" class="input" x-model="membershipForm.price" required placeholder="Ej. 850.00">
                        </div>
                        <div>
                            <label class="label">Vigencia (días)</label>
                            <input type="number" min="1" max="365" class="input" x-model.number="membershipForm.validity_days" required placeholder="30, 60, 90">
                        </div>
                        <div class="flex items-end">
                            <label class="flex items-center gap-2 pb-2.5 text-sm text-slate-600">
                                <input type="checkbox" class="rounded border-slate-300 text-brand focus:ring-brand/30" x-model="membershipForm.is_active"> Visible en el portal
                            </label>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="label">Descripción <span class="normal-case text-slate-400">(opcional)</span></label>
                            <textarea rows="2" class="input" x-model="membershipForm.description" maxlength="500" placeholder="Beneficios o condiciones de la membresía…"></textarea>
                        </div>
                    </fieldset>
                    </div>
                    <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                        <template x-if="editMode.membership">
                            <div class="flex w-full sm:w-auto justify-end gap-2">
                                <button type="button" class="btn-light min-h-[44px]" @click="membershipForm.id ? cancelEdit('membership', 'membershipForm') : closeModal()">Cancelar</button>
                                <button type="submit" class="btn-primary min-h-[44px]" :disabled="saving" x-text="saving ? 'Guardando…' : 'Guardar cambios'"></button>
                            </div>
                        </template>
                        <template x-if="!editMode.membership">
                            <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                        </template>
                    </div>
                </form>
            </template>
            <!-- ---------------------------------------------------- Selector rápido: + Nuevo chat -->
            <template x-if="modal === 'new_chat'">
                <div class="flex h-full min-h-0 flex-col">
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                        <div class="min-w-0">
                            <h2 class="truncate text-lg font-bold text-slate-900">Nuevo chat</h2>
                            <p class="text-xs text-slate-500">Elige un cliente del estudio para iniciar una conversación.</p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <div class="ms-modal-header border-b border-slate-100 px-5 py-3">
                        <input type="search"
                               class="input"
                               x-model="newChatPicker.q"
                               @input="searchNewChatClientsDebounced()"
                               placeholder="Buscar cliente por nombre o teléfono…"
                               autofocus>
                    </div>
                    <div class="ms-modal-body divide-y divide-slate-100">
                        <div x-show="newChatPicker.loading" class="p-6 text-center text-xs text-slate-400">Buscando clientes…</div>
                        <template x-for="c in newChatPicker.items" :key="'nc-' + c.id">
                            <button type="button"
                                    @click="openClientChat(c)"
                                    class="flex w-full items-center justify-between gap-3 px-5 py-3 text-left transition hover:bg-soft/50">
                                <div class="flex min-w-0 items-center gap-3">
                                    <div x-data="{ broken: false }" class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-2xl bg-soft text-xs font-extrabold text-soft-contrast ring-1 ring-black/5">
                                        <img x-show="c.avatar_url && !broken" :src="c.avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                        <span x-show="!c.avatar_url || broken" x-text="Fmt.initials(c.name)"></span>
                                    </div>
                                    <div class="min-w-0">
                                        <p class="truncate text-sm font-bold text-slate-900" x-text="c.name"></p>
                                        <p class="truncate text-xs text-slate-500" x-text="Fmt.phone(c.phone)"></p>
                                    </div>
                                </div>
                                <span class="badge bg-brand/15 text-brand-ink shrink-0">Chatear →</span>
                            </button>
                        </template>
                        <p x-show="!newChatPicker.loading && !newChatPicker.items.length" class="p-8 text-center text-xs text-slate-400">
                            No se encontraron clientes con ese criterio.
                        </p>
                    </div>
                    <div class="ms-modal-footer flex justify-end border-t border-slate-100 px-5 py-3.5">
                        <button type="button" class="btn-light min-h-[44px]" @click="closeModal()">Cerrar</button>
                    </div>
                </div>
            </template>
            </div>

            <!-- ---------------------------------------------------- Mini ventana: Compartir portal público + QR -->
            <template x-if="modal === 'public_qr'">
                <div class="flex h-full min-h-0 flex-col">
                    <!-- Cabecera fija -->
                    <div class="ms-modal-header flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5">
                        <div class="min-w-0">
                            <h2 class="truncate text-base font-extrabold text-slate-900">Compartir portal público</h2>
                            <p class="truncate text-xs text-slate-500" x-text="settings.name || 'Tu estudio'"></p>
                        </div>
                        <button type="button" @click="closeModal()" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>

                    <!-- Vista previa compacta: QR + enlace copiable -->
                    <div class="ms-modal-body flex flex-col items-center justify-center px-5 py-5 text-center space-y-4">
                        <div class="inline-block rounded-3xl border border-brand/35 bg-white p-3.5 shadow-md">
                            <img :src="publicQrUrl" alt="Código QR de tu portal" class="h-44 w-44 sm:h-48 sm:w-48 rounded-xl object-contain">
                        </div>
                        <button type="button" @click="copyPublicLink()"
                                class="flex min-h-[44px] w-full items-center justify-between gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-left hover:border-brand/50 hover:bg-soft/40 transition"
                                title="Clic para copiar enlace">
                            <span class="min-w-0 flex-1 truncate font-mono text-xs font-semibold text-slate-800" x-text="publicShareUrl"></span>
                            <svg class="h-4 w-4 shrink-0 text-brand-ink" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2m-6 12h8a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2Z"/></svg>
                        </button>
                        <p class="max-w-xs text-xs leading-relaxed text-slate-500">
                            Comparte este enlace o código QR en Instagram, WhatsApp o en tu recepción para que tus clientes agenden en segundos.
                        </p>
                    </div>

                    <!-- Barra fija inferior: Compartir (apps del dispositivo) · Copiar enlace · Descargar QR -->
                    <div class="shrink-0 border-t border-slate-100 px-4 py-3 sm:px-5"
                         style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));">
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" @click="sharePublicPortal()"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-brand px-2 py-2.5 text-brand-contrast shadow-sm hover:bg-brand-hover active:scale-95 transition">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg>
                                <span class="text-[11px] font-extrabold leading-none">Compartir</span>
                            </button>

                            <button type="button" @click="copyPublicLink()"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-slate-100 px-2 py-2.5 text-slate-800 hover:bg-soft hover:text-soft-contrast active:scale-95 transition">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2m-6 12h8a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2Z"/></svg>
                                <span class="text-[11px] font-bold leading-none">Copiar link</span>
                            </button>

                            <button type="button" @click="downloadPublicQr()"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-slate-100 px-2 py-2.5 text-slate-800 hover:bg-soft hover:text-soft-contrast active:scale-95 transition">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-4-4 4m0 0-4-4m4 4V4"/></svg>
                                <span class="text-[11px] font-bold leading-none">Guardar QR</span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Vista previa emergente + Compartir calendario -->
            <template x-if="modal === 'calendar_export'">
                <div class="flex max-h-[88dvh] flex-col">
                    <!-- Cabecera fija -->
                    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-slate-100 px-4 py-3 sm:px-5">
                        <div class="flex items-center gap-1 rounded-xl bg-slate-100 p-1">
                            <button type="button" @click="shiftExportMonth(-1)"
                                    class="grid h-7 w-7 place-items-center rounded-lg bg-white text-slate-700 shadow-xs hover:bg-soft hover:text-brand transition"
                                    aria-label="Mes anterior">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                            </button>
                            <span class="min-w-[112px] text-center text-xs font-extrabold text-slate-900" x-text="exportMonthLabel"></span>
                            <button type="button" @click="shiftExportMonth(1)"
                                    class="grid h-7 w-7 place-items-center rounded-lg bg-white text-slate-700 shadow-xs hover:bg-soft hover:text-brand transition"
                                    aria-label="Mes siguiente">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </button>
                        </div>

                        <div class="flex items-center gap-1.5">
                            <button type="button" @click="setExportTheme(calExport.theme === 'dark' ? 'light' : 'dark')"
                                    class="grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-slate-700 hover:bg-soft hover:text-brand transition"
                                    :title="calExport.theme === 'dark' ? 'Cambiar imagen a tema claro' : 'Cambiar imagen a tema oscuro'"
                                    aria-label="Cambiar tema de imagen">
                                <svg x-show="calExport.theme === 'dark'" class="h-4 w-4 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                                <svg x-show="calExport.theme === 'light'" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Cerrar">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Filtro compacto por especialista (solo si hay más de 1 activo) -->
                    <div x-show="activeStaff.length > 1" x-data="{ open: false }" @click.outside="open = false" class="shrink-0 px-4 pt-2.5 sm:px-5">
                        <div class="relative">
                            <button type="button" @click="open = !open" class="dropdown-trigger py-1.5 text-xs">
                                <span class="truncate" x-text="'Agenda: ' + exportStaffLabel"></span>
                                <svg class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                            </button>
                            <div x-show="open" x-transition.origin.top class="dropdown-panel">
                                <div class="max-h-44 overflow-y-auto p-1.5 space-y-0.5">
                                    <button type="button" @click="setExportStaff(''); open = false"
                                            class="dropdown-item text-xs"
                                            :class="!calExport.staffId ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                        <span>Todo el equipo</span>
                                        <svg x-show="!calExport.staffId" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                    </button>
                                    <template x-for="m in activeStaff" :key="'exp-st-' + m.id">
                                        <button type="button" @click="setExportStaff(m.id); open = false"
                                                class="dropdown-item text-xs"
                                                :class="String(calExport.staffId) === String(m.id) ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                            <span class="truncate" x-text="m.name"></span>
                                            <svg x-show="String(calExport.staffId) === String(m.id)" class="h-4 w-4 text-brand shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Vista previa flexible: escala automáticamente para caber entera en cualquier celular o PC -->
                    <div class="flex min-h-0 flex-1 items-center justify-center overflow-hidden px-4 py-3 sm:px-5">
                        <div class="relative aspect-[9/16] h-[52dvh] max-h-[470px] max-w-full overflow-hidden rounded-3xl border border-slate-200 bg-[#121214] shadow-xl">
                            <canvas x-ref="calendarExportCanvas" class="h-full w-full object-contain"></canvas>
                            <div x-show="calExport.loading" class="absolute inset-0 grid place-items-center bg-[#121214]/70 backdrop-blur-xs">
                                <span class="rounded-full bg-[#1E1E1E] px-3.5 py-1.5 text-xs font-semibold text-[#C5A880] ring-1 ring-[#C5A880]/40">Actualizando…</span>
                            </div>
                        </div>
                    </div>

                    <!-- Barra fija inferior: Compartir (hoja nativa de apps del dispositivo) · Descargar · Copiar -->
                    <div class="shrink-0 border-t border-slate-100 px-4 py-3 sm:px-5"
                         style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));">
                        <div class="grid grid-cols-3 gap-2">
                            <button type="button" @click="shareCalendarImage()" :disabled="calExport.loading"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-brand px-2 py-2.5 text-brand-contrast shadow-sm hover:bg-brand-hover active:scale-95 transition disabled:opacity-50">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg>
                                <span class="text-[11px] font-extrabold leading-none">Compartir</span>
                            </button>

                            <button type="button" @click="downloadCalendarImage()" :disabled="calExport.loading || calExport.downloading"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-slate-100 px-2 py-2.5 text-slate-800 hover:bg-soft hover:text-soft-contrast active:scale-95 transition disabled:opacity-50">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 0 0 3 3h10a3 3 0 0 0 3-3v-1m-4-4-4 4m0 0-4-4m4 4V4"/></svg>
                                <span class="text-[11px] font-bold leading-none">Descargar</span>
                            </button>

                            <button type="button" @click="copyCalendarImage()" :disabled="calExport.loading"
                                    class="flex flex-col items-center justify-center gap-1 rounded-2xl bg-slate-100 px-2 py-2.5 text-slate-800 hover:bg-soft hover:text-soft-contrast active:scale-95 transition disabled:opacity-50">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v2m-6 12h8a2 2 0 0 0 2-2v-8a2 2 0 0 0-2-2h-8a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2Z"/></svg>
                                <span class="text-[11px] font-bold leading-none">Copiar</span>
                            </button>
                        </div>
                    </div>
                </div>
            </template>

            <!-- ---------------------------------------------------- Chat directo con cliente -->
            <template x-if="modal === 'chat' && chat.client">
                <div class="flex h-full min-h-0 flex-col">
                    <!-- Header fijo minimalista: Foto + Nombre (clic abre historial) · Llamada · Cerrar -->
                    <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-4 sm:px-5 py-3.5">
                        <button type="button"
                                @click="canAccess('clients') && openClientFromChat(chat.client)"
                                :class="canAccess('clients') ? 'cursor-pointer hover:bg-soft/50 active:scale-[0.99]' : 'cursor-default'"
                                class="group flex min-w-0 items-center gap-3 rounded-2xl py-1 pl-1 pr-2.5 text-left transition"
                                :title="canAccess('clients') ? 'Ver historial del cliente' : ''"
                                :aria-label="canAccess('clients') ? ('Ver historial de ' + chat.client.name) : chat.client.name">
                            <div x-data="{ broken: false }" class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-sm font-extrabold text-brand-contrast shadow-xs ring-1 ring-black/5">
                                <img x-show="chat.client.avatar_url && !broken" :src="chat.client.avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                <span x-show="!chat.client.avatar_url || broken" x-text="Fmt.initials(chat.client.name)"></span>
                            </div>
                            <span class="flex min-w-0 items-center gap-1">
                                <h2 class="truncate text-base font-extrabold text-slate-900 group-hover:text-brand-ink transition" x-text="chat.client.name"></h2>
                                <svg x-show="canAccess('clients')" class="h-4 w-4 shrink-0 text-slate-400 group-hover:translate-x-0.5 group-hover:text-brand transition" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </span>
                        </button>
                        <div class="flex shrink-0 items-center gap-1.5">
                            <button type="button" @click="startClientCall(chat.client)"
                                    :disabled="call.status !== 'idle'"
                                    class="grid h-9 w-9 place-items-center rounded-xl bg-soft text-brand hover:bg-brand hover:text-brand-contrast disabled:opacity-40 transition"
                                    title="Llamar al cliente en la app" aria-label="Llamar al cliente en la app">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.28a1 1 0 0 1 .948.684l1.498 4.493a1 1 0 0 1-.502 1.21l-2.257 1.13a11.042 11.042 0 0 0 5.516 5.516l1.13-2.257a1 1 0 0 1 1.21-.502l4.493 1.498a1 1 0 0 1 .684.949V19a2 2 0 0 1-2 2h-1C9.716 21 3 14.284 3 6V5Z"/></svg>
                            </button>
                            <button type="button" @click="closeModal()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Cerrar chat">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                    </div>

                    <!-- Aviso de mensajes temporales -->
                    <div class="flex shrink-0 items-center justify-center gap-1.5 border-b border-slate-100 bg-soft/45 px-4 py-1.5 text-[11px] font-medium text-soft-contrast">
                        <svg class="h-3.5 w-3.5 shrink-0 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        <span>Mensajes temporales · Se eliminan automáticamente después de <strong x-text="chat.retentionDays || settings.chat_retention_days || 7"></strong> días.</span>
                    </div>

                    <!-- Hilo de mensajes scrollable -->
                    <div x-ref="adminChatList" class="flex-1 overflow-y-auto bg-slate-50/70 px-4 py-4 space-y-2.5">
                        <div x-show="chat.loading && !chat.messages.length" class="space-y-3 py-4">
                            <div class="h-10 w-2/3 animate-pulse rounded-2xl bg-slate-200/70"></div>
                            <div class="ml-auto h-10 w-1/2 animate-pulse rounded-2xl bg-slate-200/70"></div>
                        </div>

                        <div x-show="!chat.loading && !chat.messages.length" class="flex h-full flex-col items-center justify-center px-6 text-center">
                            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-soft text-brand">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                            </div>
                            <p class="mt-3 text-sm font-bold text-slate-900">Sin mensajes todavía</p>
                            <p class="mt-1 max-w-xs text-xs text-slate-500">Escríbele directamente a <span class="font-semibold text-slate-700" x-text="chat.client.name"></span>. Verá tu respuesta desde el portal.</p>
                        </div>

                        <template x-for="m in chat.messages" :key="m.id">
                            <div class="flex items-end gap-2" :class="m.sender_type === 'admin' ? 'justify-end' : 'justify-start'">
                                <span x-show="m.sender_type !== 'admin'" x-data="{ broken: false }"
                                      class="grid h-6 w-6 shrink-0 place-items-center overflow-hidden rounded-full bg-slate-200 text-[9px] font-extrabold text-slate-700 ring-1 ring-black/5">
                                    <img x-show="chat.client.avatar_url && !broken" :src="chat.client.avatar_url" @error="broken = true" alt="" class="h-full w-full object-cover">
                                    <span x-show="!chat.client.avatar_url || broken" x-text="Fmt.initials(chat.client.name)"></span>
                                </span>
                                <div class="max-w-[78%] rounded-2xl px-3.5 py-2.5 text-sm shadow-xs"
                                     :class="m.sender_type === 'admin' ? 'rounded-br-md bg-brand text-brand-contrast' : 'rounded-bl-md bg-white text-slate-800 ring-1 ring-slate-200'">
                                    <p class="whitespace-pre-wrap break-words leading-relaxed" x-text="m.message"></p>
                                    <p class="mt-1 text-right text-[10px]"
                                       :class="m.sender_type === 'admin' ? 'opacity-75' : 'text-slate-400'"
                                       x-text="formatChatTime(m.created_at)"></p>
                                </div>
                            </div>
                        </template>
                    </div>

                    <!-- Barra de envío fija -->
                    <form class="flex shrink-0 items-center gap-2 border-t border-slate-100 bg-white px-4 py-3"
                          style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));"
                          @submit.prevent="sendAdminChat()">
                        <input type="text" class="input flex-1 py-2.5" x-model="chat.draft" maxlength="1500"
                               @focus="setTimeout(() => scrollAdminChatToBottom(), 180)"
                               placeholder="Escribe un mensaje…" autocomplete="off" :disabled="chat.sending">
                        <button type="submit" class="btn-primary h-10 shrink-0 px-4" :disabled="chat.sending || !chat.draft.trim()" aria-label="Enviar mensaje">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/></svg>
                            <span class="hidden sm:inline" x-text="chat.sending ? 'Enviando…' : 'Enviar'"></span>
                        </button>
                    </form>
                </div>
            </template>
        </div>
    </div>

    <!-- ================================================================ Mini ventana flotante de llamada en la app -->
    <div x-show="call.status !== 'idle'" x-transition
         class="fixed inset-x-3 top-4 z-[70] sm:left-auto sm:right-5 sm:w-[340px]"
         style="top: calc(1rem + env(safe-area-inset-top, 0px));">
        <!-- Vista minimizada -->
        <button type="button" x-show="call.status === 'active' && call.minimized" @click="setCallMinimized(false)"
                class="ml-auto flex items-center gap-2.5 rounded-full bg-[#1E1E1E]/95 px-4 py-2.5 text-xs font-bold text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/50 backdrop-blur-md">
            <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-emerald-400"></span>
            <span class="max-w-[150px] truncate" x-text="call.peerName"></span>
            <span class="font-mono text-[#C5A880]" x-text="callDurationText"></span>
        </button>

        <!-- Vista mini ventana completa -->
        <div x-show="!(call.status === 'active' && call.minimized)"
             class="overflow-hidden rounded-3xl bg-[#1E1E1E]/95 p-4 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/45 backdrop-blur-md">
            <div class="flex items-center gap-3">
                <div class="relative grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-brand text-base font-extrabold text-brand-contrast shadow-md">
                    <span x-text="Fmt.initials(call.peerName || 'CL')"></span>
                    <span x-show="call.status === 'incoming' || call.status === 'calling'"
                          class="absolute -inset-1 animate-ping rounded-2xl bg-[#C5A880]/30 pointer-events-none"></span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-extrabold text-white" x-text="call.peerName || 'Cliente'"></p>
                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-[#D1D5DB]">
                        <span class="h-2 w-2 rounded-full"
                              :class="call.status === 'active' ? 'bg-emerald-400' : 'bg-[#C5A880] animate-pulse'"></span>
                        <span x-show="call.status === 'incoming'">Llamada entrante en la app…</span>
                        <span x-show="call.status === 'calling'">Llamando al cliente…</span>
                        <span x-show="call.status === 'connecting'">Conectando audio…</span>
                        <span x-show="call.status === 'active'" class="font-mono font-semibold text-[#C5A880]" x-text="'En llamada · ' + callDurationText"></span>
                    </p>
                </div>
                <button type="button" x-show="call.status === 'active'" @click="setCallMinimized(true)"
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-[#9CA3AF] hover:bg-white/10 hover:text-white transition"
                        title="Minimizar" aria-label="Minimizar llamada">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" d="M5 12h14"/></svg>
                </button>
            </div>

            <!-- Controles: Llamada entrante -->
            <div x-show="call.status === 'incoming'" class="mt-4 grid grid-cols-2 gap-2.5">
                <button type="button" @click="rejectCall()"
                        class="inline-flex items-center justify-center gap-2 rounded-2xl bg-[#C86D6D] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#B45A5A] active:scale-95 transition">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 8l2-2m0 0 2-2m-2 2-2-2m2 2 2 2M5 3a2 2 0 0 0-2 2v1c0 8.284 6.716 15 15 15h1a2 2 0 0 0 2-2v-3.28a1 1 0 0 0-.684-.948l-4.493-1.498a1 1 0 0 0-1.21.502l-1.13 2.257a11.042 11.042 0 0 1-5.516-5.517l2.257-1.128a1 1 0 0 0 .502-1.21L9.228 3.683A1 1 0 0 0 8.279 3H5Z"/></svg>
                    Rechazar
                </button>
                <button type="button" @click="answerCall()"
                        class="inline-flex items-center justify-center gap-2 rounded-2xl bg-[#6B8E78] px-4 py-2.5 text-xs font-bold text-white shadow-sm hover:bg-[#5A7B66] active:scale-95 transition">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.28a1 1 0 0 1 .948.684l1.498 4.493a1 1 0 0 1-.502 1.21l-2.257 1.13a11.042 11.042 0 0 0 5.516 5.516l1.13-2.257a1 1 0 0 1 1.21-.502l4.493 1.498a1 1 0 0 1 .684.949V19a2 2 0 0 1-2 2h-1C9.716 21 3 14.284 3 6V5Z"/></svg>
                    Contestar
                </button>
            </div>

            <!-- Controles: Llamando / Activa -->
            <div x-show="call.status !== 'incoming'" class="mt-4 grid grid-cols-3 gap-2">
                <button type="button" @click="toggleCallMute()"
                        class="inline-flex min-h-[44px] flex-col sm:flex-row items-center justify-center gap-1 sm:gap-1.5 rounded-2xl px-2.5 py-2 text-[11px] sm:text-xs font-bold transition"
                        :class="call.muted ? 'bg-[#C5A880] text-[#1E1E1E]' : 'bg-white/10 text-[#FAF8F5] hover:bg-white/15'"
                        :aria-pressed="call.muted">
                    <svg x-show="!call.muted" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 0 0 6-6v-1.5m-6 7.5a6 6 0 0 1-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M12 15.75a3 3 0 0 1-3-3V4.5a3 3 0 1 1 6 0v8.25a3 3 0 0 1-3 3Z"/></svg>
                    <svg x-show="call.muted" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 18.75a6 6 0 0 0 6-6v-1.5m-6 7.5a6 6 0 0 1-6-6v-1.5m6 7.5v3.75m-3.75 0h7.5M3 3l18 18"/></svg>
                    <span x-text="call.muted ? 'Silenciado' : 'Silenciar'"></span>
                </button>
                <button type="button" @click="toggleCallSpeaker()"
                        class="inline-flex min-h-[44px] flex-col sm:flex-row items-center justify-center gap-1 sm:gap-1.5 rounded-2xl px-2.5 py-2 text-[11px] sm:text-xs font-bold transition"
                        :class="call.speaker ? 'bg-[#C5A880] text-[#1E1E1E] shadow-sm' : 'bg-white/10 text-[#FAF8F5] hover:bg-white/15'"
                        :aria-pressed="call.speaker">
                    <svg x-show="call.speaker" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19.114 5.636a9 9 0 0 1 0 12.728M16.463 8.288a5.25 5.25 0 0 1 0 7.424M6.75 8.25l4.72-4.72a.75.75 0 0 1 1.28.53v15.88a.75.75 0 0 1-1.28.53l-4.72-4.72H4.51c-.88 0-1.704-.507-1.938-1.354A9.009 9.009 0 0 1 2.25 12c0-.83.112-1.633.322-2.396C2.806 8.756 3.63 8.25 4.51 8.25H6.75Z"/></svg>
                    <svg x-show="!call.speaker" class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 5.25 6.75 9H4.5a.75.75 0 0 0-.75.75v4.5c0 .414.336.75.75.75h2.25l4.5 3.75V5.25ZM15.536 8.464a5 5 0 0 1 0 7.072"/></svg>
                    <span>Altavoz</span>
                </button>
                <button type="button" @click="hangupCall()"
                        class="inline-flex min-h-[44px] flex-col sm:flex-row items-center justify-center gap-1 sm:gap-1.5 rounded-2xl bg-[#C86D6D] px-2.5 py-2 text-[11px] sm:text-xs font-bold text-white shadow-sm hover:bg-[#B45A5A] active:scale-95 transition">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 8l2-2m0 0 2-2m-2 2-2-2m2 2 2 2M5 3a2 2 0 0 0-2 2v1c0 8.284 6.716 15 15 15h1a2 2 0 0 0 2-2v-3.28a1 1 0 0 0-.684-.948l-4.493-1.498a1 1 0 0 0-1.21.502l-1.13 2.257a11.042 11.042 0 0 1-5.516-5.517l2.257-1.128a1 1 0 0 0 .502-1.21L9.228 3.683A1 1 0 0 0 8.279 3H5Z"/></svg>
                    <span>Colgar</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ================================================================ Banner flotante: Instalar App MiStudio Admin (aparece al recargar y se cierra con X) -->
    <div x-show="installBannerOpen && !booting && !isStandalone && !modal && !sidebarOpen && !firstLaunchPermsModal && !installGuideOpen"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-4"
         class="fixed inset-x-3 bottom-4 z-40 mx-auto max-w-md pointer-events-none"
         style="margin-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="pointer-events-auto flex items-center gap-3 rounded-[26px] bg-[#1E1E1E]/95 px-3.5 py-3 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/30 backdrop-blur-md">
            <div class="h-11 w-11 shrink-0 overflow-hidden rounded-2xl bg-[#121214] shadow-sm">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon.png" alt="MiStudio Admin" class="h-full w-full object-cover">
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-extrabold leading-tight text-white">Instala MiStudio Admin</p>
                <p class="mt-0.5 text-[11px] leading-snug text-[#D1D5DB]">Abre tu Panel Admin directo desde tu pantalla de inicio.</p>
            </div>
            <button type="button" @click="promptInstallPwa()"
                    class="shrink-0 min-h-[40px] rounded-full bg-brand px-4 py-2 text-xs font-extrabold text-brand-contrast shadow-sm hover:bg-brand-hover active:scale-95 transition">
                Instalar
            </button>
            <button type="button" @click="dismissInstallBanner()"
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-[#9CA3AF] hover:bg-white/10 hover:text-white transition"
                    aria-label="Cerrar aviso">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    <!-- ================================================================ Guía rápida de instalación (iOS / navegador sin prompt) -->
    <div x-show="installGuideOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-[#121214]/65 p-0 sm:p-4 backdrop-blur-sm"
         @click.self="installGuideOpen = false" @keydown.escape.window="installGuideOpen = false">
        <div class="w-full sm:max-w-md rounded-t-3xl sm:rounded-3xl bg-white p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <img src="<?= $e($basePath) ?>/apple-touch-icon.png" alt="MiStudio" class="h-12 w-12 shrink-0 rounded-2xl shadow-md">
                    <div class="min-w-0">
                        <h3 class="truncate text-base sm:text-lg font-extrabold text-slate-900" x-text="isIosDevice ? 'Instalar en iPhone / iPad' : 'Instalar MiStudio Admin'"></h3>
                        <p class="text-xs text-slate-500">Acceso directo en pantalla completa sin barra de navegador.</p>
                    </div>
                </div>
                <button type="button" @click="installGuideOpen = false" class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Guía visual 3 pasos para iOS Safari -->
            <div x-show="isIosDevice" class="space-y-2.5 text-left">
                <div class="flex items-start gap-3 rounded-2xl border border-brand/35 bg-soft/45 p-3">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-lg bg-brand text-xs font-extrabold text-brand-contrast">1</span>
                    <p class="text-xs leading-relaxed text-slate-700">Asegúrate de abrir este enlace en <strong>Safari</strong> (si estás en WhatsApp o Instagram, toca la <strong>brújula / Safari</strong> abajo a la derecha).</p>
                </div>
                <div class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-lg bg-brand text-xs font-extrabold text-brand-contrast">2</span>
                    <div class="text-xs leading-relaxed text-slate-700">
                        <span class="inline-flex items-center gap-1 font-extrabold text-slate-900">
                            Toca Compartir
                            <span class="inline-grid h-5 w-5 place-items-center rounded-md bg-white text-brand-ink ring-1 ring-slate-200">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0-12-4 4m4-4 4 4M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></svg>
                            </span>
                        </span>
                        (cuadro con flecha hacia arriba <strong>↑</strong>) en la barra inferior de Safari.
                    </div>
                </div>
                <div class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3">
                    <span class="grid h-6 w-6 shrink-0 place-items-center rounded-lg bg-brand text-xs font-extrabold text-brand-contrast">3</span>
                    <p class="text-xs leading-relaxed text-slate-700">Desliza hacia abajo y selecciona <strong>Agregar a pantalla de inicio</strong>, luego pulsa <strong>Agregar</strong>.</p>
                </div>
            </div>

            <!-- Guía Android / PC -->
            <div x-show="!isIosDevice" class="space-y-2.5 text-left text-xs leading-relaxed text-slate-600">
                <div class="rounded-2xl bg-slate-50 p-3.5">
                    <p class="font-bold text-slate-900">Android / PC (Chrome, Edge, Brave, Samsung Internet)</p>
                    <p class="mt-0.5">Toca el menú <strong>⋮ / ☰ → Instalar aplicación</strong> o <strong>Agregar a pantalla de inicio</strong>.</p>
                </div>
                <div class="rounded-2xl bg-slate-50 p-3.5">
                    <p class="font-bold text-slate-900">iPhone / iPad (Safari)</p>
                    <p class="mt-0.5">Abre en <strong>Safari</strong>, toca <strong>Compartir (↑)</strong> abajo y selecciona <strong>Agregar a pantalla de inicio</strong>.</p>
                </div>
            </div>

            <button type="button" @click="installGuideOpen = false" class="btn-primary min-h-[44px] w-full py-2.5 text-sm">Entendido</button>
        </div>
    </div>

    <!-- ================================================================ Modal de primer plano: Activa las notificaciones (Navegador nuevo y PWA) -->
    <div x-show="firstLaunchPermsModal" x-transition.opacity
         class="fixed inset-0 z-[75] flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
         role="dialog" aria-modal="true" aria-labelledby="admin-notif-prompt-title">
        <div class="w-full max-w-sm rounded-3xl bg-white p-6 shadow-2xl space-y-5 text-center ring-1 ring-black/5">
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-soft text-brand-ink shadow-sm ring-1 ring-brand/25">
                <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
            </div>
            <div>
                <h3 id="admin-notif-prompt-title" class="text-lg font-extrabold text-slate-900">Activa las notificaciones</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-500">Recibe alertas al instante cuando agenden una cita o hagan un pedido</p>
            </div>
            <div class="space-y-2 pt-1">
                <button type="button" @click="acceptFirstLaunchPerms()" class="btn-primary min-h-[46px] w-full py-3 text-sm font-extrabold shadow-md">
                    Permitir notificaciones
                </button>
                <button type="button" @click="dismissFirstLaunchPerms()" class="min-h-[42px] w-full rounded-xl py-2 text-xs font-semibold text-slate-500 hover:bg-slate-100 transition">
                    Ahora no
                </button>
            </div>
        </div>
    </div>

    <!-- ================================================================ Toasts (parte superior para nunca tapar botones inferiores) -->
    <div class="pointer-events-none fixed inset-x-4 z-[80] flex flex-col items-center gap-2 sm:left-auto sm:right-6 sm:items-end"
         style="top: calc(0.75rem + env(safe-area-inset-top, 0px));">
        <template x-for="t in toasts" :key="t.id">
            <div x-transition
                 class="pointer-events-auto flex max-w-sm items-center gap-2.5 rounded-2xl pl-4 pr-2 py-2 text-sm font-medium text-white shadow-2xl ring-1 ring-white/10 backdrop-blur-md"
                 :class="t.type === 'error' ? 'bg-rose-600/95' : 'bg-[#1E1E1E]/95'">
                <span class="flex-1 leading-snug" x-text="t.message"></span>
                <button type="button" @click="toasts = toasts.filter((x) => x.id !== t.id)"
                        class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-white/75 hover:bg-white/15 hover:text-white transition"
                        aria-label="Cerrar notificación">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </template>
    </div>
</div>

<script src="<?= $e($basePath) ?>/assets/js/calendar-poster.js?v=<?= $assetVer ?? '1' ?>"></script>
<script src="<?= $e($basePath) ?>/assets/js/admin.js?v=<?= $assetVer ?? '47' ?>"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
</body>
</html>
