<?php

/**
 * Dossier Comercial Digital Interactivo de MiStudio (GET /dossier).
 * Diseño editorial con exportación limpia a PDF (@media print).
 *
 * @var string   $basePath
 * @var bool     $fromAdmin
 * @var string   $backUrl
 * @var string   $backLabel
 * @var string   $joinUrl
 * @var callable $e
 */

?>
<!doctype html>
<html lang="es" class="scroll-smooth">
<head>
    <?php include __DIR__ . '/../layouts/head.php'; ?>
    <style>
        .doc-page {
            background-color: #F6F5F2;
            color: #161616;
        }
        html.dark .doc-page {
            background-color: #121214;
            color: #F6F5F2;
        }
        .doc-surface {
            background-color: #FFFFFF;
            border: 1px solid rgba(22, 22, 22, 0.08);
        }
        html.dark .doc-surface {
            background-color: #1B1B1F;
            border-color: rgba(255, 255, 255, 0.09);
        }
        .doc-muted-box {
            background-color: #F6F5F2;
            border: 1px solid rgba(200, 170, 126, 0.35);
        }
        html.dark .doc-muted-box {
            background-color: rgba(200, 170, 126, 0.08);
            border-color: rgba(200, 170, 126, 0.25);
        }
        .doc-gold-text { color: #8C6F47; }
        html.dark .doc-gold-text { color: #C8AA7E; }

        @media print {
            @page {
                size: A4 portrait;
                margin: 12mm 12mm 14mm 12mm;
            }
            html, body, html.dark, html.dark body, .doc-page, html.dark .doc-page {
                background: #FFFFFF !important;
                color: #161616 !important;
                font-size: 9.8pt !important;
                line-height: 1.45 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            .no-print { display: none !important; }
            .doc-surface, html.dark .doc-surface {
                background: #FFFFFF !important;
                border: 1px solid #E2DDD4 !important;
                box-shadow: none !important;
                color: #161616 !important;
            }
            .doc-muted-box, html.dark .doc-muted-box {
                background: #FAF8F5 !important;
                border: 1px solid #DECBB0 !important;
                color: #161616 !important;
            }
            .doc-hero-dark {
                background: #161616 !important;
                color: #F6F5F2 !important;
                box-shadow: none !important;
            }
            .doc-gold-text, html.dark .doc-gold-text { color: #8C6F47 !important; }
            .doc-avoid-break {
                break-inside: avoid !important;
                page-break-inside: avoid !important;
            }
            .doc-page-break {
                break-before: page !important;
                page-break-before: always !important;
            }
            main {
                max-width: 100% !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            a[href^="http"]::after { content: none !important; }
        }
    </style>
</head>
<body class="doc-page min-h-screen antialiased flex flex-col">

<!-- Barra superior fija (oculta al imprimir) -->
<header class="no-print glass-header sticky top-0 z-30 border-b">
    <div class="mx-auto flex max-w-5xl items-center justify-between gap-2 px-4 py-3 sm:px-6">
        <div class="flex min-w-0 items-center gap-2 sm:gap-3">
            <a href="<?= $e($backUrl) ?>"
               class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-xl border border-slate-200 bg-white/90 px-3 text-xs font-bold text-slate-700 hover:bg-soft hover:text-slate-900 transition">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 19-7-7 7-7"/></svg>
                <span class="hidden sm:inline"><?= $e($backLabel) ?></span>
                <span class="sm:hidden">Volver</span>
            </a>
            <div class="hidden md:flex items-center gap-2 border-l border-slate-200/80 pl-3">
                <?php
                $logoVariant = 'auto';
                $logoSize = 'sm';
                $logoIcon = true;
                include __DIR__ . '/../components/mistudio_logo.php';
                ?>
                <span class="rounded-full bg-[#C8AA7E]/15 px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider doc-gold-text">
                    Dossier Digital
                </span>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <button type="button" id="docThemeBtn" onclick="toggleDocTheme()"
                    class="grid h-9 w-9 place-items-center rounded-xl border border-slate-200 bg-white/90 text-slate-700 hover:bg-soft transition"
                    title="Cambiar tema claro / nocturno" aria-label="Cambiar tema">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#C8AA7E] px-3.5 sm:px-4 text-xs font-extrabold text-[#161616] shadow-sm hover:bg-[#B8986B] active:scale-[0.98] transition">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                <span>Descargar Dossier en PDF</span>
            </button>
        </div>
    </div>
</header>

<main class="mx-auto w-full max-w-5xl flex-1 px-4 py-6 sm:px-6 sm:py-10 space-y-6 sm:space-y-8">

    <!-- ================================================================ PORTADA EJECUTIVA -->
    <section class="doc-hero-dark doc-avoid-break relative overflow-hidden rounded-3xl bg-[#161616] p-6 sm:p-10 text-[#F6F5F2] shadow-xl ring-1 ring-[#C8AA7E]/30">
        <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-[#C8AA7E]/15 blur-3xl"></div>
        <div class="relative flex flex-col gap-6">
            <div class="flex flex-wrap items-center justify-between gap-4 border-b border-white/10 pb-5">
                <div class="flex items-center gap-3">
                    <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio" class="h-11 w-11 rounded-2xl shadow-md ring-1 ring-[#C8AA7E]/40">
                    <div>
                        <p class="font-['Plus_Jakarta_Sans'] text-xl font-extrabold tracking-tight text-white">Mi<span class="text-[#C8AA7E]">Studio</span></p>
                        <p class="text-[11px] font-semibold uppercase tracking-[0.2em] text-[#C8AA7E]">Belleza · Estética · Arte Corporal</p>
                    </div>
                </div>
                <div class="text-left sm:text-right">
                    <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] text-[#C8AA7E]">Dossier Digital de Plataforma</p>
                    <p class="text-xs text-[#9CA3AF]">Infraestructura todo en uno · Edición <?= date('Y') ?></p>
                </div>
            </div>

            <div class="max-w-3xl space-y-3">
                <h1 class="font-['Plus_Jakarta_Sans'] text-2xl sm:text-4xl font-extrabold leading-tight tracking-tight text-white">
                    Tu estudio en el celular de tus clientes, <span class="text-[#C8AA7E]">sin intermediarios</span>
                </h1>
                <p class="text-sm sm:text-base leading-relaxed text-[#D1D5DB]">
                    MiStudio entrega a cada negocio su propio subdominio personalizado (<strong class="text-white">tunegocio.mistudio.style</strong>),
                    una <strong class="text-white">App instalable (PWA)</strong> y un <strong class="text-white">Panel Administrativo completo</strong> para automatizar citas 24/7,
                    cobrar con Mercado Pago o métodos presenciales, fidelizar con tarjetas QR y membresías, vender productos y atender clientes en tiempo real.
                </p>
            </div>

            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4 pt-1">
                <div class="rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Presencia Propia</p>
                    <p class="mt-0.5 text-xs sm:text-sm font-extrabold text-white">Subdominio + PWA</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Cobros Directos</p>
                    <p class="mt-0.5 text-xs sm:text-sm font-extrabold text-white">MP + Efectivo / SPEI</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Recurrencia</p>
                    <p class="mt-0.5 text-xs sm:text-sm font-extrabold text-white">Lealtad QR y Planes</p>
                </div>
                <div class="rounded-2xl border border-white/10 bg-white/[0.04] px-3.5 py-3">
                    <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Tiempo Real</p>
                    <p class="mt-0.5 text-xs sm:text-sm font-extrabold text-white">Chat, Voz y Push</p>
                </div>
            </div>

            <div class="no-print flex flex-wrap items-center gap-2.5 pt-1">
                <a href="<?= $e($joinUrl) ?>"
                   class="inline-flex items-center gap-2 rounded-2xl bg-[#C8AA7E] px-5 py-3 text-xs sm:text-sm font-extrabold text-[#161616] shadow-md hover:bg-[#D5BC96] transition">
                    <span>Comenzar prueba gratuita</span>
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                </a>
                <button type="button" onclick="window.print()"
                        class="inline-flex items-center gap-2 rounded-2xl border border-white/20 bg-white/5 px-4 py-3 text-xs sm:text-sm font-bold text-white hover:bg-white/10 transition">
                    <span>Descargar Dossier en PDF</span>
                </button>
            </div>
        </div>
    </section>

    <!-- ================================================================ ALCANCE DEL ECOSISTEMA -->
    <section class="doc-muted-box doc-avoid-break rounded-3xl p-5 sm:p-6">
        <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Alcance del ecosistema</p>
        <p class="mt-1.5 text-sm leading-relaxed text-slate-700">
            Diseñado específicamente para <strong>estéticas, barberías, estudios de pestañas, uñas y cejas, spas, clínicas estéticas y estudios de arte corporal (tatuajes, piercing y micropigmentación)</strong> que operan por citas y buscan proyectar una imagen de lujo sin depender de agendas físicas ni saturar su WhatsApp personal.
        </p>
    </section>

    <!-- ================================================================ 01 · PORTAL CLIENTE Y APP PROPIA -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200/70 pb-3.5">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">01 · Portal Cliente y Acceso Rápido</p>
                <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Tu propia aplicación en la pantalla de inicio del cliente</h2>
            </div>
            <span class="rounded-full bg-[#C8AA7E]/15 px-3 py-1 text-[11px] font-bold doc-gold-text">Android · iPhone · Tablet · PC</span>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Subdominio y PWA Standalone</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Cada negocio recibe su dirección exclusiva (<strong>tunegocio.mistudio.style</strong>). Clientes y equipo instalan la app directo desde Chrome o Safari en segundos, con ícono y nombre del estudio, en pantalla completa sin barra de navegador y sin tiendas externas.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Acceso en 1 clic con Google</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Registro e inicio de sesión inmediato con <strong>«Continuar con Google»</strong> o correo y contraseña tradicional. El cliente puede subir o cambiar su <strong>foto de perfil</strong> (visible en chat, agenda y directorio) o navegar como invitado.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Cuenta Única y «Mis estudios»</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Quienes visitan distintos negocios afiliados a MiStudio usan una sola cuenta y cambian entre sus estudios favoritos desde <strong>Mis estudios</strong> en su perfil, conservando su historial de citas, compras y direcciones guardadas.
                </p>
            </article>
        </div>
    </section>

    <!-- ================================================================ 02 · FIDELIZACIÓN Y RECURRENCIA -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200/70 pb-3.5">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">02 · Fidelización y Recurrencia (Módulo Promociones)</p>
                <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Convierte visitas ocasionales en clientes frecuentes</h2>
            </div>
            <span class="rounded-full bg-emerald-50 px-3 py-1 text-[11px] font-bold text-emerald-700">Lealtad QR · Membresías · Anuncios</span>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Tarjetas de Lealtad con QR</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Crea múltiples tarjetas (ej. <em>«5 servicios y el 6to gratis»</em>) con sellos personalizables (palomita verde, ícono o logo propio). Validación <strong>automática</strong> al completar citas o <strong>manual</strong> escaneando el QR en sucursal con bloqueo anti-duplicados (120 s) y <strong>QR de canje sin caducidad</strong>.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Membresías Prepagadas</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Ofrece paquetes de varias sesiones con precio y vigencia configurables (ej. 4 citas en 30, 60 o 90 días). El cliente paga por adelantado y agenda una o todas sus sesiones dentro del plazo a costo <strong>$0</strong>, con insignia <em>Membresía activa</em> en tu panel.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Anuncios Promocionales</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Publica banners de imagen, videos cortos (hasta 25 MB) o enlaces de YouTube, Instagram, TikTok y Facebook directamente en el portal público para impulsar campañas de temporada o lanzamientos.
                </p>
            </article>
        </div>
    </section>

    <!-- ================================================================ 03 · COBROS FLEXIBLES Y AGENDA INTELIGENTE -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200/70 pb-3.5">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">03 · Cobros Flexibles y Agenda Inteligente</p>
                <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Cero empalmes, menos inasistencias y cobros a tu medida</h2>
            </div>
            <span class="rounded-full bg-[#C8AA7E]/15 px-3 py-1 text-[11px] font-bold doc-gold-text">Mercado Pago + Efectivo + Transferencia</span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-2">
                <h3 class="text-sm font-extrabold text-slate-900">Mercado Pago OAuth + Métodos Presenciales</h3>
                <ul class="space-y-1.5 text-xs leading-relaxed text-slate-600">
                    <li>• <strong>Cobro directo a tu cuenta:</strong> vinculación oficial OAuth con Mercado Pago; los fondos llegan directo a tu saldo.</li>
                    <li>• <strong>Anticipos configurables:</strong> exige <strong>25 %, 50 % o 100 %</strong> en línea con confirmación instantánea al aprobarse el pago y política clara de no reembolso en servicios.</li>
                    <li>• <strong>Efectivo y Transferencia:</strong> activa o desactiva pago en efectivo en sucursal y transferencia bancaria (mostrando tu Banco, CLABE y Titular) según la política de tu estudio.</li>
                </ul>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-2">
                <h3 class="text-sm font-extrabold text-slate-900">Agenda cada 15 min, Retoques e Historias</h3>
                <ul class="space-y-1.5 text-xs leading-relaxed text-slate-600">
                    <li>• <strong>Disponibilidad exacta:</strong> cálculo automático en bloques de <strong>15 minutos</strong> considerando duración del servicio + tiempo interno de limpieza (<em>buffer</em>) y descansos por especialista.</li>
                    <li>• <strong>Retoques (Touch-up):</strong> tarifa preferencial de retoque por servicio, habilitada solo a clientes con cita previa y con plazo límite automático de pago.</li>
                    <li>• <strong>Cierre temporal y Calendario 9:16:</strong> pausa la atención por horas o días con aviso de reapertura y exporta imágenes <strong>1080×1920 px</strong> con tu disponibilidad mensual listas para historias de Instagram y WhatsApp.</li>
                </ul>
            </article>
        </div>
    </section>

    <!-- ================================================================ 04 · COMUNICACIÓN Y REPUTACIÓN -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200/70 pb-3.5">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">04 · Comunicación en Tiempo Real y Reputación</p>
                <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Atención inmediata sin exponer teléfonos personales</h2>
            </div>
            <span class="rounded-full bg-sky-50 px-3 py-1 text-[11px] font-bold text-sky-700">Chat · Voz · Push · Estrellas</span>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Bandeja de Mensajes y Llamadas con Altavoz</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Centraliza todos los chats en el módulo <strong>Mensajes</strong> (buscador, filtros <em>Todos / Sin leer</em>, acceso directo al historial tocando el nombre del cliente y retención automática de 3 a 30 días). Incluye <strong>llamadas de voz dentro de la app</strong> con controles de <strong>Silenciar</strong> y <strong>Altavoz</strong>.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Web Push en Segundo Plano y Recordatorios</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Las alertas de mensajes, nuevas citas y llamadas entrantes llegan al teléfono <strong>incluso con la app cerrada</strong> (botones nativos <em>Contestar / Rechazar</em>). Además, el dueño y especialista reciben recordatorios automáticos <strong>1 hora y 15 minutos antes</strong> de cada cita, y el cliente <strong>2 horas y 15 minutos antes</strong>.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5 sm:col-span-2">
                <h3 class="text-sm font-extrabold text-slate-900">Comentarios y Calificación con Estrellas Verificadas</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Accesible desde el pie del portal con promedio visible (ej. <strong>★ 4.9</strong>). Regla anti-spam: únicamente clientes con sesión iniciada y al menos una cita <em>Completada</em> pueden calificar de 1 a 5 estrellas. Desde el panel puedes responder públicamente cada reseña y controlar su visibilidad.
                </p>
            </article>
        </div>
    </section>

    <!-- ================================================================ 05 · CONTROL OPERATIVO, TIENDA Y SEGURIDAD -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div class="flex flex-wrap items-baseline justify-between gap-2 border-b border-slate-200/70 pb-3.5">
            <div>
                <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">05 · Control Operativo, Tienda y Seguridad</p>
                <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Administración ordenada para el dueño y todo su equipo</h2>
            </div>
            <span class="rounded-full bg-violet-50 px-3 py-1 text-[11px] font-bold text-violet-700">Expediente · Tienda · Staff</span>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Expediente Integral (5 Pestañas)</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Cada cliente cuenta con historial centralizado: <strong>Datos y notas técnicas privadas</strong> (fórmulas, alergias), <strong>Citas</strong>, <strong>Tarjetas de lealtad</strong>, <strong>Membresías</strong> y <strong>Compras</strong>, todo en modo solo lectura con botón único <strong>Editar</strong> para prevenir cambios accidentales.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Tienda en Línea, Pedidos y Galería</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Vende productos de cuidado personal con control de existencias, pago en línea, modalidad <strong>Recoger en sucursal</strong> o <strong>Envío a domicilio</strong> (con direcciones guardadas) y reembolso automático al cancelar pedidos pendientes. Complementa con tu <strong>Galería de trabajos</strong>.
                </p>
            </article>
            <article class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">Cuentas Staff y 10 Permisos</h3>
                <p class="text-xs leading-relaxed text-slate-600">
                    Asigna cuentas independientes a recepción o especialistas mediante <em>ID · Access &amp; Identity</em>, eligiendo exactamente cuáles de los <strong>10 módulos</strong> puede usar cada persona. Configuración, Mercado Pago y permisos son exclusivos del dueño.
                </p>
            </article>
        </div>
    </section>

    <!-- ================================================================ 06 · PUESTA EN MARCHA + CIERRE COMERCIAL -->
    <section class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-7 shadow-xs space-y-5">
        <div>
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">06 · Implementación en Tres Pasos</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl sm:text-2xl font-extrabold text-slate-900">Tu estudio operando en minutos</h2>
        </div>

        <div class="grid gap-3.5 sm:grid-cols-3">
            <div class="doc-muted-box rounded-2xl p-4">
                <span class="inline-grid h-7 w-7 place-items-center rounded-xl bg-[#161616] text-xs font-extrabold text-[#C8AA7E]">1</span>
                <h3 class="mt-2.5 text-sm font-extrabold text-slate-900">Personaliza tu estudio</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">Define tu subdominio (<strong>tunegocio.mistudio.style</strong>), sube tu logo, horarios, servicios y especialistas.</p>
            </div>
            <div class="doc-muted-box rounded-2xl p-4">
                <span class="inline-grid h-7 w-7 place-items-center rounded-xl bg-[#161616] text-xs font-extrabold text-[#C8AA7E]">2</span>
                <h3 class="mt-2.5 text-sm font-extrabold text-slate-900">Configura tus cobros</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">Conecta tu cuenta de <strong>Mercado Pago</strong> en 1 clic y activa anticipos, efectivo o transferencia bancaria.</p>
            </div>
            <div class="doc-muted-box rounded-2xl p-4">
                <span class="inline-grid h-7 w-7 place-items-center rounded-xl bg-[#161616] text-xs font-extrabold text-[#C8AA7E]">3</span>
                <h3 class="mt-2.5 text-sm font-extrabold text-slate-900">Comparte tu enlace y QR</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">Publica tu enlace en Instagram y WhatsApp para que tus clientes instalen tu app y agenden 24/7.</p>
            </div>
        </div>
    </section>

    <!-- ================================================================ TARJETA OFICIAL DE CIERRE -->
    <footer class="doc-hero-dark doc-avoid-break rounded-3xl bg-[#161616] p-6 sm:p-8 text-[#F6F5F2] ring-1 ring-[#C8AA7E]/30">
        <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between border-b border-white/10 pb-5">
            <div class="flex items-center gap-3">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio" class="h-10 w-10 rounded-xl">
                <div>
                    <p class="font-['Plus_Jakarta_Sans'] text-lg font-extrabold text-white">Mi<span class="text-[#C8AA7E]">Studio</span></p>
                    <p class="text-xs text-[#9CA3AF]">Digitaliza la operación completa de tu estudio de belleza, estética o arte corporal.</p>
                </div>
            </div>
            <a href="https://nagualstudio.tech/" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-2.5 self-start sm:self-auto opacity-90 hover:opacity-100 transition">
                <span class="text-[10px] font-bold uppercase tracking-widest text-[#9CA3AF]">Desarrollado por</span>
                <img src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png" alt="Nagual Tech Studio" class="h-4 w-auto object-contain">
            </a>
        </div>

        <div class="mt-5 grid gap-3 sm:grid-cols-3 text-xs">
            <div class="rounded-2xl bg-white/[0.04] px-4 py-3 border border-white/10">
                <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Plataforma Web</p>
                <p class="mt-0.5 font-semibold text-white">https://mistudio.style</p>
            </div>
            <div class="rounded-2xl bg-white/[0.04] px-4 py-3 border border-white/10">
                <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Contacto y Soporte</p>
                <p class="mt-0.5 font-semibold text-white">contacto@mistudio.style</p>
            </div>
            <div class="rounded-2xl bg-white/[0.04] px-4 py-3 border border-white/10">
                <p class="text-[10px] font-bold uppercase tracking-wider text-[#C8AA7E]">Instagram Oficial</p>
                <p class="mt-0.5 font-semibold text-white">@mistudio.style</p>
            </div>
        </div>

        <p class="mt-5 text-[11px] leading-relaxed text-[#9CA3AF] text-center sm:text-left">
            © <?= date('Y') ?> <strong class="text-white">MiStudio</strong> · Operado tecnológicamente por
            <strong class="text-white">Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio)</strong>.
        </p>
    </footer>
</main>

<script>
function toggleDocTheme() {
    if (window.Theme && typeof window.Theme.toggle === 'function') {
        window.Theme.toggle();
    } else {
        document.documentElement.classList.toggle('dark');
    }
}
</script>
</body>
</html>
