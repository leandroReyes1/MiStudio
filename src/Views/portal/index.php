<?php

/**
 * Portal público One-Page de reservas.
 * Menú dinámico: Inicio · Servicios · [Productos] · Agendar cita
 * + Panel derecho de Promociones (si está activo) + Login opcional de clientes / Mis citas.
 *
 * @var array<string, mixed> $tenant
 * @var string               $basePath
 * @var callable             $e
 */

?>
<!doctype html>
<html lang="es">
<head>
    <?php include __DIR__ . '/../layouts/head.php'; ?>
    <script src="https://sdk.mercadopago.com/js/v2" defer></script>
    <script src="https://www.mercadopago.com/v2/security.js" view="checkout"></script>
    <style>
        #portal-help-print-sheet { display: none; }
        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm 12mm 14mm 12mm;
            }
            body.ms-printing-client-help #portal-app-shell {
                display: none !important;
            }
            body.ms-printing-client-help,
            html.dark body.ms-printing-client-help {
                background: #FFFFFF !important;
                color: #161616 !important;
                overflow: visible !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            body.ms-printing-client-help #portal-help-print-sheet {
                display: block !important;
                font-size: 9.8pt;
                line-height: 1.45;
                color: #161616;
            }
            #portal-help-print-sheet .help-print-card {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
        }
    </style>
</head>
<body class="min-h-screen antialiased flex flex-col">

