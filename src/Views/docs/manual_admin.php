<?php

/**
 * Manual de Uso Operativo de MiStudio · Panel Admin y Equipo (GET /manual/admin).
 * Guía paso a paso navegable con exportación limpia a PDF (@media print).
 *
 * @var string   $basePath
 * @var bool     $fromAdmin
 * @var string   $backUrl
 * @var string   $backLabel
 * @var string   $tenantQs
 * @var callable $e
 */

$dossierLink = $basePath . '/dossier' . ($fromAdmin ? '?from=admin' : '') . ($tenantQs !== '' ? ($fromAdmin ? '&' . ltrim($tenantQs, '?') : $tenantQs) : '');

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
        .doc-tip {
            background-color: #FAF8F5;
            border: 1px solid rgba(200, 170, 126, 0.4);
        }
        html.dark .doc-tip {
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
                font-size: 9.6pt !important;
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
            .doc-tip, html.dark .doc-tip {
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
                    Manual Admin y Equipo
                </span>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <a href="<?= $e($dossierLink) ?>"
               class="hidden sm:inline-flex h-9 items-center gap-1.5 rounded-xl border border-slate-200 bg-white/90 px-3 text-xs font-bold text-slate-700 hover:bg-soft transition">
                Ver Dossier
            </a>
            <button type="button" onclick="toggleDocTheme()"
                    class="grid h-9 w-9 place-items-center rounded-xl border border-slate-200 bg-white/90 text-slate-700 hover:bg-soft transition"
                    title="Cambiar tema claro / nocturno" aria-label="Cambiar tema">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z"/></svg>
            </button>
            <button type="button" onclick="window.print()"
                    class="inline-flex h-9 items-center gap-1.5 rounded-xl bg-[#C8AA7E] px-3.5 sm:px-4 text-xs font-extrabold text-[#161616] shadow-sm hover:bg-[#B8986B] active:scale-[0.98] transition">
                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
                <span>Descargar en PDF</span>
            </button>
        </div>
    </div>
</header>

<main class="mx-auto w-full max-w-5xl flex-1 px-4 py-6 sm:px-6 sm:py-10 space-y-6">

    <!-- ================================================================ PORTADA DEL MANUAL -->
    <section class="doc-hero-dark doc-avoid-break rounded-3xl bg-[#161616] p-6 sm:p-9 text-[#F6F5F2] shadow-xl ring-1 ring-[#C8AA7E]/30">
        <div class="flex flex-wrap items-center justify-between gap-4 border-b border-white/10 pb-4">
            <div class="flex items-center gap-3">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio" class="h-10 w-10 rounded-2xl ring-1 ring-[#C8AA7E]/40">
                <div>
                    <p class="font-['Plus_Jakarta_Sans'] text-lg font-extrabold text-white">Mi<span class="text-[#C8AA7E]">Studio</span></p>
                    <p class="text-[10px] font-bold uppercase tracking-[0.2em] text-[#C8AA7E]">Guía Operativa Oficial</p>
                </div>
            </div>
            <span class="rounded-full border border-[#C8AA7E]/35 bg-[#C8AA7E]/10 px-3 py-1 text-[11px] font-bold text-[#E8D5B7]">
                Manual del Dueño y Equipo (Staff)
            </span>
        </div>

        <div class="mt-5 max-w-3xl space-y-2.5">
            <h1 class="font-['Plus_Jakarta_Sans'] text-2xl sm:text-4xl font-extrabold tracking-tight text-white">
                Manual de Uso del Panel Administrativo
            </h1>
            <p class="text-sm sm:text-base leading-relaxed text-[#D1D5DB]">
                Aprende paso a paso a configurar tu estudio en 5 minutos, administrar tu agenda y clientes, activar cobros con Mercado Pago o efectivo/transferencia, lanzar tarjetas de lealtad y membresías, y delegar acceso seguro a tu equipo.
            </p>
        </div>
    </section>

    <!-- ================================================================ ÍNDICE RÁPIDO -->
    <nav class="doc-surface doc-avoid-break rounded-3xl p-5 sm:p-6 shadow-xs" aria-label="Índice del manual">
        <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Contenido de esta guía</p>
        <ol class="mt-3 grid gap-2 sm:grid-cols-2 text-xs sm:text-sm font-semibold">
            <li><a href="#sec-1" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">01.</span> Primeros pasos, identidad e instalación de la App</a></li>
            <li><a href="#sec-2" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">02.</span> Horario general y espacios adicionales</a></li>
            <li><a href="#sec-3" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">03.</span> Servicios, tiempos de limpieza (buffer) y retoques</a></li>
            <li><a href="#sec-4" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">04.</span> Especialistas, cuentas Staff y modo solo lectura</a></li>
            <li><a href="#sec-5" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">05.</span> Cobros: Mercado Pago, efectivo y transferencia</a></li>
            <li><a href="#sec-6" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">06.</span> Agenda diaria, citas manuales e historias 9:16</a></li>
            <li><a href="#sec-7" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">07.</span> Clientes y expediente integral (5 pestañas)</a></li>
            <li><a href="#sec-8" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">08.</span> Bandeja de Mensajes, llamadas con altavoz y push</a></li>
            <li><a href="#sec-9" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">09.</span> Promociones: Anuncios, Lealtad (QR) y Membresías</a></li>
            <li><a href="#sec-10" class="flex items-center gap-2 rounded-xl px-2.5 py-1.5 hover:bg-soft/60 transition"><span class="doc-gold-text font-extrabold">10.</span> Productos, Pedidos, Galería, Cierre y Comentarios</a></li>
        </ol>
    </nav>

    <!-- ================================================================ 01 -->
    <section id="sec-1" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 01 · Arranque rápido (5 minutos)</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Primeros pasos, identidad e instalación como App</h2>
        </div>

        <ol class="space-y-2.5 text-xs sm:text-sm leading-relaxed text-slate-700 list-decimal pl-5">
            <li><strong>Abre Configuración → Nombre del negocio, estudio o local:</strong> Pulsa el botón <strong>✏️ Editar</strong> en la parte superior de la tarjeta para desbloquear los campos.</li>
            <li><strong>Sube tu logotipo y datos clave:</strong> Ingresa el nombre comercial, subtítulo/frase, cómo llamas a tu equipo en singular (ej. <em>Especialista</em>, <em>Barbero</em>, <em>Tatuador</em>, <em>Perforador</em>, <em>Terapeuta</em>), dirección, enlace de Google Maps/Waze, WhatsApp del local y redes sociales (Instagram, Facebook, TikTok, X, Threads).</li>
            <li><strong>Agrega tu aviso de políticas:</strong> En <em>Aviso / políticas antes de confirmar</em> escribe reglas clave (ej. tolerancia de 10 minutos) que el cliente leerá justo antes de agendar. Pulsa <strong>Guardar cambios</strong>.</li>
            <li><strong>Tema claro o nocturno:</strong> Usa el ícono de luna/sol al pie del menú lateral para alternar entre modo claro y oscuro en cualquier momento.</li>
            <li><strong>Instala el Panel Admin como App (PWA):</strong>
                <ul class="mt-1.5 space-y-1 list-disc pl-5 text-xs text-slate-600">
                    <li><strong>Android / PC (Chrome, Edge, Brave):</strong> Toca el botón <strong>Instalar App</strong> al pie del menú lateral (o menú <em>⋮ → Instalar aplicación</em>).</li>
                    <li><strong>iPhone / iPad (Safari):</strong> Abre tu enlace en Safari, toca <em>Compartir ↑ → Agregar a pantalla de inicio</em>.</li>
                    <li>Al abrirla por primera vez, acepta los permisos de <strong>Notificaciones</strong> y <strong>Micrófono</strong> para recibir mensajes, llamadas y recordatorios con la app cerrada.</li>
                </ul>
            </li>
        </ol>
    </section>

    <!-- ================================================================ 02 -->
    <section id="sec-2" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 02 · Estructura de tu portal</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Horario general y Espacios adicionales</h2>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 text-xs sm:text-sm leading-relaxed text-slate-700">
            <div class="rounded-2xl border border-slate-200/80 p-4 space-y-2">
                <h3 class="font-extrabold text-slate-900">Horario general de trabajo y descanso</h3>
                <p>En <strong>Configuración → Horario general</strong>, pulsa <strong>✏️ Editar</strong>, activa los días laborales de Lunes a Domingo, define apertura/cierre y marca <strong>Descanso</strong> si cierras a mediodía. Usa <strong>Copiar a todos</strong> para ahorrar tiempo y guarda. Todos los especialistas en <em>Horario completo</em> heredarán estas horas automáticamente.</p>
            </div>
            <div class="rounded-2xl border border-slate-200/80 p-4 space-y-2">
                <h3 class="font-extrabold text-slate-900">Espacios adicionales del portal</h3>
                <p>Activa solo los módulos que tu estudio usa:</p>
                <ul class="space-y-1 list-disc pl-4 text-xs text-slate-600">
                    <li><strong>Productos:</strong> Tienda + Pedidos (elige <em>Recoger en tienda</em>, <em>Entrega a domicilio</em> o ambos).</li>
                    <li><strong>Promociones:</strong> Habilita Anuncios, Tarjetas de Lealtad y Membresías.</li>
                    <li><strong>Comentarios y estrellas:</strong> Reseñas verificadas en el footer del portal.</li>
                    <li><strong>Retoques (Touch-up):</strong> Habilita precios de retoque y define cuántos días antes tiene el cliente para pagar antes de liberar el horario.</li>
                </ul>
            </div>
        </div>
    </section>

    <!-- ================================================================ 03 -->
    <section id="sec-3" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 03 · Catálogo</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Servicios, Tiempos de limpieza (Buffer) y Retoques</h2>
        </div>

        <ol class="space-y-2 text-xs sm:text-sm leading-relaxed text-slate-700 list-decimal pl-5">
            <li>Entra a <strong>Servicios</strong>, crea tus <strong>Categorías</strong> (ej. Uñas, Pestañas, Cejas, Barbería, Tatuajes, Piercing, Micropigmentación, Faciales) y pulsa <strong>+ Nuevo servicio</strong>.</li>
            <li>Completa nombre, descripción, <strong>Precio</strong>, <strong>Duración (min)</strong> y <strong>Limpieza / buffer (min)</strong>. El sistema bloquea internamente <em>Duración + Buffer</em> en bloques de <strong>15 minutos</strong>, evitando que dos citas se empalmen, mientras tus clientes solo ven la duración del servicio.</li>
            <li>Si activaste <strong>Retoques</strong> en Configuración, agrega el <strong>Precio del retoque</strong> (opcional) al crear o editar cada servicio. Los clientes que ya tuvieron cita previa verán la pestaña <em>Retoque</em> con ese precio especial.</li>
        </ol>
    </section>

    <!-- ================================================================ 04 -->
    <section id="sec-4" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 04 · Personal y Seguridad</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Especialistas, Cuentas Staff y Modo Solo Lectura</h2>
        </div>

        <div class="space-y-3 text-xs sm:text-sm leading-relaxed text-slate-700">
            <p><strong>Alta de especialistas:</strong> En el módulo de tu equipo (ej. <em>Especialistas</em>), agrega nombre, foto de perfil, lista ordenada de especialidades, comisión (%), teléfono/redes opcionales y elige entre <strong>Horario completo</strong> (del local) o <strong>Horario personalizado</strong>.</p>
            <p><strong>Cuentas de personal (Staff):</strong> Desde <strong>Configuración → Cuentas de personal (Staff) y permisos</strong>, pulsa <strong>Crear cuenta Staff</strong> para generar un usuario independiente en <em>ID · Access &amp; Identity</em>. Puedes autorizar exactamente cuáles de los <strong>10 módulos</strong> verá cada persona (Agenda, Clientes, Mensajes, Pedidos, Servicios, Productos, Promociones, Galería, Cierre temporal y Comentarios) y suspender o reactivar su acceso al instante. <em>Configuración, Mercado Pago y la gestión de permisos son exclusivos del dueño.</em></p>
            <div class="doc-tip rounded-2xl p-3.5 text-xs">
                <strong>Protección contra cambios accidentales:</strong> Al abrir cualquier registro existente (Clientes, Servicios, Productos, Equipo, Lealtad, Membresías o Configuración), todos los campos abren bloqueados en <strong>modo solo lectura</strong>. Toca el botón único <strong>✏️ Editar</strong> en la esquina superior derecha para modificar, y luego <strong>Guardar cambios</strong> o <strong>Cancelar</strong>.
            </div>
        </div>
    </section>

    <!-- ================================================================ 05 -->
    <section id="sec-5" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 05 · Pagos y Confirmación</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Cobros en línea (Mercado Pago) y Métodos presenciales</h2>
        </div>

        <ul class="space-y-2.5 text-xs sm:text-sm leading-relaxed text-slate-700 list-disc pl-5">
            <li><strong>Conectar Mercado Pago:</strong> En <strong>Configuración → Cobros en línea</strong> pulsa <strong>Conectar mi cuenta de Mercado Pago</strong> y autoriza en 1 clic. El dinero de anticipos, membresías y productos se deposita directo a tu cuenta de Mercado Pago.</li>
            <li><strong>Anticipos en citas:</strong> Activa <em>Solicitar anticipo en citas en línea</em> y elige <strong>25 %</strong>, <strong>50 %</strong> o <strong>100 % (Total)</strong>. Cuando el cliente paga, la cita se confirma automáticamente y se muestra la política de <strong>no reembolso en servicios</strong>.</li>
            <li><strong>Efectivo y Transferencia bancaria:</strong> Activa los switches <em>Pago en efectivo en sucursal</em> y/o <em>Transferencia bancaria</em>. Si activas transferencia, llena opcionalmente <strong>Banco</strong>, <strong>CLABE / Cuenta</strong> y <strong>Titular</strong> para que el cliente vea los datos exactos al reservar.</li>
            <li><strong>Confirmación automática vs. manual:</strong> Elige en Configuración si las citas sin pago en línea se confirman solas al instante o llegan como <em>Pendientes</em> para que las apruebes en la Agenda.</li>
            <li><strong>Desvincular Mercado Pago con seguridad:</strong> Si alguna vez necesitas cambiar tu cuenta de Mercado Pago, ve a <strong>Mi cuenta → Pagos y plan → Desvincular cuenta</strong>; por seguridad se te enviará un código OTP de 6 dígitos a tu correo antes de desvincular.</li>
        </ul>
    </section>

    <!-- ================================================================ 06 -->
    <section id="sec-6" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 06 · Operación Diaria</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Agenda diaria, Citas manuales y Calendario para Historias</h2>
        </div>

        <div class="space-y-3 text-xs sm:text-sm leading-relaxed text-slate-700">
            <p><strong>Control de citas en tiempo real:</strong> Navega por fecha con el mini calendario (puntos verdes = citas confirmadas; ámbar = pendientes), filtra por especialista o estado y actualiza cada cita con un toque: <strong>Confirmar</strong>, <strong>En proceso</strong>, <strong>Completar</strong> (esto dispara automáticamente los sellos en Tarjetas de Lealtad automáticas y habilita al cliente para calificar con estrellas), <strong>No asistió</strong> o <strong>Cancelar</strong>.</p>
            <p><strong>Agendar citas manuales:</strong> Pulsa <strong>+ Nueva cita</strong>, busca un cliente o escribe uno nuevo, elige servicio, especialista, fecha en la tira horizontal y horario libre cada 15 min. Si ya te pagó por fuera, marca el método recibido (<strong>Efectivo</strong> o <strong>Transferencia</strong>) para que no se genere cobro en línea.</p>
            <p><strong>Recordatorios automáticos Push:</strong> El sistema envía alertas automáticas al dueño y al especialista asignado <strong>1 hora antes</strong> y <strong>15 minutos antes</strong> de cada cita confirmada o pendiente, incluso si la app está cerrada.</p>
            <p><strong>Compartir calendario (Historias 9:16):</strong> Pulsa <strong>Compartir calendario</strong> en la cabecera de la Agenda, elige el mes, especialista y tema (claro u oscuro) para generar una imagen <strong>1080×1920 px</strong> lista para subir a historias de Instagram o estados de WhatsApp.</p>
        </div>
    </section>

    <!-- ================================================================ 07 -->
    <section id="sec-7" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 07 · CRM del Estudio</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Directorio de Clientes y Expediente Integral (5 Pestañas)</h2>
        </div>

        <p class="text-xs sm:text-sm leading-relaxed text-slate-700">
            En <strong>Clientes</strong> verás cada perfil con su foto (o iniciales), teléfono, total de citas y sus insignias activas (<strong>Membresía activa</strong>, <strong>Lealtad X/Y</strong> e alertas de inasistencias). Desde la fila puedes abrir su <strong>Chat</strong>, <strong>WhatsApp</strong>, agendarle un <strong>Retoque</strong> o tocar la fila para abrir su <strong>Expediente de 5 pestañas</strong>:
        </p>
        <div class="grid gap-2.5 sm:grid-cols-5 text-xs">
            <div class="doc-tip rounded-2xl p-3">
                <p class="font-extrabold text-slate-900">1. Datos y notas</p>
                <p class="mt-1 text-slate-600">Nombre, WhatsApp y notas técnicas privadas (alergias, fórmulas) visibles en la Agenda.</p>
            </div>
            <div class="doc-tip rounded-2xl p-3">
                <p class="font-extrabold text-slate-900">2. Citas</p>
                <p class="mt-1 text-slate-600">Historial completo con fecha, servicio, especialista, método de pago y monto.</p>
            </div>
            <div class="doc-tip rounded-2xl p-3">
                <p class="font-extrabold text-slate-900">3. Lealtad</p>
                <p class="mt-1 text-slate-600">Progreso de sellos, canjes acumulados y bitácora con fecha/hora de cada sello.</p>
            </div>
            <div class="doc-tip rounded-2xl p-3">
                <p class="font-extrabold text-slate-900">4. Membresías</p>
                <p class="mt-1 text-slate-600">Planes activos/vencidos, sesiones disponibles, días restantes y citas usadas.</p>
            </div>
            <div class="doc-tip rounded-2xl p-3">
                <p class="font-extrabold text-slate-900">5. Compras</p>
                <p class="mt-1 text-slate-600">Pedidos de tienda con folio, importe total y estado de entrega.</p>
            </div>
        </div>
    </section>

    <!-- ================================================================ 08 -->
    <section id="sec-8" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 08 · Comunicación Integrada</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Bandeja de Mensajes y Llamadas con Altavoz</h2>
        </div>

        <ul class="space-y-2 text-xs sm:text-sm leading-relaxed text-slate-700 list-disc pl-5">
            <li><strong>Bandeja centralizada (Mensajes):</strong> Filtra entre <strong>Todos</strong> y <strong>Sin leer</strong>, busca por nombre/teléfono o pulsa <strong>+ Nuevo chat</strong> para iniciar una conversación nueva. El contador en el menú lateral se actualiza en tiempo real.</li>
            <li><strong>Historial rápido desde el chat:</strong> Dentro de cualquier chat, toca la <strong>foto o el nombre del cliente</strong> en la cabecera para abrir su expediente completo; al cerrarlo (<em>← Volver al chat</em>) regresas directo a la conversación.</li>
            <li><strong>Llamadas de voz en la app:</strong> Pulsa el ícono de teléfono en la cabecera del chat para llamar al cliente sin revelar tu número personal. Durante la llamada cuentas con botones de <strong>Silenciar</strong>, <strong>Altavoz</strong> y <strong>Colgar</strong>, además de poder minimizar la ventana.</li>
            <li><strong>Vigencia de mensajes temporales:</strong> Configura en <em>Configuración → Mensajes temporales del chat</em> si deseas que se borren automáticamente a los <strong>3, 7, 15 o 30 días</strong>.</li>
        </ul>
    </section>

    <!-- ================================================================ 09 -->
    <section id="sec-9" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 09 · Crecimiento y Fidelización</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Promociones: Anuncios, Tarjetas de Lealtad (QR) y Membresías</h2>
        </div>

        <div class="grid gap-4 md:grid-cols-3 text-xs leading-relaxed text-slate-600">
            <div class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">1. Anuncios</h3>
                <p>Sube una imagen (máx. 5 MB), un video corto (máx. 25 MB) o pega un enlace de YouTube, Instagram, TikTok o Facebook. Activa o pausa cada anuncio con su switch.</p>
            </div>
            <div class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">2. Tarjetas de Lealtad y Escáner QR</h3>
                <p>Define servicio participante, sellos meta, recompensa, si puede reiniciarse sin límite, estilo del sello (palomita verde, ícono o logo) y modo <strong>Automático</strong> o <strong>Manual (QR)</strong>. En sucursal pulsa <strong>Escanear QR</strong> para validar un sello o confirmar el canje (bloqueo anti-duplicados de 120 s).</p>
            </div>
            <div class="rounded-2xl border border-slate-200/80 p-4 space-y-1.5">
                <h3 class="text-sm font-extrabold text-slate-900">3. Membresías Prepagadas</h3>
                <p>Crea paquetes de <em>N</em> sesiones del servicio que elijas con precio total y vigencia en días (ej. 30, 60 o 90). Al comprarla, el cliente agenda sus sesiones desde el portal sin volver a pagar.</p>
            </div>
        </div>
    </section>

    <!-- ================================================================ 10 -->
    <section id="sec-10" class="doc-surface doc-avoid-break scroll-mt-20 rounded-3xl p-5 sm:p-7 shadow-xs space-y-4">
        <div class="border-b border-slate-200/70 pb-3">
            <p class="text-[11px] font-extrabold uppercase tracking-[0.18em] doc-gold-text">Capítulo 10 · Tienda, Portafolio y Reputación</p>
            <h2 class="mt-0.5 font-['Plus_Jakarta_Sans'] text-xl font-extrabold text-slate-900">Productos, Pedidos, Galería, Cierre Temporal y Comentarios</h2>
        </div>

        <ul class="space-y-2 text-xs sm:text-sm leading-relaxed text-slate-700 list-disc pl-5">
            <li><strong>Productos y Pedidos:</strong> Carga artículos con foto, precio y existencias en <em>Productos</em>. En <em>Pedidos</em> atiende compras con folio (<em>Pendiente → Listo / Listo para envío → Entregado</em>). Si se cancela un pedido pagado en línea, MiStudio gestiona el <strong>reembolso automático</strong> en Mercado Pago y devuelve el stock.</li>
            <li><strong>Galería de trabajos:</strong> Sube fotos de tus mejores resultados para que brillen en el carrusel público de tu portal.</li>
            <li><strong>Cerrar temporalmente:</strong> En <em>Cerrar</em> pausa la atención por unas horas hoy, hasta mañana o hasta una fecha/hora exacta con motivo opcional. Tus clientes verán el aviso de reapertura y podrán seguir reservando para horarios posteriores.</li>
            <li><strong>Comentarios y estrellas:</strong> Revisa tu promedio y distribución por estrellas en <em>Comentarios</em>, filtra por <em>Sin responder</em> o por calificación, publica una <strong>Respuesta pública</strong> del estudio y controla la visibilidad (<em>Mostrar / Oculto</em>) si recibes spam.</li>
            <li><strong>Compartir tu portal y QR:</strong> Usa el ícono de compartir al pie del menú lateral para descargar el código QR de tu negocio, copiar tu enlace o enviarlo directo por WhatsApp y redes.</li>
        </ul>
    </section>

    <!-- ================================================================ PIE OFICIAL -->
    <footer class="doc-hero-dark doc-avoid-break rounded-3xl bg-[#161616] px-6 py-5 text-[#F6F5F2] ring-1 ring-[#C8AA7E]/30">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between text-xs">
            <div>
                <p class="font-bold text-white">© <?= date('Y') ?> MiStudio · Manual Operativo para Administradores y Equipo</p>
                <p class="mt-0.5 text-[11px] text-[#9CA3AF]">Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio) · Soporte: <strong class="text-[#C8AA7E]">contacto@mistudio.style</strong></p>
            </div>
            <img src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png" alt="Nagual Tech Studio" class="h-4 w-auto self-start sm:self-center object-contain">
        </div>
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