<div id="portal-app-shell" x-data="portal()" x-effect="syncBodyScroll(); syncAppBadge()" x-cloak class="min-h-screen flex flex-col w-full">

    <!-- ============================================================ Header One-Page fijo (Glassmorphism) -->
    <header class="glass-header sticky top-0 z-30 border-b shadow-sm">
        <div class="relative mx-auto flex max-w-7xl items-center justify-center md:justify-between gap-3 px-4 py-3 md:py-4 sm:px-6 lg:px-8">
            <!-- Marca de plataforma: MiStudio -->
            <button type="button" @click="scrollToSection('inicio')" class="flex items-center shrink-0 text-left focus:outline-none">
                <?php
                $logoVariant = 'auto';
                $logoSize = 'lg';
                $logoIcon = true;
                include __DIR__ . '/../components/mistudio_logo.php';
                ?>
            </button>

            <!-- Menú central One-Page (Desktop) -->
            <nav class="hidden md:flex items-center gap-1.5 text-sm font-semibold">
                <button type="button" @click="scrollToSection('inicio')" class="rounded-xl px-3.5 py-2.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">Inicio</button>
                <button type="button" @click="scrollToSection('servicios')" class="rounded-xl px-3.5 py-2.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">Servicios</button>
                <button type="button" x-show="showProducts" @click="scrollToSection('productos')" class="rounded-xl px-3.5 py-2.5 text-slate-600 hover:bg-slate-100 hover:text-slate-900 transition">Productos</button>
                <button type="button" @click="scrollToSection('agendar')" class="ml-1 rounded-xl bg-brand px-5 py-2.5 text-brand-contrast shadow-sm hover:bg-brand-hover transition">Agendar cita</button>
            </nav>

            <!-- Acciones derechas (Desktop/Tablet): Mi Carrito + Chat + Cuenta/Perfil + Tema -->
            <div class="hidden md:flex items-center gap-1.5 sm:gap-2 text-xs">
                <!-- Botón Mi Carrito consistente en escritorio, tablet y móvil -->
                <button type="button" x-show="showProducts" @click="openCartShortcut()"
                        class="relative grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast transition"
                        title="Mi carrito" aria-label="Mi carrito">
                    <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z"/></svg>
                    <span x-show="cartCount > 0"
                          class="absolute -right-1 -top-1 grid min-w-[18px] h-[18px] place-items-center rounded-full bg-brand px-1 text-[10px] font-extrabold text-brand-contrast shadow-sm"
                          x-text="cartCount > 99 ? '99+' : cartCount"></span>
                </button>
                <!-- Botón chat directo con el estudio -->
                <button type="button" @click="openChat()"
                        class="relative grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast transition"
                        title="Chat con el estudio" aria-label="Chat con el estudio">
                    <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                    <span x-show="client && chatUnread > 0"
                          class="absolute -right-1 -top-1 grid min-w-[18px] h-[18px] place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white shadow-sm"
                          x-text="chatUnread > 9 ? '9+' : chatUnread"></span>
                </button>

                <template x-if="!client">
                    <button type="button" @click="openAuth('login')"
                            class="inline-flex min-h-[40px] items-center gap-1.5 rounded-full bg-slate-100 px-3.5 py-2 text-[13px] sm:text-xs font-semibold text-slate-700 hover:bg-slate-200 transition whitespace-nowrap">
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z"/></svg>
                        <span>Iniciar sesión</span>
                    </button>
                </template>
                <template x-if="client">
                    <div class="flex items-center gap-1.5 sm:gap-2">
                        <!-- Campana de notificaciones (solo en el perfil del usuario con sesión) -->
                        <button type="button" @click="openNotifications()"
                                class="relative grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
                                title="Notificaciones de tus citas" aria-label="Notificaciones">
                            <svg class="h-[18px] w-[18px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0 1 18 14.158V11a6.002 6.002 0 0 0-4-5.659V5a2 2 0 1 0-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/></svg>
                            <span x-show="unreadNotifications > 0"
                                  class="absolute -right-1 -top-1 grid min-w-[18px] h-[18px] place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white shadow-sm"
                                  x-text="unreadNotifications > 9 ? '9+' : unreadNotifications"></span>
                        </button>
                        <!-- Ícono de perfil del usuario (Menú vertical: Mis Citas · Mis Compras · Promociones · Mis Estudios) -->
                        <button type="button" @click="openProfile('menu')"
                                class="relative inline-flex min-h-[40px] items-center gap-2 rounded-full bg-soft pl-1.5 pr-3.5 py-1 font-semibold text-soft-contrast ring-1 ring-brand/30 hover:opacity-95 transition"
                                title="Mi perfil, citas y compras" aria-label="Mi perfil">
                            <span class="grid h-7 w-7 shrink-0 place-items-center overflow-hidden rounded-full bg-brand text-[11px] font-extrabold text-brand-contrast">
                                <img x-show="client.avatar_url && !clientAvatarBroken" :src="client.avatar_url" @error="clientAvatarBroken = true" alt="" class="h-full w-full object-cover">
                                <span x-show="!client.avatar_url || clientAvatarBroken" x-text="Fmt.initials(client.name)"></span>
                            </span>
                            <span class="max-w-[110px] truncate" x-text="client.name.split(' ')[0]"></span>
                            <span x-show="profileActivityCount > 0"
                                  class="rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-extrabold text-brand-contrast"
                                  x-text="profileActivityCount"></span>
                            <span x-show="appUpdateCount > 0"
                                  class="absolute -right-1 -top-1 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-emerald-600 px-1 text-[9px] font-extrabold text-white shadow-sm"
                                  x-text="appUpdateCount > 9 ? '9+' : appUpdateCount"></span>
                        </button>
                    </div>
                </template>

                <button type="button" @click="toggleTheme()"
                        class="grid h-10 w-10 place-items-center rounded-full bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
                        :title="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'"
                        :aria-label="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'">
                    <svg x-show="!darkMode" class="h-[18px] w-[18px] text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                    <svg x-show="darkMode" class="h-[18px] w-[18px] text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </button>
            </div>
        </div>
    </header>

    <!-- ============================================================ Carga / Error -->
    <div x-show="loading" class="mx-auto max-w-7xl w-full px-4 py-12 sm:px-6 lg:px-8 space-y-4">
        <div class="h-8 w-1/3 animate-pulse rounded bg-slate-200"></div>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="h-48 animate-pulse rounded-2xl bg-slate-200"></div>
            <div class="h-48 animate-pulse rounded-2xl bg-slate-200"></div>
            <div class="h-48 animate-pulse rounded-2xl bg-slate-200"></div>
        </div>
    </div>
    <div x-show="fatalError" class="mx-auto max-w-3xl my-8 rounded-2xl bg-rose-50 p-6 text-sm text-rose-700 shadow-sm" x-text="fatalError"></div>

    <!-- ============================================================ CONTENIDO ONE-PAGE -->
    <template x-if="!loading && !fatalError">
    <main class="mx-auto max-w-7xl w-full flex-1 px-4 sm:px-6 lg:px-8 py-6 space-y-12">

        <!-- ======================================================== BLOQUE SUPERIOR (con Anuncios/Promociones del lado derecho si está activo) -->
        <div :class="showPromotionsRail ? 'lg:grid lg:grid-cols-12 lg:gap-8 items-start' : ''">

            <!-- Columna principal superior (mismo ancho fijo con o sin anuncios; centrada cuando no hay anuncios) -->
            <div :class="showPromotionsRail ? 'lg:col-span-8 space-y-10' : 'mx-auto w-full max-w-[800px] space-y-10'">

                <!-- ================================================ SECCIÓN 1 · INICIO -->
                <section id="inicio" class="scroll-mt-28 space-y-6">
                    <!-- Aviso de cierre temporal -->
                    <div x-show="closure" x-transition class="rounded-3xl border border-amber-300 bg-amber-50 p-4 sm:p-5 text-amber-950 shadow-sm">
                        <div class="flex items-start gap-3">
                            <span class="mt-0.5 grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-amber-200/80 text-amber-900">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                            </span>
                            <div class="min-w-0 flex-1 text-sm">
                                <p class="font-extrabold text-amber-950">Cerrado temporalmente</p>
                                <p class="mt-0.5">El servicio se reanuda <strong x-text="closureReopenText"></strong>.</p>
                                <p x-show="closure?.reason" class="mt-1 text-xs text-amber-800" x-text="closure?.reason"></p>
                                <p class="mt-1.5 text-xs font-medium text-amber-900/90">Puedes agendar tu cita normalmente para horarios a partir de la reapertura.</p>
                            </div>
                        </div>
                    </div>

                    <!-- Hero de bienvenida -->
                    <div id="ubicacion" class="rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-7 shadow-sm">
                        <div class="flex items-center gap-3.5 sm:gap-5">
                            <div class="h-18 w-18 h-[4.5rem] w-[4.5rem] sm:h-28 sm:w-28 shrink-0 overflow-hidden rounded-2xl sm:rounded-3xl bg-white p-1 sm:p-1.5 shadow-md ring-1 ring-black/5">
                                <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-full w-full rounded-xl sm:rounded-2xl object-contain">
                                <div x-show="!config.logo_url" class="grid h-full w-full place-items-center rounded-xl sm:rounded-2xl bg-brand text-2xl sm:text-3xl font-extrabold text-brand-contrast" x-text="Fmt.initials(config.name)"></div>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                                    <span x-show="!closure && todaySchedule" class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-semibold text-emerald-700">
                                        <span class="h-1.5 w-1.5 sm:h-2 sm:w-2 rounded-full bg-emerald-500"></span>
                                        Hoy <span x-text="todaySchedule?.start_time + ' – ' + todaySchedule?.end_time"></span>
                                    </span>
                                    <span x-show="closure" class="inline-flex items-center gap-1.5 rounded-full bg-amber-100 px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-semibold text-amber-800">
                                        Reanuda <span x-text="closureReopenText"></span>
                                    </span>
                                    <span x-show="client" class="inline-flex items-center gap-1 rounded-full bg-soft px-2.5 py-0.5 sm:py-1 text-[11px] sm:text-xs font-semibold text-soft-contrast">
                                        Hola, <span x-text="client?.name"></span>
                                    </span>
                                </div>
                                <h1 class="mt-1.5 sm:mt-2 truncate text-2xl sm:text-4xl font-extrabold tracking-tight text-slate-900" x-text="config.name"><?= $e($tenant['name']) ?></h1>
                                <p x-show="config.tagline" class="mt-0.5 sm:mt-1 text-xs sm:text-base text-slate-500 line-clamp-2" x-text="config.tagline"></p>
                            </div>
                        </div>

                        <!-- Mapa compacto + Redes sociales en círculos grandes aprovechando el espacio -->
                        <div x-show="googleMapEmbedUrl || config.whatsapp_number || socialLinks.length"
                             class="mt-5 sm:mt-6 flex flex-col sm:flex-row sm:items-stretch gap-4 sm:gap-5 border-t border-slate-100 pt-4 sm:pt-5">
                            <div x-show="googleMapEmbedUrl" class="relative h-44 sm:h-auto sm:min-h-[11.5rem] w-full sm:w-80 shrink-0 self-stretch overflow-hidden rounded-2xl border border-slate-200 bg-slate-100 shadow-xs">
                                <iframe :src="googleMapEmbedUrl"
                                        class="pointer-events-none select-none absolute inset-0 h-full w-full border-0"
                                        loading="lazy"
                                        tabindex="-1"
                                        referrerpolicy="no-referrer-when-downgrade"
                                        title="Ubicación en Google Maps"></iframe>
                                <a :href="googleMapDirectionsUrl" target="_blank" rel="noopener"
                                   aria-label="Abrir ubicación exacta en Google Maps"
                                   class="absolute inset-0 z-10 block">
                                    <span class="sr-only">Abrir ubicación exacta en Google Maps</span>
                                </a>
                                <a :href="googleMapDirectionsUrl" target="_blank" rel="noopener"
                                   class="pointer-events-auto absolute bottom-2 right-2 z-20 inline-flex items-center gap-1 rounded-full bg-white/95 px-2.5 py-1 text-[11px] font-bold text-slate-900 shadow-md ring-1 ring-black/10 hover:bg-brand hover:text-brand-contrast transition">
                                    <span>Cómo llegar</span>
                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                </a>
                            </div>

                            <div x-show="config.whatsapp_number || socialLinks.length"
                                 class="flex flex-1 flex-col items-center justify-center rounded-2xl border border-slate-100 bg-slate-50/70 px-3.5 sm:px-5 py-4 text-center">
                                <p class="mb-3 text-[11px] font-bold uppercase tracking-widest text-slate-400">Síguenos y contáctanos</p>
                                <div class="flex flex-wrap items-center justify-center gap-3.5 sm:gap-5">
                                    <a x-show="config.whatsapp_number" :href="Fmt.wa(config.whatsapp_number)" target="_blank" rel="noopener"
                                       title="WhatsApp" aria-label="WhatsApp"
                                       class="group flex flex-col items-center gap-1.5">
                                        <span class="grid h-12 w-12 sm:h-16 sm:w-16 place-items-center rounded-full bg-emerald-50 text-emerald-700 shadow-sm ring-1 ring-emerald-200 transition duration-200 group-hover:-translate-y-1 group-hover:shadow-md group-hover:ring-brand">
                                            <svg class="h-6 w-6 sm:h-8 sm:w-8" viewBox="0 0 24 24" fill="currentColor"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.61-.92-2.2-.24-.58-.49-.5-.67-.51h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48s1.07 2.88 1.21 3.08c.15.2 2.1 3.2 5.08 4.49.71.31 1.26.49 1.7.63.71.22 1.36.19 1.87.12.57-.09 1.75-.72 2-1.41.25-.69.25-1.29.17-1.41-.07-.12-.27-.2-.57-.35ZM12.04 21.5h-.01a9.5 9.5 0 0 1-4.84-1.33l-.35-.2-3.6.94.96-3.5-.23-.36a9.46 9.46 0 0 1-1.45-5.05c0-5.24 4.27-9.5 9.52-9.5a9.46 9.46 0 0 1 6.72 2.79 9.43 9.43 0 0 1 2.78 6.72c0 5.24-4.27 9.5-9.5 9.5Z"/></svg>
                                        </span>
                                        <span class="text-[11px] font-semibold text-slate-600 group-hover:text-slate-900">WhatsApp</span>
                                    </a>
                                    <template x-for="social in socialLinks" :key="social.id">
                                        <a :href="social.url" target="_blank" rel="noopener"
                                           :title="social.label" :aria-label="social.label"
                                           class="group flex flex-col items-center gap-1.5">
                                            <span class="grid h-12 w-12 sm:h-16 sm:w-16 place-items-center rounded-full shadow-sm ring-1 ring-black/5 transition duration-200 group-hover:-translate-y-1 group-hover:shadow-md group-hover:ring-brand [&>svg]:h-6 [&>svg]:w-6 sm:[&>svg]:h-8 sm:[&>svg]:w-8"
                                                  :class="social.cls" x-html="social.icon"></span>
                                            <span class="text-[11px] font-semibold text-slate-600 group-hover:text-slate-900" x-text="social.label"></span>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Carrusel 3D giratorio desde el centro (solo fotos, sin recuadro ni título) -->
                    <div x-show="gallery && gallery.length"
                         @mouseenter="pauseCarousel()" @mouseleave="resumeCarousel()"
                         @touchstart.passive="onCarouselTouchStart($event)" @touchend.passive="onCarouselTouchEnd($event)"
                         class="relative py-2 select-none">
                        <div class="relative mx-auto h-64 sm:h-72 md:h-80 w-full overflow-hidden flex items-center justify-center" style="perspective: 1100px;">
                            <template x-for="(item, idx) in gallery" :key="item.id">
                                <button type="button"
                                        @click="onGallerySlideClick(idx, item)"
                                        :style="gallerySlideStyle(idx)"
                                        class="absolute w-56 sm:w-64 md:w-72 aspect-[4/3] overflow-hidden rounded-3xl bg-[#1E1E1E] shadow-2xl ring-1 ring-black/10 transition-all duration-700 ease-out focus:outline-none"
                                        :class="galleryOffset(idx) === 0 ? 'cursor-zoom-in ring-2 ring-brand/70' : 'cursor-pointer'">
                                    <img :src="item.image_url" :alt="item.title || 'Galería'" class="h-full w-full object-cover" draggable="false">
                                </button>
                            </template>
                        </div>

                        <!-- Indicadores discretos -->
                        <div x-show="gallery.length > 1" class="mt-3 flex items-center justify-center gap-1.5">
                            <template x-for="(item, idx) in gallery" :key="'dot-' + item.id">
                                <button type="button" @click="carouselIndex = idx"
                                        class="h-1.5 rounded-full transition-all duration-300"
                                        :class="carouselIndex === idx ? 'w-6 bg-brand' : 'w-1.5 bg-slate-300 hover:bg-slate-400'"
                                        :aria-label="'Ver foto ' + (idx + 1)"></button>
                            </template>
                        </div>
                    </div>
                </section>

                <!-- ================================================ SECCIÓN 2 · SERVICIOS -->
                <section id="servicios" class="scroll-mt-24 rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-7 shadow-sm">
                    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
                        <div>
                            <h2 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900" x-text="serviceCatalogTab === 'retouch' && canShowRetouch ? 'Retoques' : 'Servicios'"></h2>
                            <p class="text-sm text-slate-500" x-text="serviceCatalogTab === 'retouch' && canShowRetouch ? 'Selecciona uno de tus servicios previos para agendar su retoque.' : 'Explora nuestros servicios y selecciona uno para agendar al instante.'"></p>
                        </div>
                        <div x-show="canShowRetouch" class="inline-flex rounded-2xl border border-slate-200 bg-slate-100/80 p-1 self-start sm:self-auto">
                            <button type="button" @click="serviceCatalogTab = 'services'"
                                    class="rounded-xl px-4 py-1.5 text-xs font-bold transition"
                                    :class="serviceCatalogTab === 'services' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'">
                                Servicios
                            </button>
                            <button type="button" @click="serviceCatalogTab = 'retouch'"
                                    class="rounded-xl px-4 py-1.5 text-xs font-bold transition"
                                    :class="serviceCatalogTab === 'retouch' ? 'bg-brand text-brand-contrast shadow-xs' : 'text-slate-500 hover:text-slate-700'">
                                Retoque
                            </button>
                        </div>
                    </div>

                    <!-- Pestañas por categoría (solo en vista Servicios) -->
                    <div x-show="serviceCatalogTab === 'services' && categories.length > 1" class="no-scrollbar mt-4 flex gap-2 overflow-x-auto pb-1">
                        <button type="button" @click="activeCategory = 'ALL'"
                                class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                                :class="activeCategory === 'ALL' ? 'bg-brand text-brand-contrast' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'">
                            Todos
                        </button>
                        <template x-for="group in categories" :key="group.category">
                            <button type="button" @click="activeCategory = group.category"
                                    class="shrink-0 rounded-full px-3.5 py-1.5 text-xs font-semibold transition"
                                    :class="activeCategory === group.category ? 'bg-brand text-brand-contrast' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                    x-text="group.category"></button>
                        </template>
                    </div>

                    <div class="mt-6">
                        <div x-show="serviceCatalogTab === 'services' && flatFilteredServices.length" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <template x-for="service in flatFilteredServices" :key="service.id">
                                <div class="rounded-2xl border border-slate-200 bg-white p-4 flex flex-col justify-between transition hover:border-brand/70 hover:shadow-md">
                                    <div>
                                        <div class="mb-2 flex items-center justify-between gap-2">
                                            <span class="badge bg-soft text-soft-contrast uppercase tracking-wide text-[10px]" x-text="service.category"></span>
                                            <span class="whitespace-nowrap text-base font-extrabold text-brand" x-text="Fmt.money(service.price)"></span>
                                        </div>
                                        <p class="font-bold text-slate-900 leading-snug" x-text="service.name"></p>
                                        <p x-show="service.description" class="mt-1 text-xs text-slate-500 line-clamp-2" x-text="service.description"></p>
                                    </div>
                                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                                        <span class="inline-flex items-center gap-1 font-medium text-slate-500">
                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                                            <span x-text="Fmt.duration(service.duration_minutes)"></span>
                                        </span>
                                        <button type="button" @click="bookServiceFromCatalog(service, false)" class="font-bold text-brand hover:underline">
                                            Agendar →
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- Lista de Retoques elegibles (solo servicios con cita previa) -->
                        <div x-show="serviceCatalogTab === 'retouch' && canShowRetouch" class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                            <template x-for="service in eligibleRetouchServices" :key="'ret-' + service.id">
                                <div class="rounded-2xl border border-amber-200/80 bg-amber-50/20 p-4 flex flex-col justify-between transition hover:border-brand/70 hover:shadow-md">
                                    <div>
                                        <div class="mb-2 flex items-center justify-between gap-2">
                                            <span class="badge bg-amber-100 text-amber-800 uppercase tracking-wide text-[10px]">Retoque</span>
                                            <span class="whitespace-nowrap text-base font-extrabold text-brand" x-text="Fmt.money(service.retouch_price)"></span>
                                        </div>
                                        <p class="font-bold text-slate-900 leading-snug" x-text="service.name"></p>
                                        <p x-show="service.description" class="mt-1 text-xs text-slate-500 line-clamp-2" x-text="service.description"></p>
                                    </div>
                                    <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
                                        <span class="inline-flex items-center gap-1 font-medium text-slate-500">
                                            <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                                            <span x-text="Fmt.duration(service.duration_minutes)"></span>
                                        </span>
                                        <button type="button" @click="bookServiceFromCatalog(service, true)" class="font-bold text-brand hover:underline">
                                            Agendar retoque →
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div x-show="!categories.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                            Este negocio aún no tiene servicios disponibles para reservar.
                        </div>
                    </div>
                </section>

                <!-- ================================================ SECCIÓN 3 · PRODUCTOS (si está habilitado) -->
                <section id="productos" x-show="showProducts" class="scroll-mt-24 rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-7 shadow-sm">
                    <div class="mb-5 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                        <div>
                            <h2 class="text-xl sm:text-2xl font-extrabold tracking-tight text-slate-900">Productos</h2>
                            <p class="text-sm text-slate-500">Agrega al carrito y pasa a recoger tu pedido en sucursal.</p>
                        </div>
                        <button type="button" x-show="cartCount > 0" @click="openCart()"
                                class="btn-primary w-full sm:w-auto py-2 px-3.5 text-xs">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                            <span>Ver carrito (<span x-text="cartCount"></span>) · <span x-text="Fmt.money(cartTotal)"></span></span>
                        </button>
                    </div>

                    <div x-show="products.length" class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <template x-for="product in products" :key="product.id">
                            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white flex flex-col transition hover:border-brand/60 hover:shadow-md">
                                <div class="aspect-[4/3] w-full overflow-hidden bg-slate-100 cursor-pointer" @click="product.image_url && openPhoto({ image_url: product.image_url, title: product.name })">
                                    <img x-show="product.image_url" :src="product.image_url" :alt="product.name" class="h-full w-full object-cover transition duration-300 hover:scale-105">
                                    <div x-show="!product.image_url" class="grid h-full w-full place-items-center text-slate-400">
                                        <svg class="h-10 w-10" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                                    </div>
                                </div>
                                <div class="flex flex-1 flex-col p-4">
                                    <div class="flex items-start justify-between gap-2">
                                        <h3 class="font-bold text-slate-900 leading-snug" x-text="product.name"></h3>
                                        <span class="whitespace-nowrap text-base font-extrabold text-brand" x-text="Fmt.money(product.price)"></span>
                                    </div>
                                    <div class="mt-1.5 flex items-center gap-1.5">
                                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-bold"
                                              :class="(product.stock_quantity || 0) <= 0 ? 'bg-rose-50 text-rose-700' : ((product.stock_quantity || 0) <= 3 ? 'bg-amber-50 text-amber-800' : 'bg-emerald-50 text-emerald-700')"
                                              x-text="(product.stock_quantity || 0) <= 0 ? 'Agotado' : ('Disponibles: ' + product.stock_quantity)"></span>
                                    </div>
                                    <p x-show="product.description" class="mt-1.5 text-xs text-slate-500 line-clamp-2" x-text="product.description"></p>
                                    <div class="mt-auto pt-4">
                                        <button type="button" x-show="cartQty(product.id) === 0"
                                                @click="addToCart(product)"
                                                :disabled="(product.stock_quantity || 0) <= 0"
                                                class="btn-primary w-full py-2.5 text-xs disabled:opacity-45 disabled:cursor-not-allowed">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                                            <span x-text="(product.stock_quantity || 0) <= 0 ? 'Agotado' : 'Agregar al carrito'"></span>
                                        </button>
                                        <div x-show="cartQty(product.id) > 0" class="flex items-center justify-between gap-2 rounded-xl bg-soft p-1.5 ring-1 ring-brand/40">
                                            <button type="button" @click="updateCartQty(product.id, -1)"
                                                    class="grid h-8 w-8 place-items-center rounded-lg bg-white text-slate-900 shadow-xs hover:bg-brand hover:text-brand-contrast transition font-bold"
                                                    aria-label="Quitar uno">−</button>
                                            <span class="text-xs font-extrabold text-soft-contrast">
                                                <span x-text="cartQty(product.id)"></span> en carrito
                                            </span>
                                            <button type="button" @click="updateCartQty(product.id, 1)"
                                                    :disabled="cartQty(product.id) >= Number(product.stock_quantity || 0)"
                                                    class="grid h-8 w-8 place-items-center rounded-lg bg-white text-slate-900 shadow-xs hover:bg-brand hover:text-brand-contrast disabled:opacity-40 transition font-bold"
                                                    aria-label="Agregar uno">+</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-show="!products.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                        Próximamente agregaremos productos disponibles.
                    </div>
                </section>

                <!-- ================================================ HORARIOS Y EQUIPO (resumen informativo) -->
                <section x-show="(config.business_schedules && config.business_schedules.length) || staff.length" class="grid gap-6">
                    <!-- Equipo -->
                    <div x-show="staff.length" class="rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm">
                        <h2 class="text-lg sm:text-xl font-extrabold text-slate-900" x-text="staffLabelPlural"></h2>
                        <p class="text-xs sm:text-sm text-slate-500">Conoce a nuestro equipo y elige con quién quieres agendar.</p>
                        <div class="mt-4 grid grid-cols-2 sm:grid-cols-3 gap-3">
                            <template x-for="member in staff" :key="member.id">
                                <div class="rounded-2xl border border-slate-200 bg-white p-3.5 text-center flex flex-col items-center justify-between">
                                    <div class="flex flex-col items-center w-full">
                                        <img x-show="member.avatar_url" :src="member.avatar_url" alt="" class="h-16 w-16 rounded-full object-cover ring-4 ring-slate-100">
                                        <span x-show="!member.avatar_url" class="grid h-16 w-16 place-items-center rounded-full bg-soft text-lg font-bold text-soft-contrast" x-text="Fmt.initials(member.name)"></span>
                                        <p class="mt-2.5 font-bold text-sm leading-tight text-slate-900" x-text="member.name"></p>
                                        <ul x-show="Fmt.list(member.specialty).length" class="mt-1.5 w-full space-y-0.5 text-left text-[11px] text-slate-500">
                                            <template x-for="(spec, idx) in Fmt.list(member.specialty)" :key="idx">
                                                <li class="flex items-start gap-1.5">
                                                    <span class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-brand/70"></span>
                                                    <span x-text="spec"></span>
                                                </li>
                                            </template>
                                        </ul>
                                        <div x-show="Socials.from(member).length" class="mt-2.5 flex flex-wrap items-center justify-center gap-1">
                                            <template x-for="social in Socials.from(member)" :key="social.id">
                                                <a :href="social.url" target="_blank" rel="noopener" :title="social.label" :aria-label="social.label"
                                                   class="grid h-7 w-7 place-items-center rounded-full transition" :class="social.cls" x-html="social.icon"></a>
                                            </template>
                                        </div>
                                    </div>
                                    <button type="button" @click="bookStaffFromCatalog(member)" class="mt-3 w-full rounded-xl bg-slate-100 py-1.5 text-xs font-bold text-slate-700 hover:bg-brand hover:text-brand-contrast transition">
                                        Agendar
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <!-- Horarios generales -->
                    <div x-show="config.business_schedules && config.business_schedules.length" class="rounded-3xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm">
                        <h2 class="text-lg sm:text-xl font-extrabold text-slate-900">Horarios de atención</h2>
                        <dl class="mt-4 divide-y divide-slate-100 text-sm">
                            <template x-for="d in WEEK_DAYS" :key="d.value">
                                <div class="flex items-center justify-between gap-3 py-2" :class="new Date(today + 'T00:00:00').getDay() === d.value && 'font-bold text-slate-900'">
                                    <dt class="flex items-center gap-2">
                                        <span x-text="d.label"></span>
                                        <span x-show="new Date(today + 'T00:00:00').getDay() === d.value" class="badge bg-brand text-brand-contrast text-[10px]">Hoy</span>
                                    </dt>
                                    <dd class="text-right text-xs sm:text-sm">
                                        <template x-if="scheduleForDay(d.value)">
                                            <span>
                                                <span x-text="scheduleForDay(d.value).start_time + ' – ' + scheduleForDay(d.value).end_time"></span>
                                                <span x-show="scheduleForDay(d.value).break_start" class="block text-[11px] text-slate-400"
                                                      x-text="'Descanso: ' + scheduleForDay(d.value).break_start + '–' + scheduleForDay(d.value).break_end"></span>
                                            </span>
                                        </template>
                                        <span x-show="!scheduleForDay(d.value)" class="text-slate-400">Cerrado</span>
                                    </dd>
                                </div>
                            </template>
                        </dl>
                    </div>
                </section>
            </div>

            <!-- ==================================================== COLUMNA DERECHA SUPERIOR: Anuncios / Promociones -->
            <aside x-show="showPromotionsRail" class="mt-8 lg:mt-0 lg:col-span-4 lg:sticky lg:top-24 space-y-4">
                <div class="space-y-4">
                    <template x-for="promo in promotions" :key="promo.id">
                        <article class="overflow-hidden rounded-3xl border border-slate-200/90 bg-white shadow-sm transition hover:shadow-md">
                            <!-- Imagen promocional -->
                            <template x-if="promo.media_type === 'image'">
                                <div class="cursor-pointer bg-slate-100" @click="openPhoto({ image_url: promo.media_url, title: promo.title || 'Promoción' })">
                                    <img :src="promo.media_url" :alt="promo.title || 'Promoción'" class="w-full max-h-96 object-cover">
                                </div>
                            </template>

                            <!-- Video subido (reproducción continua automática en bucle con control de sonido) -->
                            <template x-if="promo.media_type === 'video'">
                                <div class="relative bg-[#121214]" x-data="{ muted: true, paused: false }"
                                     x-init="$nextTick(() => { if ($refs.vid) { $refs.vid.muted = true; $refs.vid.play().catch(() => {}); } })">
                                    <video x-ref="vid" :src="promo.media_url" autoplay muted loop playsinline preload="auto"
                                           @play="paused = false" @pause="paused = true"
                                           class="w-full max-h-96 object-cover"></video>
                                    <div class="absolute bottom-3 right-3 flex items-center gap-1.5">
                                        <button type="button"
                                                @click="if ($refs.vid.paused) { $refs.vid.play().catch(() => {}); } else { $refs.vid.pause(); }"
                                                class="grid h-8 w-8 place-items-center rounded-full bg-[#1E1E1E]/80 text-[#FAF8F5] backdrop-blur-md ring-1 ring-white/15 hover:bg-[#C5A880] hover:text-[#1E1E1E] transition"
                                                :title="paused ? 'Reproducir' : 'Pausar'" :aria-label="paused ? 'Reproducir' : 'Pausar'">
                                            <svg x-show="paused" class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
                                            <svg x-show="!paused" class="h-4 w-4" fill="currentColor" viewBox="0 0 24 24"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>
                                        </button>
                                        <button type="button"
                                                @click="muted = !muted; $refs.vid.muted = muted; if ($refs.vid.paused) $refs.vid.play().catch(() => {});"
                                                class="inline-flex h-8 items-center gap-1.5 rounded-full bg-[#1E1E1E]/80 px-2.5 text-[11px] font-semibold text-[#FAF8F5] backdrop-blur-md ring-1 ring-white/15 hover:bg-[#C5A880] hover:text-[#1E1E1E] transition"
                                                :title="muted ? 'Activar sonido' : 'Silenciar'" :aria-label="muted ? 'Activar sonido' : 'Silenciar'">
                                            <svg x-show="muted" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/><path stroke-linecap="round" stroke-linejoin="round" d="M17 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2"/></svg>
                                            <svg x-show="!muted" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z"/></svg>
                                            <span x-text="muted ? 'Sonido' : 'Activo'"></span>
                                        </button>
                                    </div>
                                </div>
                            </template>

                            <!-- Link embebido (YouTube, Shorts, TikTok, Instagram Reels) -->
                            <template x-if="promo.media_type === 'link' && videoEmbed(promo.media_url)">
                                <div class="bg-[#121214] overflow-hidden">
                                    <iframe :src="videoEmbed(promo.media_url).src"
                                            :class="videoEmbed(promo.media_url).vertical ? 'aspect-[9/16] max-h-[540px] w-full' : 'aspect-video w-full'"
                                            frameborder="0" allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
                                </div>
                            </template>

                            <!-- Otro link de red social -->
                            <template x-if="promo.media_type === 'link' && !videoEmbed(promo.media_url)">
                                <a :href="promo.media_url" target="_blank" rel="noopener"
                                   class="flex flex-col items-center justify-center gap-2 bg-soft/60 p-6 text-center hover:opacity-90 transition">
                                    <span class="grid h-12 w-12 place-items-center rounded-2xl bg-brand text-brand-contrast">
                                        <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    </span>
                                    <span class="text-sm font-bold text-slate-900" x-text="promo.title || 'Ver promoción en redes'"></span>
                                    <span class="text-xs font-semibold text-brand">Abrir enlace →</span>
                                </a>
                            </template>

                            <!-- Texto y CTA del anuncio -->
                            <div x-show="promo.title || promo.description || promo.link_url" class="p-4">
                                <p x-show="promo.title" class="font-bold text-slate-900 text-sm" x-text="promo.title"></p>
                                <p x-show="promo.description" class="mt-1 text-xs text-slate-500" x-text="promo.description"></p>
                                <a x-show="promo.link_url" :href="promo.link_url" target="_blank" rel="noopener"
                                   class="mt-3 inline-flex items-center gap-1 text-xs font-bold text-brand hover:underline">
                                    Ver más detalles →
                                </a>
                            </div>
                        </article>
                    </template>
                </div>
            </aside>
        </div>

        <!-- ======================================================== CTA COMPACTO: AGENDAR CITA (abre ventana dedicada) -->
        <section id="agendar" class="scroll-mt-28 border-t border-slate-200/80 pt-8">
            <div class="rounded-3xl border border-brand/30 bg-white p-6 sm:p-8 shadow-sm flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="min-w-0">
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-soft px-3 py-1 text-[11px] font-bold text-soft-contrast">Reserva en segundos</span>
                    <h2 class="mt-2 text-2xl sm:text-3xl font-extrabold tracking-tight text-slate-900">¿Listo para tu próxima cita?</h2>
                    <p class="mt-1 text-sm text-slate-500">Elige tu servicio, horario disponible y confirma sin salir de la app.</p>
                </div>
                <button type="button" @click="openBookingModal()"
                        class="btn-primary w-full sm:w-auto shrink-0 px-7 py-3.5 text-sm sm:text-base font-extrabold shadow-md">
                    Agendar cita ahora →
                </button>
            </div>
        </section>
    </main>
    </template>

    <!-- ============================================================ MODAL DEDICADO: Agendar cita (Pasos 1-4 -> Paso 5 Pago Exclusivo -> Paso 6 Ficha Final) -->
    <div x-show="bookingModal" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/70 p-0 md:p-4 backdrop-blur-sm"
         @click.self="closeBookingModal()" @keydown.escape.window="if (bookingModal) closeBookingModal()">
        <div class="ms-modal-sheet bg-[#FAF8F5] shadow-2xl">

            <!-- Cabecera fija de la ventana de reserva -->
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-200/80 bg-white/95 px-4 py-3 sm:px-6 sm:py-4 backdrop-blur-md"
                 style="padding-top: calc(0.75rem + env(safe-area-inset-top, 0px));">
                <div class="flex min-w-0 items-center gap-2.5">
                    <button type="button"
                            x-show="(step >= 2 && step <= 4) || (step === 5 && apptOnlinePayExpanded && !receipt?.requires_payment)"
                            @click="bookingBack()"
                            class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
                            aria-label="Paso anterior">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                    </button>
                    <div x-show="step === 1 || step === 6 || (step === 5 && receipt?.requires_payment)"
                         class="grid h-9 w-9 shrink-0 place-items-center overflow-hidden rounded-xl bg-soft text-xs font-extrabold text-soft-contrast ring-1 ring-black/5">
                        <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-full w-full object-cover">
                        <span x-show="!config.logo_url" x-text="Fmt.initials(config.name || 'MS')"></span>
                    </div>
                    <div class="min-w-0">
                        <h2 class="truncate text-base sm:text-lg font-extrabold text-slate-900"
                            x-text="step <= 4 ? 'Agendar cita' : (step === 5 ? 'Pago seguro' : 'Ficha de tu cita')"></h2>
                        <p class="truncate text-[11px] sm:text-xs text-slate-500"
                           x-text="step <= 4 ? ('Paso ' + step + ' de 4 · ' + (config.name || 'MiStudio')) : (step === 5 ? ('Completa tu pago para confirmar · ' + (config.name || '')) : (config.name || 'MiStudio'))"></p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2">
                    <span x-show="client && step <= 4" class="hidden sm:inline-flex items-center rounded-full bg-soft px-3 py-1 text-[11px] font-semibold text-soft-contrast">
                        <span x-text="client?.name"></span>
                    </span>
                    <button type="button" @click="closeBookingModal()"
                            class="grid h-10 w-10 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition"
                            aria-label="Cerrar ventana de reserva">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <!-- Cuerpo scrollable de la ventana de reserva -->
            <div x-ref="bookingModalBody" class="flex-1 overflow-y-auto px-3 py-4 sm:px-6 sm:py-6"
                 style="padding-bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px));">

                <!-- ==================== PASOS 1 A 4: SELECCIÓN Y DATOS ==================== -->
                <div x-show="step <= 4" class="lg:grid lg:grid-cols-12 lg:gap-6 items-start">
                    <div class="lg:col-span-8">
                        <!-- Stepper -->
                        <nav class="mb-4 sm:mb-5 rounded-2xl border border-slate-200/90 bg-white px-3 py-2.5 sm:px-4 sm:py-3 shadow-xs" id="stepper">
                            <ol class="flex gap-1.5 sm:gap-3">
                                <template x-for="(label, index) in stepLabels" :key="index">
                                    <li class="min-w-0 flex-1">
                                        <button type="button" class="w-full text-left disabled:cursor-default" @click="goTo(index + 1); scrollBookingTop()" :disabled="!canGoTo(index + 1)">
                                            <span class="block h-1.5 rounded-full transition-colors" :class="step >= index + 1 ? 'bg-brand' : 'bg-slate-200'"></span>
                                            <span class="mt-1.5 block truncate text-[10px] sm:text-xs font-semibold uppercase tracking-wide"
                                                  :class="step === index + 1 ? 'text-slate-900' : 'text-slate-400'" x-text="(index + 1) + '. ' + label"></span>
                                        </button>
                                    </li>
                                </template>
                            </ol>
                        </nav>

                        <!-- Paso 1 · Categorías -> Servicios (y Retoque si aplica) -->
                        <div x-show="step === 1" x-transition.opacity class="rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-xs">
                            <div class="mb-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <h3 class="text-lg sm:text-xl font-extrabold text-slate-900" x-text="bookingModeTab === 'retouch' && canShowRetouch ? '1. ¿Qué retoque deseas reservar?' : '1. ¿Qué servicio deseas reservar?'"></h3>
                                    <button type="button" x-show="bookingModeTab === 'services' && bookingCategory" @click="bookingCategory = null"
                                            class="inline-flex items-center gap-1 rounded-full bg-soft px-3 py-1 text-xs font-bold text-soft-contrast hover:opacity-85 transition">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                                        Cambiar categoría
                                    </button>
                                </div>
                                <div x-show="canShowRetouch" class="mt-3 inline-flex rounded-2xl border border-slate-200 bg-slate-100/80 p-1">
                                    <button type="button" @click="bookingModeTab = 'services'"
                                            class="rounded-xl px-4 py-1.5 text-xs font-bold transition"
                                            :class="bookingModeTab === 'services' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-700'">
                                        Servicios
                                    </button>
                                    <button type="button" @click="bookingModeTab = 'retouch'"
                                            class="rounded-xl px-4 py-1.5 text-xs font-bold transition"
                                            :class="bookingModeTab === 'retouch' ? 'bg-brand text-brand-contrast shadow-xs' : 'text-slate-500 hover:text-slate-700'">
                                        Retoque
                                    </button>
                                </div>
                                <p class="mt-1.5 text-xs sm:text-sm text-slate-500"
                                   x-text="bookingModeTab === 'retouch' && canShowRetouch ? 'Elige el servicio previo al que deseas agendar retoque.' : (bookingCategory ? ('Elige un servicio de «' + bookingCategory + '».') : 'Elige primero una categoría para ver sus servicios.')"></p>
                            </div>

                            <div x-show="bookingModeTab === 'services' && !bookingCategory && sortedCategories.length" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <template x-for="group in sortedCategories" :key="group.category">
                                    <button type="button" @click="bookingCategory = group.category"
                                            class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-3.5 sm:p-4 text-left transition hover:border-brand/70 hover:bg-soft/45 hover:shadow-md active:scale-[.99]">
                                        <div class="flex items-center gap-3 min-w-0">
                                            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-soft text-soft-contrast font-extrabold uppercase transition group-hover:bg-brand group-hover:text-brand-contrast"
                                                  x-text="Fmt.initials(group.category)"></span>
                                            <div class="min-w-0">
                                                <p class="truncate font-bold text-slate-900 capitalize" x-text="group.category"></p>
                                                <p class="text-xs text-slate-500" x-text="group.services.length + (group.services.length === 1 ? ' servicio disponible' : ' servicios disponibles')"></p>
                                            </div>
                                        </div>
                                        <svg class="h-4 w-4 shrink-0 text-slate-400 transition group-hover:translate-x-0.5 group-hover:text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                                    </button>
                                </template>
                            </div>

                            <div x-show="bookingModeTab === 'services' && bookingCategory" x-transition.opacity>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <template x-for="service in bookingCategoryServices" :key="service.id">
                                        <button type="button" @click="chooseService(service, false); scrollBookingTop()"
                                                class="rounded-2xl border p-4 text-left transition hover:border-brand/70 hover:shadow-md active:scale-[.99] flex flex-col justify-between"
                                                :class="selection.service?.id === service.id && !selection.isRetouch ? 'border-brand bg-soft/50 ring-2 ring-brand/20' : 'border-slate-200 bg-white'">
                                            <div>
                                                <div class="flex items-start justify-between gap-2">
                                                    <p class="font-bold text-slate-900 leading-snug" x-text="service.name"></p>
                                                    <span class="whitespace-nowrap text-base font-extrabold text-brand" x-text="Fmt.money(service.price)"></span>
                                                </div>
                                                <p x-show="service.description" class="mt-1 text-xs text-slate-500 line-clamp-2" x-text="service.description"></p>
                                            </div>
                                            <div class="mt-3 pt-2 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                                <span class="inline-flex items-center gap-1 font-medium">
                                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                                                    <span x-text="Fmt.duration(service.duration_minutes)"></span>
                                                </span>
                                                <span class="font-semibold text-brand text-[11px]">Elegir →</span>
                                            </div>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div x-show="bookingModeTab === 'retouch' && canShowRetouch" x-transition.opacity>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <template x-for="service in eligibleRetouchServices" :key="'bk-ret-' + service.id">
                                        <button type="button" @click="chooseService(service, true); scrollBookingTop()"
                                                class="rounded-2xl border p-4 text-left transition hover:border-brand/70 hover:shadow-md active:scale-[.99] flex flex-col justify-between"
                                                :class="selection.service?.id === service.id && selection.isRetouch ? 'border-brand bg-soft/50 ring-2 ring-brand/20' : 'border-amber-200/80 bg-amber-50/20'">
                                            <div>
                                                <div class="flex items-start justify-between gap-2">
                                                    <div>
                                                        <span class="badge bg-amber-100 text-amber-800 text-[10px] mb-1">Retoque</span>
                                                        <p class="font-bold text-slate-900 leading-snug" x-text="service.name"></p>
                                                    </div>
                                                    <span class="whitespace-nowrap text-base font-extrabold text-brand" x-text="Fmt.money(service.retouch_price)"></span>
                                                </div>
                                                <p x-show="service.description" class="mt-1 text-xs text-slate-500 line-clamp-2" x-text="service.description"></p>
                                            </div>
                                            <div class="mt-3 pt-2 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                                                <span class="inline-flex items-center gap-1 font-medium">
                                                    <svg class="h-3.5 w-3.5 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                                                    <span x-text="Fmt.duration(service.duration_minutes)"></span>
                                                </span>
                                                <span class="font-semibold text-brand text-[11px]">Elegir retoque →</span>
                                            </div>
                                        </button>
                                    </template>
                                </div>
                            </div>

                            <div x-show="!categories.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                                Este negocio aún no tiene servicios disponibles para reservar.
                            </div>
                        </div>

                        <!-- Paso 2 · Profesional -->
                        <div x-show="step === 2" x-transition.opacity class="rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-xs">
                            <h3 class="text-lg sm:text-xl font-extrabold text-slate-900">2. Elige a tu <span x-text="staffLabel.toLowerCase()"></span></h3>
                            <p class="mb-5 text-xs sm:text-sm text-slate-500">Para el servicio: <strong class="text-slate-800" x-text="selection.service?.name"></strong> (<span x-text="Fmt.money(selection.service?.price)"></span>)</p>

                            <button type="button" @click="chooseStaff(null); scrollBookingTop()"
                                    class="mb-4 flex w-full items-center gap-3.5 rounded-2xl border p-3.5 sm:p-4 text-left transition hover:border-brand/60 hover:shadow-md"
                                    :class="selection.staffChosen && !selection.staff ? 'border-brand bg-soft/50 ring-2 ring-brand/20' : 'border-slate-200 bg-white'">
                                <span class="grid h-12 w-12 sm:h-14 sm:w-14 shrink-0 place-items-center rounded-2xl bg-brand text-brand-contrast">
                                    <svg class="h-6 w-6 sm:h-7 sm:w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 0 0-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 0 1 5.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 0 1 9.288 0M15 7a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <span class="block text-sm sm:text-base font-bold text-slate-900">Cualquier <span x-text="staffLabel.toLowerCase()"></span> disponible</span>
                                    <span class="block text-xs text-slate-500">Te mostraremos todos los horarios libres más próximos de nuestro equipo</span>
                                </div>
                            </button>

                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                <template x-for="member in staff" :key="member.id">
                                    <div @click="chooseStaff(member); scrollBookingTop()" role="button" tabindex="0" @keydown.enter="chooseStaff(member); scrollBookingTop()"
                                         class="cursor-pointer rounded-2xl border p-3.5 sm:p-4 text-center transition hover:border-brand/60 hover:shadow-md flex flex-col items-center"
                                         :class="selection.staff?.id === member.id ? 'border-brand bg-soft/50 ring-2 ring-brand/20' : 'border-slate-200 bg-white'">
                                        <img x-show="member.avatar_url" :src="member.avatar_url" alt="" class="mx-auto h-16 w-16 sm:h-20 sm:w-20 rounded-full object-cover ring-4 ring-slate-100">
                                        <span x-show="!member.avatar_url" class="mx-auto grid h-16 w-16 sm:h-20 sm:w-20 place-items-center rounded-full bg-soft text-lg sm:text-xl font-bold text-soft-contrast" x-text="Fmt.initials(member.name)"></span>
                                        <span class="mt-2.5 block text-sm font-bold leading-tight text-slate-900" x-text="member.name"></span>
                                        <ul x-show="Fmt.list(member.specialty).length" class="mt-1.5 w-full space-y-0.5 text-left text-[11px] text-slate-500">
                                            <template x-for="(spec, idx) in Fmt.list(member.specialty)" :key="idx">
                                                <li class="flex items-start gap-1.5">
                                                    <span class="mt-1.5 h-1 w-1 shrink-0 rounded-full bg-brand/70"></span>
                                                    <span x-text="spec"></span>
                                                </li>
                                            </template>
                                        </ul>
                                        <span x-show="!Fmt.list(member.specialty).length" class="mt-1 block text-xs text-slate-500" x-text="staffLabel"></span>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Paso 3 · Fecha y Hora -->
                        <div x-show="step === 3" x-transition.opacity class="rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-xs">
                            <h3 class="text-lg sm:text-xl font-extrabold text-slate-900">3. ¿Cuándo te esperamos?</h3>
                            <p class="mb-4 text-xs sm:text-sm text-slate-500">
                                <span x-text="selection.service?.name"></span> ·
                                <span class="font-medium text-slate-800" x-text="selection.staff ? selection.staff.name : 'Cualquier ' + staffLabel.toLowerCase()"></span>
                            </p>

                            <label class="label">Elige la fecha</label>
                            <div class="no-scrollbar flex gap-2 overflow-x-auto pb-2" x-ref="days">
                                <template x-for="day in days" :key="day">
                                    <button type="button" @click="selectDate(day)"
                                            class="flex w-16 shrink-0 flex-col items-center rounded-2xl border py-2.5 transition"
                                            :class="selection.date === day ? 'border-brand bg-brand text-brand-contrast shadow-md' : 'border-slate-200 bg-white hover:border-brand/50'">
                                        <span class="text-[11px] font-semibold uppercase opacity-85" x-text="day === today ? 'Hoy' : Fmt.weekdayShort(day)"></span>
                                        <span class="text-xl font-extrabold leading-tight my-0.5" x-text="Number(day.slice(8))"></span>
                                        <span class="text-[11px] opacity-85" x-text="Fmt.monthShort(day)"></span>
                                    </button>
                                </template>
                            </div>

                            <div class="mt-5 pt-4 border-t border-slate-100">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <p class="text-sm font-bold text-slate-800" x-text="Fmt.dateLong(selection.date)"></p>
                                    <span x-show="slots.length" class="text-xs text-slate-500" x-text="slots.length + ' horario(s) disponible(s)'"></span>
                                </div>

                                <p x-show="closure && selection.date === closure.date && slots.length" class="mb-3 rounded-xl bg-amber-50 px-3 py-2 text-xs font-medium text-amber-900">
                                    Mostrando horarios disponibles a partir de las <strong x-text="closure?.time"></strong> (hora de reapertura).
                                </p>

                                <div x-show="slotsLoading" class="grid grid-cols-3 sm:grid-cols-4 gap-2.5">
                                    <template x-for="i in 9" :key="i"><div class="h-11 animate-pulse rounded-xl bg-slate-100"></div></template>
                                </div>

                                <p x-show="slotsError" class="rounded-2xl bg-rose-50 p-4 text-sm text-rose-700" x-text="slotsError"></p>

                                <div x-show="!slotsLoading && !slotsError && slots.length" class="grid grid-cols-3 sm:grid-cols-4 gap-2.5">
                                    <template x-for="slot in slots" :key="slot.start">
                                        <button type="button" @click="chooseSlot(slot); scrollBookingTop()"
                                                class="rounded-xl border py-2.5 text-sm font-semibold transition hover:border-brand hover:bg-soft/50 active:scale-95"
                                                :class="selection.slot?.start === slot.start ? 'border-brand bg-brand text-brand-contrast shadow-sm' : 'border-slate-200 text-slate-800 bg-white'">
                                            <span x-text="slot.start"></span>
                                        </button>
                                    </template>
                                </div>

                                <div x-show="!slotsLoading && !slotsError && !slots.length" class="rounded-2xl bg-slate-50 p-6 text-center">
                                    <p class="font-bold text-slate-700" x-text="isSelectedDateClosed ? 'Cerrado temporalmente este día' : 'Sin horarios disponibles este día'"></p>
                                    <p x-show="isSelectedDateClosed" class="mt-1 text-xs sm:text-sm text-slate-500">
                                        El servicio se reanuda <strong x-text="closureReopenText"></strong>. Puedes elegir una fecha a partir de la reapertura.
                                    </p>
                                    <p x-show="!isSelectedDateClosed" class="mt-1 text-xs sm:text-sm text-slate-500">Prueba con otra fecha<span x-show="selection.staff"> o con otro <span x-text="staffLabel.toLowerCase()"></span></span>.</p>
                                    <button type="button" x-show="isSelectedDateClosed" class="btn-primary mt-4" @click="jumpToReopenDate()">Ir al día de reapertura →</button>
                                    <button type="button" x-show="!isSelectedDateClosed" class="btn-light mt-4" @click="nextDay()">Ver el día siguiente →</button>
                                </div>
                            </div>
                        </div>

                        <!-- Paso 4 · Tus datos y confirmación -->
                        <div x-show="step === 4" x-transition.opacity class="rounded-3xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-xs">
                            <h3 class="text-lg sm:text-xl font-extrabold text-slate-900">4. Completa tus datos</h3>
                            <p class="text-xs sm:text-sm text-slate-500">Verifica tu resumen y continúa para <span x-text="(config.deposit_enabled && config.mp_enabled) ? 'realizar tu pago seguro.' : 'confirmar tu cita.'"></span></p>

                            <!-- Opción rápida con Google OAuth centralizado (solo invitados, si Google OAuth está activo) -->
                            <div x-show="!client && config.google_oauth_enabled" class="mt-4 rounded-2xl border border-slate-200/80 bg-slate-50/80 p-3.5 sm:p-4">
                                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="text-xs font-bold text-slate-900">¿Prefieres llenar tus datos en 1 clic?</p>
                                        <p class="text-[11px] text-slate-500 mt-0.5">Continúa con Google para guardar tus citas, lealtad y membresías, o reserva abajo como invitado.</p>
                                    </div>
                                    <div class="shrink-0 flex justify-center sm:justify-end">
                                        <button type="button" @click="startGoogleLogin()"
                                                class="inline-flex items-center justify-center gap-2.5 rounded-full border border-slate-300 bg-white px-4 py-2.5 text-xs font-bold text-slate-800 shadow-xs hover:bg-slate-50 active:scale-[0.99] transition whitespace-nowrap">
                                            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                                                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                                                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z"/>
                                                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                                            </svg>
                                            <span>Continuar con Google</span>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <!-- Resumen visible en móvil -->
                            <div class="lg:hidden mt-4 rounded-2xl bg-soft/60 p-3.5 text-xs sm:text-sm">
                                <dl class="space-y-1.5">
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Servicio</dt><dd class="text-right font-semibold text-slate-900" x-text="selection.service?.name"></dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500" x-text="staffLabel"></dt><dd class="text-right font-semibold text-slate-900" x-text="selection.staff ? selection.staff.name : 'Se asignará automáticamente'"></dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Fecha</dt><dd class="text-right font-semibold text-slate-900" x-text="Fmt.dateLong(selection.date)"></dd></div>
                                    <div class="flex justify-between gap-3"><dt class="text-slate-500">Hora</dt><dd class="text-right font-semibold text-slate-900" x-text="selection.slot ? selection.slot.start + ' – ' + selection.slot.end : ''"></dd></div>
                                    <div class="flex justify-between gap-3 border-t border-black/5 pt-2"><dt class="text-slate-600 font-semibold">Total</dt><dd class="text-right text-base font-extrabold text-slate-900" x-text="Fmt.money(selection.service?.price)"></dd></div>
                                </dl>
                            </div>

                            <form class="mt-5 space-y-4" @submit.prevent="submit()">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                                    <div>
                                        <label class="label" for="client_name">Tu nombre completo</label>
                                        <input id="client_name" type="text" class="input py-2.5" x-model="form.name" autocomplete="name" placeholder="¿Cómo te llamas?" required maxlength="120">
                                        <p class="field-error" x-show="errors.client_name" x-text="errors.client_name"></p>
                                    </div>
                                    <div>
                                        <label class="label" for="client_phone">WhatsApp de contacto</label>
                                        <input id="client_phone" type="tel" class="input py-2.5" x-model="form.phone" autocomplete="tel" inputmode="tel" placeholder="10 dígitos (ej. 55 1234 5678)" required>
                                        <p class="field-error" x-show="errors.client_phone" x-text="errors.client_phone"></p>
                                    </div>
                                </div>

                                <div>
                                    <label class="label" for="client_email">Correo electrónico para comprobante <span class="normal-case text-slate-400" x-text="config.deposit_enabled ? '(recomendado para recibo)' : '(opcional)'"></span></label>
                                    <input id="client_email" type="email" class="input py-2.5" x-model="form.email" autocomplete="email" placeholder="tu@correo.com">
                                    <p class="field-error" x-show="errors.client_email" x-text="errors.client_email"></p>
                                </div>

                                <div>
                                    <label class="label" for="client_notes">Notas o indicaciones especiales <span class="normal-case text-slate-400">(opcional)</span></label>
                                    <textarea id="client_notes" rows="2" class="input" x-model="form.notes" maxlength="500" placeholder="¿Tienes alguna preferencia o detalle para tu servicio?"></textarea>
                                    <p class="field-error" x-show="errors.client_notes" x-text="errors.client_notes"></p>
                                </div>

                                <div x-show="config.booking_notice" class="flex gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs sm:text-sm text-amber-900">
                                    <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                    <div>
                                        <p class="font-bold">Información importante:</p>
                                        <p class="whitespace-pre-line mt-0.5" x-text="config.booking_notice"></p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 rounded-2xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-xs text-slate-600">
                                    <svg class="h-4 w-4 shrink-0 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0 1 18 14.158V11a6.002 6.002 0 0 0-4-5.659V5a2 2 0 1 0-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/></svg>
                                    <span x-show="config.deposit_enabled && config.mp_enabled">En el siguiente paso podrás elegir pagar un anticipo del <strong x-text="config.deposit_percent + '%'"></strong> o el <strong>monto completo</strong> con Mercado Pago.</span>
                                    <span x-show="!(config.deposit_enabled && config.mp_enabled) && config.auto_confirm_appointments">Confirmación inmediata: tu horario queda reservado y confirmado al instante.</span>
                                    <span x-show="!(config.deposit_enabled && config.mp_enabled) && !config.auto_confirm_appointments">Confirmación por el local: enviaremos tu solicitud y te notificaremos en cuanto quede confirmada.</span>
                                </div>

                                <!-- Opción automática si el cliente tiene membresía activa para este servicio -->
                                <div x-show="activeMembershipForSelectedService"
                                     class="rounded-2xl border border-violet-300 bg-violet-50/70 p-3.5 space-y-2">
                                    <label class="flex items-start gap-2.5 cursor-pointer">
                                        <input type="checkbox" class="mt-0.5 rounded border-violet-300 text-brand focus:ring-brand" x-model="useMembershipCredit">
                                        <span class="text-xs text-violet-900">
                                            <strong class="block text-sm">Usar mi membresía activa (<span x-text="activeMembershipForSelectedService?.membership_name"></span>)</strong>
                                            Te quedan <strong x-text="activeMembershipForSelectedService?.sessions_remaining"></strong> sesión(es) disponibles. Esta cita se confirmará sin costo adicional ($0).
                                        </span>
                                    </label>
                                </div>

                                <!-- Selección de método de pago (solo métodos habilitados por el dueño) -->
                                <div x-show="!useMembershipCredit && hasAnyPaymentOption" class="space-y-2.5 rounded-2xl border border-slate-200 bg-slate-50/60 p-3.5">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Elige cómo deseas pagar</p>

                                    <!-- Opción 1: Tarjeta en línea (Mercado Pago) -->
                                    <button type="button" x-show="config.accept_online_card && config.mp_enabled"
                                            @click="bookingPaymentChoice = 'online_card'"
                                            class="w-full rounded-xl border p-3 text-left transition"
                                            :class="bookingPaymentChoice === 'online_card' ? 'border-brand bg-white ring-2 ring-brand/20' : 'border-slate-200 bg-white/70 hover:bg-white'">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs sm:text-sm font-bold text-slate-900">Pago con tarjeta en línea (Mercado Pago)</span>
                                            <span class="badge bg-soft text-soft-contrast text-[10px]" x-text="config.deposit_enabled ? ('Anticipo ' + (config.deposit_percent || 50) + '% o total') : 'Pago seguro'"></span>
                                        </div>
                                        <p x-show="bookingPaymentChoice === 'online_card'" class="mt-1 text-[11px] text-slate-500">
                                            <span x-show="config.deposit_enabled && selection.service">
                                                Anticipo de <strong class="text-slate-800" x-text="Fmt.money(Math.round((Number(selection.service?.price || 0) * (Number(config.deposit_percent || 50) / 100)) * 100) / 100)"></strong> o pago completo (<span x-text="Fmt.money(selection.service?.price || 0)"></span>) con confirmación inmediata.
                                            </span>
                                            <span x-show="!config.deposit_enabled">Confirmación segura mediante Mercado Pago.</span>
                                        </p>
                                    </button>

                                    <!-- Opción 2: Efectivo en sucursal -->
                                    <button type="button" x-show="config.accept_cash"
                                            @click="bookingPaymentChoice = 'cash_on_site'"
                                            class="w-full rounded-xl border p-3 text-left transition"
                                            :class="bookingPaymentChoice === 'cash_on_site' ? 'border-brand bg-white ring-2 ring-brand/20' : 'border-slate-200 bg-white/70 hover:bg-white'">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs sm:text-sm font-bold text-slate-900">Pago en efectivo en sucursal</span>
                                            <span class="badge bg-amber-100 text-amber-800 text-[10px]">Al llegar</span>
                                        </div>
                                        <p x-show="bookingPaymentChoice === 'cash_on_site'" class="mt-1.5 rounded-lg bg-amber-50 p-2 text-[11px] text-amber-900">
                                            Pagarás en efectivo directamente en el establecimiento. Recuerda asistir puntual: si no te presentas a tiempo, el estudio podrá cancelar o liberar tu turno según sus políticas internas.
                                        </p>
                                    </button>

                                    <!-- Opción 3: Transferencia bancaria -->
                                    <button type="button" x-show="config.accept_transfer"
                                            @click="bookingPaymentChoice = 'transfer_on_site'"
                                            class="w-full rounded-xl border p-3 text-left transition"
                                            :class="bookingPaymentChoice === 'transfer_on_site' ? 'border-brand bg-white ring-2 ring-brand/20' : 'border-slate-200 bg-white/70 hover:bg-white'">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-xs sm:text-sm font-bold text-slate-900">Transferencia bancaria</span>
                                            <span class="badge bg-sky-100 text-sky-800 text-[10px]">Directa</span>
                                        </div>
                                        <div x-show="bookingPaymentChoice === 'transfer_on_site'" class="mt-1.5 rounded-lg bg-sky-50 p-2.5 text-[11px] text-sky-900 space-y-0.5">
                                            <p x-show="config.transfer_bank"><strong>Banco:</strong> <span x-text="config.transfer_bank"></span></p>
                                            <p x-show="config.transfer_clabe"><strong>CLABE / Cuenta:</strong> <span class="font-mono select-all" x-text="config.transfer_clabe"></span></p>
                                            <p x-show="config.transfer_holder"><strong>Titular:</strong> <span x-text="config.transfer_holder"></span></p>
                                            <p class="pt-0.5 text-sky-800/80">Acuerda el comprobante directamente con el establecimiento.</p>
                                        </div>
                                    </button>
                                </div>

                                <button type="submit" class="btn-primary w-full py-3.5 text-base font-bold shadow-md" :disabled="submitting">
                                    <svg x-show="submitting" class="h-5 w-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3" class="opacity-25"/><path fill="currentColor" d="M4 12a8 8 0 0 1 8-8v3a5 5 0 0 0-5 5H4Z" class="opacity-75"/></svg>
                                    <span x-text="submitting ? 'Preparando tu reserva…' : (useMembershipCredit ? 'Confirmar cita con membresía ($0)' : ((bookingPaymentChoice === 'online_card' && config.deposit_enabled && config.mp_enabled && config.accept_online_card) ? 'Continuar al pago →' : (config.auto_confirm_appointments ? 'Confirmar y agendar cita' : 'Solicitar cita')))"></span>
                                </button>
                            </form>
                        </div>
                    </div>

                    <!-- Resumen lateral desktop (solo Pasos 1-4) -->
                    <aside class="hidden lg:block lg:col-span-4">
                        <div class="rounded-3xl border border-slate-200/90 bg-white p-5 shadow-xs">
                            <div class="flex items-center justify-between border-b border-slate-100 pb-3.5">
                                <h3 class="font-extrabold text-slate-900">Tu Cita</h3>
                                <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-slate-100 text-slate-600" x-text="'Paso ' + step + ' de 4'"></span>
                            </div>
                            <div class="mt-4 space-y-3.5 text-sm">
                                <div>
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Servicio</span>
                                    <div x-show="selection.service" class="mt-1 flex items-start justify-between gap-2">
                                        <div>
                                            <p class="font-bold text-slate-900" x-text="selection.service?.name"></p>
                                            <p class="text-xs text-slate-500" x-text="Fmt.duration(selection.service?.duration_minutes)"></p>
                                        </div>
                                        <span class="font-extrabold text-slate-900" x-text="Fmt.money(selection.service?.price)"></span>
                                    </div>
                                    <p x-show="!selection.service" class="mt-1 text-xs text-slate-400 italic">Aún no seleccionado</p>
                                </div>
                                <div class="border-t border-slate-100 pt-3">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400" x-text="staffLabel"></span>
                                    <p x-show="selection.staffChosen" class="mt-1 font-semibold text-slate-900" x-text="selection.staff ? selection.staff.name : 'Cualquiera disponible'"></p>
                                    <p x-show="!selection.staffChosen" class="mt-1 text-xs text-slate-400 italic">Pendiente de elegir</p>
                                </div>
                                <div class="border-t border-slate-100 pt-3">
                                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Horario</span>
                                    <div x-show="selection.slot" class="mt-1">
                                        <p class="font-semibold text-slate-900" x-text="Fmt.dateLong(selection.date)"></p>
                                        <p class="text-xs font-bold text-emerald-700" x-text="selection.slot?.start + ' a ' + selection.slot?.end"></p>
                                    </div>
                                    <p x-show="!selection.slot" class="mt-1 text-xs text-slate-400 italic">Pendiente de elegir</p>
                                </div>
                                <div class="border-t border-slate-100 pt-3 flex items-baseline justify-between">
                                    <span class="font-bold text-slate-700">Total:</span>
                                    <span class="text-xl font-extrabold text-slate-900" x-text="selection.service ? Fmt.money(selection.service.price) : '—'"></span>
                                </div>
                            </div>
                        </div>
                    </aside>
                </div>

                <!-- ==================== PASO 5 EXCLUSIVO: SOLO PAGO CON TARJETA (sin ficha hasta confirmar pago) ==================== -->
                <div x-show="step === 5 && receipt" x-transition.opacity class="mx-auto w-full max-w-lg space-y-4">
                    <div class="rounded-2xl border border-slate-200/80 bg-white px-4 py-3 text-left shadow-xs flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <p class="truncate text-xs sm:text-sm font-extrabold text-slate-900" x-text="receipt?.service?.name"></p>
                            <p class="truncate text-[11px] text-slate-500"
                               x-text="Fmt.dateLong(receipt?.date) + ' · ' + (receipt?.start_time || '')"></p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-[10px] font-semibold uppercase tracking-wide text-slate-400">A pagar ahora</p>
                            <p class="text-lg font-extrabold text-brand-ink" x-text="Fmt.money(apptPayAmount)"></p>
                        </div>
                    </div>

                    <div class="w-full overflow-hidden rounded-3xl border border-brand/40 bg-white p-3.5 sm:p-5 text-left shadow-sm">
                        <div class="mb-3 flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm sm:text-base font-extrabold text-slate-900"
                                   x-text="apptPaymentMode === 'full' ? 'Pago completo del servicio' : 'Pago de anticipo'"></p>
                                <p class="text-xs text-slate-500">Al aprobarse tu pago verás de inmediato la ficha de tu cita.</p>
                            </div>
                            <span class="shrink-0 rounded-full bg-emerald-50 px-2.5 py-1 text-[10px] font-bold text-emerald-700">Pago seguro</span>
                        </div>

                        <!-- Selector: Anticipo vs Pago completo -->
                        <div x-show="apptHasDepositChoice" class="mb-4 grid grid-cols-2 gap-2">
                            <button type="button" @click="setApptPaymentMode('deposit')"
                                    class="rounded-2xl border p-2.5 sm:p-3 text-left transition"
                                    :class="apptPaymentMode === 'deposit'
                                        ? 'border-brand bg-soft/75 ring-1 ring-brand/40'
                                        : 'border-slate-200 bg-slate-50/70 hover:border-slate-300'">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-extrabold text-slate-900">Anticipo</span>
                                    <span class="rounded-full bg-white px-1.5 py-0.5 text-[10px] font-bold text-brand-ink ring-1 ring-black/5" x-text="(config.deposit_percent || 50) + '%'"></span>
                                </div>
                                <p class="mt-1 text-sm sm:text-base font-extrabold text-slate-900" x-text="Fmt.money(receipt?.deposit_amount || 0)"></p>
                                <p class="mt-0.5 text-[10px] leading-tight text-slate-500">Resta <span class="font-semibold" x-text="Fmt.money(Math.max(0, (receipt?.total_price || 0) - (receipt?.deposit_amount || 0)))"></span> en sucursal</p>
                            </button>
                            <button type="button" @click="setApptPaymentMode('full')"
                                    class="rounded-2xl border p-2.5 sm:p-3 text-left transition"
                                    :class="apptPaymentMode === 'full'
                                        ? 'border-brand bg-soft/75 ring-1 ring-brand/40'
                                        : 'border-slate-200 bg-slate-50/70 hover:border-slate-300'">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-extrabold text-slate-900">Pago completo</span>
                                    <span class="rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">100%</span>
                                </div>
                                <p class="mt-1 text-sm sm:text-base font-extrabold text-slate-900" x-text="Fmt.money(receipt?.total_price || 0)"></p>
                                <p class="mt-0.5 text-[10px] leading-tight text-slate-500">Sin saldo pendiente en sucursal</p>
                            </button>
                        </div>

                        <div x-show="mpBrickError" class="mb-3 rounded-2xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800 flex items-start gap-2">
                            <svg class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                            <span x-text="mpBrickError"></span>
                        </div>
                        <div x-show="mpBrickLoading" class="mb-2 flex items-center justify-center gap-2 rounded-xl bg-slate-50 py-8 text-xs font-medium text-slate-500">
                            <span class="h-4 w-4 animate-spin rounded-full border-2 border-brand/30 border-t-brand"></span>
                            <span>Cargando formulario seguro de Mercado Pago…</span>
                        </div>
                        <div id="mp-appt-brick" class="w-full min-w-0 max-w-full overflow-x-hidden"></div>
                        <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-[11px] leading-relaxed text-amber-900 ring-1 ring-amber-200">
                            <strong>Política de no reembolso:</strong> los anticipos y pagos de servicios no son reembolsables, ya que tu horario y espacio quedan apartados exclusivamente para ti.
                            <button type="button" @click="legalModal = 'terms'" class="font-bold underline">Ver términos</button>
                        </p>
                    </div>
                </div>

                <!-- ==================== PASO 6 FINAL: FICHA DE TU CITA (solo tras confirmar cita / aprobar pago) ==================== -->
                <div x-show="step === 6 && receipt" x-transition.opacity class="mx-auto w-full max-w-lg rounded-3xl border border-slate-200/80 bg-white px-4 py-6 sm:p-8 shadow-xs text-center">
                    <div class="mx-auto grid h-16 w-16 place-items-center rounded-full shadow-inner"
                         :class="['confirmed', 'completed'].includes(receipt?.status) ? 'bg-emerald-100 text-emerald-600' : (receipt?.status === 'in_progress' ? 'bg-soft text-soft-contrast' : (receipt?.status === 'cancelled' ? 'bg-rose-100 text-rose-600' : 'bg-amber-100 text-amber-600'))">
                        <svg x-show="['confirmed', 'completed'].includes(receipt?.status)" class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                        <svg x-show="receipt?.status === 'pending' || receipt?.status === 'in_progress'" class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        <svg x-show="receipt?.status === 'cancelled'" class="h-9 w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </div>

                    <h3 class="mt-4 text-xl sm:text-2xl font-extrabold text-slate-900"
                        x-text="receipt?.status === 'confirmed' ? '¡Cita confirmada!' : (receipt?.status === 'in_progress' ? 'Tu cita está en proceso' : (receipt?.status === 'completed' ? '¡Cita completada!' : (receipt?.status === 'cancelled' ? 'Cita cancelada' : '¡Solicitud recibida!')))"></h3>
                    <p class="mx-auto mt-1.5 max-w-md text-xs sm:text-sm text-slate-500">
                        <template x-if="receipt?.status === 'confirmed'">
                            <span>Te esperamos con gusto, <strong class="text-slate-800" x-text="receipt?.client.name"></strong>. Te enviaremos un recordatorio <strong>2 horas</strong> y <strong>15 minutos</strong> antes de tu cita.</span>
                        </template>
                        <template x-if="receipt?.status === 'pending'">
                            <span>Gracias, <strong class="text-slate-800" x-text="receipt?.client.name"></strong>. Tu solicitud ya llegó al encargado; te avisaremos en cuanto quede confirmada.</span>
                        </template>
                        <template x-if="receipt?.status === 'cancelled'">
                            <span>Esta cita fue cancelada. Puedes elegir otro horario disponible cuando gustes.</span>
                        </template>
                    </p>

                    <!-- Ficha / Folio de la cita -->
                    <div class="relative mt-5 overflow-hidden rounded-2xl sm:rounded-3xl border border-dashed border-slate-300 bg-soft/45 p-4 sm:p-5 text-left text-sm">
                        <div class="mb-3.5 flex items-center justify-between border-b border-black/5 pb-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Folio de reserva</span>
                            <span class="font-mono text-lg font-extrabold text-slate-900" x-text="receipt?.code"></span>
                        </div>
                        <dl class="space-y-2.5 text-xs sm:text-sm">
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Servicio</dt><dd class="text-right font-bold text-slate-900" x-text="receipt?.service.name"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500" x-text="staffLabel"></dt><dd class="text-right font-semibold text-slate-900" x-text="receipt?.staff.name"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Fecha</dt><dd class="text-right font-semibold text-slate-900" x-text="Fmt.dateLong(receipt?.date)"></dd></div>
                            <div class="flex justify-between gap-3"><dt class="text-slate-500">Horario</dt><dd class="text-right font-semibold text-slate-900" x-text="receipt ? receipt.start_time + ' – ' + receipt.end_time : ''"></dd></div>
                            <div class="flex justify-between gap-3">
                                <dt class="text-slate-500">Estado</dt>
                                <dd class="text-right">
                                    <span class="badge"
                                          :class="STATUS_BADGE[receipt?.status] || 'bg-amber-100 text-amber-800'"
                                          x-text="receipt?.status_label"></span>
                                </dd>
                            </div>
                            <template x-if="receipt?.payment_status === 'paid'">
                                <div class="flex justify-between gap-3 border-t border-black/5 pt-2.5">
                                    <dt class="text-emerald-700 font-semibold">Pagado en línea</dt>
                                    <dd class="text-right font-extrabold text-emerald-700" x-text="Fmt.money(receipt?.deposit_amount || receipt?.total_price)"></dd>
                                </div>
                            </template>
                            <template x-if="receipt?.payment_status === 'paid' && Number(receipt?.total_price || 0) > Number(receipt?.deposit_amount || 0)">
                                <div class="flex justify-between gap-3">
                                    <dt class="text-slate-500">Resta en sucursal</dt>
                                    <dd class="text-right font-bold text-slate-900" x-text="Fmt.money(Math.max(0, Number(receipt?.total_price || 0) - Number(receipt?.deposit_amount || 0)))"></dd>
                                </div>
                            </template>
                            <div class="flex justify-between gap-3 border-t border-black/5 pt-2.5">
                                <dt class="text-slate-600 font-semibold">Total del servicio</dt>
                                <dd class="text-right text-base sm:text-lg font-extrabold text-slate-900" x-text="Fmt.money(receipt?.total_price)"></dd>
                            </div>
                        </dl>
                    </div>

                    <!-- Pago voluntario en línea si el estudio acepta MP sin anticipo obligatorio -->
                    <div x-show="!receipt?.requires_payment && receipt?.payment_status !== 'paid' && config.mp_enabled && !['cancelled', 'completed'].includes(receipt?.status)"
                         class="mt-4 rounded-2xl border border-brand/35 bg-soft/45 p-3.5 text-left">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5">
                            <div class="min-w-0">
                                <p class="text-xs sm:text-sm font-extrabold text-slate-900">¿Deseas pagar tu servicio en línea?</p>
                                <p class="text-[11px] text-slate-500">Liquida ahora con Mercado Pago (<strong x-text="Fmt.money(receipt?.total_price || 0)"></strong>).</p>
                            </div>
                            <button type="button" @click="openOptionalApptOnlinePay()"
                                    class="btn-primary w-full sm:w-auto shrink-0 px-4 py-2 text-xs font-bold">
                                Ir a pagar
                            </button>
                        </div>
                    </div>

                    <div class="mt-5 space-y-2.5">
                        <a :href="googleCalendarUrl(receipt)" target="_blank" rel="noopener" class="btn-light w-full py-3 text-xs sm:text-sm">
                            <svg class="h-4 w-4 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z"/></svg>
                            Agregar al calendario
                        </a>
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" x-show="client" class="btn-light py-2.5 text-xs" @click="closeBookingModal(); openMyAppointments()">
                                Ver mis citas
                            </button>
                            <button type="button" x-show="!client" class="btn-light py-2.5 text-xs" @click="closeBookingModal(); openAuth('register')">
                                Crear cuenta
                            </button>
                            <button type="button" class="btn-primary py-2.5 text-xs font-bold" @click="closeBookingModal()">
                                Listo
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: Carrito de compras y Pedido -->
    <div x-show="cartModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="closeCart()" @keydown.escape.window="closeCart()">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div x-ref="cartScroll" class="ms-modal-body px-3.5 py-5 sm:p-6">
                <!-- Vista A: Carrito + Entrega (Tienda o Domicilio) + Datos -->
                <template x-if="cartStep === 'cart'">
                    <div>
                        <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-4">
                            <div>
                                <h2 class="text-xl font-extrabold text-slate-900">Tu carrito</h2>
                                <p class="text-xs text-slate-500"
                                   x-text="(canPayOrderOnline && canPayOrderCash) ? 'Elige pago en línea con Mercado Pago o pago en efectivo.' : (canPayOrderCash ? 'Pago en efectivo al recibir tus productos.' : 'Pago en línea seguro con Mercado Pago.')"></p>
                            </div>
                            <button type="button" @click="closeCart()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <div x-show="!cart.length" class="my-6 rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                            <p class="font-semibold text-slate-700">Tu carrito está vacío</p>
                            <p class="mt-1 text-xs">Agrega los productos que desees para continuar al pago.</p>
                            <button type="button" class="btn-primary mt-4 text-xs" @click="closeCart(); scrollToSection('productos')">Explorar productos</button>
                        </div>

                        <div x-show="cart.length" class="mt-4 space-y-4">
                            <!-- Artículos del carrito -->
                            <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 overflow-hidden">
                                <template x-for="item in cart" :key="item.product_id">
                                    <div class="flex items-center gap-3 p-3 bg-white">
                                        <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                                            <img x-show="item.image_url" :src="item.image_url" :alt="item.name" class="h-full w-full object-cover">
                                            <div x-show="!item.image_url" class="grid h-full w-full place-items-center text-slate-400">
                                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                                            </div>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <p class="truncate text-sm font-bold text-slate-900" x-text="item.name"></p>
                                            <p class="text-xs text-slate-500"><span x-text="Fmt.money(item.price)"></span> c/u · <span x-text="'Máx. ' + productStock(item.product_id)"></span></p>
                                            <div class="mt-1.5 inline-flex items-center gap-1.5 rounded-lg bg-slate-100 p-0.5">
                                                <button type="button" @click="updateCartQty(item.product_id, -1)" class="grid h-6 w-6 place-items-center rounded-md bg-white text-xs font-bold text-slate-900 shadow-xs hover:bg-soft">−</button>
                                                <span class="min-w-[20px] text-center text-xs font-bold text-slate-900" x-text="item.quantity"></span>
                                                <button type="button" @click="updateCartQty(item.product_id, 1)" :disabled="item.quantity >= productStock(item.product_id)" class="grid h-6 w-6 place-items-center rounded-md bg-white text-xs font-bold text-slate-900 shadow-xs hover:bg-soft disabled:opacity-40">+</button>
                                            </div>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="text-sm font-extrabold text-brand" x-text="Fmt.money(item.price * item.quantity)"></p>
                                            <button type="button" @click="removeFromCart(item.product_id)" class="mt-1 text-[11px] font-medium text-rose-600 hover:underline">Quitar</button>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Aviso si no hay ningún método de pago disponible para esta modalidad -->
                            <div x-show="!canCheckoutOrder" class="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900">
                                <strong>Pagos aún no disponibles:</strong> este estudio todavía no ha habilitado un método de pago para esta modalidad de entrega.
                            </div>

                            <!-- Paso obligatorio 1ª vez: Iniciar sesión o crear cuenta para guardar compras y direcciones -->
                            <div x-show="!client" class="rounded-2xl border border-brand/35 bg-soft/45 p-4 text-center space-y-3">
                                <div class="mx-auto grid h-11 w-11 place-items-center rounded-2xl bg-brand/20 text-brand-ink">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z"/></svg>
                                </div>
                                <div>
                                    <p class="text-sm font-extrabold text-slate-900">Inicia sesión o crea tu cuenta para comprar</p>
                                    <p class="mt-1 text-xs leading-relaxed text-slate-600">
                                        Solo te lo pedimos la primera vez. Guardaremos tu cuenta, tus compras y <strong>Mis direcciones</strong> para que en tu próxima compra solo selecciones y pagues.
                                    </p>
                                </div>
                                <div class="flex items-center justify-between rounded-xl bg-white/80 px-3.5 py-2.5 text-xs ring-1 ring-black/5">
                                    <span class="font-semibold text-slate-600">Total del carrito</span>
                                    <span class="text-base font-extrabold text-slate-900" x-text="Fmt.money(cartTotal)"></span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                                    <button type="button" @click="promptCartAuth('login')" class="btn-primary py-2.5 text-xs font-bold">
                                        Iniciar sesión
                                    </button>
                                    <button type="button" @click="promptCartAuth('register')" class="btn-light py-2.5 text-xs font-bold">
                                        Crear cuenta gratis
                                    </button>
                                </div>
                            </div>

                            <p x-show="client && (orderErrors.general || orderErrors.items || orderErrors.pickup_method || orderErrors.payment_method)"
                               class="rounded-xl bg-rose-50 p-3 text-xs font-medium text-rose-700"
                               x-text="orderErrors.general || orderErrors.items || orderErrors.pickup_method || orderErrors.payment_method"></p>

                            <!-- Datos del cliente y modalidad de entrega (solo con cuenta iniciada) -->
                            <form x-show="client" class="space-y-3.5" @submit.prevent="submitOrder()">
                                <!-- Cuenta conectada -->
                                <div class="flex items-center justify-between gap-2 rounded-2xl bg-slate-50 px-3.5 py-2.5 text-xs ring-1 ring-black/5">
                                    <div class="flex min-w-0 items-center gap-2.5">
                                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-[11px] font-extrabold text-brand-contrast" x-text="Fmt.initials(client?.name)"></span>
                                        <div class="min-w-0">
                                            <p class="truncate font-bold text-slate-900" x-text="client?.name"></p>
                                            <p class="truncate text-[11px] text-slate-500" x-text="client?.email || Fmt.phone(client?.phone)"></p>
                                        </div>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Cuenta guardada</span>
                                </div>

                                <!-- Selector de entrega (si el negocio habilitó ambas o una sola) -->
                                <div>
                                    <label class="label">Modalidad de entrega</label>
                                    <div class="grid gap-2" :class="(config.products_pickup_enabled !== false && config.products_delivery_enabled) ? 'grid-cols-2' : 'grid-cols-1'">
                                        <button type="button"
                                                x-show="config.products_pickup_enabled !== false"
                                                @click="setOrderPickupMethod('branch_pickup')"
                                                class="rounded-2xl border px-3 py-2.5 text-left transition"
                                                :class="orderForm.pickup_method === 'branch_pickup' ? 'border-brand bg-soft/65 ring-2 ring-brand/25' : 'border-slate-200 bg-slate-50/70'">
                                            <span class="block text-xs font-extrabold text-slate-900">Recoger en tienda</span>
                                            <span class="block text-[10px] text-slate-500">Presenta tu folio en sucursal</span>
                                        </button>
                                        <button type="button"
                                                x-show="config.products_delivery_enabled"
                                                @click="setOrderPickupMethod('home_delivery')"
                                                class="rounded-2xl border px-3 py-2.5 text-left transition"
                                                :class="orderForm.pickup_method === 'home_delivery' ? 'border-brand bg-soft/65 ring-2 ring-brand/25' : 'border-slate-200 bg-slate-50/70'">
                                            <span class="block text-xs font-extrabold text-slate-900">Entrega a domicilio</span>
                                            <span class="block text-[10px] text-slate-500">Envío a tu dirección exacta</span>
                                        </button>
                                    </div>
                                </div>

                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="label">Quién recibe *</label>
                                        <input type="text" class="input" x-model="orderForm.name" placeholder="Nombre de quien recibe" required maxlength="120">
                                        <p class="field-error" x-show="orderErrors.client_name" x-text="orderErrors.client_name"></p>
                                    </div>
                                    <div>
                                        <label class="label">WhatsApp (10 dígitos) *</label>
                                        <input type="tel" class="input" x-model="orderForm.phone" placeholder="55 1234 5678" required inputmode="tel">
                                        <p class="field-error" x-show="orderErrors.client_phone" x-text="orderErrors.client_phone"></p>
                                    </div>
                                </div>
                                <div>
                                    <label class="label">Correo electrónico <span class="normal-case text-slate-400">(para comprobante de pago)</span></label>
                                    <input type="email" class="input" x-model="orderForm.email" placeholder="tu@correo.com">
                                </div>

                                <!-- Dirección cuando elige Entrega a domicilio: Mis direcciones guardadas + Nueva dirección -->
                                <div x-show="orderForm.pickup_method === 'home_delivery'" x-transition
                                     class="rounded-2xl border border-brand/30 bg-soft/35 p-3.5 space-y-3">

                                    <!-- Selector "Mis direcciones" cuando ya tiene direcciones guardadas -->
                                    <div x-show="myAddresses.length > 0 && !addingNewAddress" class="space-y-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-xs font-extrabold uppercase tracking-wider text-brand-ink">Mis direcciones</p>
                                            <span class="text-[11px] font-semibold text-slate-500" x-text="myAddresses.length + (myAddresses.length === 1 ? ' guardada' : ' guardadas')"></span>
                                        </div>

                                        <div class="space-y-2">
                                            <template x-for="addr in myAddresses" :key="'cart-addr-' + addr.id">
                                                <div @click="selectSavedAddress(addr)"
                                                     role="button"
                                                     tabindex="0"
                                                     class="cursor-pointer rounded-2xl border p-3 transition"
                                                     :class="Number(selectedAddressId) === Number(addr.id) ? 'border-brand bg-white ring-2 ring-brand/25 shadow-xs' : 'border-slate-200 bg-white/75 hover:border-brand/50'">
                                                    <div class="flex items-start justify-between gap-2">
                                                        <div class="flex items-start gap-2.5 min-w-0">
                                                            <span class="mt-0.5 grid h-4 w-4 shrink-0 place-items-center rounded-full border"
                                                                  :class="Number(selectedAddressId) === Number(addr.id) ? 'border-brand bg-brand text-brand-contrast' : 'border-slate-300 bg-white'">
                                                                <span x-show="Number(selectedAddressId) === Number(addr.id)" class="h-1.5 w-1.5 rounded-full bg-current"></span>
                                                            </span>
                                                            <div class="min-w-0">
                                                                <div class="flex flex-wrap items-center gap-1.5">
                                                                    <span class="text-xs font-extrabold text-slate-900" x-text="client?.name || 'Mi dirección'"></span>
                                                                    <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold text-slate-600" x-text="addr.property_label"></span>
                                                                    <span x-show="addr.is_default" class="rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">Predeterminada</span>
                                                                </div>
                                                                <p class="mt-1 text-xs leading-relaxed text-slate-600" x-text="addr.summary_text"></p>
                                                            </div>
                                                        </div>
                                                        <button type="button" @click.stop="deleteSavedAddress(addr.id)"
                                                                class="shrink-0 rounded-lg p-1 text-slate-400 hover:bg-rose-50 hover:text-rose-600 transition"
                                                                title="Eliminar dirección" aria-label="Eliminar dirección">
                                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                                        </button>
                                                    </div>
                                                </div>
                                            </template>
                                        </div>

                                        <button type="button" @click="startNewAddress()"
                                                class="flex w-full items-center justify-center gap-1.5 rounded-xl border border-dashed border-brand/60 bg-white/80 py-2.5 text-xs font-extrabold text-brand-ink hover:bg-white transition">
                                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                                            <span>Agregar nueva dirección</span>
                                        </button>
                                    </div>

                                    <!-- Formulario para primera dirección o nueva dirección -->
                                    <div x-show="myAddresses.length === 0 || addingNewAddress" class="space-y-3">
                                        <div class="flex items-center justify-between gap-2">
                                            <p class="text-xs font-extrabold uppercase tracking-wider text-brand-ink"
                                               x-text="myAddresses.length > 0 ? 'Nueva dirección de entrega' : 'Dirección de entrega'"></p>
                                            <button type="button" x-show="myAddresses.length > 0" @click="cancelNewAddress()"
                                                    class="text-[11px] font-bold text-slate-600 hover:text-slate-900 hover:underline">
                                                ← Mis direcciones
                                            </button>
                                        </div>

                                        <div>
                                            <label class="label">Tipo de inmueble *</label>
                                            <div class="grid grid-cols-2 gap-1.5">
                                                <template x-for="pt in [
                                                    { id: 'casa', label: 'Casa' },
                                                    { id: 'departamento', label: 'Departamento' },
                                                    { id: 'residencia', label: 'Residencia / Privada' },
                                                    { id: 'oficina', label: 'Oficina / Local' }
                                                ]" :key="pt.id">
                                                    <button type="button" @click="orderForm.delivery_address.property_type = pt.id"
                                                            class="rounded-xl border px-2.5 py-2 text-xs font-bold transition"
                                                            :class="orderForm.delivery_address.property_type === pt.id ? 'border-brand bg-white text-slate-900 ring-1 ring-brand/40' : 'border-slate-200 bg-white/60 text-slate-600'">
                                                        <span x-text="pt.label"></span>
                                                    </button>
                                                </template>
                                            </div>
                                            <p class="field-error" x-show="orderErrors.property_type" x-text="orderErrors.property_type"></p>
                                        </div>

                                        <div>
                                            <label class="label">Calle *</label>
                                            <input type="text" class="input bg-white" x-model="orderForm.delivery_address.street" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="160" placeholder="Ej. Av. Reforma">
                                            <p class="field-error" x-show="orderErrors.street" x-text="orderErrors.street"></p>
                                        </div>

                                        <div class="grid grid-cols-2 gap-2.5">
                                            <div>
                                                <label class="label">Núm. exterior *</label>
                                                <input type="text" class="input bg-white" x-model="orderForm.delivery_address.ext_number" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="30" placeholder="Ej. 245">
                                                <p class="field-error" x-show="orderErrors.ext_number" x-text="orderErrors.ext_number"></p>
                                            </div>
                                            <div>
                                                <label class="label">Núm. interior <span class="normal-case text-slate-400">(opcional)</span></label>
                                                <input type="text" class="input bg-white" x-model="orderForm.delivery_address.int_number" maxlength="30" placeholder="Ej. Depto 4B">
                                            </div>
                                        </div>

                                        <div>
                                            <label class="label">Colonia / Fraccionamiento *</label>
                                            <input type="text" class="input bg-white" x-model="orderForm.delivery_address.neighborhood" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="120" placeholder="Ej. Col. Centro">
                                            <p class="field-error" x-show="orderErrors.neighborhood" x-text="orderErrors.neighborhood"></p>
                                        </div>

                                        <div>
                                            <label class="label">Entre calles y referencias <span class="normal-case text-slate-400">(recomendado)</span></label>
                                            <input type="text" class="input bg-white" x-model="orderForm.delivery_address.cross_streets" maxlength="200" placeholder="Ej. Entre Juárez e Hidalgo, portón blanco">
                                        </div>

                                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                            <div>
                                                <label class="label">Municipio / Ciudad *</label>
                                                <input type="text" class="input bg-white" x-model="orderForm.delivery_address.city" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="120" placeholder="Ciudad">
                                                <p class="field-error" x-show="orderErrors.city" x-text="orderErrors.city"></p>
                                            </div>
                                            <div>
                                                <label class="label">Estado *</label>
                                                <input type="text" class="input bg-white" x-model="orderForm.delivery_address.state" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="120" placeholder="Estado">
                                                <p class="field-error" x-show="orderErrors.state" x-text="orderErrors.state"></p>
                                            </div>
                                            <div>
                                                <label class="label">Código Postal *</label>
                                                <input type="text" class="input bg-white" x-model="orderForm.delivery_address.postal_code" :required="orderForm.pickup_method === 'home_delivery' && (myAddresses.length === 0 || addingNewAddress)" maxlength="10" inputmode="numeric" placeholder="Ej. 06000">
                                                <p class="field-error" x-show="orderErrors.postal_code" x-text="orderErrors.postal_code"></p>
                                            </div>
                                        </div>

                                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                            <p class="text-[11px] text-slate-500">Se guardará automáticamente en <strong>Mis direcciones</strong>.</p>
                                            <button type="button" @click="saveNewAddress()" :disabled="savingAddress"
                                                    class="rounded-xl bg-white px-3 py-1.5 text-xs font-bold text-brand-ink ring-1 ring-brand/40 hover:bg-soft/60 transition disabled:opacity-50">
                                                <span x-text="savingAddress ? 'Guardando…' : 'Guardar ahora'"></span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <div>
                                    <label class="label">Notas del pedido <span class="normal-case text-slate-400">(opcional)</span></label>
                                    <input type="text" class="input" x-model="orderForm.notes" maxlength="500" placeholder="Indicaciones adicionales para tu entrega">
                                </div>

                                <!-- Selector de método de pago según modalidad de entrega y configuración del estudio -->
                                <div x-show="canCheckoutOrder">
                                    <label class="label">Método de pago</label>
                                    <div class="grid gap-2" :class="(canPayOrderOnline && canPayOrderCash) ? 'grid-cols-2' : 'grid-cols-1'">
                                        <button type="button"
                                                x-show="canPayOrderOnline"
                                                @click="orderForm.payment_method = 'mercado_pago'"
                                                class="rounded-2xl border px-3 py-2.5 text-left transition"
                                                :class="orderForm.payment_method === 'mercado_pago' ? 'border-brand bg-soft/65 ring-2 ring-brand/25' : 'border-slate-200 bg-slate-50/70'">
                                            <span class="block text-xs font-extrabold text-slate-900">Pago en línea</span>
                                            <span class="block text-[10px] text-slate-500">Tarjeta vía Mercado Pago</span>
                                        </button>
                                        <button type="button"
                                                x-show="canPayOrderCash"
                                                @click="orderForm.payment_method = 'cash'"
                                                class="rounded-2xl border px-3 py-2.5 text-left transition"
                                                :class="orderForm.payment_method === 'cash' ? 'border-emerald-500 bg-emerald-50/70 ring-2 ring-emerald-500/20' : 'border-slate-200 bg-slate-50/70'">
                                            <span class="block text-xs font-extrabold text-slate-900">Pago en efectivo</span>
                                            <span class="block text-[10px] text-slate-500"
                                                  x-text="orderForm.pickup_method === 'home_delivery' ? 'Paga al recibir en tu domicilio' : 'Paga al recoger en sucursal'"></span>
                                        </button>
                                    </div>
                                </div>

                                <div class="flex items-center justify-between border-t border-slate-100 pt-3">
                                    <div>
                                        <span class="block text-xs font-semibold text-slate-500"
                                              x-text="orderForm.payment_method === 'cash' ? (orderForm.pickup_method === 'home_delivery' ? 'Efectivo · Al recibir en domicilio' : 'Efectivo · Al recoger en sucursal') : 'Pago en línea · Mercado Pago'"></span>
                                        <span class="text-sm font-bold text-slate-800">Total a pagar</span>
                                    </div>
                                    <span class="text-xl font-extrabold text-slate-900" x-text="Fmt.money(cartTotal)"></span>
                                </div>

                                <button type="submit" class="btn-primary w-full py-3.5 text-sm font-bold shadow-md disabled:opacity-50" :disabled="orderSubmitting || !canCheckoutOrder">
                                    <span x-text="orderSubmitting ? (orderForm.payment_method === 'cash' ? 'Confirmando pedido…' : 'Preparando pago…') : (orderForm.payment_method === 'cash' ? 'Confirmar pedido (pago en efectivo) →' : 'Continuar al pago en línea →')"></span>
                                </button>
                                <p class="text-center text-[11px] leading-relaxed text-slate-500">
                                    <span x-show="orderForm.payment_method !== 'cash'">Tu pedido se registrará únicamente al aprobarse el pago. Puedes cancelar mientras siga pendiente con reembolso automático.</span>
                                    <span x-show="orderForm.payment_method === 'cash'">Tu pedido se confirma de inmediato y pagarás en efectivo al momento de la entrega.</span>
                                    <button type="button" @click="legalModal = 'terms'" class="font-bold text-brand-ink underline">Ver términos</button>
                                </p>
                            </form>
                        </div>
                    </div>
                </template>

                <!-- Vista B (EXCLUSIVA DE PAGO): Checkout Pro (alta aprobación) + Tarjeta en línea -->
                <template x-if="cartStep === 'pay' && orderReceipt">
                    <div>
                        <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3.5">
                            <div>
                                <span class="inline-flex items-center rounded-full bg-soft px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider text-soft-contrast">Paso 2 de 2 · Pago</span>
                                <h2 class="mt-1 text-lg font-extrabold text-slate-900">Pago seguro en línea</h2>
                                <p class="text-xs text-slate-500" x-text="orderReceipt.pickup_label + ' · Al aprobarse tu pago verás la ficha de tu pedido.'"></p>
                            </div>
                            <button type="button" @click="closeCart()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            </button>
                        </div>

                        <!-- Opción recomendada: Checkout Pro oficial de Mercado Pago (tarjetas débito/crédito, 3DS y saldo MP) -->
                        <div class="mt-4 rounded-2xl border border-sky-200 bg-sky-50/70 p-4 space-y-3 text-left">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <span class="inline-flex items-center rounded-full bg-sky-600 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider text-white">Recomendado · Mayor aprobación</span>
                                    <p class="mt-1 text-sm font-extrabold text-slate-900">Pagar con Mercado Pago</p>
                                    <p class="text-[11px] leading-snug text-slate-600">Ideal para tarjetas de débito, crédito, saldo de Mercado Pago y verificación bancaria segura.</p>
                                </div>
                                <span class="shrink-0 text-lg font-extrabold text-slate-900" x-text="Fmt.money(orderReceipt.total_amount)"></span>
                            </div>
                            <button type="button" @click="payOrderWithPreference()" :disabled="orderPrefLoading"
                                    class="btn-primary min-h-[44px] w-full py-2.5 text-sm font-extrabold shadow-sm disabled:opacity-60">
                                <span x-text="orderPrefLoading ? 'Abriendo Mercado Pago…' : 'Ir a pagar en Mercado Pago →'"></span>
                            </button>
                        </div>

                        <div class="my-3 flex items-center gap-2 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                            <span class="h-px flex-1 bg-slate-200"></span>
                            <span>o ingresa tu tarjeta aquí</span>
                            <span class="h-px flex-1 bg-slate-200"></span>
                        </div>

                        <div class="w-full overflow-hidden rounded-2xl sm:rounded-3xl border border-brand/40 bg-white p-3 sm:p-4 text-left shadow-sm">
                            <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                                <p class="text-sm font-extrabold text-slate-900">Ingresa los datos de tu tarjeta</p>
                                <span class="text-lg font-extrabold text-brand-ink" x-text="Fmt.money(orderReceipt.total_amount)"></span>
                            </div>
                            <div x-show="mpBrickError" class="mb-3 rounded-2xl border border-rose-200 bg-rose-50 p-3 text-xs font-semibold text-rose-800 space-y-2">
                                <div class="flex items-start gap-2">
                                    <svg class="h-4 w-4 shrink-0 mt-0.5 text-rose-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                                    <span x-text="mpBrickError"></span>
                                </div>
                                <button type="button" @click="retryOrderPayment()"
                                        class="inline-flex items-center gap-1 rounded-xl bg-white px-3 py-1.5 text-[11px] font-bold text-rose-700 ring-1 ring-rose-200 hover:bg-rose-50 transition">
                                    Intentar con otro método de pago
                                </button>
                            </div>
                            <div x-show="mpBrickLoading" class="mb-2 flex items-center justify-center gap-2 rounded-xl bg-slate-50 py-6 text-xs font-medium text-slate-500">
                                <span class="h-4 w-4 animate-spin rounded-full border-2 border-brand/30 border-t-brand"></span>
                                <span>Cargando formulario seguro de Mercado Pago…</span>
                            </div>
                            <div id="mp-order-brick" class="w-full min-w-0 max-w-full overflow-x-hidden"></div>
                        </div>
                    </div>
                </template>

                <!-- Vista C (FINAL): Ficha del pedido (Aprobado · Efectivo · Rechazado · En validación con polling) -->
                <template x-if="cartStep === 'receipt' && orderReceipt">
                    <div class="text-center">
                        <div class="mx-auto grid h-14 w-14 place-items-center rounded-full"
                             :class="orderReceipt.payment_status === 'rejected'
                                 ? 'bg-rose-100 text-rose-700'
                                 : ((orderReceipt.payment_status === 'paid' || orderReceipt.payment_method === 'cash') ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700')">
                            <svg x-show="orderReceipt.payment_status === 'rejected'" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                            <svg x-show="orderReceipt.payment_status !== 'rejected' && (orderReceipt.payment_status === 'paid' || orderReceipt.payment_method === 'cash')" class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                            <svg x-show="orderReceipt.payment_status !== 'rejected' && orderReceipt.payment_status !== 'paid' && orderReceipt.payment_method !== 'cash'" class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 1 1-20 0 10 10 0 0 1 20 0Z"/></svg>
                        </div>

                        <h2 class="mt-3 text-2xl font-extrabold text-slate-900"
                            x-text="orderReceipt.payment_status === 'rejected'
                                ? 'Pago rechazado por el banco o medio de pago'
                                : (orderReceipt.payment_status === 'paid'
                                    ? '¡Pedido pagado y confirmado!'
                                    : (orderReceipt.payment_method === 'cash' ? '¡Pedido confirmado!' : '¡Pago en validación!'))"></h2>

                        <p x-show="orderReceipt.payment_status === 'rejected'" class="mt-1.5 text-sm text-rose-700">
                            <span x-text="orderReceipt.status_message || 'No se realizó ningún cargo y tus productos siguen en tu carrito.'"></span>
                        </p>

                        <p x-show="orderReceipt.payment_status !== 'rejected'" class="mt-1 text-sm text-slate-500">
                            <span x-show="orderReceipt.pickup_method === 'home_delivery' && orderReceipt.payment_method === 'cash'">Prepararemos tu envío y pagarás en efectivo al recibirlo, <strong class="text-slate-800" x-text="orderReceipt.client?.name"></strong>.</span>
                            <span x-show="orderReceipt.pickup_method !== 'home_delivery' && orderReceipt.payment_method === 'cash'">Presenta este folio y paga en efectivo al recoger en sucursal, <strong class="text-slate-800" x-text="orderReceipt.client?.name"></strong>.</span>
                            <span x-show="orderReceipt.pickup_method === 'home_delivery' && orderReceipt.payment_method !== 'cash'">Prepararemos tu envío a la dirección indicada, <strong class="text-slate-800" x-text="orderReceipt.client?.name"></strong>.</span>
                            <span x-show="orderReceipt.pickup_method !== 'home_delivery' && orderReceipt.payment_method !== 'cash'">Presenta este folio en sucursal para recoger tus productos, <strong class="text-slate-800" x-text="orderReceipt.client?.name"></strong>.</span>
                        </p>

                        <div x-show="orderReceipt.payment_status !== 'rejected'" class="mt-5 rounded-3xl border border-dashed border-slate-300 bg-soft/45 p-4 sm:p-5 text-left text-sm">
                            <div x-show="orderReceipt.payment_status === 'paid' || orderReceipt.payment_method === 'cash'" class="mb-3 flex items-center justify-between border-b border-black/5 pb-3">
                                <span class="text-xs font-bold uppercase tracking-wider text-slate-500">Folio de pedido</span>
                                <span class="font-mono text-xl font-extrabold text-slate-900" x-text="orderReceipt.code || orderReceipt.order_code"></span>
                            </div>
                            <div class="space-y-2">
                                <template x-for="item in (orderReceipt.items || [])" :key="item.id || item.product_id">
                                    <div class="flex items-center justify-between gap-3 text-xs sm:text-sm">
                                        <span class="text-slate-700"><strong x-text="item.quantity + ' ×'"></strong> <span x-text="item.product_name"></span></span>
                                        <span class="font-semibold text-slate-900" x-text="Fmt.money(item.line_total)"></span>
                                    </div>
                                </template>
                            </div>
                            <div x-show="orderReceipt.delivery_address_text" class="mt-3 rounded-2xl bg-white/80 p-3 text-xs text-slate-700 ring-1 ring-black/5">
                                <p class="font-bold text-slate-900">Dirección de envío:</p>
                                <p class="mt-0.5 leading-relaxed" x-text="orderReceipt.delivery_address_text"></p>
                            </div>
                            <div class="mt-3 flex items-center justify-between border-t border-black/5 pt-3">
                                <div>
                                    <p class="text-xs font-semibold text-slate-500" x-text="orderReceipt.pickup_label"></p>
                                    <span x-show="orderReceipt.payment_status === 'paid'" class="badge mt-1 bg-emerald-100 text-emerald-800">Pagado en línea ✓</span>
                                    <span x-show="orderReceipt.payment_status !== 'paid' && orderReceipt.payment_method === 'cash'" class="badge mt-1 bg-amber-100 text-amber-900"
                                          x-text="orderReceipt.pickup_method === 'home_delivery' ? 'Efectivo · Pagar al recibir' : 'Efectivo · Pagar en sucursal'"></span>
                                    <span x-show="orderReceipt.payment_status !== 'paid' && orderReceipt.payment_method !== 'cash'" class="badge mt-1 bg-amber-100 text-amber-800">Verificando pago con Mercado Pago…</span>
                                </div>
                                <div class="text-right">
                                    <p class="text-xs text-slate-500" x-text="orderReceipt.payment_status === 'paid' ? 'Total pagado' : (orderReceipt.payment_method === 'cash' ? 'Total en efectivo' : 'Total')"></p>
                                    <p class="text-lg font-extrabold text-slate-900" x-text="Fmt.money(orderReceipt.total_amount)"></p>
                                </div>
                            </div>
                        </div>

                        <div class="mt-5 space-y-2">
                            <template x-if="orderReceipt.payment_status === 'rejected'">
                                <div class="space-y-2">
                                    <button type="button" class="btn-primary w-full py-3 font-extrabold" @click="retryOrderPayment()">
                                        Intentar con otro método de pago
                                    </button>
                                    <button type="button" class="btn-light w-full py-2.5 text-xs" @click="closeCart()">Cerrar</button>
                                </div>
                            </template>
                            <template x-if="orderReceipt.payment_status !== 'rejected'">
                                <div class="space-y-2">
                                    <button type="button" x-show="orderReceipt.payment_status !== 'paid' && orderReceipt.payment_method !== 'cash'"
                                            class="btn-light w-full py-2.5 text-xs font-bold" @click="retryOrderPayment()">
                                        Intentar con otro método de pago
                                    </button>
                                    <button type="button" class="btn-primary w-full py-3" @click="closeCart()">Listo</button>
                                    <button type="button" x-show="client && (orderReceipt.payment_status === 'paid' || orderReceipt.payment_method === 'cash')"
                                            class="btn-light w-full py-2.5 text-xs" @click="closeCart(); openMyOrders()">
                                        Ver mis compras
                                    </button>
                                    <button type="button" x-show="!client" class="btn-light w-full py-2.5 text-xs" @click="closeCart(); openAuth('register')">
                                        Crear cuenta gratis para dar seguimiento a mis compras
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Botón flotante de carrito cuando hay artículos (solo escritorio; en móvil va integrado en el dock inferior) -->
    <button type="button" x-show="showProducts && cartCount > 0 && !cartModal && !profileModal && !notifModal && !authModal && !legalModal && !installGuideModal && !activePhoto" x-transition
            @click="openCart()"
            class="hidden md:inline-flex fixed bottom-5 right-5 z-40 items-center gap-2.5 rounded-full bg-[#1E1E1E] px-4 py-3 text-xs sm:text-sm font-bold text-[#FAF8F5] shadow-2xl ring-1 ring-brand/60 hover:bg-brand hover:text-brand-contrast transition">
        <span class="grid h-6 w-6 place-items-center rounded-full bg-brand text-xs font-extrabold text-brand-contrast" x-text="cartCount"></span>
        <span>Ver carrito · <span x-text="Fmt.money(cartTotal)"></span></span>
    </button>

    <!-- ============================================================ MODAL: Notificaciones -->
    <div x-show="notifModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="notifModal = false" @keydown.escape.window="notifModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="shrink-0 flex items-start justify-between gap-4 border-b border-slate-100 px-5 sm:px-6 pt-5 pb-4">
                <div>
                    <h2 class="text-xl font-extrabold text-slate-900">Notificaciones</h2>
                    <p class="text-xs text-slate-500">Avisos de confirmación y recordatorios 2 horas y 15 minutos antes de tu cita.</p>
                </div>
                <button type="button" @click="notifModal = false" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="flex-1 overflow-y-auto px-5 sm:px-6 py-4 space-y-4">
                <!-- Estado de notificaciones del dispositivo -->
                <div class="space-y-2.5 rounded-2xl border border-slate-200 bg-slate-50 p-4 text-xs">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="min-w-0 flex-1">
                            <p class="font-bold text-slate-900">Alertas en este dispositivo</p>
                            <p class="text-slate-500" x-show="notifPermission === 'granted'">Activas: recibirás notificaciones de confirmación y recordatorios.</p>
                            <p class="text-slate-500" x-show="notifPermission === 'denied'">Bloqueadas en el navegador. Habilítalas en los permisos del sitio.</p>
                            <p class="text-slate-500" x-show="notifPermission === 'default'">Actívalas para recibir avisos aunque estés en otra pestaña.</p>
                            <p class="text-slate-500" x-show="notifPermission === 'unsupported'">Los avisos en la web siguen activos aquí. Para alertas del sistema e instalar la app, usa HTTPS.</p>
                        </div>
                        <button type="button" x-show="notifPermission === 'default'" @click="enableDeviceNotifications()" class="btn-primary py-2 px-3 text-xs shrink-0">Activar</button>
                        <span x-show="notifPermission === 'granted'" class="badge bg-emerald-100 text-emerald-800 shrink-0">Activadas</span>
                    </div>
                </div>

                <!-- Lista de notificaciones -->
                <div class="space-y-2.5 pb-2">
                    <template x-for="n in notifications" :key="n.id">
                        <div class="flex items-start gap-3 rounded-2xl border p-3.5 text-sm transition"
                             :class="n.is_read ? 'border-slate-200 bg-white' : 'border-brand/30 bg-soft/40'">
                            <span class="mt-0.5 grid h-9 w-9 shrink-0 place-items-center rounded-xl"
                                  :class="n.kind === 'confirmed' ? 'bg-emerald-100 text-emerald-700' : (n.kind === 'cancelled' ? 'bg-rose-100 text-rose-700' : 'bg-sky-100 text-sky-700')">
                                <svg x-show="n.kind === 'confirmed'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                <svg x-show="n.kind === 'cancelled'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                                <svg x-show="n.kind === 'reminder_2h' || n.kind === 'reminder_15m'" class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                            </span>
                            <div class="min-w-0 flex-1">
                                <p class="font-bold text-slate-900 break-words" x-text="n.title"></p>
                                <p class="mt-0.5 text-xs text-slate-600 break-words" x-text="n.body"></p>
                                <p class="mt-1 text-[11px] text-slate-400" x-text="formatNotifTime(n.created_at)"></p>
                            </div>
                        </div>
                    </template>

                    <div x-show="!notifications.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                        <p class="font-semibold text-slate-700">No tienes notificaciones todavía</p>
                        <p class="mt-1 text-xs">Cuando agendes o el encargado confirme tu cita, tus avisos aparecerán aquí.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: Guía rápida para instalar PWA -->
    <div x-show="installGuideModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="installGuideModal = false" @keydown.escape.window="installGuideModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="ms-modal-header flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900" x-text="isIosDevice ? 'Instalar en iPhone / iPad' : ('Instalar ' + (config.name || 'MiStudio'))"></h2>
                    <p class="text-xs text-slate-500">Ábrela como app nativa en pantalla completa sin barra de navegador.</p>
                </div>
                <button type="button" @click="installGuideModal = false" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="ms-modal-body px-5 py-4 space-y-3 text-sm text-slate-600">
                <div x-show="!isSecureOrigin" class="rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-amber-900">
                    <p class="font-bold">Conexión HTTP local detectada</p>
                    <p class="mt-1 text-xs">Los navegadores solo permiten instalar la app en <strong>HTTPS</strong> (o <code>localhost</code>).</p>
                </div>

                <!-- Guía visual 3 pasos para iPhone / iPad (iOS Safari) -->
                <div x-show="isIosDevice" class="space-y-2.5">
                    <div class="flex items-start gap-3 rounded-2xl border border-brand/35 bg-soft/45 p-3.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">1</span>
                        <div class="min-w-0 text-xs leading-relaxed">
                            <p class="font-extrabold text-slate-900">Abre este enlace en Safari</p>
                            <p class="mt-0.5 text-slate-600">Si llegaste desde <strong>WhatsApp</strong> o <strong>Instagram</strong>, toca el ícono de <strong>brújula / Safari</strong> abajo a la derecha.</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">2</span>
                        <div class="min-w-0 text-xs leading-relaxed">
                            <p class="flex items-center gap-1.5 font-extrabold text-slate-900">
                                <span>Toca el botón Compartir</span>
                                <span class="inline-grid h-6 w-6 place-items-center rounded-lg bg-white text-brand-ink ring-1 ring-slate-200">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0-12-4 4m4-4 4 4M5 13v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6"/></svg>
                                </span>
                            </p>
                            <p class="mt-0.5 text-slate-600">Lo encontrarás en la barra inferior de <strong>Safari</strong> (cuadro con flecha hacia arriba <strong>↑</strong>).</p>
                        </div>
                    </div>
                    <div class="flex items-start gap-3 rounded-2xl border border-slate-200 bg-slate-50 p-3.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">3</span>
                        <div class="min-w-0 text-xs leading-relaxed">
                            <p class="font-extrabold text-slate-900">Agregar a pantalla de inicio</p>
                            <p class="mt-0.5 text-slate-600">Desliza hacia abajo en el menú, toca <strong>Agregar a pantalla de inicio</strong> y confirma en <strong>Agregar</strong>.</p>
                        </div>
                    </div>
                </div>

                <!-- Guía para Android / PC (y referencia iOS secundaria) -->
                <div x-show="!isIosDevice" class="space-y-3">
                    <div class="rounded-2xl border border-brand/30 bg-soft/40 p-3.5">
                        <p class="font-bold text-slate-900">¿Abriste el enlace desde WhatsApp o Instagram?</p>
                        <p class="mt-1 text-xs">Primero toca el menú <strong>⋮</strong> (arriba a la derecha) y elige <strong>Abrir en Chrome</strong> para evitar la barra del navegador e instalarla como app real.</p>
                    </div>
                    <div class="rounded-2xl bg-slate-50 p-3.5">
                        <p class="font-bold text-slate-900">Android / PC (Chrome, Edge, Brave, Samsung Internet)</p>
                        <p class="mt-1 text-xs">Toca el menú del navegador (<strong>⋮</strong> o <strong>☰</strong>) y selecciona <strong>Instalar aplicación</strong> o <strong>Agregar a pantalla de inicio</strong>.</p>
                    </div>
                    <div class="rounded-2xl bg-slate-50 p-3.5">
                        <p class="font-bold text-slate-900">iPhone / iPad (Safari)</p>
                        <p class="mt-1 text-xs">Abre en <strong>Safari</strong>, toca <strong>Compartir (↑)</strong> en la barra inferior y selecciona <strong>Agregar a pantalla de inicio</strong>.</p>
                    </div>
                </div>
            </div>
            <div class="ms-modal-footer flex flex-col gap-2 border-t border-slate-100 px-5 py-3.5">
                <button type="button" x-show="canInstallPwa && !isIosDevice" class="btn-primary min-h-[44px] w-full" @click="promptInstallPwa()">Instalar App ahora</button>
                <button type="button" class="btn-primary min-h-[44px] w-full" x-show="!canInstallPwa || isIosDevice" @click="installGuideModal = false">Entendido</button>
                <button type="button" class="btn-light min-h-[44px] w-full" x-show="canInstallPwa && !isIosDevice" @click="installGuideModal = false">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: Iniciar sesión / Crear cuenta (Clientes) -->
    <div x-show="authModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="authModal = false; openCartAfterAuth = false" @keydown.escape.window="authModal = false; openCartAfterAuth = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="ms-modal-body p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="text-xl font-extrabold text-slate-900"
                        x-text="authTab === 'register' ? 'Crear cuenta de cliente' : (authTab === 'google_phone' ? 'Completa tu WhatsApp' : (authTab === 'forgot' ? 'Recuperar contraseña' : (authTab === 'reset' ? 'Restablecer contraseña' : 'Iniciar sesión')))"></h2>
                    <p class="text-xs text-slate-500"
                       x-text="(authTab === 'forgot' || authTab === 'reset') ? 'Recupera el acceso a tu cuenta MiStudio.' : 'Una sola cuenta MiStudio para todos los negocios que visitas.'"></p>
                </div>
                <button type="button" @click="authModal = false; openCartAfterAuth = false" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Pestañas -->
            <div x-show="authTab === 'login' || authTab === 'register'" class="mt-4 grid grid-cols-2 gap-1.5 rounded-xl bg-slate-100 p-1 text-xs font-bold">
                <button type="button" @click="authTab = 'login'; authErrors = {}" class="rounded-lg py-2 transition" :class="authTab === 'login' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'">Iniciar sesión</button>
                <button type="button" @click="authTab = 'register'; authErrors = {}" class="rounded-lg py-2 transition" :class="authTab === 'register' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500'">Crear cuenta</button>
            </div>

            <!-- Botón de Google OAuth centralizado (si GOOGLE_CLIENT_ID y GOOGLE_CLIENT_SECRET están activos) -->
            <div x-show="config.google_oauth_enabled && (authTab === 'login' || authTab === 'register')" class="mt-4 flex flex-col items-center">
                <button type="button" @click="startGoogleLogin()"
                        class="flex w-full items-center justify-center gap-3 rounded-full border border-slate-300 bg-white px-4 py-3 text-sm font-bold text-slate-800 shadow-xs hover:bg-slate-50 active:scale-[0.99] transition">
                    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                        <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                        <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                        <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l3.66-2.84z"/>
                        <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z"/>
                    </svg>
                    <span>Continuar con Google</span>
                </button>
                <div class="my-4 flex w-full items-center gap-3 text-xs text-slate-400">
                    <span class="h-px flex-1 bg-slate-200"></span>
                    <span>o con tu correo</span>
                    <span class="h-px flex-1 bg-slate-200"></span>
                </div>
            </div>

            <p x-show="authErrors.general" class="mt-4 rounded-xl bg-rose-50 p-3 text-xs font-medium text-rose-700" x-text="authErrors.general"></p>

            <form class="mt-4 space-y-3.5" @submit.prevent="submitAuth()">
                <template x-if="authTab === 'login'">
                    <div class="space-y-3.5">
                        <div>
                            <label class="label">Correo o WhatsApp</label>
                            <input type="text" class="input" x-model="authForm.identifier" placeholder="tu@correo.com o 10 dígitos" required>
                            <p class="field-error" x-show="authErrors.identifier" x-text="authErrors.identifier"></p>
                        </div>
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label class="label mb-0">Contraseña</label>
                                <button type="button" @click="openForgotPassword()" class="text-[11px] font-semibold text-brand-ink hover:underline">
                                    ¿Olvidaste tu contraseña?
                                </button>
                            </div>
                            <div x-data="{ show: false }" class="relative mt-1">
                                <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="authForm.password" placeholder="••••••" required>
                                <button type="button" @click="show = !show" tabindex="-1"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                        :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                                        :title="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                    <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                            <p class="field-error" x-show="authErrors.password" x-text="authErrors.password"></p>
                        </div>
                    </div>
                </template>

                <template x-if="authTab === 'forgot'">
                    <div class="space-y-3.5">
                        <p class="text-xs leading-relaxed text-slate-600">
                            Ingresa el correo o número de WhatsApp de tu cuenta. Te enviaremos un código de 6 dígitos a tu correo registrado.
                        </p>
                        <div>
                            <label class="label">Correo o WhatsApp</label>
                            <input type="text" class="input" x-model="authForm.identifier" placeholder="tu@correo.com o 10 dígitos" required>
                            <p class="field-error" x-show="authErrors.identifier" x-text="authErrors.identifier"></p>
                        </div>
                    </div>
                </template>

                <template x-if="authTab === 'reset'">
                    <div class="space-y-3.5">
                        <div x-show="resetHint" class="rounded-xl bg-soft/60 px-3 py-2.5 text-xs font-medium text-soft-contrast" x-text="resetHint"></div>
                        <div x-show="devResetCode" class="rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-900">
                            Modo pruebas local · Código: <strong class="font-mono text-sm tracking-widest" x-text="devResetCode"></strong>
                        </div>
                        <div>
                            <label class="label">Código de 6 dígitos</label>
                            <input type="text" class="input text-center font-mono text-lg font-extrabold tracking-[0.35em]" x-model="authForm.reset_code" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" required>
                            <p class="field-error" x-show="authErrors.code" x-text="authErrors.code"></p>
                        </div>
                        <div>
                            <label class="label">Nueva contraseña (mín. 6 caracteres)</label>
                            <div x-data="{ show: false }" class="relative">
                                <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="authForm.new_password" placeholder="••••••" required minlength="6">
                                <button type="button" @click="show = !show" tabindex="-1"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                        :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                    <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                            <p class="field-error" x-show="authErrors.new_password" x-text="authErrors.new_password"></p>
                        </div>
                        <div>
                            <label class="label">Confirmar nueva contraseña</label>
                            <div x-data="{ show: false }" class="relative">
                                <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="authForm.confirm_password" placeholder="Repite tu contraseña" required minlength="6">
                                <button type="button" @click="show = !show" tabindex="-1"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                        :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                    <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                            <p class="field-error" x-show="authErrors.confirm_password" x-text="authErrors.confirm_password"></p>
                        </div>
                    </div>
                </template>

                <template x-if="authTab === 'register'">
                    <div class="space-y-3.5">
                        <div>
                            <label class="label">Nombre completo</label>
                            <input type="text" class="input" x-model="authForm.name" placeholder="¿Cómo te llamas?" required maxlength="120">
                            <p class="field-error" x-show="authErrors.name" x-text="authErrors.name"></p>
                        </div>
                        <div>
                            <label class="label">WhatsApp (10 dígitos)</label>
                            <input type="tel" class="input" x-model="authForm.phone" placeholder="55 1234 5678" required>
                            <p class="field-error" x-show="authErrors.phone" x-text="authErrors.phone"></p>
                        </div>
                        <div>
                            <label class="label">Correo electrónico</label>
                            <input type="email" class="input" x-model="authForm.email" placeholder="tu@correo.com" required>
                            <p class="field-error" x-show="authErrors.email" x-text="authErrors.email"></p>
                        </div>
                        <div>
                            <label class="label">Contraseña (mín. 6 caracteres)</label>
                            <div x-data="{ show: false }" class="relative">
                                <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="authForm.password" placeholder="••••••" required minlength="6">
                                <button type="button" @click="show = !show" tabindex="-1"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                        :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                    <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                    <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                </button>
                            </div>
                            <p class="field-error" x-show="authErrors.password" x-text="authErrors.password"></p>
                        </div>
                    </div>
                </template>

                <template x-if="authTab === 'google_phone'">
                    <div class="space-y-3.5">
                        <p class="text-sm text-slate-600">¡Hola, <strong x-text="client?.name || pendingGoogle?.name || 'cliente'"></strong>! Ya iniciaste sesión con Google. Agrega tu WhatsApp de 10 dígitos para recibir confirmaciones y vincular tus citas previas.</p>
                        <div>
                            <label class="label">WhatsApp (10 dígitos)</label>
                            <input type="tel" class="input" x-model="authForm.phone" inputmode="tel" placeholder="55 1234 5678" required>
                            <p class="field-error" x-show="authErrors.phone" x-text="authErrors.phone"></p>
                        </div>
                    </div>
                </template>

                <button type="submit" class="btn-primary w-full py-3" :disabled="authSaving">
                    <span x-text="authSaving ? 'Procesando…' : (authTab === 'register' ? 'Crear cuenta' : (authTab === 'google_phone' ? 'Guardar WhatsApp y continuar' : (authTab === 'forgot' ? 'Enviar código' : (authTab === 'reset' ? 'Guardar nueva contraseña' : 'Iniciar sesión'))))"></span>
                </button>
            </form>

            <div x-show="authTab === 'forgot' || authTab === 'reset'" class="mt-3 flex items-center justify-between gap-2 text-xs">
                <button type="button" @click="authTab = 'login'; authErrors = {}" class="font-semibold text-slate-500 hover:text-slate-900">
                    ← Volver a iniciar sesión
                </button>
                <button type="button" x-show="authTab === 'reset'" @click="authTab = 'forgot'; authErrors = {}" class="font-semibold text-brand-ink hover:underline">
                    Solicitar otro código
                </button>
            </div>

            <button type="button" x-show="authTab !== 'forgot' && authTab !== 'reset' && !openCartAfterAuth" @click="authModal = false" class="mt-3 w-full py-2 text-center text-xs font-semibold text-slate-500 hover:text-slate-800">
                Continuar como invitado (sin iniciar sesión)
            </button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL UNIFICADO: Mi Perfil · Mis citas · Mis compras -->
    <div x-show="profileModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="profileModal = false" @keydown.escape.window="profileModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <!-- Cabecera del perfil (limpia, sin barra horizontal que corte textos) -->
            <div class="shrink-0 border-b border-slate-100 px-4 sm:px-6 pt-4 sm:pt-5 pb-3.5 sm:pb-4">
                <div class="flex items-center justify-between gap-2.5">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <div class="grid h-11 w-11 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-sm font-extrabold text-brand-contrast shadow-sm ring-1 ring-black/5">
                            <img x-show="client?.avatar_url && !clientAvatarBroken" :src="client?.avatar_url" @error="clientAvatarBroken = true" alt="" class="h-full w-full object-cover">
                            <span x-show="!client?.avatar_url || clientAvatarBroken" x-text="Fmt.initials(client?.name)"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="truncate text-base sm:text-lg font-extrabold text-slate-900" x-text="client?.name || 'Mi perfil'"></h2>
                            <p class="truncate text-xs text-slate-500">
                                <span x-text="Fmt.phone(client?.phone)"></span>
                                <span x-show="client?.email"> · <span x-text="client?.email"></span></span>
                            </p>
                        </div>
                    </div>

                    <!-- Controles superiores derechos (>= 40x40px): Carrito · Cerrar (X) -->
                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" x-show="showProducts" @click="switchProfileTab('cart')"
                                class="relative grid h-10 w-10 place-items-center rounded-xl transition"
                                :class="profileTab === 'cart' ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast'"
                                title="Mi Carrito" aria-label="Mi Carrito">
                            <svg class="h-[19px] w-[19px]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z"/></svg>
                            <span x-show="cartCount > 0"
                                  class="absolute -right-1 -top-1 grid min-w-[18px] h-[18px] place-items-center rounded-full bg-brand px-1 text-[10px] font-extrabold text-brand-contrast shadow-sm ring-2 ring-white"
                                  x-text="cartCount > 99 ? '99+' : cartCount"></span>
                        </button>
                        <button type="button" @click="profileModal = false"
                                class="grid h-10 w-10 place-items-center rounded-xl text-slate-500 hover:bg-slate-100 hover:text-slate-800 transition"
                                title="Cerrar" aria-label="Cerrar">
                            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                <!-- Encabezado contextual al ver una sección específica (con botón ← Menú) -->
                <div x-show="profileTab !== 'menu'" class="mt-3 flex items-center justify-between gap-3 border-t border-slate-100 pt-3">
                    <button type="button" @click="switchProfileTab('menu')"
                            class="inline-flex min-h-[36px] shrink-0 items-center gap-1.5 rounded-xl bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 hover:bg-soft hover:text-soft-contrast transition">
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                        <span>Menú</span>
                    </button>
                    <h3 class="truncate text-sm font-extrabold text-slate-900" x-text="profileSectionTitle"></h3>
                </div>
            </div>

            <!-- Contenido desplazable según sección -->
            <div class="overflow-y-auto p-4 sm:p-6">

                <!-- MENÚ VERTICAL PRINCIPAL (1 opción por fila, ancho completo, sin cortes) -->
                <div x-show="profileTab === 'menu'" class="space-y-4">
                    <div class="space-y-2">
                        <p class="px-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Navegación</p>

                        <!-- 1) Mis Citas -->
                        <button type="button" @click="switchProfileTab('appointments')"
                                class="flex min-h-[60px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left transition hover:border-brand/50 hover:bg-soft/35 active:scale-[0.99]">
                            <span class="flex min-w-0 items-center gap-3.5">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-brand-ink">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-extrabold text-slate-900">Mis Citas</span>
                                    <span class="block text-xs text-slate-500">Próximas reservas, reagendar e historial</span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <span x-show="upcomingAppointmentsCount > 0"
                                      class="rounded-full bg-brand px-2 py-0.5 text-[11px] font-extrabold text-brand-contrast"
                                      x-text="upcomingAppointmentsCount"></span>
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </span>
                        </button>

                        <!-- 2) Mis Compras -->
                        <button type="button" x-show="showProducts" @click="switchProfileTab('orders')"
                                class="flex min-h-[60px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left transition hover:border-brand/50 hover:bg-soft/35 active:scale-[0.99]">
                            <span class="flex min-w-0 items-center gap-3.5">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-brand-ink">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2M9 5a2 2 0 0 0 2 2h2a2 2 0 0 0 2-2M9 5a2 2 0 0 1 2-2h2a2 2 0 0 1 2 2m-6 7h6m-6 4h4"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-extrabold text-slate-900">Mis Compras</span>
                                    <span class="block text-xs text-slate-500">Pedidos de tienda y mis direcciones</span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <span x-show="activeOrdersCount > 0"
                                      class="rounded-full bg-brand px-2 py-0.5 text-[11px] font-extrabold text-brand-contrast"
                                      x-text="activeOrdersCount"></span>
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </span>
                        </button>

                        <!-- 3) Promociones (Tarjetas de Lealtad QR y Membresías) -->
                        <button type="button" x-show="config.enable_promotions" @click="switchProfileTab('promotions')"
                                class="flex min-h-[60px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left transition hover:border-brand/50 hover:bg-soft/35 active:scale-[0.99]">
                            <span class="flex min-w-0 items-center gap-3.5">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-brand-ink">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v13m0-13V6a2 2 0 1 1 2 2h-2Zm0 0V5.5A2.5 2.5 0 1 0 9.5 8H12Zm-7 4h14M5 12a2 2 0 1 1 0-4h14a2 2 0 1 1 0 4M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-extrabold text-slate-900">Promociones</span>
                                    <span class="block text-xs text-slate-500">Tarjetas de Lealtad QR y Membresías</span>
                                </span>
                            </span>
                            <svg class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                        </button>

                        <!-- 4) Mis Estudios -->
                        <button type="button" @click="switchProfileTab('studios')"
                                class="flex min-h-[60px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white px-4 py-3 text-left transition hover:border-brand/50 hover:bg-soft/35 active:scale-[0.99]">
                            <span class="flex min-w-0 items-center gap-3.5">
                                <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-soft text-brand-ink">
                                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block text-sm font-extrabold text-slate-900">Mis Estudios</span>
                                    <span class="block text-xs text-slate-500">Estudios vinculados a tu cuenta</span>
                                </span>
                            </span>
                            <span class="flex shrink-0 items-center gap-2">
                                <span x-show="myStudios.length > 1"
                                      class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-extrabold text-slate-700"
                                      x-text="myStudios.length"></span>
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </span>
                        </button>
                    </div>

                    <!-- Ajustes de cuenta y utilidades -->
                    <div class="border-t border-slate-100 pt-4 space-y-2">
                        <p class="px-1 text-[11px] font-bold uppercase tracking-wider text-slate-400">Mi cuenta</p>

                        <button type="button" @click="switchProfileTab('profile')"
                                class="flex min-h-[48px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/70 px-4 py-2.5 text-left text-xs font-bold text-slate-800 hover:bg-soft/45 transition">
                            <span class="flex items-center gap-3">
                                <svg class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487 19.5 7.125M18.622 3.31a1.875 1.875 0 1 1 2.652 2.652L7.5 19.736l-4.5 1.264 1.264-4.5L18.622 3.31Z"/></svg>
                                <span>Editar mis datos y foto de perfil</span>
                            </span>
                            <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                        </button>

                        <button type="button" @click="profileModal = false; openNotifications()"
                                class="flex min-h-[48px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/70 px-4 py-2.5 text-left text-xs font-bold text-slate-800 hover:bg-soft/45 transition">
                            <span class="flex items-center gap-3">
                                <svg class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0 1 18 14.158V11a6.002 6.002 0 0 0-4-5.659V5a2 2 0 1 0-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/></svg>
                                <span>Notificaciones</span>
                            </span>
                            <span class="flex items-center gap-2">
                                <span x-show="unreadNotifications > 0"
                                      class="rounded-full bg-rose-600 px-2 py-0.5 text-[10px] font-extrabold text-white"
                                      x-text="unreadNotifications > 9 ? '9+' : unreadNotifications"></span>
                                <svg class="h-4 w-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </span>
                        </button>

                        <button type="button" @click="applyAppUpdate()" :disabled="applyingUpdate"
                                class="flex min-h-[48px] w-full items-center justify-between gap-3 rounded-2xl border px-4 py-2.5 text-left text-xs font-bold transition"
                                :class="appUpdateCount > 0 ? 'border-emerald-300 bg-emerald-50 text-emerald-800 hover:bg-emerald-100' : 'border-slate-200/80 bg-slate-50/70 text-slate-700 hover:bg-soft/45'">
                            <span class="flex items-center gap-3">
                                <svg class="h-4 w-4" :class="applyingUpdate && 'animate-spin'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                                <span x-text="appUpdateCount > 0 ? `Actualizar aplicación (${appUpdateCount})` : 'Buscar actualizaciones'"></span>
                            </span>
                            <span x-show="appUpdateCount > 0" class="rounded-full bg-emerald-600 px-2 py-0.5 text-[10px] font-extrabold text-white">Nueva</span>
                        </button>

                        <button type="button" @click="toggleTheme()"
                                class="flex md:hidden min-h-[48px] w-full items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/70 px-4 py-2.5 text-left text-xs font-bold text-slate-700 hover:bg-soft/45 transition">
                            <span class="flex items-center gap-3">
                                <svg x-show="!darkMode" class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                                <svg x-show="darkMode" class="h-4 w-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                                <span x-text="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'"></span>
                            </span>
                        </button>

                        <button type="button" @click="logoutClient()"
                                class="flex min-h-[48px] w-full items-center gap-3 rounded-2xl border border-rose-200/70 bg-rose-50/50 px-4 py-2.5 text-left text-xs font-bold text-rose-700 hover:bg-rose-50 transition">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0-4-4m4 4H7m6 4v1a3 3 0 0 1-3 3H6a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3h4a3 3 0 0 1 3 3v1"/></svg>
                            <span>Cerrar sesión</span>
                        </button>
                    </div>
                </div>

                <!-- TAB 1: EDITAR PERFIL (solo datos personales y foto de perfil) -->
                <div x-show="profileTab === 'profile'" class="space-y-4">
                    <p x-show="profileErrors.general" class="rounded-xl bg-rose-50 p-3 text-xs font-medium text-rose-700" x-text="profileErrors.general"></p>

                    <!-- Foto de perfil del cliente -->
                    <div class="flex flex-col sm:flex-row items-center gap-4 rounded-2xl border border-slate-200 bg-slate-50/70 p-4">
                        <div class="relative grid h-20 w-20 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-xl font-extrabold text-brand-contrast shadow-sm ring-2 ring-white">
                            <img x-show="client?.avatar_url && !clientAvatarBroken" :src="client?.avatar_url" @error="clientAvatarBroken = true" alt="Foto de perfil" class="h-full w-full object-cover">
                            <span x-show="!client?.avatar_url || clientAvatarBroken" x-text="Fmt.initials(client?.name)"></span>
                            <div x-show="avatarUploading" class="absolute inset-0 grid place-items-center bg-black/55 text-[10px] font-bold text-white">
                                Subiendo…
                            </div>
                        </div>
                        <div class="min-w-0 flex-1 text-center sm:text-left">
                            <p class="text-sm font-extrabold text-slate-900">Foto de perfil</p>
                            <p class="mt-0.5 text-xs text-slate-500">JPG, PNG o WebP. Se ajusta automáticamente para cargar rápido.</p>
                            <div class="mt-2.5 flex flex-wrap items-center justify-center sm:justify-start gap-2">
                                <label class="btn-light min-h-[36px] cursor-pointer px-3 py-1.5 text-xs"
                                       :class="avatarUploading && 'pointer-events-none opacity-50'">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0Z"/></svg>
                                    <span x-text="client?.avatar_url ? 'Cambiar foto' : 'Subir foto'"></span>
                                    <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden"
                                           :disabled="avatarUploading"
                                           @change="onClientAvatarSelected($event)">
                                </label>
                                <button type="button" x-show="client?.avatar_url" @click="removeClientAvatar()" :disabled="avatarUploading"
                                        class="inline-flex min-h-[36px] items-center gap-1 rounded-xl border border-rose-200 bg-white px-3 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50 disabled:opacity-50 transition">
                                    Quitar foto
                                </button>
                            </div>
                        </div>
                    </div>

                    <form class="space-y-3.5" @submit.prevent="saveProfile()">
                        <div>
                            <label class="label">Nombre completo</label>
                            <input type="text" class="input" x-model="profileForm.name" maxlength="120" required>
                            <p class="field-error" x-show="profileErrors.name" x-text="profileErrors.name"></p>
                        </div>

                        <div class="grid gap-3.5 sm:grid-cols-2">
                            <div>
                                <label class="label">WhatsApp (10 dígitos)</label>
                                <input type="tel" class="input" x-model="profileForm.phone" inputmode="tel" required>
                                <p class="field-error" x-show="profileErrors.phone" x-text="profileErrors.phone"></p>
                            </div>
                            <div>
                                <label class="label">Correo electrónico</label>
                                <input type="email" class="input" x-model="profileForm.email" placeholder="tu@correo.com">
                                <p class="field-error" x-show="profileErrors.email" x-text="profileErrors.email"></p>
                            </div>
                        </div>

                        <!-- Cambio de contraseña opcional -->
                        <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3.5">
                            <button type="button" @click="profileShowPassword = !profileShowPassword"
                                    class="flex w-full items-center justify-between text-xs font-bold text-slate-700 hover:text-slate-900">
                                <span x-text="client?.has_password ? 'Cambiar contraseña (opcional)' : 'Crear contraseña para entrar con correo (opcional)'"></span>
                                <svg class="h-4 w-4 text-slate-400 transition-transform duration-150" :class="profileShowPassword && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                            </button>
                            <div x-show="profileShowPassword" x-transition class="mt-3 grid gap-3 sm:grid-cols-2">
                                <div x-show="client?.has_password">
                                    <label class="label">Contraseña actual</label>
                                    <div x-data="{ show: false }" class="relative">
                                        <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="profileForm.current_password" placeholder="••••••">
                                        <button type="button" @click="show = !show" tabindex="-1"
                                                class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                                :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                            <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                            <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                        </button>
                                    </div>
                                    <p class="field-error" x-show="profileErrors.current_password" x-text="profileErrors.current_password"></p>
                                </div>
                                <div :class="!client?.has_password && 'sm:col-span-2'">
                                    <label class="label">Nueva contraseña (mín. 6)</label>
                                    <div x-data="{ show: false }" class="relative">
                                        <input :type="show ? 'text' : 'password'" class="input pr-10" x-model="profileForm.new_password" placeholder="••••••" minlength="6">
                                        <button type="button" @click="show = !show" tabindex="-1"
                                                class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                                                :aria-label="show ? 'Ocultar contraseña' : 'Mostrar contraseña'">
                                            <svg x-show="!show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                                            <svg x-show="show" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                                        </button>
                                    </div>
                                    <p class="field-error" x-show="profileErrors.new_password" x-text="profileErrors.new_password"></p>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5 pt-1">
                            <button type="button" @click="syncProfileForm(); switchProfileTab('menu')"
                                    class="btn-light min-h-[44px] w-full py-2.5 text-sm font-bold">
                                Cancelar
                            </button>
                            <button type="submit" class="btn-primary min-h-[44px] w-full py-2.5 text-sm font-bold" :disabled="profileSaving">
                                <span x-text="profileSaving ? 'Guardando…' : 'Guardar cambios'"></span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- TAB 2: MIS CITAS -->
                <div x-show="profileTab === 'appointments'" class="space-y-3">
                    <div x-show="myAppointmentsLoading" class="space-y-3">
                        <div class="h-20 animate-pulse rounded-2xl bg-slate-100"></div>
                        <div class="h-20 animate-pulse rounded-2xl bg-slate-100"></div>
                    </div>

                    <template x-for="appt in myAppointments" :key="appt.id">
                        <div class="rounded-2xl border p-4 text-sm"
                             :class="appt.is_retouch && appt.can_pay ? 'border-amber-300 bg-amber-50/30' : 'border-slate-200'">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="font-mono text-xs font-bold text-slate-500" x-text="appt.code"></span>
                                        <span class="badge" :class="STATUS_BADGE[appt.status] || 'bg-slate-100 text-slate-600'" x-text="appt.status_label"></span>
                                        <span x-show="appt.is_retouch && !appt.can_pay" class="badge bg-amber-100 text-amber-800">Retoque</span>
                                        <span x-show="appt.is_retouch && appt.can_pay" class="badge bg-rose-100 text-rose-700">Retoque · Por pagar</span>
                                    </div>
                                    <p class="mt-1 font-bold text-slate-900" x-text="appt.service_name"></p>
                                    <p class="text-xs text-slate-500">
                                        <span x-text="Fmt.dateLong(appt.date)"></span> · <strong x-text="appt.start_time + ' – ' + appt.end_time"></strong>
                                        · <span x-text="appt.staff_name"></span>
                                    </p>
                                </div>
                                <span class="font-extrabold text-slate-900" x-text="Fmt.money(appt.total_price)"></span>
                            </div>

                            <!-- Aviso amistoso de fecha límite para retoque por pagar -->
                            <div x-show="appt.is_retouch && appt.can_pay && appt.payment_due_label"
                                 class="mt-2.5 rounded-xl bg-amber-100/70 px-3 py-2 text-xs text-amber-900">
                                Tienes hasta el <strong x-text="appt.payment_due_label"></strong> para pagar y terminar de confirmar tu cita de retoque.
                            </div>

                            <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-2.5 text-xs">
                                <button type="button" x-show="appt.can_pay && config.mp_enabled"
                                        @click="payPendingAppointment(appt)"
                                        class="btn-primary py-1.5 px-3 text-xs">
                                    Pagar ahora
                                </button>
                                <button type="button" x-show="appt.can_reschedule"
                                        @click="openRescheduleModal(appt)"
                                        class="btn-xs ring-brand/40 text-brand hover:bg-soft">
                                    Reagendar
                                </button>
                                <a x-show="appt.can_cancel" :href="googleCalendarUrl(appt)" target="_blank" rel="noopener" class="btn-xs ring-slate-200 text-slate-600 hover:bg-slate-50">Calendario</a>
                                <button type="button" x-show="appt.can_cancel" @click="cancelMyAppointment(appt)" class="btn-xs ml-auto ring-rose-200 text-rose-600 hover:bg-rose-50">Cancelar cita</button>
                            </div>
                        </div>
                    </template>

                    <div x-show="!myAppointmentsLoading && !myAppointments.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                        <p class="font-semibold text-slate-700">Aún no tienes citas registradas</p>
                        <button type="button" class="btn-primary mt-4 text-xs" @click="profileModal = false; scrollToSection('agendar')">Agendar mi primera cita</button>
                    </div>
                </div>

                <!-- MODAL INTERNO: REAGENDAR CITA (Conserva pago y anticipo) -->
                <div x-show="rescheduleModal && rescheduleAppt" x-cloak x-transition.opacity
                     class="fixed inset-0 z-[70] flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
                     @click.self="closeRescheduleModal()">
                    <div class="w-full max-w-lg max-h-[90vh] overflow-y-auto rounded-3xl bg-white p-5 sm:p-6 shadow-2xl">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="text-lg font-extrabold text-slate-900">Reagendar cita</h3>
                                    <span x-show="rescheduleAppt?.is_retouch" class="badge bg-amber-100 text-amber-800">Retoque</span>
                                </div>
                                <p class="mt-0.5 text-xs text-slate-500">
                                    <strong class="text-slate-700" x-text="rescheduleAppt?.service_name"></strong> · Folio <span x-text="rescheduleAppt?.code"></span>
                                </p>
                            </div>
                            <button type="button" @click="closeRescheduleModal()" class="grid h-8 w-8 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-600">✕</button>
                        </div>

                        <p class="mt-3 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-medium text-emerald-800">
                            Elige una nueva fecha y horario disponible. Tu pago y anticipo se conservan sin costo adicional.
                        </p>

                        <!-- Fila horizontal de fechas -->
                        <div class="mt-4">
                            <label class="label">Nueva fecha</label>
                            <div class="no-scrollbar flex gap-2 overflow-x-auto pb-2">
                                <template x-for="day in days" :key="'rs-' + day">
                                    <button type="button" @click="selectRescheduleDate(day)"
                                            class="flex w-16 shrink-0 flex-col items-center rounded-2xl border py-2.5 transition"
                                            :class="rescheduleDate === day ? 'border-brand bg-brand text-brand-contrast shadow-md' : 'border-slate-200 bg-white hover:border-brand/50'">
                                        <span class="text-[11px] font-semibold uppercase opacity-85" x-text="day === today ? 'Hoy' : Fmt.weekdayShort(day)"></span>
                                        <span class="text-xl font-extrabold leading-tight my-0.5" x-text="Number(day.slice(8))"></span>
                                        <span class="text-[11px] opacity-85" x-text="Fmt.monthShort(day)"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Horarios disponibles -->
                        <div class="mt-4 border-t border-slate-100 pt-3">
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="text-sm font-bold text-slate-800" x-text="rescheduleDate ? Fmt.dateLong(rescheduleDate) : ''"></p>
                                <span x-show="!rescheduleSlotsLoading && rescheduleSlots.length" class="text-xs text-slate-500" x-text="rescheduleSlots.length + ' libre(s)'"></span>
                            </div>

                            <div x-show="rescheduleSlotsLoading" class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                                <template x-for="i in 8" :key="'rsl-' + i"><div class="h-10 animate-pulse rounded-xl bg-slate-100"></div></template>
                            </div>

                            <div x-show="!rescheduleSlotsLoading && rescheduleSlots.length" class="grid grid-cols-3 sm:grid-cols-4 gap-2 max-h-52 overflow-y-auto pr-0.5">
                                <template x-for="slot in rescheduleSlots" :key="slot.start">
                                    <button type="button" @click="rescheduleSlot = slot.start"
                                            class="rounded-xl border py-2 text-xs sm:text-sm font-semibold transition active:scale-95"
                                            :class="rescheduleSlot === slot.start ? 'border-brand bg-brand text-brand-contrast shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:border-brand hover:bg-soft/50'"
                                            x-text="slot.start"></button>
                                </template>
                            </div>

                            <div x-show="!rescheduleSlotsLoading && !rescheduleSlots.length" class="rounded-2xl bg-slate-50 p-4 text-center text-xs text-slate-500">
                                Sin horarios disponibles este día. Prueba eligiendo otra fecha.
                            </div>
                        </div>

                        <div class="mt-5 flex justify-end gap-2">
                            <button type="button" class="btn-light text-xs" @click="closeRescheduleModal()">Cancelar</button>
                            <button type="button" class="btn-primary text-xs" :disabled="rescheduleSaving || !rescheduleSlot" @click="confirmReschedule()"
                                    x-text="rescheduleSaving ? 'Guardando…' : 'Confirmar cambio'"></button>
                        </div>
                    </div>
                </div>

                <!-- TAB 3: MIS COMPRAS -->
                <div x-show="profileTab === 'orders' && showProducts" class="space-y-3">
                    <div class="flex items-center justify-between">
                        <p class="text-xs text-slate-500">Tus pedidos para recoger en sucursal.</p>
                        <button type="button" @click="loadMyOrders()"
                                class="inline-flex items-center gap-1 rounded-xl bg-slate-100 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-soft hover:text-soft-contrast transition">
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 0 0 4.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 0 1-15.357-2m15.357 2H15"/></svg>
                            <span>Actualizar</span>
                        </button>
                    </div>

                    <div x-show="myOrdersLoading" class="space-y-3">
                        <div class="h-24 animate-pulse rounded-2xl bg-slate-100"></div>
                        <div class="h-24 animate-pulse rounded-2xl bg-slate-100"></div>
                    </div>

                    <template x-for="order in myOrders" :key="order.id">
                        <div class="rounded-2xl border border-slate-200 p-4 text-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-lg bg-soft px-2 py-0.5 font-mono text-xs font-extrabold text-soft-contrast" x-text="order.order_code"></span>
                                        <span class="badge" :class="ORDER_STATUS_BADGE[order.status] || 'bg-slate-100 text-slate-600'" x-text="order.status_label"></span>
                                    </div>
                                    <p class="mt-1.5 text-xs text-slate-500">
                                        <span x-text="formatNotifTime(order.created_at)"></span> · <span x-text="order.pickup_label"></span>
                                    </p>
                                </div>
                                <div class="text-right shrink-0">
                                    <p class="text-base font-extrabold text-slate-900" x-text="Fmt.money(order.total_amount)"></p>
                                    <p class="text-[11px] font-semibold"
                                       :class="order.payment_status === 'paid' ? 'text-emerald-700' : (order.payment_status === 'refunded' ? 'text-violet-700' : (order.payment_method === 'cash' ? 'text-amber-700' : 'text-slate-400'))"
                                       x-text="order.payment_status === 'paid' ? (order.payment_method === 'cash' ? 'Pagado en efectivo' : 'Pagado en línea') : (order.payment_status === 'refunded' ? 'Reembolsado' : (order.payment_method === 'cash' ? (order.pickup_method === 'home_delivery' ? 'Efectivo · Al recibir' : 'Efectivo · En sucursal') : 'Pago pendiente'))"></p>
                                </div>
                            </div>

                            <!-- Aviso de reembolso -->
                            <div x-show="order.payment_status === 'refunded'" class="mt-3 flex items-start gap-2 rounded-xl bg-violet-50 px-3 py-2 text-xs font-semibold text-violet-800">
                                <svg class="h-4 w-4 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 15 3 9m0 0 6-6M3 9h12a6 6 0 0 1 0 12h-3"/></svg>
                                <span>Reembolso de <strong x-text="Fmt.money(order.total_amount)"></strong> enviado a tu tarjeta. Puede tardar de 2 a 10 días hábiles en reflejarse según tu banco.</span>
                            </div>

                            <!-- Aviso cuando ya está listo para recoger o enviar -->
                            <div x-show="order.status === 'ready'" class="mt-3 flex items-center gap-2 rounded-xl bg-emerald-50 px-3 py-2 text-xs font-semibold text-emerald-800">
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                <span x-show="order.pickup_method === 'home_delivery'">¡Tu pedido <strong class="font-mono" x-text="order.order_code"></strong> ya está listo para envío a tu domicilio!</span>
                                <span x-show="order.pickup_method !== 'home_delivery'">¡Tu pedido ya está listo! Presenta el folio <strong class="font-mono" x-text="order.order_code"></strong> en sucursal.</span>
                            </div>

                            <!-- Artículos -->
                            <div class="mt-3 space-y-1.5 rounded-xl bg-slate-50 p-3 text-xs">
                                <template x-for="item in order.items" :key="item.id">
                                    <div class="flex items-center justify-between gap-3">
                                        <span class="text-slate-700"><strong class="text-slate-900" x-text="item.quantity + ' ×'"></strong> <span x-text="item.product_name"></span></span>
                                        <span class="font-semibold text-slate-900" x-text="Fmt.money(item.line_total)"></span>
                                    </div>
                                </template>
                                <p x-show="order.notes" class="border-t border-slate-200/70 pt-1.5 italic text-slate-500">Nota: <span x-text="order.notes"></span></p>
                            </div>

                            <div x-show="order.can_cancel" class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-2.5 text-xs">
                                <span x-show="order.payment_status === 'paid'" class="text-[11px] text-slate-500">Si cancelas, te reembolsamos automáticamente.</span>
                                <button type="button" @click="cancelMyOrder(order)" class="btn-xs ml-auto ring-rose-200 text-rose-600 hover:bg-rose-50">Cancelar pedido</button>
                            </div>
                        </div>
                    </template>

                    <div x-show="!myOrdersLoading && !myOrders.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                        <p class="font-semibold text-slate-700">Aún no tienes compras registradas</p>
                        <p class="mt-1 text-xs">Agrega productos al carrito y haz tu pedido para recoger en sucursal.</p>
                        <button type="button" class="btn-primary mt-4 text-xs" @click="profileModal = false; scrollToSection('productos')">Explorar productos</button>
                    </div>

                    <!-- Mis direcciones guardadas en la cuenta -->
                    <div x-show="myAddresses.length" class="border-t border-slate-100 pt-4 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <p class="text-xs font-extrabold uppercase tracking-wider text-slate-700">Mis direcciones guardadas</p>
                            <span class="text-[11px] text-slate-400" x-text="myAddresses.length + (myAddresses.length === 1 ? ' dirección' : ' direcciones')"></span>
                        </div>
                        <div class="space-y-2">
                            <template x-for="addr in myAddresses" :key="'prof-addr-' + addr.id">
                                <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-3 text-xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="min-w-0">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="font-extrabold text-slate-900" x-text="client?.name || 'Mi dirección'"></span>
                                                <span class="rounded-full bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200" x-text="addr.property_label"></span>
                                                <span x-show="addr.is_default" class="rounded-full bg-emerald-50 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">Predeterminada</span>
                                            </div>
                                            <p class="mt-1 leading-relaxed text-slate-600" x-text="addr.summary_text"></p>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1">
                                            <button type="button" x-show="!addr.is_default" @click="setDefaultAddress(addr.id)"
                                                    class="rounded-lg bg-white px-2 py-1 text-[10px] font-bold text-slate-700 ring-1 ring-slate-200 hover:bg-soft">
                                                Principal
                                            </button>
                                            <button type="button" @click="deleteSavedAddress(addr.id)"
                                                    class="rounded-lg bg-white px-2 py-1 text-[10px] font-bold text-rose-600 ring-1 ring-rose-200 hover:bg-rose-50">
                                                Quitar
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                <!-- TAB 4: MI CARRITO (sincronizado con el ícono de carrito del header y dock móvil) -->
                <div x-show="profileTab === 'cart'" class="space-y-4">
                    <template x-if="!cart.length">
                        <div class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                            <p class="font-semibold text-slate-700">Tu carrito está vacío</p>
                            <p class="mt-1 text-xs">Agrega productos del estudio para recoger en sucursal o recibir a domicilio.</p>
                            <button type="button" class="btn-primary mt-4 text-xs" @click="profileModal = false; scrollToSection('productos')">Explorar productos</button>
                        </div>
                    </template>
                    <template x-if="cart.length">
                        <div class="space-y-3">
                            <template x-for="item in cart" :key="'pcart-' + item.product_id">
                                <div class="flex items-center gap-3 rounded-2xl border border-slate-200 bg-white p-3">
                                    <div class="h-14 w-14 shrink-0 overflow-hidden rounded-xl bg-slate-100">
                                        <img x-show="item.image_url" :src="item.image_url" :alt="item.name" class="h-full w-full object-cover">
                                    </div>
                                    <div class="min-w-0 flex-1">
                                        <p class="truncate text-sm font-bold text-slate-900" x-text="item.name"></p>
                                        <p class="text-xs font-extrabold text-brand-ink" x-text="Fmt.money(item.price)"></p>
                                        <div class="mt-1.5 flex items-center gap-2">
                                            <button type="button" @click="updateCartQty(item.product_id, -1)" class="grid h-7 w-7 place-items-center rounded-lg bg-slate-100 text-sm font-bold text-slate-700 hover:bg-slate-200">−</button>
                                            <span class="min-w-[20px] text-center text-xs font-extrabold text-slate-900" x-text="item.quantity"></span>
                                            <button type="button" @click="updateCartQty(item.product_id, 1)" class="grid h-7 w-7 place-items-center rounded-lg bg-slate-100 text-sm font-bold text-slate-700 hover:bg-slate-200">+</button>
                                            <button type="button" @click="removeFromCart(item.product_id)" class="ml-auto text-xs font-semibold text-rose-600 hover:underline">Quitar</button>
                                        </div>
                                    </div>
                                </div>
                            </template>
                            <div class="rounded-2xl border border-slate-200 bg-slate-50 p-4 space-y-3">
                                <div class="flex items-center justify-between text-sm">
                                    <span class="font-semibold text-slate-600">Total estimado</span>
                                    <span class="text-lg font-extrabold text-slate-900" x-text="Fmt.money(cartTotal)"></span>
                                </div>
                                <button type="button" @click="profileModal = false; openCart()" class="btn-primary w-full py-3 text-sm font-extrabold">
                                    Continuar al pago / envío →
                                </button>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- TAB 5: PROMOCIONES (Tarjetas de Lealtad con sellos/QR + Membresías del estudio, integrado sin modal encimado) -->
                <div x-show="profileTab === 'promotions'" class="space-y-4">
                    <div class="grid grid-cols-2 gap-1 rounded-2xl bg-slate-100 p-1 text-xs font-bold">
                        <button type="button" @click="promoHubTab = 'loyalty'"
                                class="min-h-[38px] rounded-xl py-2 px-2 transition"
                                :class="promoHubTab === 'loyalty' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Tarjetas de Lealtad
                        </button>
                        <button type="button" @click="promoHubTab = 'memberships'"
                                class="min-h-[38px] rounded-xl py-2 px-2 transition"
                                :class="promoHubTab === 'memberships' ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-500 hover:text-slate-800'">
                            Membresías
                        </button>
                    </div>

                    <!-- SUB-TAB: TARJETAS DE LEALTAD -->
                    <div x-show="promoHubTab === 'loyalty'" class="space-y-4">
                        <template x-for="card in loyaltyCards" :key="'cloy-' + card.id">
                            <div class="rounded-3xl border border-slate-200 bg-gradient-to-br from-white to-slate-50 p-5 shadow-sm space-y-4">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3 min-w-0">
                                        <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-10 w-10 rounded-xl object-cover ring-1 ring-slate-200">
                                        <span x-show="!config.logo_url" class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand text-brand-contrast font-extrabold text-sm" x-text="Fmt.initials(config.name || 'MS')"></span>
                                        <div class="min-w-0">
                                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400 truncate" x-text="config.name"></p>
                                            <h3 class="text-base font-extrabold text-slate-900 truncate" x-text="card.title"></h3>
                                        </div>
                                    </div>
                                    <span class="badge bg-soft text-soft-contrast shrink-0" x-text="card.service_name"></span>
                                </div>

                                <p class="rounded-xl bg-white px-3 py-2 text-xs text-slate-600 border border-slate-100">
                                    <strong class="text-slate-900">Recompensa:</strong> <span x-text="card.reward_description"></span>
                                </p>

                                <!-- Círculos de progreso -->
                                <div class="flex flex-wrap items-center justify-center gap-2.5 py-2">
                                    <template x-for="n in Number(card.stamps_required || 5)" :key="'st-' + card.id + '-' + n">
                                        <div x-data="{ imgFailed: false }"
                                             class="grid h-11 w-11 place-items-center rounded-full border-2 transition overflow-hidden"
                                             :class="(card.progress && n <= Number(card.progress.current_stamps || 0))
                                                 ? ((card.stamp_icon_type === 'custom' && card.stamp_icon_value && !imgFailed)
                                                     ? 'border-brand bg-white shadow-sm'
                                                     : (card.stamp_icon_type === 'preset' ? 'border-brand bg-soft text-brand shadow-sm' : 'border-emerald-500 bg-emerald-500 text-white shadow-sm'))
                                                 : 'border-dashed border-slate-300 bg-white text-slate-400'">
                                            <template x-if="card.progress && n <= Number(card.progress.current_stamps || 0) && card.stamp_icon_type === 'custom' && card.stamp_icon_value && !imgFailed">
                                                <img :src="card.stamp_icon_value" @error="imgFailed = true" alt="" class="h-full w-full object-cover">
                                            </template>
                                            <span x-show="card.progress && n <= Number(card.progress.current_stamps || 0) && card.stamp_icon_type === 'preset'"
                                                  class="text-lg leading-none font-bold" x-text="loyaltyPresetGlyph(card.stamp_icon_value)"></span>
                                            <svg x-show="card.progress && n <= Number(card.progress.current_stamps || 0) && (card.stamp_icon_type !== 'preset') && (card.stamp_icon_type !== 'custom' || !card.stamp_icon_value || imgFailed)"
                                                 class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="#FFFFFF" stroke-width="3">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/>
                                            </svg>
                                            <span x-show="!card.progress || n > Number(card.progress.current_stamps || 0)"
                                                  class="text-xs font-bold" x-text="n"></span>
                                        </div>
                                    </template>
                                </div>

                                <!-- Felicitación cuando está lista para canjear -->
                                <div x-show="card.progress?.ready_to_redeem"
                                     class="rounded-2xl border border-emerald-300 bg-emerald-50 p-3.5 text-center text-xs text-emerald-900">
                                    <p class="font-extrabold text-sm">¡Completaste tu tarjeta!</p>
                                    <p class="mt-0.5">Ya puedes pasar a canjear tu <strong x-text="card.reward_description"></strong> mostrando este código QR (sin fecha de caducidad).</p>
                                </div>

                                <!-- QR único del cliente para esta tarjeta -->
                                <div x-show="card.progress?.qr_token" class="flex flex-col items-center gap-2 border-t border-slate-100 pt-4">
                                    <img :src="'https://api.qrserver.com/v1/create-qr-code/?size=180x180&data=' + encodeURIComponent(card.progress?.qr_token || '')"
                                         alt="QR de Lealtad" class="h-36 w-36 rounded-2xl border border-slate-200 bg-white p-2 shadow-xs">
                                    <span class="badge"
                                          :class="card.progress?.ready_to_redeem ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-600'"
                                          x-text="card.progress?.ready_to_redeem ? 'Listo para canjear · Sin caducidad' : ((card.progress?.current_stamps || 0) + ' de ' + card.stamps_required + ' sellos · ' + (card.validation_mode === 'auto' ? 'Se suma automáticamente' : 'Muestra este QR en sucursal'))"></span>
                                </div>
                            </div>
                        </template>

                        <div x-show="!loyaltyCards.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                            Este estudio aún no tiene tarjetas de lealtad activas.
                        </div>
                    </div>

                    <!-- SUB-TAB: MEMBRESÍAS -->
                    <div x-show="promoHubTab === 'memberships'" class="space-y-4">
                        <div x-show="client && myMemberships.length" class="space-y-3">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Tus membresías</p>
                            <template x-for="cm in myMemberships" :key="'mycm-' + cm.id">
                                <div class="rounded-2xl border p-4 space-y-2.5"
                                     :class="cm.status === 'active' ? 'border-violet-300 bg-violet-50/40' : 'border-slate-200 bg-slate-50 opacity-75'">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <span class="badge" :class="cm.status === 'active' ? 'bg-violet-600 text-white' : 'bg-slate-200 text-slate-600'"
                                                  x-text="cm.status === 'active' ? 'Activa' : (cm.status === 'exhausted' ? 'Sesiones completadas' : 'Vencida')"></span>
                                            <h4 class="mt-1 font-extrabold text-slate-900" x-text="cm.membership_name"></h4>
                                            <p class="text-xs text-slate-600" x-text="cm.service_name"></p>
                                        </div>
                                        <div class="text-right shrink-0">
                                            <p class="text-sm font-extrabold text-violet-800" x-text="cm.sessions_remaining + ' de ' + cm.sessions_total + ' disponibles'"></p>
                                            <p class="text-[11px] text-slate-500">Vence: <strong x-text="Fmt.dateShort((cm.expires_at || '').slice(0, 10))"></strong></p>
                                        </div>
                                    </div>
                                    <div x-show="cm.status === 'active' && cm.sessions_remaining > 0" class="pt-1">
                                        <button type="button" @click="openMembershipBooking(cm)" class="btn-primary w-full py-2 text-xs">
                                            Agendar sesiones con mi membresía →
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <div class="space-y-3">
                            <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Membresías disponibles</p>
                            <template x-for="m in membershipsCatalog" :key="'catm-' + m.id">
                                <div class="rounded-2xl border border-slate-200 bg-white p-4 space-y-2.5">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <span class="badge bg-violet-100 text-violet-800" x-text="m.sessions_count + ' sesiones · ' + m.validity_days + ' días de vigencia'"></span>
                                            <h4 class="mt-1 font-extrabold text-slate-900" x-text="m.name"></h4>
                                            <p class="text-xs text-slate-500">Incluye: <strong class="text-slate-700" x-text="m.service_name"></strong></p>
                                        </div>
                                        <p class="text-lg font-extrabold text-brand shrink-0" x-text="Fmt.money(m.price)"></p>
                                    </div>
                                    <p x-show="m.description" class="text-xs text-slate-500" x-text="m.description"></p>
                                    <button type="button" @click="buyMembership(m)" :disabled="membershipPaying"
                                            class="btn-primary w-full py-2.5 text-xs">
                                        <span x-text="client ? ('Comprar membresía · ' + Fmt.money(m.price)) : 'Inicia sesión para comprar'"></span>
                                    </button>
                                </div>
                            </template>
                            <div x-show="!membershipsCatalog.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                                Este estudio aún no tiene membresías publicadas.
                            </div>
                        </div>

                        <div x-show="pendingMembershipPurchase" class="rounded-2xl border border-brand/40 bg-white p-4 space-y-3">
                            <div class="flex items-center justify-between">
                                <p class="text-sm font-extrabold text-slate-900" x-text="'Pagar: ' + (pendingMembershipPurchase?.membership_name || '')"></p>
                                <button type="button" @click="cancelPendingMembershipPay()" class="text-xs font-semibold text-slate-400 hover:text-slate-700">Cancelar</button>
                            </div>
                            <div id="mp-membership-brick-container" class="min-h-[200px]"></div>
                            <p x-show="mpBrickError" class="rounded-xl bg-rose-50 p-2.5 text-xs text-rose-700" x-text="mpBrickError"></p>
                        </div>
                    </div>
                </div>

                <!-- TAB 6: MIS ESTUDIOS (todos los estudios vinculados a la cuenta única del cliente) -->
                <div x-show="profileTab === 'studios'" class="space-y-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Tus estudios vinculados</p>
                        <span class="text-[11px] text-slate-400">Tu misma cuenta en todos</span>
                    </div>
                    <div x-show="myStudios.length" class="space-y-2">
                        <template x-for="s in myStudios" :key="'prof-st-' + s.tenant_id">
                            <a :href="studioHref(s)"
                               @click.prevent="switchStudio(s)"
                               class="flex items-center justify-between gap-3 rounded-2xl border p-3.5 text-sm transition"
                               :class="s.is_current ? 'border-brand/45 bg-soft/60 text-soft-contrast font-bold cursor-default' : 'border-slate-200 bg-white text-slate-800 hover:bg-soft/40 font-semibold'">
                                <span class="flex min-w-0 items-center gap-3">
                                    <span class="grid h-10 w-10 shrink-0 place-items-center overflow-hidden rounded-xl bg-white ring-1 ring-black/5">
                                        <img x-show="s.logo_url" :src="s.logo_url" alt="" class="h-full w-full object-contain">
                                        <span x-show="!s.logo_url" class="text-xs font-extrabold text-brand-ink" x-text="Fmt.initials(s.name)"></span>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block truncate" x-text="s.name"></span>
                                        <span class="block text-[11px] font-normal text-slate-500"
                                              x-text="s.appointments_count > 0 ? (s.appointments_count + (s.appointments_count === 1 ? ' cita registrada' : ' citas registradas')) : 'Estudio vinculado a tu cuenta'"></span>
                                    </span>
                                </span>
                                <span x-show="s.is_current" class="shrink-0 rounded-full bg-brand px-2.5 py-1 text-[10px] font-extrabold text-brand-contrast">Actual</span>
                                <svg x-show="!s.is_current" class="h-4 w-4 shrink-0 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7"/></svg>
                            </a>
                        </template>
                    </div>
                    <div x-show="!myStudios.length" class="rounded-2xl bg-slate-50 p-8 text-center text-sm text-slate-500">
                        <p class="font-semibold text-slate-700">Este es tu primer estudio en MiStudio</p>
                        <p class="mt-1 text-xs">Cuando visites otros negocios que usen MiStudio con esta misma cuenta, aparecerán aquí para cambiar en un toque.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============================================================ Lightbox para imágenes -->
    <div x-show="activePhoto" x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/85 p-4 backdrop-blur-sm" @click.self="closePhoto()" @keydown.escape.window="closePhoto()">
        <div class="relative max-h-[90vh] max-w-4xl overflow-hidden rounded-3xl bg-white shadow-2xl">
            <button type="button" @click="closePhoto()" class="absolute right-3 top-3 z-10 grid h-10 w-10 place-items-center rounded-full bg-black/60 text-white hover:bg-black/80 transition" aria-label="Cerrar">
                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <div class="max-h-[75vh] overflow-hidden bg-black flex items-center justify-center">
                <img :src="activePhoto?.image_url" :alt="activePhoto?.title || 'Imagen'" class="max-h-[75vh] w-auto object-contain">
            </div>
            <div class="p-4 sm:p-5 flex items-center justify-between gap-4">
                <div>
                    <h3 class="font-extrabold text-slate-900 text-base sm:text-lg" x-text="activePhoto?.title || 'Galería'"></h3>
                    <p class="text-xs text-slate-500" x-text="config.name"></p>
                </div>
                <button type="button" class="btn-primary py-2 text-xs" @click="closePhoto(); scrollToSection('agendar');">Agendar cita</button>
            </div>
        </div>
    </div>

    <!-- ============================================================ Pie de página (Negro Carbón · Menú + Legal + Nagual) -->
    <footer id="portal-footer" class="mt-10 border-t border-[#C5A880]/20 bg-[#1E1E1E] py-6 text-[11px] text-[#9CA3AF]">
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <!-- Menú integrado en el footer -->
            <nav aria-label="Menú del pie de página" class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2.5 pb-4 text-xs font-semibold text-[#D1D5DB]">
                <button type="button" @click="scrollToSection('inicio')" class="hover:text-[#C5A880] transition">Inicio</button>
                <button type="button" @click="scrollToSection('servicios')" class="hover:text-[#C5A880] transition">Servicios</button>
                <button type="button" x-show="showProducts" @click="scrollToSection('productos')" class="hover:text-[#C5A880] transition">Productos</button>
                <button type="button" @click="scrollToSection('agendar')" class="text-[#C5A880] hover:text-white transition">Agendar cita</button>
                <button type="button" x-show="showProducts" @click="openCartShortcut()" class="hover:text-[#C5A880] transition">
                    Carrito<span x-show="cartCount > 0" class="ml-1 rounded-full bg-brand px-1.5 py-0.5 text-[10px] font-extrabold text-brand-contrast" x-text="cartCount"></span>
                </button>
                <button type="button" @click="openChat()" class="hover:text-[#C5A880] transition">
                    Chat<span x-show="client && chatUnread > 0" class="ml-1 rounded-full bg-rose-600 px-1.5 py-0.5 text-[10px] font-extrabold text-white" x-text="chatUnread > 9 ? '9+' : chatUnread"></span>
                </button>
                <button type="button" x-show="config.enable_reviews !== false" @click="openReviews()"
                        class="inline-flex items-center gap-1.5 hover:text-[#C5A880] transition">
                    <span>Comentarios</span>
                    <span class="inline-flex items-center gap-0.5 rounded-full bg-[#C8AA7E]/20 px-2 py-0.5 text-[10px] font-extrabold text-[#C8AA7E]">
                        <span>★</span>
                        <span x-text="(reviews.summary.total > 0) ? (Number(reviews.summary.average || 0).toFixed(1) + ' (' + reviews.summary.total + ')') : 'Nuevo'"></span>
                    </span>
                </button>
                <button type="button" @click="helpModal = true" class="hover:text-[#C5A880] transition">Ayuda</button>
                <button type="button" x-show="client" @click="openProfile('menu')" class="hover:text-[#C5A880] transition">Mi perfil</button>
                <button type="button" x-show="!client" @click="openAuth('login')" class="hover:text-[#C5A880] transition">Iniciar sesión</button>
            </nav>

            <!-- Fila 1: Derechos + Enlaces legales -->
            <div class="flex flex-col items-center justify-between gap-2 border-t border-white/10 py-3.5 text-center md:flex-row md:text-left">
                <p>
                    © <?= date('Y') ?> <strong class="font-semibold text-[#FAF8F5]">MiStudio</strong>. Todos los derechos reservados.
                </p>
                <div class="flex flex-wrap items-center justify-center gap-4 md:gap-5">
                    <a href="mailto:contacto@mistudio.style" class="font-semibold text-[#C5A880] hover:text-white transition">
                        contacto@mistudio.style
                    </a>
                    <button type="button" @click="legalModal = 'privacy'" class="text-[#9CA3AF] hover:text-[#C5A880] transition">
                        Política de privacidad
                    </button>
                    <button type="button" @click="legalModal = 'terms'" class="text-[#9CA3AF] hover:text-[#C5A880] transition">
                        Términos y condiciones
                    </button>
                </div>
            </div>

            <!-- Fila 2: Operación tecnológica + Firma Nagual Tech Studio -->
            <div class="flex flex-col items-center justify-between gap-2.5 border-t border-white/10 pt-3.5 text-center md:flex-row md:text-left">
                <p class="leading-relaxed">
                    Operado tecnológicamente por
                    <strong class="font-semibold text-[#FAF8F5]">DESARROLLO TECNOLÓGICO DE ANTEQUERA S.A.S. DE C.V.</strong>
                    <span>(NAGUAL TECH STUDIO)</span>
                </p>
                <a href="https://nagualstudio.tech/" target="_blank" rel="noopener noreferrer"
                   class="group inline-flex shrink-0 items-center justify-center gap-2 opacity-85 hover:opacity-100 transition">
                    <span class="tracking-wide text-[#9CA3AF] group-hover:text-[#C5A880] transition">Desarrollado y respaldado por</span>
                    <img src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png"
                         alt="Nagual Tech Studio"
                         class="h-4 sm:h-[18px] w-auto shrink-0 object-contain">
                </a>
            </div>
        </div>
    </footer>

    <!-- Botón flotante: Subir hasta arriba (aparece al llegar al footer, nunca encima de modales) -->
    <button type="button"
            x-show="footerInView && !loading && !fatalError && !bookingModal && !chatModal && !cartModal && !mobileMenuOpen && !authModal && !profileModal && !notifModal && !installGuideModal && !legalModal && !reviewsModal && !helpModal && !activePhoto"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-75 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-75 translate-y-2"
            @click="scrollToTop()"
            style="bottom: calc(1.25rem + env(safe-area-inset-bottom, 0px));"
            class="fixed right-4 z-40 grid h-11 w-11 place-items-center rounded-full bg-brand text-brand-contrast shadow-2xl ring-2 ring-[#1E1E1E]/80 hover:bg-brand-hover active:scale-95 transition"
            title="Subir al inicio" aria-label="Subir al inicio">
        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="m5 15 7-7 7 7"/></svg>
    </button>

    <!-- ============================================================ MODAL: Avisos legales (Privacidad / Términos) -->
    <div x-show="legalModal" x-transition.opacity class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm" @click.self="legalModal = null" @keydown.escape.window="legalModal = null">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="ms-modal-header flex items-start justify-between gap-4 border-b border-slate-100 px-5 py-4">
                <div>
                    <h2 class="text-lg font-extrabold text-slate-900" x-text="legalModal === 'privacy' ? 'Política de privacidad' : 'Términos y condiciones'"></h2>
                    <p class="text-xs text-slate-500">MiStudio · Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V.</p>
                </div>
                <button type="button" @click="legalModal = null" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="ms-modal-body px-5 py-4">

            <div x-show="legalModal === 'privacy'" class="mt-4 space-y-3 text-xs sm:text-sm leading-relaxed text-slate-600">
                <p>Los datos proporcionados al agendar una cita o realizar un pedido (nombre, número de WhatsApp, correo electrónico opcional y notas) son utilizados exclusivamente para gestionar tus reservas, compras y recordatorios en <strong class="text-slate-800" x-text="config.name"></strong>.</p>
                <p>La plataforma tecnológica <strong class="text-slate-800">MiStudio</strong> es operada por <strong class="text-slate-800">Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio)</strong>, aplicando medidas técnicas de resguardo y aislamiento de información por establecimiento.</p>
                <p>No compartimos ni vendemos tus datos personales a terceros. Puedes solicitar la actualización o eliminación de tus datos directamente con el establecimiento.</p>
            </div>

            <div x-show="legalModal === 'terms'" class="mt-4 space-y-3 text-xs sm:text-sm leading-relaxed text-slate-600">
                <p>Al reservar una cita o registrar un pedido a través de <strong class="text-slate-800">MiStudio</strong>, aceptas acudir puntualmente al horario confirmado o recoger tus productos en la sucursal de <strong class="text-slate-800" x-text="config.name"></strong> presentando tu folio (o recibirlos en la dirección indicada cuando elijas entrega a domicilio).</p>

                <div class="rounded-2xl border border-amber-200 bg-amber-50 p-3 text-amber-900">
                    <p class="font-extrabold">Servicios y citas · Política de NO reembolso</p>
                    <p class="mt-1">Los anticipos y pagos completos de servicios <strong>no son reembolsables</strong> bajo ninguna circunstancia (cancelación, inasistencia o llegada tarde), ya que al confirmar tu cita el horario, el espacio y el personal quedan apartados exclusivamente para ti y esa disponibilidad se pierde para otros clientes.</p>
                </div>

                <div class="rounded-2xl border border-emerald-200 bg-emerald-50 p-3 text-emerald-900">
                    <p class="font-extrabold">Productos · Reembolso automático</p>
                    <p class="mt-1">Puedes cancelar tu pedido de productos desde <strong>Mis compras</strong> mientras siga en estado <strong>Pendiente</strong>. Si el pedido ya estaba pagado en línea, se te reembolsará <strong>automáticamente el total</strong> a la misma tarjeta mediante Mercado Pago. Si el establecimiento cancela tu pedido, también recibirás el reembolso automático.</p>
                    <p class="mt-1">Una vez que el pedido está <strong>Listo</strong>, enviado o entregado ya no puede cancelarse desde la app. El reembolso puede tardar de <strong>2 a 10 días hábiles</strong> en reflejarse según tu banco.</p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-slate-700">
                    <p class="font-extrabold text-slate-900">Pagos en efectivo y transferencia directa en sucursal</p>
                    <p class="mt-1">Los pagos en efectivo o por transferencia directa en el local son acordados exclusivamente entre el cliente y el establecimiento. Si agendas con pago en efectivo y no te presentas puntualmente a tu cita, el establecimiento tiene derecho a cancelar o liberar el turno según sus políticas internas de tolerancia e inasistencias, sin responsabilidad alguna para MiStudio.</p>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-slate-50 p-3 text-slate-700 space-y-1.5">
                    <p class="font-extrabold text-slate-900">Procesamiento de Pagos en Línea y Comisiones de Terceros</p>
                    <p><strong>Intermediación tecnológica:</strong> MiStudio proporciona la infraestructura tecnológica para gestionar reservas y ventas, pero no retiene ni procesa directamente los fondos de las ventas del Estudio; los pagos en línea se acreditan directamente en la cuenta de <strong>Mercado Pago</strong> vinculada por el Administrador.</p>
                    <p><strong>Comisiones exclusivas de Mercado Pago (0% para MiStudio / Nagual Tech Studio):</strong> Cada transacción aprobada en línea está sujeta a las tarifas y comisiones vigentes establecidas y cobradas <strong>única y exclusivamente por Mercado Pago México</strong> (como referencia estándar de Checkout Pro: entre <strong>2.95% y 3.49% + $4.00 MXN + 16% de IVA</strong> sobre la comisión según el plazo de liberación elegido en la cuenta del Estudio, más las sobretasas aplicables en caso de activar Meses Sin Intereses). <strong>Ni MiStudio ni Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio) cobran, retienen ni perciben comisión o porcentaje alguno sobre las ventas del Estudio.</strong></p>
                    <p><strong>Responsabilidad en fijación de precios:</strong> Es responsabilidad exclusiva del Administrador del Estudio contemplar dichas comisiones y retenciones fiscales aplicables al establecer los precios al público de sus servicios, membresías y productos dentro de la plataforma.</p>
                </div>

                <p>Los precios, horarios, disponibilidad, existencias y entrega de servicios o productos son responsabilidad exclusiva de cada negocio participante.</p>
                <p><strong class="text-slate-800">Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio)</strong> provee y mantiene la infraestructura tecnológica de reservas, pagos y gestión.</p>
            </div>
            </div>

            <div class="ms-modal-footer border-t border-slate-100 px-5 py-3.5">
                <button type="button" class="btn-primary min-h-[44px] w-full py-2.5 text-xs" @click="legalModal = null">Entendido</button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: AYUDA · MANUAL DE USO PARA CLIENTES -->
    <div x-show="helpModal" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm"
         @click.self="helpModal = false" @keydown.escape.window="helpModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="ms-modal-header flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="min-w-0">
                    <span class="badge bg-soft text-soft-contrast text-[10px]">Guía rápida</span>
                    <h2 class="mt-1 truncate text-lg font-extrabold text-slate-900">Ayuda · Cómo usar tu portal</h2>
                    <p class="truncate text-xs text-slate-500" x-text="(config.name || 'MiStudio') + ' · Manual para clientes'"></p>
                </div>
                <button type="button" @click="helpModal = false" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <div class="ms-modal-body px-5 py-4 space-y-3.5 text-xs sm:text-sm leading-relaxed text-slate-600">
                <!-- 1. Acceso y Perfil -->
                <article class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">1</span>
                        <h3 class="font-extrabold text-slate-900">Acceso y Perfil</h3>
                    </div>
                    <p>Inicia sesión en 1 clic con <strong>Continuar con Google</strong> o crea tu cuenta con correo, WhatsApp y contraseña. En <strong>Mi perfil → Editar</strong> puedes subir o cambiar tu <strong>foto de perfil</strong>. Si visitas varios negocios MiStudio, cambia rápido entre ellos desde <strong>Mis estudios</strong> usando la misma cuenta.</p>
                </article>

                <!-- 2. Instalar la App del estudio -->
                <article class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">2</span>
                        <h3 class="font-extrabold text-slate-900">Instalar la App del estudio</h3>
                    </div>
                    <ul class="space-y-1 pl-4 list-disc">
                        <li><strong>Android (Chrome):</strong> Toca <strong>Instalar App</strong> en el aviso inferior o dentro de tu <strong>Perfil</strong> (también en <em>⋮ → Instalar aplicación</em>).</li>
                        <li><strong>iPhone / iPad (Safari):</strong> Abre este enlace en Safari, toca <strong>Compartir ↑ → Agregar a pantalla de inicio</strong>.</li>
                        <li>Se abrirá como app nativa en pantalla completa, sin barra de navegador. Acepta <strong>Notificaciones</strong> y <strong>Micrófono</strong> para recibir recordatorios y llamadas.</li>
                    </ul>
                </article>

                <!-- 3. Agendar, Reagendar y Retoques -->
                <article class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">3</span>
                        <h3 class="font-extrabold text-slate-900">Agendar, Reagendar y Retoques</h3>
                    </div>
                    <p>Toca <strong>Agendar cita</strong> y sigue los 4 pasos: <strong>Servicio</strong>, <strong>Especialista</strong>, <strong>Fecha/Hora</strong> (horarios cada 15 min) y <strong>Confirmar</strong>. Elige el método habilitado por el estudio: <strong>Tarjeta en línea (Mercado Pago)</strong>, <strong>Efectivo en sucursal</strong> o <strong>Transferencia bancaria</strong>.</p>
                    <p>En <strong>Mi perfil → Citas</strong> puedes <strong>Reagendar</strong> sin perder tu anticipo o cancelar (recuerda que los pagos de servicios no son reembolsables). Si ya tuviste una cita previa y el estudio ofrece retoques, verás la pestaña <strong>Retoque</strong> con tarifa especial.</p>
                </article>

                <!-- 4. Tarjetas de Lealtad y Membresías -->
                <article class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">4</span>
                        <h3 class="font-extrabold text-slate-900">Tarjetas de Lealtad y Membresías</h3>
                    </div>
                    <p>Abre <strong>Promociones</strong> en el menú principal para ver tus beneficios:</p>
                    <ul class="space-y-1 pl-4 list-disc">
                        <li><strong>Tarjetas de Lealtad:</strong> Acumula sellos automáticamente al completar tu cita o mostrando tu <strong>código QR</strong> en sucursal. Al llenar tu tarjeta, ese mismo QR queda <em>Listo para canjear</em> <strong>sin fecha de caducidad</strong>.</li>
                        <li><strong>Membresías:</strong> Compra paquetes prepagados y agenda una o varias sesiones dentro de la vigencia a costo <strong>$0</strong> (sin volver a pagar).</li>
                    </ul>
                </article>

                <!-- 5. Tienda, Chat, Llamadas y Comentarios -->
                <article class="rounded-2xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-1.5">
                    <div class="flex items-center gap-2.5">
                        <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-brand text-xs font-extrabold text-brand-contrast">5</span>
                        <h3 class="font-extrabold text-slate-900">Tienda, Chat, Llamadas y Comentarios</h3>
                    </div>
                    <ul class="space-y-1 pl-4 list-disc">
                        <li><strong>Productos y Carrito:</strong> Agrega artículos y consulta tu <strong>Carrito</strong> dentro de <strong>Mi perfil</strong>. Puedes elegir recoger en sucursal o entrega a domicilio; si cancelas un pedido pendiente pagado en línea, recibirás reembolso automático.</li>
                        <li><strong>Chat y Llamadas:</strong> Usa el ícono de burbuja para chatear directo o iniciar una <strong>llamada de voz</strong> con modo <strong>Altavoz</strong> dentro de la app.</li>
                        <li><strong>Comentarios con estrellas:</strong> Al completar una cita, toca <strong>Comentarios</strong> en el pie del portal para calificar de 1 a 5 estrellas y compartir tu experiencia.</li>
                    </ul>
                </article>
            </div>

            <div class="ms-modal-footer flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 border-t border-slate-100 px-5 py-3.5">
                <button type="button" @click="printClientHelp()"
                        class="btn-primary min-h-[44px] w-full sm:w-auto text-xs font-extrabold">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                    <span>Descargar guía en PDF</span>
                </button>
                <button type="button" class="btn-light min-h-[44px] w-full sm:w-auto text-xs" @click="helpModal = false">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: COMENTARIOS Y CALIFICACIÓN CON ESTRELLAS -->
    <div x-show="reviewsModal" x-cloak x-transition.opacity
         class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm"
         @click.self="reviewsModal = false" @keydown.escape.window="reviewsModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <!-- Cabecera fija + Resumen -->
            <div class="ms-modal-header border-b border-slate-100 px-5 py-4 space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="truncate text-lg font-extrabold text-slate-900">Comentarios y calificaciones</h2>
                        <p class="truncate text-xs text-slate-500" x-text="config.name"></p>
                    </div>
                    <button type="button" @click="reviewsModal = false" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Cerrar">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>

                <!-- Tarjeta resumen de promedio + botón Escribir comentario -->
                <div class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-slate-50/80 px-4 py-3">
                    <div class="flex items-center gap-3 min-w-0">
                        <div class="text-center shrink-0">
                            <p class="text-2xl font-extrabold leading-none text-slate-900" x-text="reviews.summary.total > 0 ? Number(reviews.summary.average || 0).toFixed(1) : '—'"></p>
                            <div class="mt-1 flex items-center justify-center gap-0.5 text-xs" style="color: #C8AA7E;">
                                <template x-for="st in 5" :key="'avg-s-' + st">
                                    <span x-text="st <= Math.round(reviews.summary.average || 0) ? '★' : '☆'"></span>
                                </template>
                            </div>
                        </div>
                        <div class="min-w-0">
                            <p class="text-xs font-bold text-slate-800" x-text="reviews.summary.total === 1 ? '1 opinión verificada' : (reviews.summary.total + ' opiniones verificadas')"></p>
                            <p class="text-[11px] text-slate-500">Solo clientes con cita completada</p>
                        </div>
                    </div>
                    <button type="button"
                            @click="reviews.showForm = !reviews.showForm"
                            class="btn-primary min-h-[38px] px-3 py-1.5 text-xs shrink-0">
                        <span x-text="reviews.showForm ? 'Ver opiniones' : 'Escribir comentario'"></span>
                    </button>
                </div>
            </div>

            <!-- Cuerpo scrollable -->
            <div class="ms-modal-body px-5 py-4 space-y-4">
                <!-- Formulario para calificar (clientes verificados) -->
                <div x-show="reviews.showForm" x-transition class="rounded-2xl border border-brand/35 bg-soft/40 p-4 space-y-3">
                    <!-- Caso 1: Invitado sin sesión -->
                    <div x-show="!client" class="text-center space-y-2.5 py-2">
                        <p class="text-sm font-bold text-slate-900">Inicia sesión para dejar tu calificación</p>
                        <p class="text-xs text-slate-600">Solo los clientes que ya completaron una cita en este estudio pueden publicar un comentario.</p>
                        <button type="button" @click="reviewsModal = false; openAuth('login')" class="btn-primary min-h-[42px] text-xs">
                            Iniciar sesión / Crear cuenta
                        </button>
                    </div>

                    <!-- Caso 2: Cliente con sesión pero sin citas completadas pendientes de calificar -->
                    <div x-show="client && !reviews.can_review" class="rounded-xl bg-white/80 p-3.5 text-center space-y-1">
                        <p class="text-xs font-extrabold text-slate-800"
                           x-text="reviews.has_completed_appointments ? '¡Gracias! Ya calificaste todas tus citas completadas.' : 'Aún no tienes citas completadas en este estudio.'"></p>
                        <p class="text-[11px] text-slate-500"
                           x-text="reviews.has_completed_appointments ? 'Cuando completes una nueva visita podrás publicar otro comentario.' : 'Una vez que asistas y se complete tu primera cita podrás compartir tu experiencia aquí.'"></p>
                    </div>

                    <!-- Caso 3: Cliente elegible -->
                    <form x-show="client && reviews.can_review" @submit.prevent="submitReview()" class="space-y-3">
                        <div x-show="(reviews.eligible_appointments || []).length > 1">
                            <label class="label">Cita que deseas calificar</label>
                            <select class="input bg-white text-xs" x-model="reviews.form.appointment_id">
                                <template x-for="a in reviews.eligible_appointments" :key="'el-a-' + a.id">
                                    <option :value="a.id" x-text="a.service_name + ' · ' + Fmt.dateShort(a.appointment_date)"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="label">Tu calificación</label>
                            <div class="mt-1 flex items-center gap-1.5">
                                <template x-for="star in 5" :key="'pick-s-' + star">
                                    <button type="button"
                                            @click="reviews.form.rating = star"
                                            class="grid h-10 w-10 place-items-center rounded-xl border transition active:scale-95 text-2xl leading-none"
                                            :class="star <= reviews.form.rating ? 'border-[#C8AA7E] bg-white shadow-xs' : 'border-slate-200 bg-white/60 opacity-45'"
                                            style="color: #C8AA7E;"
                                            :aria-label="star + ' estrellas'">★</button>
                                </template>
                                <span class="ml-1 text-xs font-bold text-slate-700" x-text="reviews.form.rating + ' / 5'"></span>
                            </div>
                        </div>

                        <div>
                            <label class="label">Cuéntanos tu experiencia</label>
                            <textarea rows="3" class="input bg-white" x-model="reviews.form.comment" minlength="3" maxlength="1500" required
                                      placeholder="¿Qué te pareció la atención, puntualidad y resultado del servicio?"></textarea>
                        </div>

                        <div class="flex justify-end gap-2">
                            <button type="button" class="btn-light min-h-[40px] text-xs" @click="reviews.showForm = false">Cancelar</button>
                            <button type="submit" class="btn-primary min-h-[40px] text-xs" :disabled="reviews.submitting"
                                    x-text="reviews.submitting ? 'Publicando…' : 'Publicar comentario'"></button>
                        </div>
                    </form>
                </div>

                <!-- Desglose rápido por estrellas (cuando hay opiniones) -->
                <div x-show="reviews.summary.total > 0 && !reviews.showForm" class="space-y-1.5 rounded-2xl border border-slate-100 bg-slate-50/50 p-3">
                    <template x-for="s in [5, 4, 3, 2, 1]" :key="'dist-' + s">
                        <div class="flex items-center gap-2 text-[11px]">
                            <span class="w-8 shrink-0 font-bold text-slate-600" x-text="s + ' ★'"></span>
                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-200/80">
                                <div class="h-full rounded-full transition-all"
                                     style="background-color: #C8AA7E;"
                                     :style="'width:' + (reviews.summary.total > 0 ? Math.round(((reviews.summary.distribution?.[s] || 0) / reviews.summary.total) * 100) : 0) + '%; background-color:#C8AA7E;'"></div>
                            </div>
                            <span class="w-6 shrink-0 text-right font-semibold text-slate-500" x-text="reviews.summary.distribution?.[s] || 0"></span>
                        </div>
                    </template>
                </div>

                <!-- Lista de comentarios públicos -->
                <div x-show="reviews.loading" class="py-8 text-center text-xs text-slate-400">Cargando comentarios…</div>

                <div x-show="!reviews.loading && reviews.items.length" class="space-y-3">
                    <template x-for="rev in reviews.items" :key="'pub-rev-' + rev.id">
                        <article class="rounded-2xl border border-slate-200/80 bg-white p-4 space-y-2 shadow-2xs">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="truncate text-sm font-extrabold text-slate-900" x-text="rev.client_name"></p>
                                    <p class="text-[11px] text-slate-500">
                                        <span x-text="rev.service_name"></span> · <span x-text="Fmt.dateShort((rev.created_at || '').slice(0, 10))"></span>
                                    </p>
                                </div>
                                <div class="flex shrink-0 items-center gap-0.5 text-sm leading-none" style="color: #C8AA7E;" :aria-label="rev.rating + ' de 5 estrellas'">
                                    <template x-for="st in 5" :key="'rv-' + rev.id + '-' + st">
                                        <span x-text="st <= rev.rating ? '★' : '☆'"></span>
                                    </template>
                                </div>
                            </div>

                            <p class="text-xs sm:text-sm leading-relaxed text-slate-700 whitespace-pre-line" x-text="rev.comment"></p>

                            <!-- Respuesta oficial del estudio -->
                            <div x-show="rev.owner_reply" class="mt-2 rounded-xl border border-brand/25 bg-soft/45 px-3.5 py-2.5 text-xs space-y-0.5">
                                <p class="font-extrabold text-brand-ink" x-text="'Respuesta de ' + (config.name || 'el estudio')"></p>
                                <p class="text-slate-700 whitespace-pre-line" x-text="rev.owner_reply"></p>
                            </div>
                        </article>
                    </template>
                </div>

                <div x-show="!reviews.loading && !reviews.items.length" class="rounded-2xl bg-slate-50 p-8 text-center space-y-1">
                    <p class="text-sm font-bold text-slate-700">Aún no hay comentarios publicados</p>
                    <p class="text-xs text-slate-500">Sé el primero en compartir tu experiencia tras completar tu cita.</p>
                </div>
            </div>

            <!-- Pie fijo -->
            <div class="ms-modal-footer flex justify-end border-t border-slate-100 px-5 py-3.5">
                <button type="button" class="btn-light min-h-[44px]" @click="reviewsModal = false">Cerrar</button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MODAL: AGENDAR SESIONES DE MEMBRESÍA (1 O TODAS A LA VEZ) -->
    <div x-show="membershipBookModal && activeBookingMembership" x-cloak x-transition.opacity
         class="fixed inset-0 z-[60] flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm"
         @click.self="membershipBookModal = false">
        <div class="ms-modal-sheet bg-white shadow-2xl">
            <div class="ms-modal-header flex items-start justify-between gap-2 border-b border-slate-100 px-5 py-4">
                <div>
                    <span class="badge bg-violet-100 text-violet-800" x-text="(activeBookingMembership?.sessions_remaining || 0) + ' sesión(es) disponible(s)'"></span>
                    <h3 class="mt-1 text-lg font-extrabold text-slate-900" x-text="activeBookingMembership?.membership_name"></h3>
                    <p class="text-xs text-slate-500">Elige una o varias fechas dentro de tu vigencia (hasta <strong x-text="Fmt.dateShort((activeBookingMembership?.expires_at || '').slice(0, 10))"></strong>).</p>
                </div>
                <button type="button" @click="membershipBookModal = false" class="grid h-8 w-8 place-items-center rounded-xl text-slate-400 hover:bg-slate-100">✕</button>
            </div>
            <div class="ms-modal-body px-5 py-4 space-y-4">

            <!-- Fila horizontal de fechas -->
            <div>
                <label class="label">Fecha</label>
                <div class="no-scrollbar flex gap-2 overflow-x-auto pb-2">
                    <template x-for="day in days" :key="'mbd-' + day">
                        <button type="button" x-show="day <= (activeBookingMembership?.expires_at || '9999-12-31').slice(0, 10)"
                                @click="selectMembershipBookDate(day)"
                                class="flex w-16 shrink-0 flex-col items-center rounded-2xl border py-2.5 transition"
                                :class="mbDate === day ? 'border-brand bg-brand text-brand-contrast shadow-md' : 'border-slate-200 bg-white hover:border-brand/50'">
                            <span class="text-[11px] font-semibold uppercase opacity-85" x-text="day === today ? 'Hoy' : Fmt.weekdayShort(day)"></span>
                            <span class="text-xl font-extrabold leading-tight my-0.5" x-text="Number(day.slice(8))"></span>
                            <span class="text-[11px] opacity-85" x-text="Fmt.monthShort(day)"></span>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Horarios libres -->
            <div>
                <p class="text-xs font-bold text-slate-700 mb-2" x-text="mbDate ? Fmt.dateLong(mbDate) : ''"></p>
                <div x-show="mbSlotsLoading" class="grid grid-cols-3 sm:grid-cols-4 gap-2">
                    <template x-for="i in 8" :key="'mbsl-' + i"><div class="h-9 animate-pulse rounded-xl bg-slate-100"></div></template>
                </div>
                <div x-show="!mbSlotsLoading && mbSlots.length" class="grid grid-cols-3 sm:grid-cols-4 gap-2 max-h-44 overflow-y-auto">
                    <template x-for="slot in mbSlots" :key="'mbs-' + slot.start">
                        <button type="button" @click="toggleMembershipQueuedSlot(mbDate, slot.start)"
                                class="rounded-xl border py-2 text-xs font-semibold transition"
                                :class="isMembershipSlotQueued(mbDate, slot.start) ? 'border-violet-600 bg-violet-600 text-white shadow-sm' : 'border-slate-200 bg-white text-slate-700 hover:border-brand'"
                                x-text="slot.start"></button>
                    </template>
                </div>
                <p x-show="!mbSlotsLoading && !mbSlots.length" class="rounded-xl bg-slate-50 p-3 text-center text-xs text-slate-500">Sin horarios libres este día.</p>
            </div>

            <!-- Sesiones seleccionadas en cola -->
            <div x-show="mbQueue.length" class="rounded-2xl border border-violet-200 bg-violet-50/50 p-3 space-y-1.5">
                <p class="text-xs font-bold text-violet-900" x-text="'Sesiones seleccionadas (' + mbQueue.length + ' / ' + (activeBookingMembership?.sessions_remaining || 0) + ')'"></p>
                <template x-for="(item, idx) in mbQueue" :key="item.date + '_' + item.start_time">
                    <div class="flex items-center justify-between rounded-xl bg-white px-3 py-1.5 text-xs">
                        <span class="font-semibold text-slate-800" x-text="Fmt.dateShort(item.date) + ' · ' + item.start_time"></span>
                        <button type="button" @click="mbQueue.splice(idx, 1)" class="text-rose-600 font-bold hover:underline">Quitar</button>
                    </div>
                </template>
            </div>
            </div>

            <div class="ms-modal-footer flex justify-end gap-2 border-t border-slate-100 px-5 py-3.5">
                <button type="button" class="btn-light min-h-[44px] text-xs" @click="membershipBookModal = false">Cancelar</button>
                <button type="button" class="btn-primary min-h-[44px] text-xs" :disabled="mbBooking || !mbQueue.length" @click="confirmMembershipBooking()"
                        x-text="mbBooking ? 'Agendando…' : ('Confirmar ' + mbQueue.length + ' sesión(es) sin costo')"></button>
            </div>
        </div>
    </div>

    <!-- ============================================================ MÓVIL: Botón flotante de Chat sobre la barra de menú -->
    <button type="button"
            x-show="!footerInView && !loading && !fatalError && !bookingModal && !chatModal && !cartModal && !mobileMenuOpen && !authModal && !profileModal && !notifModal && !installGuideModal && !legalModal && !reviewsModal && !helpModal && !activePhoto"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="opacity-0 scale-75 translate-y-2"
            x-transition:enter-end="opacity-100 scale-100 translate-y-0"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="opacity-100 scale-100 translate-y-0"
            x-transition:leave-end="opacity-0 scale-75 translate-y-2"
            @click="openChat()"
            :style="(installBannerOpen && !isStandalone) ? 'bottom: calc(10.75rem + env(safe-area-inset-bottom, 0px));' : 'bottom: calc(5.75rem + env(safe-area-inset-bottom, 0px));'"
            class="fixed right-4 z-40 grid h-12 w-12 place-items-center rounded-full bg-[#1E1E1E] text-[#FAF8F5] shadow-2xl ring-2 ring-[#C5A880]/60 hover:bg-[#2A2A2D] active:scale-95 transition-all duration-300 md:hidden"
            title="Chat con el estudio" aria-label="Chat con el estudio">
        <svg class="h-5 w-5 text-[#C5A880]" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
        <span x-show="client && chatUnread > 0"
              class="absolute -right-1 -top-1 grid min-w-[18px] h-[18px] place-items-center rounded-full bg-rose-600 px-1 text-[10px] font-extrabold text-white shadow-sm ring-2 ring-[#1E1E1E]"
              x-text="chatUnread > 9 ? '9+' : chatUnread"></span>
    </button>

    <!-- ============================================================ MODAL: Chat directo con el estudio -->
    <div x-show="chatModal" x-transition.opacity
         class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-[#121214]/65 p-0 md:p-4 backdrop-blur-sm"
         @click.self="closeChat()" @keydown.escape.window="closeChat()">
        <div class="ms-chat-dialog bg-white shadow-2xl">
            <!-- Cabecera fija -->
            <div class="flex shrink-0 items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                <div class="flex min-w-0 items-center gap-3">
                    <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-10 w-10 shrink-0 rounded-2xl object-cover ring-1 ring-black/5">
                    <div x-show="!config.logo_url" class="grid h-10 w-10 shrink-0 place-items-center rounded-2xl bg-brand text-sm font-extrabold text-brand-contrast shadow-xs" x-text="Fmt.initials(config.name || 'MS')"></div>
                    <div class="min-w-0">
                        <h2 class="truncate text-base font-extrabold text-slate-900" x-text="config.name || 'Chat con el estudio'"></h2>
                        <p class="flex items-center gap-1.5 text-xs text-slate-500">
                            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                            <span>Chat directo con el estudio</span>
                        </p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-1.5">
                    <button type="button" x-show="client" @click="startStudioCall()"
                            :disabled="call.status !== 'idle'"
                            class="grid h-9 w-9 place-items-center rounded-xl bg-soft text-brand hover:bg-brand hover:text-brand-contrast disabled:opacity-40 transition"
                            title="Llamar al estudio en la app" aria-label="Llamar al estudio en la app">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 0 1 2-2h3.28a1 1 0 0 1 .948.684l1.498 4.493a1 1 0 0 1-.502 1.21l-2.257 1.13a11.042 11.042 0 0 0 5.516 5.516l1.13-2.257a1 1 0 0 1 1.21-.502l4.493 1.498a1 1 0 0 1 .684.949V19a2 2 0 0 1-2 2h-1C9.716 21 3 14.284 3 6V5Z"/></svg>
                    </button>
                    <button type="button" @click="closeChat()" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Cerrar chat">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <!-- Vista invitado: invita a iniciar sesión -->
            <div x-show="!client" class="overflow-y-auto p-6 text-center">
                <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-soft text-brand">
                    <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                </div>
                <h3 class="mt-4 text-lg font-extrabold text-slate-900">Conversa con <span x-text="config.name || 'el estudio'"></span></h3>
                <p class="mx-auto mt-1.5 max-w-sm text-xs sm:text-sm text-slate-500 leading-relaxed">
                    Inicia sesión o crea tu cuenta gratis para enviarnos mensajes directos sobre tus citas, servicios o pedidos y conservar tu conversación.
                </p>
                <div class="mt-5">
                    <button type="button" @click="openChatAfterAuth = true; closeChat(); openAuth('login')" class="btn-primary w-full py-3">
                        Iniciar sesión / Crear cuenta
                    </button>
                </div>
            </div>

            <!-- Vista cliente autenticado: hilo scrollable + barra fija -->
            <template x-if="client">
                <div class="flex min-h-0 flex-1 flex-col">
                    <div class="flex shrink-0 items-center justify-center gap-1.5 border-b border-slate-100 bg-soft/45 px-4 py-1.5 text-[11px] font-medium text-soft-contrast">
                        <svg class="h-3.5 w-3.5 shrink-0 text-brand" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                        <span>Mensajes temporales · Se eliminan automáticamente después de <strong x-text="chatRetentionDays || config.chat_retention_days || 7"></strong> días.</span>
                    </div>
                    <div x-ref="portalChatList" class="flex-1 overflow-y-auto bg-slate-50/70 px-4 py-4 space-y-2.5">
                        <div x-show="chatLoading && !chatMessages.length" class="space-y-3 py-4">
                            <div class="h-10 w-2/3 animate-pulse rounded-2xl bg-slate-200/70"></div>
                            <div class="ml-auto h-10 w-1/2 animate-pulse rounded-2xl bg-slate-200/70"></div>
                        </div>

                        <div x-show="!chatLoading && !chatMessages.length" class="flex h-full flex-col items-center justify-center px-6 text-center">
                            <div class="grid h-12 w-12 place-items-center rounded-2xl bg-soft text-brand">
                                <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                            </div>
                            <p class="mt-3 text-sm font-bold text-slate-900">¡Hola, <span x-text="client.name.split(' ')[0]"></span>!</p>
                            <p class="mt-1 max-w-xs text-xs text-slate-500">Escríbenos cualquier duda sobre citas, horarios o productos. Te responderemos aquí mismo.</p>
                        </div>

                        <template x-for="m in chatMessages" :key="m.id">
                            <div class="flex items-end gap-2" :class="m.sender_type === 'client' ? 'justify-end' : 'justify-start'">
                                <span x-show="m.sender_type !== 'client'" class="grid h-6 w-6 shrink-0 place-items-center overflow-hidden rounded-full bg-slate-200 text-[9px] font-extrabold text-slate-700 ring-1 ring-black/5">
                                    <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-full w-full object-cover">
                                    <span x-show="!config.logo_url" x-text="Fmt.initials(config.name || 'MS')"></span>
                                </span>
                                <div class="max-w-[78%] rounded-2xl px-3.5 py-2.5 text-sm shadow-xs"
                                     :class="m.sender_type === 'client' ? 'rounded-br-md bg-brand text-brand-contrast' : 'rounded-bl-md bg-white text-slate-800 ring-1 ring-slate-200'">
                                    <p class="whitespace-pre-wrap break-words leading-relaxed" x-text="m.message"></p>
                                    <p class="mt-1 text-right text-[10px]"
                                       :class="m.sender_type === 'client' ? 'opacity-75' : 'text-slate-400'"
                                       x-text="formatChatTime(m.created_at)"></p>
                                </div>
                                <span x-show="m.sender_type === 'client'" class="grid h-6 w-6 shrink-0 place-items-center overflow-hidden rounded-full bg-brand text-[9px] font-extrabold text-brand-contrast ring-1 ring-black/5">
                                    <img x-show="client?.avatar_url && !clientAvatarBroken" :src="client?.avatar_url" @error="clientAvatarBroken = true" alt="" class="h-full w-full object-cover">
                                    <span x-show="!client?.avatar_url || clientAvatarBroken" x-text="Fmt.initials(client?.name)"></span>
                                </span>
                            </div>
                        </template>
                    </div>

                    <form class="flex shrink-0 items-center gap-2 border-t border-slate-100 bg-white px-4 py-3"
                          style="padding-bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));"
                          @submit.prevent="sendChat()">
                        <input type="text" class="input flex-1 py-2.5" x-model="chatDraft" maxlength="1500"
                               @focus="setTimeout(() => scrollChatToBottom(), 180)"
                               placeholder="Escribe tu mensaje al estudio…" autocomplete="off" :disabled="chatSending">
                        <button type="submit" class="btn-primary h-10 shrink-0 px-4" :disabled="chatSending || !chatDraft.trim()" aria-label="Enviar mensaje">
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"/></svg>
                            <span class="hidden sm:inline" x-text="chatSending ? 'Enviando…' : 'Enviar'"></span>
                        </button>
                    </form>
                </div>
            </template>
        </div>
    </div>

    <!-- ============================================================ MÓVIL: Barra flotante inferior (se oculta al tocar el footer o al abrir un modal) -->
    <nav class="fixed inset-x-3 z-40 transition-all duration-300 ease-out md:hidden"
         :class="(footerInView || bookingModal || chatModal || cartModal || mobileMenuOpen || authModal || profileModal || notifModal || installGuideModal || legalModal || reviewsModal || helpModal || activePhoto) ? 'translate-y-28 opacity-0 pointer-events-none' : 'translate-y-0 opacity-100'"
         style="bottom: calc(0.75rem + env(safe-area-inset-bottom, 0px));" aria-label="Navegación móvil">
        <div class="mobile-dock mx-auto flex max-w-md items-center justify-around gap-0.5 rounded-3xl px-1.5 py-2">
            <!-- Inicio -->
            <button type="button" @click="scrollToSection('inicio')"
                    class="flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl py-1 transition"
                    :class="activeSection === 'inicio' ? 'text-brand font-bold' : 'text-slate-500 hover:text-slate-900'">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m3 12 2-2m0 0 7-7 7 7M5 10v10a1 1 0 0 0 1 1h3m10-11 2 2m-2-2v10a1 1 0 0 1-1 1h-3m-6 0a1 1 0 0 0 1-1v-4a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1v4a1 1 0 0 0 1 1m-6 0h6"/></svg>
                <span class="truncate text-[10px] leading-none">Inicio</span>
            </button>

            <!-- Servicios -->
            <button type="button" @click="scrollToSection('servicios')"
                    class="flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl py-1 transition"
                    :class="activeSection === 'servicios' ? 'text-brand font-bold' : 'text-slate-500 hover:text-slate-900'">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h10"/></svg>
                <span class="truncate text-[10px] leading-none">Servicios</span>
            </button>

            <!-- Productos (solo si está activo) -->
            <button type="button" x-show="showProducts" @click="scrollToSection('productos')"
                    class="flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl py-1 transition"
                    :class="activeSection === 'productos' ? 'text-brand font-bold' : 'text-slate-500 hover:text-slate-900'">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 11V7a4 4 0 0 0-8 0v4M5 9h14l1 12H4L5 9Z"/></svg>
                <span class="truncate text-[10px] leading-none">Productos</span>
            </button>

            <!-- Agendar cita (CENTRO · Protagonista elevado con +) -->
            <button type="button" @click="scrollToSection('agendar')"
                    class="group flex shrink-0 flex-col items-center justify-center px-1 -mt-5 focus:outline-none"
                    aria-label="Agendar cita">
                <span class="mobile-dock-fab grid h-11 w-11 place-items-center rounded-full bg-brand text-brand-contrast transition-transform duration-150 group-active:scale-95 group-hover:bg-brand-hover">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.6"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14"/></svg>
                </span>
                <span class="mt-1 text-[10px] font-extrabold leading-none text-brand">Agendar</span>
            </button>

            <!-- Mi Carrito (consistente en móvil, tablet y escritorio cuando Productos está activo) -->
            <button type="button" x-show="showProducts" @click="openCartShortcut()"
                    class="relative flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl py-1 transition"
                    :class="(cartModal || (profileModal && profileTab === 'cart')) ? 'text-brand font-bold' : 'text-slate-500 hover:text-slate-900'"
                    aria-label="Mi carrito">
                <span class="relative">
                    <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13 5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4Zm-8 2a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z"/></svg>
                    <span x-show="cartCount > 0"
                          class="absolute -right-2 -top-1.5 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-brand px-1 text-[9px] font-extrabold text-brand-contrast shadow-sm ring-1 ring-white"
                          x-text="cartCount > 99 ? '99+' : cartCount"></span>
                </span>
                <span class="truncate text-[10px] leading-none">Carrito</span>
            </button>

            <!-- Perfil del usuario (único punto de acceso a cuenta con menú vertical) -->
            <button type="button" @click="client ? openProfile('menu') : (mobileMenuOpen = true)"
                    class="relative flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 rounded-2xl py-1 transition"
                    :class="(mobileMenuOpen || profileModal) ? 'text-brand font-bold' : 'text-slate-500 hover:text-slate-900'"
                    aria-label="Abrir perfil">
                <span class="relative">
                    <span x-show="client" class="grid h-5 w-5 place-items-center overflow-hidden rounded-full bg-brand text-[9px] font-extrabold text-brand-contrast">
                        <img x-show="client?.avatar_url && !clientAvatarBroken" :src="client?.avatar_url" @error="clientAvatarBroken = true" alt="" class="h-full w-full object-cover">
                        <span x-show="!client?.avatar_url || clientAvatarBroken" x-text="client ? Fmt.initials(client.name) : ''"></span>
                    </span>
                    <svg x-show="!client" class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z"/></svg>
                    <span x-show="client && unreadNotifications > 0"
                          class="absolute -right-2 -top-1.5 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-extrabold text-white shadow-sm ring-1 ring-white"
                          x-text="unreadNotifications > 9 ? '9+' : unreadNotifications"></span>
                    <span x-show="appUpdateCount > 0 && (!client || unreadNotifications === 0)"
                          class="absolute -right-2 -top-1.5 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-emerald-600 px-1 text-[9px] font-extrabold text-white shadow-sm ring-1 ring-white"
                          x-text="appUpdateCount > 9 ? '9+' : appUpdateCount"></span>
                </span>
                <span class="truncate text-[10px] leading-none">Perfil</span>
            </button>
        </div>
    </nav>

    <!-- ============================================================ MÓVIL: Panel de Perfil (Bottom Sheet) -->
    <div x-show="mobileMenuOpen" x-transition.opacity
         class="fixed inset-0 z-50 flex items-end justify-center bg-[#121214]/65 backdrop-blur-sm md:hidden"
         @click.self="mobileMenuOpen = false" @keydown.escape.window="mobileMenuOpen = false">
        <div x-show="mobileMenuOpen"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="translate-y-full"
             x-transition:enter-end="translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="translate-y-0"
             x-transition:leave-end="translate-y-full"
             class="max-h-[86vh] w-full overflow-y-auto rounded-t-3xl bg-white p-5 pb-7 shadow-2xl"
             style="padding-bottom: calc(1.75rem + env(safe-area-inset-bottom, 0px));">
            <div class="mx-auto mb-4 h-1 w-10 rounded-full bg-slate-200"></div>

            <!-- Cabecera: Perfil del cliente + íconos rápidos (Editar · Notificaciones · Tema · Cerrar) -->
            <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-4">
                <template x-if="client">
                    <div class="flex min-w-0 flex-1 items-center gap-3">
                        <div class="grid h-11 w-11 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-sm font-extrabold text-brand-contrast ring-1 ring-black/5">
                            <img x-show="client.avatar_url && !clientAvatarBroken" :src="client.avatar_url" @error="clientAvatarBroken = true" alt="" class="h-full w-full object-cover">
                            <span x-show="!client.avatar_url || clientAvatarBroken" x-text="Fmt.initials(client.name)"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-base font-extrabold text-slate-900" x-text="client.name"></p>
                            <p class="truncate text-xs text-slate-500" x-text="client.email || Fmt.phone(client.phone)"></p>
                        </div>
                    </div>
                </template>
                <template x-if="!client">
                    <div class="min-w-0 flex-1">
                        <p class="text-base font-extrabold text-slate-900">Mi perfil</p>
                        <p class="text-xs text-slate-500">Inicia sesión para ver tus citas y compras.</p>
                    </div>
                </template>
                <div class="flex items-center gap-1.5 shrink-0">
                    <!-- Editar perfil (solo ícono) -->
                    <button type="button" x-show="client" @click="mobileMenuOpen = false; openProfile('profile')"
                            class="grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast transition"
                            title="Editar perfil" aria-label="Editar perfil">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487 19.5 7.125M18.622 3.31a1.875 1.875 0 1 1 2.652 2.652L7.5 19.736l-4.5 1.264 1.264-4.5L18.622 3.31Z"/></svg>
                    </button>
                    <!-- Notificaciones (solo ícono con contador) -->
                    <button type="button" x-show="client" @click="mobileMenuOpen = false; openNotifications()"
                            class="relative grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast transition"
                            title="Notificaciones" aria-label="Notificaciones">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0 1 18 14.158V11a6.002 6.002 0 0 0-4-5.659V5a2 2 0 1 0-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 1 1-6 0v-1m6 0H9"/></svg>
                        <span x-show="unreadNotifications > 0"
                              class="absolute -right-1 -top-1 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-rose-600 px-1 text-[9px] font-extrabold text-white shadow-sm"
                              x-text="unreadNotifications > 9 ? '9+' : unreadNotifications"></span>
                    </button>
                    <!-- Actualización disponible (en el perfil del cliente) -->
                    <button type="button" @click="applyAppUpdate()"
                            :disabled="applyingUpdate"
                            class="relative grid h-9 w-9 place-items-center rounded-xl transition"
                            :class="appUpdateCount > 0 ? 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-300 hover:bg-emerald-100' : 'bg-slate-100 text-slate-600 hover:bg-soft hover:text-soft-contrast'"
                            :title="appUpdateCount > 0 ? `Hay ${appUpdateCount} actualización(es) disponible(s). Toca para actualizar.` : 'Buscar actualizaciones de MiStudio'"
                            aria-label="Actualizar aplicación">
                        <svg class="h-4 w-4" :class="applyingUpdate && 'animate-spin'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99"/></svg>
                        <span x-show="appUpdateCount > 0"
                              class="absolute -right-1 -top-1 grid min-w-[16px] h-[16px] place-items-center rounded-full bg-emerald-600 px-1 text-[9px] font-extrabold text-white shadow-sm"
                              x-text="appUpdateCount > 9 ? '9+' : appUpdateCount"></span>
                    </button>
                    <!-- Tema claro / nocturno (solo ícono) -->
                <button type="button" @click="toggleTheme()"
                            class="grid h-9 w-9 place-items-center rounded-xl bg-slate-100 text-slate-700 hover:bg-soft hover:text-soft-contrast transition"
                            :title="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'"
                            :aria-label="darkMode ? 'Cambiar a modo claro' : 'Cambiar a modo nocturno'">
                        <svg x-show="!darkMode" class="h-4 w-4 text-slate-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
                        <svg x-show="darkMode" class="h-4 w-4 text-amber-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="4"/><path stroke-linecap="round" d="M12 2v2m0 16v2M4.93 4.93l1.41 1.41m11.32 11.32 1.41 1.41M2 12h2m16 0h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                    </button>
                    <!-- Cerrar -->
                    <button type="button" @click="mobileMenuOpen = false" class="grid h-9 w-9 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                    </button>
                </div>
            </div>

            <!-- Botón Iniciar sesión (si es invitado · único acceso a cuenta) -->
            <div x-show="!client" class="mt-4">
                <button type="button" @click="mobileMenuOpen = false; openAuth('login')" class="btn-primary w-full py-3">
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM12 14a7 7 0 0 0-7 7h14a7 7 0 0 0-7-7Z"/></svg>
                    <span>Iniciar sesión / Crear cuenta</span>
                </button>
            </div>
        </div>
    </div>

    <!-- ============================================================ Banner flotante: Instalar App (PWA · aparece al cargar y se cierra con X) -->
    <div x-show="installBannerOpen && !loading && !fatalError && !isStandalone && !bookingModal && !chatModal && !cartModal && !mobileMenuOpen && !authModal && !profileModal && !notifModal && !installGuideModal && !legalModal && !reviewsModal && !helpModal && !activePhoto && !firstLaunchPermsModal"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 translate-y-4"
         class="fixed inset-x-3 bottom-[5.75rem] md:bottom-5 z-40 mx-auto max-w-md pointer-events-none"
         style="margin-bottom: env(safe-area-inset-bottom, 0px);">
        <div class="pointer-events-auto flex items-center gap-3 rounded-[26px] bg-[#1E1E1E]/95 px-3.5 py-3 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/30 backdrop-blur-md">
            <div class="h-11 w-11 shrink-0 overflow-hidden rounded-2xl bg-[#121214] shadow-sm">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon.png" alt="MiStudio" class="h-full w-full object-cover">
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-extrabold leading-tight text-white">
                    Instala la App de MiStudio
                </p>
                <p class="mt-0.5 text-[11px] leading-snug text-[#D1D5DB]">
                    Acceso rápido desde tu pantalla de inicio.
                </p>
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

    <!-- ============================================================ Banner flotante: Permisos de Notificaciones y Llamadas (arriba, sin tapar el menú inferior) -->
    <div x-show="client && notifPermission === 'default' && !notifPromptDismissed && !firstLaunchPermsModal && (!installBannerOpen || isStandalone) && !loading && !fatalError && !bookingModal && !chatModal && !cartModal && !mobileMenuOpen && !authModal && !profileModal && !notifModal && !installGuideModal && !legalModal && !reviewsModal && !helpModal && !activePhoto"
         x-transition:enter="transition ease-out duration-300"
         x-transition:enter-start="opacity-0 -translate-y-4"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-4"
         class="fixed inset-x-3 z-40 mx-auto max-w-md pointer-events-none"
         style="top: calc(4.35rem + env(safe-area-inset-top, 0px));">
        <div class="pointer-events-auto flex items-center gap-3 rounded-[26px] bg-[#1E1E1E]/95 px-3.5 py-3 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/35 backdrop-blur-md">
            <div class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl bg-[#C5A880]/20 text-[#C5A880]">
                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
            </div>
            <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-extrabold leading-tight text-white">Activa notificaciones y llamadas</p>
                <p class="mt-0.5 text-[11px] leading-snug text-[#D1D5DB]">Recibe avisos de mensajes, citas y llamadas en tu dispositivo.</p>
            </div>
            <button type="button" @click="enableDeviceNotifications(true)"
                    class="shrink-0 min-h-[40px] rounded-full bg-brand px-4 py-2 text-xs font-extrabold text-brand-contrast shadow-sm hover:bg-brand-hover active:scale-95 transition">
                Activar
            </button>
            <button type="button" @click="dismissNotifPrompt()"
                    class="grid h-9 w-9 shrink-0 place-items-center rounded-full text-[#9CA3AF] hover:bg-white/10 hover:text-white transition"
                    aria-label="Cerrar aviso">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>

    <!-- ============================================================ Mini ventana flotante de llamada en la app -->
    <div x-show="call.status !== 'idle'" x-transition
         class="fixed inset-x-3 top-4 z-[70] sm:left-auto sm:right-5 sm:w-[340px]"
         style="top: calc(1rem + env(safe-area-inset-top, 0px));">
        <!-- Vista minimizada -->
        <button type="button" x-show="call.status === 'active' && call.minimized" @click="setCallMinimized(false)"
                class="ml-auto flex items-center gap-2.5 rounded-full bg-[#1E1E1E]/95 px-4 py-2.5 text-xs font-bold text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/50 backdrop-blur-md">
            <span class="h-2.5 w-2.5 animate-pulse rounded-full bg-emerald-400"></span>
            <span class="max-w-[150px] truncate" x-text="call.peerName || config.name"></span>
            <span class="font-mono text-[#C5A880]" x-text="callDurationText"></span>
        </button>

        <!-- Vista mini ventana completa -->
        <div x-show="!(call.status === 'active' && call.minimized)"
             class="overflow-hidden rounded-3xl bg-[#1E1E1E]/95 p-4 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/45 backdrop-blur-md">
            <div class="flex items-center gap-3">
                <div class="relative grid h-12 w-12 shrink-0 place-items-center overflow-hidden rounded-2xl bg-brand text-base font-extrabold text-brand-contrast shadow-md">
                    <img x-show="config.logo_url" :src="config.logo_url" alt="" class="h-full w-full object-cover">
                    <span x-show="!config.logo_url" x-text="Fmt.initials(call.peerName || config.name || 'MS')"></span>
                    <span x-show="call.status === 'incoming' || call.status === 'calling'"
                          class="absolute -inset-1 animate-ping rounded-2xl bg-[#C5A880]/30 pointer-events-none"></span>
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-extrabold text-white" x-text="call.peerName || config.name || 'Estudio'"></p>
                    <p class="mt-0.5 flex items-center gap-1.5 text-xs text-[#D1D5DB]">
                        <span class="h-2 w-2 rounded-full"
                              :class="call.status === 'active' ? 'bg-emerald-400' : 'bg-[#C5A880] animate-pulse'"></span>
                        <span x-show="call.status === 'incoming'">Llamada entrante del estudio…</span>
                        <span x-show="call.status === 'calling'">Llamando al estudio…</span>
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

    <!-- ============================================================ Modal de primer plano: Activa las notificaciones (Navegador nuevo y PWA) -->
    <div x-show="firstLaunchPermsModal" x-transition.opacity
         class="fixed inset-0 z-[75] flex items-center justify-center bg-slate-950/70 p-4 backdrop-blur-sm"
         role="dialog" aria-modal="true" aria-labelledby="portal-notif-prompt-title">
        <div class="w-full max-w-sm rounded-3xl bg-white p-6 shadow-2xl space-y-5 text-center ring-1 ring-black/5">
            <div class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-soft text-brand-ink shadow-sm ring-1 ring-brand/25">
                <svg class="h-7 w-7" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
            </div>
            <div>
                <h3 id="portal-notif-prompt-title" class="text-lg font-extrabold text-slate-900">Activa las notificaciones</h3>
                <p class="mt-1.5 text-sm leading-relaxed text-slate-500">Recibe recordatorios de tus citas y avisos de tus pedidos al instante</p>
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

    <!-- ============================================================ Pantalla de carga al cambiar entre estudios dentro de la app -->
    <div x-show="switchingStudio" x-cloak
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition ease-in duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-[95] flex flex-col items-center justify-center bg-[#121214]/95 px-6 text-center backdrop-blur-xl">
        <div class="relative h-28 w-28 overflow-hidden rounded-[28px] bg-[#1C1C20] shadow-2xl ring-1 ring-[#C5A880]/40">
            <!-- Silueta base apagada -->
            <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio"
                 class="h-full w-full object-cover opacity-20 grayscale">
            <!-- Logo MiStudio rellenándose de abajo hacia arriba -->
            <div class="absolute inset-0 overflow-hidden transition-[clip-path] duration-300 ease-out"
                 :style="'clip-path: inset(' + Math.max(0, 100 - switchProgress) + '% 0 0 0)'">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio"
                     class="h-full w-full object-cover">
                <div class="mistudio-logo-shimmer pointer-events-none absolute inset-y-0 w-1/2 bg-gradient-to-r from-transparent via-white/30 to-transparent"></div>
            </div>
        </div>

        <p class="mt-6 text-base font-extrabold tracking-tight text-[#FAF8F5]">Cargando estudio…</p>
        <p class="mt-1.5 inline-flex items-center gap-1.5 rounded-full border border-[#C5A880]/30 bg-[#C5A880]/10 px-3.5 py-1 text-xs font-semibold text-[#E8D5B7]"
           x-text="switchingStudioName"></p>

        <div class="mt-5 h-1.5 w-44 overflow-hidden rounded-full bg-white/10">
            <div class="h-full rounded-full bg-[#C5A880] transition-all duration-300 ease-out"
                 :style="'width: ' + switchProgress + '%'"></div>
        </div>
    </div>

    <!-- Toast (parte superior para nunca tapar el menú ni botones inferiores) -->
    <div x-show="toast"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-3"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-3"
         class="pointer-events-none fixed inset-x-4 z-[80] flex justify-center md:left-auto md:right-5 md:justify-end"
         style="top: calc(0.75rem + env(safe-area-inset-top, 0px));">
        <div class="pointer-events-auto flex max-w-md items-center gap-2.5 rounded-2xl bg-[#1E1E1E]/95 pl-4 pr-2 py-2 text-sm font-medium text-white shadow-2xl ring-1 ring-white/10 backdrop-blur-md">
            <span class="flex-1 leading-snug" x-text="toast"></span>
            <button type="button" @click="toast = null; clearTimeout(_toastTimer)"
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-white/75 hover:bg-white/15 hover:text-white transition"
                    aria-label="Cerrar notificación">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>
</div>

<!-- Hoja editorial oculta en pantalla, visible exclusivamente al pulsar "Descargar guía en PDF" -->
<div id="portal-help-print-sheet" aria-hidden="true">
    <div style="background:#161616; color:#F6F5F2; border-radius:16px; padding:20px 24px; margin-bottom:18px; border:1px solid #C8AA7E;">
        <div style="display:flex; justify-content:space-between; align-items:center; border-bottom:1px solid rgba(255,255,255,0.14); padding-bottom:12px; margin-bottom:12px;">
            <div>
                <div style="font-size:18pt; font-weight:800; letter-spacing:-0.02em;">Mi<span style="color:#C8AA7E;">Studio</span></div>
                <div style="font-size:8pt; text-transform:uppercase; letter-spacing:0.18em; color:#C8AA7E; font-weight:700;">Guía Rápida para Clientes</div>
            </div>
            <div style="text-align:right; font-size:9pt; color:#D1D5DB;">
                <strong style="color:#FFFFFF;"><?= $e($tenant['name']) ?></strong><br>
                Manual de uso del portal
            </div>
        </div>
        <p style="margin:0; font-size:9.5pt; color:#E5E7EB;">
            Aprende en minutos a iniciar sesión, instalar la App en tu celular, agendar citas o retoques, acumular sellos en Tarjetas de Lealtad, usar Membresías, comprar productos y comunicarte con el estudio.
        </p>
    </div>

    <div class="help-print-card" style="border:1px solid #E2DDD4; border-radius:12px; padding:14px 16px; margin-bottom:12px; background:#FFFFFF;">
        <h2 style="margin:0 0 6px 0; font-size:11pt; font-weight:800; color:#161616;"><span style="color:#8C6F47;">01.</span> Acceso y Perfil</h2>
        <p style="margin:0; font-size:9.5pt; color:#374151;">
            Inicia sesión en 1 clic con <strong>Continuar con Google</strong> o crea tu cuenta con correo, WhatsApp y contraseña. En <strong>Mi perfil → Editar</strong> puedes subir o cambiar tu <strong>foto de perfil</strong> (JPG, PNG o WebP). Si visitas más de un negocio en MiStudio, cambia entre ellos desde <strong>Mis estudios</strong> manteniendo la misma cuenta.
        </p>
    </div>

    <div class="help-print-card" style="border:1px solid #E2DDD4; border-radius:12px; padding:14px 16px; margin-bottom:12px; background:#FFFFFF;">
        <h2 style="margin:0 0 6px 0; font-size:11pt; font-weight:800; color:#161616;"><span style="color:#8C6F47;">02.</span> Instalar la App del estudio en tu celular</h2>
        <ul style="margin:0; padding-left:18px; font-size:9.5pt; color:#374151;">
            <li style="margin-bottom:4px;"><strong>Android (Chrome):</strong> Toca <strong>Instalar App</strong> en el aviso inferior o dentro de tu Perfil (también desde el menú <em>⋮ → Instalar aplicación</em>).</li>
            <li style="margin-bottom:4px;"><strong>iPhone / iPad (Safari):</strong> Abre el enlace en Safari y toca <strong>Compartir ↑ → Agregar a pantalla de inicio</strong>.</li>
            <li>La app abrirá en pantalla completa sin barra de navegador. Acepta permisos de <strong>Notificaciones</strong> y <strong>Micrófono</strong> para recibir recordatorios y llamadas.</li>
        </ul>
    </div>

    <div class="help-print-card" style="border:1px solid #E2DDD4; border-radius:12px; padding:14px 16px; margin-bottom:12px; background:#FFFFFF;">
        <h2 style="margin:0 0 6px 0; font-size:11pt; font-weight:800; color:#161616;"><span style="color:#8C6F47;">03.</span> Agendar, Reagendar y Retoques</h2>
        <p style="margin:0 0 6px 0; font-size:9.5pt; color:#374151;">
            Toca <strong>Agendar cita</strong> y completa los 4 pasos: <strong>Servicio</strong>, <strong>Especialista</strong>, <strong>Fecha y Hora</strong> (horarios cada 15 min) y <strong>Confirmar</strong>. Selecciona el método habilitado por el negocio: <strong>Tarjeta en línea (Mercado Pago)</strong>, <strong>Efectivo en sucursal</strong> o <strong>Transferencia bancaria</strong>.
        </p>
        <p style="margin:0; font-size:9.5pt; color:#374151;">
            Desde <strong>Mi perfil → Citas</strong> puedes <strong>Reagendar</strong> sin perder tu anticipo o cancelar (los anticipos y pagos de servicios no son reembolsables). Si ya tuviste un servicio previo y el estudio ofrece retoques, verás la pestaña <strong>Retoque</strong> con su precio preferencial.
        </p>
    </div>

    <div class="help-print-card" style="border:1px solid #E2DDD4; border-radius:12px; padding:14px 16px; margin-bottom:12px; background:#FFFFFF;">
        <h2 style="margin:0 0 6px 0; font-size:11pt; font-weight:800; color:#161616;"><span style="color:#8C6F47;">04.</span> Tarjetas de Lealtad y Membresías</h2>
        <ul style="margin:0; padding-left:18px; font-size:9.5pt; color:#374151;">
            <li style="margin-bottom:4px;"><strong>Tarjetas de Lealtad (en Promociones):</strong> Suma sellos automáticamente al completar tu cita o mostrando tu <strong>código QR</strong> en sucursal. Al completarla, el mismo QR pasa a <em>Listo para canjear</em> <strong>sin fecha de caducidad</strong>.</li>
            <li><strong>Membresías prepagadas:</strong> Compra paquetes de varias sesiones y agenda una o varias fechas dentro de la vigencia a costo <strong>$0</strong> (sin volver a pagar).</li>
        </ul>
    </div>

    <div class="help-print-card" style="border:1px solid #E2DDD4; border-radius:12px; padding:14px 16px; margin-bottom:14px; background:#FFFFFF;">
        <h2 style="margin:0 0 6px 0; font-size:11pt; font-weight:800; color:#161616;"><span style="color:#8C6F47;">05.</span> Tienda, Chat, Llamadas y Comentarios</h2>
        <ul style="margin:0; padding-left:18px; font-size:9.5pt; color:#374151;">
            <li style="margin-bottom:4px;"><strong>Productos y Carrito:</strong> Consulta tu Carrito dentro de <strong>Mi perfil</strong>. Elige recoger en sucursal o entrega a domicilio; si cancelas un pedido pendiente pagado en línea, el reembolso es automático.</li>
            <li style="margin-bottom:4px;"><strong>Chat y Llamadas:</strong> Escribe al estudio o inicia una llamada de voz con modo <strong>Altavoz</strong> directamente en la app.</li>
            <li><strong>Comentarios con estrellas:</strong> Al completar una cita, toca <strong>Comentarios</strong> en el pie del portal para dejar tu calificación de 1 a 5 estrellas.</li>
        </ul>
    </div>

    <div style="border-top:1px solid #DECBB0; padding-top:10px; font-size:8.5pt; color:#6B7280; display:flex; justify-content:space-between;">
        <span>© <?= date('Y') ?> <strong>MiStudio</strong> · Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio)</span>
        <span>contacto@mistudio.style</span>
    </div>
</div>

<script src="<?= $e($basePath) ?>/assets/js/portal.js?v=<?= $assetVer ?? '43' ?>"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
</body>
</html>
