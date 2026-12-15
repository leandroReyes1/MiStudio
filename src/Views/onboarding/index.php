<?php

/**
 * Landing oficial de Presentación, Suscripción y Onboarding B2B de MiStudio
 * Rutas: /mistudio, /registro, /suscripcion
 *
 * @var string   $basePath
 * @var callable $e
 */

?>
<!doctype html>
<html lang="es">
<head>
    <?php include __DIR__ . '/../layouts/head.php'; ?>
    <script src="https://sdk.mercadopago.com/js/v2" defer></script>
    <script src="https://www.mercadopago.com/v2/security.js" view="checkout" defer></script>
    <style>
        .hero-canvas {
            background:
                radial-gradient(680px 420px at 82% 18%, rgba(197, 168, 128, 0.22), transparent 62%),
                radial-gradient(520px 360px at 10% 85%, rgba(197, 168, 128, 0.13), transparent 60%),
                linear-gradient(160deg, #121214 0%, #1B1B1E 54%, #141416 100%);
        }
        .gold-glow {
            box-shadow: 0 18px 45px -12px rgba(197, 168, 128, 0.45), 0 0 0 1px rgba(197, 168, 128, 0.35);
        }
        .gold-glow:hover {
            box-shadow: 0 22px 55px -10px rgba(197, 168, 128, 0.6), 0 0 0 1px rgba(197, 168, 128, 0.55);
        }
        .glass-dark-card {
            background: rgba(30, 30, 34, 0.78);
            border: 1px solid rgba(197, 168, 128, 0.22);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(18px);
        }
        @keyframes floatSoft {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-6px); }
        }
        .animate-float-soft { animation: floatSoft 5.5s ease-in-out infinite; }
        .animate-float-delayed { animation: floatSoft 6.5s ease-in-out 1.4s infinite; }
    </style>
</head>
<body class="min-h-screen antialiased flex flex-col bg-[#FAF8F5] text-[#1E1E1E]">

<div x-data="onboarding()" x-cloak class="min-h-screen flex flex-col">

    <!-- ============================================================ HEADER FIJO DE LUJO -->
    <header class="sticky top-0 z-40 border-b border-white/10 bg-[#121214]/90 backdrop-blur-xl">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-2 px-3 py-3 sm:gap-4 sm:px-6 sm:py-3.5">
            <button type="button" @click="closeJoin()" class="flex items-center shrink-0 text-left focus:outline-none">
                <?php
                $logoVariant = 'dark';
                $logoSize = 'md';
                $logoIcon = true;
                include __DIR__ . '/../components/mistudio_logo.php';
                ?>
            </button>

            <nav class="hidden md:flex items-center gap-6 text-xs font-semibold tracking-wide text-[#D1D5DB]">
                <button type="button" @click="scrollTo('funciones')" class="hover:text-[#C5A880] transition">Funciones</button>
                <button type="button" @click="scrollTo('experiencia')" class="hover:text-[#C5A880] transition">Experiencia</button>
                <button type="button" @click="scrollTo('como-funciona')" class="hover:text-[#C5A880] transition">Cómo funciona</button>
                <button type="button" @click="scrollTo('plan')" class="hover:text-[#C5A880] transition">Plan Plus</button>
            </nav>

            <div class="flex items-center gap-1.5 sm:gap-2.5 shrink-0">
                <a x-show="!joinOpen" href="<?= $e($basePath) ?>/login"
                   class="inline-flex items-center justify-center rounded-full border border-white/15 bg-white/5 px-3 py-2 sm:px-3.5 text-[13px] sm:text-xs font-semibold leading-none text-[#FAF8F5] hover:bg-white/10 transition whitespace-nowrap">
                    Iniciar sesión
                </a>
                <button type="button" x-show="!joinOpen" @click="openJoin()"
                        class="inline-flex items-center gap-1 sm:gap-1.5 rounded-full bg-[#C5A880] px-3 py-2 sm:px-4 text-[13px] sm:text-xs font-extrabold leading-none text-[#121214] shadow-md hover:bg-[#D4BA94] active:scale-95 transition whitespace-nowrap">
                    <span class="sm:hidden">Unirse</span>
                    <span class="hidden sm:inline">Unirse a MiStudio</span>
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                </button>
                <button type="button" x-show="joinOpen && step < 3" @click="closeJoin()"
                        class="inline-flex items-center gap-1.5 rounded-full border border-white/15 bg-white/5 px-3 py-1.5 sm:px-3.5 sm:py-2 text-[11px] sm:text-xs font-semibold text-[#FAF8F5] hover:bg-white/10 transition whitespace-nowrap">
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/></svg>
                    <span class="sm:hidden">Volver</span>
                    <span class="hidden sm:inline">Volver a la presentación</span>
                </button>
            </div>
        </div>
    </header>

    <!-- ============================================================ VISTA 1: PRESENTACIÓN LLAMATIVA DE MISTUDIO -->
    <div x-show="!joinOpen" x-transition.opacity class="flex-1 overflow-x-clip">

        <!-- HERO PRINCIPAL -->
        <section class="hero-canvas relative overflow-hidden text-[#FAF8F5]">
            <div class="mx-auto grid max-w-6xl items-center gap-8 px-4 py-10 sm:gap-10 sm:px-6 sm:py-20 lg:grid-cols-12 lg:gap-8 lg:py-24">

                <!-- Columna izquierda: Propuesta de valor + CTA principal -->
                <div class="lg:col-span-6 space-y-5 sm:space-y-6 text-center lg:text-left">
                    <div class="inline-flex max-w-full items-center gap-2 rounded-full border border-[#C5A880]/35 bg-[#C5A880]/10 px-3 py-1.5 text-[10px] sm:text-[11px] font-bold uppercase tracking-wider sm:tracking-widest text-[#E5D3B3]">
                        <span class="h-2 w-2 shrink-0 rounded-full bg-[#C5A880] animate-pulse"></span>
                        <span class="leading-tight">Plataforma todo-en-uno para belleza, estética y arte corporal</span>
                    </div>

                    <h1 class="font-['Plus_Jakarta_Sans'] text-[2rem] leading-[1.1] font-extrabold tracking-tight text-white sm:text-5xl lg:text-[3.4rem]">
                        Eleva tu estudio con una experiencia
                        <span class="bg-gradient-to-r from-[#E8D5B7] via-[#C5A880] to-[#B39368] bg-clip-text text-transparent">de lujo.</span>
                    </h1>

                    <p class="mx-auto max-w-xl text-sm leading-relaxed text-[#D1D5DB] sm:text-base lg:mx-0">
                        Tu propio portal de citas 24/7, <strong class="text-white">pagos en línea directos a tu cuenta</strong>, tienda de productos, chat privado con tus clientes y calendarios listos para publicar en tus historias.
                    </p>

                    <div class="flex flex-col items-center gap-2.5 pt-1 sm:flex-row sm:gap-3 sm:pt-2 sm:justify-center lg:justify-start">
                        <button type="button" @click="openJoin()"
                                class="gold-glow group inline-flex w-full sm:w-auto items-center justify-center gap-2.5 rounded-2xl bg-[#C5A880] px-6 py-3.5 sm:px-7 sm:py-4 text-sm sm:text-base font-extrabold text-[#121214] hover:bg-[#D5BC96] active:scale-[0.98] transition">
                            <span>Unirse a MiStudio</span>
                            <svg class="h-5 w-5 transition-transform duration-200 group-hover:translate-x-1" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                        </button>
                        <button type="button" @click="scrollTo('funciones')"
                                class="inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-2xl border border-white/15 bg-white/5 px-6 py-3.5 sm:py-4 text-sm font-bold text-[#FAF8F5] hover:bg-white/10 transition">
                            <span>Explorar plataforma</span>
                        </button>
                    </div>

                    <!-- Sellos de confianza -->
                    <div class="grid grid-cols-3 gap-2 sm:gap-3 border-t border-white/10 pt-5 sm:pt-6 text-center lg:text-left">
                        <div>
                            <p class="text-base sm:text-xl font-extrabold text-[#E5D3B3]">24/7</p>
                            <p class="text-[10px] sm:text-[11px] leading-snug text-[#9CA3AF]">Reservas sin perder clientes</p>
                        </div>
                        <div>
                            <p class="text-base sm:text-xl font-extrabold text-[#E5D3B3]">100%</p>
                            <p class="text-[10px] sm:text-[11px] leading-snug text-[#9CA3AF]">Tu marca y tu dinero directo</p>
                        </div>
                        <div>
                            <p class="text-base sm:text-xl font-extrabold text-[#E5D3B3]">5 min</p>
                            <p class="text-[10px] sm:text-[11px] leading-snug text-[#9CA3AF]">Listo para compartir tu link</p>
                        </div>
                    </div>
                </div>

                <!-- Columna derecha: Maqueta interactiva de la plataforma -->
                <div class="lg:col-span-6 relative min-w-0">
                    <div class="relative mx-auto max-w-lg">
                        <!-- Ventana principal simulada del Panel MiStudio -->
                        <div class="glass-dark-card rounded-3xl sm:rounded-[28px] p-4 sm:p-6 shadow-2xl">
                            <div class="flex items-center justify-between gap-2 border-b border-white/10 pb-3.5 sm:pb-4">
                                <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                                    <div class="grid h-9 w-9 sm:h-10 sm:w-10 shrink-0 place-items-center rounded-xl sm:rounded-2xl bg-[#C5A880] text-xs sm:text-sm font-extrabold text-[#121214]">AL</div>
                                    <div class="min-w-0">
                                        <p class="truncate text-xs sm:text-sm font-extrabold text-white">Atelier Luna Studio</p>
                                        <p class="truncate text-[10px] sm:text-[11px] text-[#9CA3AF]">atelier-luna.mistudio.style</p>
                                    </div>
                                </div>
                                <span class="inline-flex shrink-0 items-center gap-1 rounded-full bg-emerald-500/15 px-2 py-0.5 sm:px-2.5 sm:py-1 text-[10px] font-bold text-emerald-300 ring-1 ring-emerald-400/30">
                                    <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span>
                                    En línea
                                </span>
                            </div>

                            <!-- Mini KPIs -->
                            <div class="mt-3.5 sm:mt-4 grid grid-cols-3 gap-2 sm:gap-2.5">
                                <div class="rounded-2xl bg-white/[0.04] p-2.5 sm:p-3 ring-1 ring-white/10">
                                    <p class="truncate text-[9px] sm:text-[10px] font-semibold uppercase tracking-wider text-[#9CA3AF]">Citas hoy</p>
                                    <p class="mt-1 text-base sm:text-xl font-extrabold text-white">14</p>
                                </div>
                                <div class="rounded-2xl bg-white/[0.04] p-2.5 sm:p-3 ring-1 ring-white/10">
                                    <p class="truncate text-[9px] sm:text-[10px] font-semibold uppercase tracking-wider text-[#9CA3AF]">Ingresos</p>
                                    <p class="mt-1 text-base sm:text-xl font-extrabold text-[#E5D3B3]">$6,480</p>
                                </div>
                                <div class="rounded-2xl bg-white/[0.04] p-2.5 sm:p-3 ring-1 ring-white/10">
                                    <p class="truncate text-[9px] sm:text-[10px] font-semibold uppercase tracking-wider text-[#9CA3AF]">Anticipos</p>
                                    <p class="mt-1 text-base sm:text-xl font-extrabold text-emerald-300">98%</p>
                                </div>
                            </div>

                            <!-- Lista de citas simulada -->
                            <div class="mt-3.5 sm:mt-4 space-y-2 sm:space-y-2.5">
                                <div class="flex items-center justify-between gap-2 rounded-2xl bg-white/[0.05] px-2.5 py-2.5 sm:px-3.5 sm:py-3 ring-1 ring-white/10">
                                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                                        <span class="shrink-0 rounded-xl bg-[#C5A880]/20 px-2 py-1 sm:px-2.5 font-mono text-[11px] sm:text-xs font-extrabold text-[#E5D3B3]">10:30</span>
                                        <div class="min-w-0">
                                            <p class="truncate text-[11px] sm:text-xs font-bold text-white">Sofía Morales · Lifting + Diseño</p>
                                            <p class="truncate text-[10px] sm:text-[11px] text-[#9CA3AF]">Anticipo pagado en línea</p>
                                        </div>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-emerald-500/20 px-2 py-0.5 sm:px-2.5 text-[9px] sm:text-[10px] font-bold text-emerald-300">Confirmada</span>
                                </div>

                                <div class="flex items-center justify-between gap-2 rounded-2xl bg-white/[0.05] px-2.5 py-2.5 sm:px-3.5 sm:py-3 ring-1 ring-white/10">
                                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                                        <span class="shrink-0 rounded-xl bg-white/10 px-2 py-1 sm:px-2.5 font-mono text-[11px] sm:text-xs font-extrabold text-white">12:00</span>
                                        <div class="min-w-0">
                                            <p class="truncate text-[11px] sm:text-xs font-bold text-white">Camila Vega · Manicure Spa Gel</p>
                                            <p class="truncate text-[10px] sm:text-[11px] text-[#9CA3AF]">Recordatorio enviado · Cuenta MiStudio</p>
                                        </div>
                                    </div>
                                    <span class="shrink-0 rounded-full bg-[#C5A880]/25 px-2 py-0.5 sm:px-2.5 text-[9px] sm:text-[10px] font-bold text-[#E5D3B3]">En curso</span>
                                </div>

                                <div class="flex items-center justify-between gap-2 rounded-2xl bg-white/[0.03] px-2.5 py-2 sm:px-3.5 sm:py-2.5 ring-1 ring-white/5">
                                    <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                                        <span class="shrink-0 rounded-xl bg-white/10 px-2 py-1 sm:px-2.5 font-mono text-[11px] sm:text-xs font-bold text-[#D1D5DB]">15:15</span>
                                        <div class="min-w-0">
                                            <p class="truncate text-[11px] sm:text-xs font-semibold text-[#E5E7EB]">Diego Reyes · Corte + Barba VIP</p>
                                            <p class="truncate text-[10px] sm:text-[11px] text-[#9CA3AF]">+ 1 Cera Mate en pedido de tienda</p>
                                        </div>
                                    </div>
                                    <span class="shrink-0 text-[11px] sm:text-xs font-extrabold text-[#C5A880]">$540</span>
                                </div>
                            </div>
                        </div>

                        <!-- Destacados compactos en móvil -->
                        <div class="mt-3 grid grid-cols-2 gap-2 sm:hidden">
                            <div class="flex items-center gap-2 rounded-2xl border border-[#C5A880]/30 bg-[#1A1A1E]/95 px-2.5 py-2 shadow-lg">
                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-xl bg-emerald-500/20 text-emerald-300">
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                                </span>
                                <div class="min-w-0">
                                    <p class="truncate text-[10px] font-extrabold text-white">+$450 anticipo</p>
                                    <p class="truncate text-[9px] text-[#9CA3AF]">Pago en línea</p>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 rounded-2xl border border-white/15 bg-[#1A1A1E]/95 px-2.5 py-2 shadow-lg">
                                <div class="grid shrink-0 grid-cols-3 gap-0.5">
                                    <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                                    <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                                    <span class="h-2 w-2 rounded-full bg-amber-400"></span>
                                    <span class="h-2 w-2 rounded-full bg-rose-400"></span>
                                    <span class="h-2 w-2 rounded-full bg-emerald-400"></span>
                                    <span class="h-2 w-2 rounded-full bg-amber-400"></span>
                                </div>
                                <div class="min-w-0">
                                    <p class="truncate text-[10px] font-extrabold text-white">Story 9:16 lista</p>
                                    <p class="truncate text-[9px] text-[#C5A880]">Comparte agenda</p>
                                </div>
                            </div>
                        </div>

                        <!-- Tarjeta flotante 1: Pago recibido (desktop/tablet) -->
                        <div class="animate-float-soft hidden sm:flex absolute -left-6 -bottom-5 items-center gap-2.5 rounded-2xl border border-[#C5A880]/35 bg-[#1A1A1E]/95 px-3.5 py-2.5 shadow-2xl backdrop-blur-md">
                            <span class="grid h-8 w-8 place-items-center rounded-xl bg-emerald-500/20 text-emerald-300">
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
                            </span>
                            <div>
                                <p class="text-[11px] font-extrabold text-white">+$450 anticipo directo</p>
                                <p class="text-[10px] text-[#9CA3AF]">Pago en línea · Al instante</p>
                            </div>
                        </div>

                        <!-- Tarjeta flotante 2: Calendario de historias (desktop/tablet) -->
                        <div class="animate-float-delayed hidden sm:flex absolute -right-5 -top-5 items-center gap-2.5 rounded-2xl border border-white/15 bg-[#1A1A1E]/95 px-3.5 py-2.5 shadow-2xl backdrop-blur-md">
                            <div class="grid grid-cols-3 gap-1">
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-rose-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400"></span>
                                <span class="h-2.5 w-2.5 rounded-full bg-amber-400"></span>
                            </div>
                            <div>
                                <p class="text-[11px] font-extrabold text-white">Story 9:16 lista</p>
                                <p class="text-[10px] text-[#C5A880]">Comparte tu agenda</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- BANDA DE RUBROS IDEALES -->
        <section class="border-b border-slate-200/80 bg-white py-4 sm:py-5">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-center gap-2 sm:gap-x-5 md:gap-x-6 sm:gap-y-2 px-4 text-[10px] sm:text-xs font-bold uppercase tracking-wider sm:tracking-widest text-slate-500">
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Estéticas</span>
                <span class="hidden sm:inline text-[#C5A880]" aria-hidden="true">·</span>
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Barberías</span>
                <span class="hidden sm:inline text-[#C5A880]" aria-hidden="true">·</span>
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Lash &amp; Brow Studios</span>
                <span class="hidden sm:inline text-[#C5A880]" aria-hidden="true">·</span>
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Nail Bars</span>
                <span class="hidden sm:inline text-[#C5A880]" aria-hidden="true">·</span>
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Arte Corporal</span>
                <span class="hidden sm:inline text-[#C5A880]" aria-hidden="true">·</span>
                <span class="rounded-full bg-slate-50 px-2.5 py-1 sm:bg-transparent sm:p-0 whitespace-nowrap">Spas &amp; Faciales</span>
            </div>
        </section>

        <!-- SECCIÓN DE FUNCIONES (BENTO GRID) -->
        <section id="funciones" class="scroll-mt-20 mx-auto max-w-6xl px-4 py-12 sm:px-6 sm:py-24">
            <div class="mx-auto max-w-2xl text-center">
                <p class="text-[11px] sm:text-xs font-extrabold uppercase tracking-[0.2em] text-brand-ink">Todo lo que tu negocio necesita</p>
                <h2 class="mt-2 font-['Plus_Jakarta_Sans'] text-2xl font-extrabold tracking-tight text-slate-900 sm:text-4xl">
                    Diseñado para llenar tu agenda y ahorrar horas cada semana
                </h2>
                <p class="mt-3 text-sm sm:text-base text-slate-500">
                    Ideal para estéticas, barberías, nail bars, lash &amp; brow studios, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación). Cada herramienta trabaja junta desde tu celular o computadora.
                </p>
            </div>

            <div class="mt-8 sm:mt-12 grid gap-4 sm:gap-5 md:grid-cols-6">
                <!-- Card 1: Agenda inteligente (3 cols) -->
                <div class="md:col-span-3 rounded-3xl border border-slate-200/90 bg-white p-5 sm:p-7 shadow-sm hover:shadow-md transition">
                    <span class="inline-grid h-11 w-11 sm:h-12 sm:w-12 place-items-center rounded-2xl bg-soft text-brand-ink">
                        <svg class="h-5 w-5 sm:h-6 sm:w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2Z"/></svg>
                    </span>
                    <h3 class="mt-3.5 sm:mt-4 text-lg sm:text-xl font-extrabold text-slate-900">Agenda inteligente 24/7 sin empalmes</h3>
                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-500">
                        Configura horarios por especialista, descansos, tiempos de preparación automáticos y cierres temporales. Tus clientes reciben avisos de confirmación y recordatorios automáticos 2 horas y 15 minutos antes.
                    </p>
                </div>

                <!-- Card 2: Cobros Mercado Pago OAuth (3 cols) -->
                <div class="md:col-span-3 rounded-3xl border border-slate-200/90 bg-white p-5 sm:p-7 shadow-sm hover:shadow-md transition">
                    <span class="inline-grid h-11 w-11 sm:h-12 sm:w-12 place-items-center rounded-2xl bg-emerald-50 text-emerald-700">
                        <svg class="h-5 w-5 sm:h-6 sm:w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5A2.25 2.25 0 0 0 4.5 19.5Z"/></svg>
                    </span>
                    <h3 class="mt-3.5 sm:mt-4 text-lg sm:text-xl font-extrabold text-slate-900">Pagos en línea directo a tu cuenta</h3>
                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-500">
                        Vincula tu cuenta de cobros en línea en segundos desde tu Panel Administrativo. Cobra anticipos o pagos completos para reducir cancelaciones y recibe el dinero de citas y productos directo en tu cuenta.
                    </p>
                </div>

                <!-- Card 3: Portal + App PWA + Cuenta Global (2 cols) -->
                <div class="md:col-span-2 rounded-3xl border border-slate-200/90 bg-white p-5 sm:p-6 shadow-sm hover:shadow-md transition">
                    <span class="inline-grid h-11 w-11 place-items-center rounded-2xl bg-soft text-brand-ink">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3"/></svg>
                    </span>
                    <h3 class="mt-3.5 sm:mt-4 text-base sm:text-lg font-extrabold text-slate-900">Tu enlace, QR y App propia</h3>
                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-500">
                        Portal personalizado con tu logo, galería 3D, mapa y redes. Tus clientes pueden reservar como invitados o usar su cuenta única MiStudio.
                    </p>
                </div>

                <!-- Card 4: Chat y llamadas en la app (2 cols) -->
                <div class="md:col-span-2 rounded-3xl border border-slate-200/90 bg-white p-5 sm:p-6 shadow-sm hover:shadow-md transition">
                    <span class="inline-grid h-11 w-11 place-items-center rounded-2xl bg-soft text-brand-ink">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 0 1-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z"/></svg>
                    </span>
                    <h3 class="mt-3.5 sm:mt-4 text-base sm:text-lg font-extrabold text-slate-900">Chat privado con tus clientes</h3>
                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-500">
                        Resuelve dudas dentro de la plataforma con mensajes temporales configurables y notificaciones en tiempo real, sin mezclar tu teléfono personal.
                    </p>
                </div>

                <!-- Card 5: Calendario 9:16 para historias (2 cols) -->
                <div class="md:col-span-2 rounded-3xl border border-slate-200/90 bg-white p-5 sm:p-6 shadow-sm hover:shadow-md transition">
                    <span class="inline-grid h-11 w-11 place-items-center rounded-2xl bg-soft text-brand-ink">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"/></svg>
                    </span>
                    <h3 class="mt-3.5 sm:mt-4 text-base sm:text-lg font-extrabold text-slate-900">Calendario para historias</h3>
                    <p class="mt-2 text-xs sm:text-sm leading-relaxed text-slate-500">
                        Exporta tu disponibilidad mensual en imagen 9:16 con colores por ocupación y tu logo para compartir en Instagram o WhatsApp en un toque.
                    </p>
                </div>

                <!-- Card 6: Tienda + CRM (6 cols destacado en Negro Carbón) -->
                <div id="experiencia" class="scroll-mt-24 md:col-span-6 rounded-3xl bg-[#1E1E1E] p-5 sm:p-9 text-[#FAF8F5] shadow-xl ring-1 ring-[#C5A880]/30">
                    <div class="grid items-center gap-5 sm:gap-6 lg:grid-cols-12">
                        <div class="lg:col-span-8 space-y-2.5 sm:space-y-3">
                            <span class="inline-flex items-center rounded-full bg-[#C5A880]/15 px-3 py-1 text-[10px] sm:text-[11px] font-bold uppercase tracking-widest text-[#E5D3B3]">Tienda + Expediente de clientes</span>
                            <h3 class="font-['Plus_Jakarta_Sans'] text-xl sm:text-3xl font-extrabold text-white">Vende tus productos y conoce a cada cliente al detalle</h3>
                            <p class="text-xs sm:text-sm leading-relaxed text-[#D1D5DB]">
                                Activa tu catálogo con control de stock, pago en línea, entrega a domicilio o recolección en sucursal con folio, guarda notas técnicas por cliente, consulta su historial completo y controla inasistencias desde un panel elegante y rápido.
                            </p>
                        </div>
                        <div class="lg:col-span-4 flex lg:justify-end">
                            <button type="button" @click="openJoin()"
                                    class="gold-glow inline-flex w-full sm:w-auto items-center justify-center gap-2 rounded-2xl bg-[#C5A880] px-6 py-3.5 text-sm font-extrabold text-[#121214] hover:bg-[#D5BC96] transition">
                                <span>Quiero esto en mi estudio</span>
                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- CÓMO FUNCIONA (3 PASOS) -->
        <section id="como-funciona" class="scroll-mt-20 border-y border-slate-200/80 bg-white py-12 sm:py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="mx-auto max-w-xl text-center">
                    <p class="text-[11px] sm:text-xs font-extrabold uppercase tracking-[0.2em] text-brand-ink">Empieza hoy mismo</p>
                    <h2 class="mt-2 font-['Plus_Jakarta_Sans'] text-2xl sm:text-3xl font-extrabold text-slate-900">En 3 pasos tu negocio ya recibe citas</h2>
                </div>

                <div class="mt-8 sm:mt-10 grid gap-4 sm:gap-6 md:grid-cols-3">
                    <div class="rounded-3xl border border-slate-200/80 bg-[#FAF8F5] p-5 sm:p-6">
                        <span class="font-mono text-xs font-extrabold text-brand-ink">01 / REGISTRO</span>
                        <h3 class="mt-2 text-base sm:text-lg font-extrabold text-slate-900">Crea tu estudio</h3>
                        <p class="mt-1.5 text-xs sm:text-sm text-slate-500">Ingresa el nombre de tu negocio, tus datos de contacto y confirma tu cuenta con un código de verificación rápido.</p>
                    </div>
                    <div class="rounded-3xl border border-slate-200/80 bg-[#FAF8F5] p-5 sm:p-6">
                        <span class="font-mono text-xs font-extrabold text-brand-ink">02 / MEMBRESÍA</span>
                        <h3 class="mt-2 text-base sm:text-lg font-extrabold text-slate-900">Activa tu suscripción</h3>
                        <p class="mt-1.5 text-xs sm:text-sm text-slate-500">Paga de forma segura en línea con tarjeta (débito o crédito) o transferencia SPEI.</p>
                    </div>
                    <div class="rounded-3xl border border-slate-200/80 bg-[#FAF8F5] p-5 sm:p-6">
                        <span class="font-mono text-xs font-extrabold text-brand-ink">03 / A FACTURAR</span>
                        <h3 class="mt-2 text-base sm:text-lg font-extrabold text-slate-900">Comparte tu enlace y QR</h3>
                        <p class="mt-1.5 text-xs sm:text-sm text-slate-500">Entra directo a tu Panel Administrativo, agrega tus servicios, vincula tu cuenta de Mercado Pago para recibir cobros en línea y comparte tu link en redes.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- PLAN ÚNICO + CTA FINAL -->
        <section id="plan" class="scroll-mt-20 mx-auto max-w-5xl px-4 py-12 sm:px-6 sm:py-24">
            <div class="hero-canvas relative overflow-hidden rounded-3xl sm:rounded-[32px] p-5 sm:p-10 lg:p-12 text-[#FAF8F5] shadow-2xl ring-1 ring-[#C5A880]/35">
                <div class="grid items-center gap-7 sm:gap-8 lg:grid-cols-12">
                    <div class="lg:col-span-7 space-y-3.5 sm:space-y-4">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#C5A880]/20 px-3 py-1 text-[10px] sm:text-[11px] font-extrabold uppercase tracking-widest text-[#E5D3B3]">
                                Plan Único · Todo Incluido
                            </span>
                            <span x-show="trialDays > 0" class="inline-flex items-center gap-1 rounded-full bg-emerald-400/20 px-3 py-1 text-[10px] sm:text-[11px] font-extrabold text-emerald-200 ring-1 ring-emerald-300/35">
                                Suscríbete ahora y obtén <span x-text="trialDays"></span> días de prueba gratis
                            </span>
                            <span x-show="isMpSandbox" class="inline-flex items-center rounded-full bg-amber-400/20 px-2.5 py-1 text-[10px] font-bold uppercase tracking-wider text-amber-200 ring-1 ring-amber-300/30">
                                Modo Pruebas / Sandbox
                            </span>
                        </div>
                        <h2 class="font-['Plus_Jakarta_Sans'] text-2xl sm:text-4xl font-extrabold text-white">
                            MiStudio Plus
                        </h2>
                        <p class="text-xs sm:text-sm leading-relaxed text-[#D1D5DB]">
                            Sin letras pequeñas ni límites artificiales. Todo lo que necesitas para profesionalizar tu estudio en una sola membresía con la frecuencia que prefieras.
                        </p>

                        <ul class="grid gap-2 sm:gap-2.5 pt-1 sm:pt-2 text-xs sm:text-sm text-[#E5E7EB] sm:grid-cols-2">
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Agenda y citas ilimitadas</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Especialistas y servicios ilimitados</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Portal personalizado + QR + App PWA</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Vinculación directa de pagos en línea</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Chat privado en tiempo real con clientes</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Calendario 9:16 para historias</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Tienda de productos y pedidos</li>
                            <li class="flex items-center gap-2"><span class="text-[#C5A880] font-bold">✓</span> Tarjetas de lealtad QR y membresías</li>
                        </ul>

                        <div class="pt-3">
                            <a href="<?= $e($basePath) ?>/dossier"
                               class="inline-flex items-center gap-2 rounded-2xl border border-[#C5A880]/45 bg-white/[0.06] px-5 py-2.5 text-xs sm:text-sm font-extrabold text-[#F6F5F2] hover:bg-[#C5A880] hover:text-[#161616] transition">
                                <span>Conoce más sobre MiStudio</span>
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                            </a>
                        </div>
                    </div>

                    <div class="lg:col-span-5">
                        <div class="rounded-3xl bg-white/[0.06] p-4 sm:p-6 text-center ring-1 ring-white/15 backdrop-blur-md">
                            <p class="text-[11px] sm:text-xs font-bold uppercase tracking-widest text-[#C5A880]">Elige tu modalidad</p>
                            <div class="mt-3 grid grid-cols-3 gap-1 sm:gap-1.5 rounded-2xl bg-black/30 p-1">
                                <template x-for="p in plans" :key="'land-plan-' + p.slug">
                                    <button type="button" @click="selectPlan(p.slug)"
                                            class="rounded-xl px-1.5 py-2 text-[11px] sm:px-2 sm:text-xs font-bold transition whitespace-nowrap"
                                            :class="selectedPlanSlug === p.slug ? 'bg-[#C5A880] text-[#121214] shadow-sm' : 'text-[#D1D5DB] hover:text-white'"
                                            x-text="p.billing_label"></button>
                                </template>
                            </div>
                            <div class="mt-4 flex flex-wrap items-baseline justify-center gap-x-1.5 gap-y-0.5">
                                <span class="font-['Plus_Jakarta_Sans'] text-4xl sm:text-5xl font-extrabold text-white" x-text="formatPlanAmount(selectedPlan?.transaction_amount)"></span>
                                <span class="text-xs font-semibold text-[#9CA3AF]" x-text="'MXN / ' + (selectedPlan?.billing_label || '1 Mes')"></span>
                            </div>
                            <p class="mt-2 text-xs text-[#D1D5DB]">Tarjeta débito/crédito o transferencia SPEI.</p>

                            <button type="button" @click="openJoin()"
                                    class="gold-glow mt-5 sm:mt-6 inline-flex w-full items-center justify-center gap-2 rounded-2xl bg-[#C5A880] px-5 py-3.5 sm:px-6 sm:py-4 text-sm font-extrabold text-[#121214] hover:bg-[#D5BC96] active:scale-[0.98] transition">
                                <span>Suscribirme a MiStudio Plus</span>
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                            </button>
                            <p class="mt-3 text-[11px] text-[#9CA3AF]">Activación inmediata al confirmar tu pago.</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <!-- ============================================================ VISTA 2: FLUJO DE SUSCRIPCIÓN Y ONBOARDING (3 PASOS) -->
    <main x-show="joinOpen" x-transition.opacity class="mx-auto w-full max-w-3xl flex-1 px-3 py-5 sm:px-6 sm:py-12">
        <!-- Indicador de pasos -->
        <ol class="mb-5 sm:mb-8 grid grid-cols-3 gap-1.5 sm:gap-2 text-center text-[10px] sm:text-[11px] font-bold">
            <template x-for="(lbl, i) in ['Datos del estudio', 'Suscripción', '¡Activo!']" :key="lbl">
                <li class="flex flex-col items-center gap-1 sm:gap-1.5">
                    <span class="grid h-7 w-7 place-items-center rounded-full text-xs transition"
                          :class="step > i + 1 ? 'bg-emerald-500 text-white' : (step === i + 1 ? 'bg-brand text-brand-contrast shadow-sm' : 'bg-slate-200 text-slate-500')"
                          x-text="step > i + 1 ? '✓' : (i + 1)"></span>
                    <span class="leading-tight" :class="step >= i + 1 ? 'text-slate-900' : 'text-slate-400'" x-text="lbl"></span>
                </li>
            </template>
        </ol>

        <!-- ======================================================== PASO 1: Formulario de Registro o Reanudación -->
        <section x-show="step === 1" class="card p-4 sm:p-8">
            <div class="border-b border-slate-100 pb-4 sm:pb-5">
                <p class="text-[11px] sm:text-xs font-bold uppercase tracking-widest text-brand-ink"
                   x-text="regMode === 'renew' ? 'Paso 1 de 2 · Reanuda tu estudio' : 'Paso 1 de 2 · Crea tu estudio'"></p>
                <h1 class="mt-1 text-xl sm:text-3xl font-extrabold tracking-tight text-slate-900"
                    x-text="regMode === 'renew' ? 'Reanudar mi membresía' : 'Únete a MiStudio'"></h1>
                <p class="mt-1 text-xs sm:text-sm text-slate-500"
                   x-text="regMode === 'renew'
                       ? 'Ingresa las credenciales de tu cuenta anterior. Al completar tu nuevo pago recuperarás tu estudio tal como lo dejaste.'
                       : 'Completa los datos de tu negocio para preparar tu panel administrativo y tu enlace público.'"></p>

                <div class="mt-4 grid grid-cols-2 gap-1.5 rounded-2xl bg-slate-100 p-1 text-xs font-bold">
                    <button type="button" @click="regMode = 'new'; errors = {}"
                            class="rounded-xl py-2 px-3 transition"
                            :class="regMode === 'new' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'">
                        Nuevo estudio
                    </button>
                    <button type="button" @click="regMode = 'renew'; errors = {}"
                            class="rounded-xl py-2 px-3 transition"
                            :class="regMode === 'renew' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'">
                        Ya tengo cuenta · Reanudar
                    </button>
                </div>
            </div>

            <p x-show="errors.general" class="mt-4 rounded-xl bg-rose-50 p-3 text-xs font-semibold text-rose-700" x-text="errors.general"></p>

            <!-- Formulario B: Reanudar cuenta existente con credenciales anteriores -->
            <form x-show="regMode === 'renew'" class="mt-5 sm:mt-6 space-y-4" @submit.prevent="submitRenewal()">
                <div>
                    <label class="label">Correo electrónico de tu estudio</label>
                    <input type="email" class="input" x-model="renewForm.email" required placeholder="tu@estudio.com" autocomplete="username">
                    <p class="field-error" x-show="errors.email" x-text="errors.email"></p>
                </div>
                <div>
                    <label class="label">Contraseña de tu cuenta</label>
                    <input type="password" class="input" x-model="renewForm.password" required placeholder="Tu contraseña anterior" autocomplete="current-password">
                    <p class="field-error" x-show="errors.password" x-text="errors.password"></p>
                </div>
                <div class="flex items-start gap-2.5 rounded-2xl border border-emerald-200 bg-emerald-50/70 p-3.5 text-xs text-emerald-900">
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-700" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                    <span>Conservamos todos tus servicios, citas, clientes, productos, galería y enlace público. En cuanto confirmes tu nuevo pago, tu cuenta se reactiva al instante con tus mismas credenciales.</span>
                </div>
                <button type="submit" class="btn-primary w-full py-3.5 text-sm font-bold shadow-md" :disabled="submitting">
                    <span x-text="submitting ? 'Verificando tu cuenta…' : 'Verificar credenciales y continuar al pago →'"></span>
                </button>
            </form>

            <!-- Formulario A: Registro de nuevo estudio -->
            <form x-show="regMode === 'new'" class="mt-5 sm:mt-6 space-y-4" @submit.prevent="submitRegister()">
                <div>
                    <label class="label">Nombre del negocio</label>
                    <input id="onb-business-name" type="text" class="input" x-model="form.business_name" required maxlength="120" placeholder="Ej. Estudio Luna Nails & Lashes">
                    <p class="mt-1 text-xs text-slate-500 break-all" x-show="previewSlug">
                        Tu enlace público será: <strong class="text-brand-ink" x-text="config.use_subdomains && config.base_domain ? ('https://' + previewSlug + '.' + config.base_domain) : ((config.base_public_prefix || (window.location.origin + '/')) + previewSlug)"></strong>
                    </p>
                    <p class="field-error" x-show="errors.business_name" x-text="errors.business_name"></p>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Nombre del titular</label>
                        <input type="text" class="input" x-model="form.owner_name" required maxlength="120" placeholder="Tu nombre completo">
                        <p class="field-error" x-show="errors.owner_name" x-text="errors.owner_name"></p>
                    </div>
                    <div>
                        <label class="label">Teléfono</label>
                        <div class="flex items-stretch gap-2">
                            <div class="relative shrink-0" x-data="{ open: false, customCode: '' }" @click.outside="open = false" @keydown.escape.window="open = false">
                                <button type="button" @click="open = !open; customCode = form.owner_phone_code.replace(/^\+/, '')"
                                        class="input flex h-full items-center gap-1 sm:gap-1.5 px-2.5 sm:px-3 font-semibold text-slate-800 whitespace-nowrap"
                                        :aria-expanded="open" title="Cambiar lada internacional">
                                    <span class="text-[10px] sm:text-[11px] font-bold uppercase tracking-wide text-slate-400" x-text="selectedPhoneCountry.iso"></span>
                                    <span class="text-xs sm:text-sm" x-text="form.owner_phone_code"></span>
                                    <svg class="h-3.5 w-3.5 text-slate-400 transition-transform duration-150" :class="open && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="m19 9-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" x-transition.origin.top.left class="dropdown-panel left-0 w-56 max-w-[calc(100vw-2.5rem)]">
                                    <div class="max-h-56 overflow-y-auto p-1.5 space-y-0.5">
                                        <template x-for="c in countryCodes" :key="c.iso + c.code">
                                            <button type="button" @click="form.owner_phone_code = c.code; open = false"
                                                    class="dropdown-item text-xs"
                                                    :class="form.owner_phone_code === c.code ? 'bg-soft font-bold text-soft-contrast' : 'text-slate-700 hover:bg-soft/60'">
                                                <span class="inline-flex items-center gap-2 truncate">
                                                    <span class="w-6 text-[10px] font-extrabold uppercase text-slate-400" x-text="c.iso"></span>
                                                    <span class="truncate" x-text="c.name"></span>
                                                </span>
                                                <span class="font-mono text-xs font-bold text-brand-ink" x-text="c.code"></span>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="border-t border-slate-100 p-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="text-xs font-bold text-slate-400">+</span>
                                            <input type="text" inputmode="numeric" maxlength="4"
                                                   class="input py-1.5 text-xs font-mono"
                                                   x-model="customCode" placeholder="Otra lada (ej. 44)"
                                                   @keydown.enter.prevent="setPhoneCode(customCode); open = false">
                                            <button type="button" @click="setPhoneCode(customCode); open = false"
                                                    class="btn-xs ring-brand/40 text-brand-ink hover:bg-soft shrink-0">OK</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <input type="tel" class="input flex-1 min-w-0" x-model="form.owner_phone" required inputmode="tel"
                                   :placeholder="form.owner_phone_code === '+52' ? '55 1234 5678' : 'Número local'">
                        </div>
                        <p class="field-error" x-show="errors.owner_phone" x-text="errors.owner_phone"></p>
                    </div>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label">Correo electrónico</label>
                        <input type="email" class="input" x-model="form.owner_email" required placeholder="tu@estudio.com">
                        <p class="field-error" x-show="errors.owner_email" x-text="errors.owner_email"></p>
                    </div>
                    <div>
                        <label class="label">Confirmar correo electrónico</label>
                        <input type="email" class="input" x-model="form.owner_email_confirm" required placeholder="Repite tu correo">
                        <p class="field-error" x-show="errors.owner_email_confirm" x-text="errors.owner_email_confirm"></p>
                    </div>
                </div>

                <div>
                    <label class="label">Correo de recuperación <span class="normal-case text-slate-400">(recomendado, distinto al principal)</span></label>
                    <input type="email" class="input" x-model="form.owner_recovery_email" placeholder="respaldo@gmail.com">
                    <p class="mt-1 text-[11px] text-slate-400">Sirve para recuperar tu cuenta o confirmar cambios si algún día pierdes acceso a tu correo principal.</p>
                    <p class="field-error" x-show="errors.owner_recovery_email" x-text="errors.owner_recovery_email"></p>
                </div>

                <div class="flex items-start gap-2.5 rounded-2xl border border-brand/30 bg-soft/45 p-3.5 text-xs text-soft-contrast">
                    <svg class="mt-0.5 h-4 w-4 shrink-0 text-brand-ink" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/></svg>
                    <span>Al validarse tu pago en línea, enviaremos automáticamente a este correo tus credenciales de acceso seguro (contraseña temporal modificable).</span>
                </div>

                <label class="flex items-start gap-2.5 text-xs text-slate-600 cursor-pointer select-none">
                    <input type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand" x-model="form.accept_terms" required>
                    <span>Acepto los <button type="button" @click.stop="legalModal = 'terms'" class="font-bold text-slate-900 underline hover:text-brand-ink">Términos y Condiciones</button> y la <button type="button" @click.stop="legalModal = 'privacy'" class="font-bold text-slate-900 underline hover:text-brand-ink">Política de privacidad</button> de MiStudio.</span>
                </label>
                <p class="field-error" x-show="errors.accept_terms" x-text="errors.accept_terms"></p>

                <div x-show="config.turnstile_site_key" class="pt-1">
                    <div id="turnstile-register-widget" class="flex justify-center"></div>
                    <p class="field-error text-center" x-show="errors.turnstile_token" x-text="errors.turnstile_token"></p>
                </div>

                <button type="submit" class="btn-primary w-full py-3.5 text-sm font-bold shadow-md" :disabled="submitting">
                    <span x-text="submitting ? 'Preparando tu suscripción…' : 'Continuar al pago en línea'"></span>
                </button>
            </form>
        </section>

        <!-- ======================================================== PASO 2: Pasarela de Pago de Suscripción -->
        <section x-show="step === 2" class="card p-4 sm:p-8">
            <div class="mb-3">
                <button type="button" @click="step = 1; errors = {}"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-50 hover:text-slate-900 transition">
                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/></svg>
                    <span>Regresar al paso anterior</span>
                </button>
            </div>
            <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 sm:gap-4 border-b border-slate-100 pb-4 sm:pb-5">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-1.5 sm:gap-2">
                        <p class="text-[11px] sm:text-xs font-bold uppercase tracking-widest text-brand-ink">Paso 2 de 2 · Activa tu membresía</p>
                        <span x-show="isMpSandbox" class="badge bg-amber-100 text-amber-800 text-[10px]">Modo Pruebas / Sandbox</span>
                    </div>
                    <h2 class="mt-1 text-xl sm:text-2xl font-extrabold text-slate-900">MiStudio Plus</h2>
                    <p class="mt-0.5 text-xs text-slate-500 truncate">Estudio: <strong class="text-slate-800" x-text="registration?.business_name"></strong></p>
                </div>
                <div class="flex items-baseline justify-between sm:block sm:text-right rounded-2xl bg-slate-50 px-3.5 py-2.5 sm:bg-transparent sm:p-0 shrink-0">
                    <p class="text-2xl sm:text-3xl font-extrabold text-slate-900" x-text="formatPlanAmount(selectedPlan?.transaction_amount || registration?.amount)"></p>
                    <p class="text-xs font-semibold text-slate-500 sm:text-slate-400" x-text="'MXN · ' + (selectedPlan?.billing_label || '1 Mes')"></p>
                </div>
            </div>

            <!-- Selector de frecuencia MiStudio Plus (1 Mes / 3 Meses / 1 Año) -->
            <div class="mt-4 sm:mt-5">
                <div class="flex items-center justify-between gap-2">
                    <p class="text-[11px] sm:text-xs font-bold uppercase tracking-wider text-slate-500">Modalidad de facturación</p>
                    <span x-show="switchingPlan" class="text-[11px] font-semibold text-brand-ink">Actualizando…</span>
                </div>
                <div class="mt-2.5 grid grid-cols-3 gap-1.5 sm:gap-2.5">
                    <template x-for="p in plans" :key="'step2-plan-' + p.slug">
                        <button type="button" @click="selectPlan(p.slug)" :disabled="switchingPlan"
                                class="relative flex flex-col items-center justify-center rounded-2xl border px-1.5 py-2.5 sm:px-3 sm:py-3 text-center transition disabled:opacity-60"
                                :class="selectedPlanSlug === p.slug
                                    ? 'border-brand bg-soft/65 ring-2 ring-brand/25 shadow-xs'
                                    : 'border-slate-200 bg-white hover:bg-slate-50'">
                            <span x-show="p.frequency === 12"
                                  class="absolute -top-2 rounded-full bg-[#1E1E1E] px-2 py-0.5 text-[8px] sm:text-[9px] font-extrabold uppercase tracking-wider text-[#C5A880]">
                                Anual
                            </span>
                            <span class="text-[11px] sm:text-sm font-extrabold text-slate-900" x-text="p.billing_label"></span>
                            <span class="mt-0.5 text-xs sm:text-base font-extrabold text-brand-ink" x-text="formatPlanAmount(p.transaction_amount)"></span>
                            <span class="text-[9px] sm:text-[10px] font-semibold text-slate-400" x-text="p.currency_id"></span>
                        </button>
                    </template>
                </div>
            </div>

            <!-- Selector de método: Tarjeta pago único | Cargo automático MP (SPEI oculto sin eliminar) -->
            <div class="mt-4 sm:mt-5 grid grid-cols-2 gap-1.5 rounded-2xl bg-slate-100 p-1 sm:p-1.5 text-[11px] sm:text-xs font-bold">
                <button type="button" @click="switchPayTab('card')"
                        class="rounded-xl py-2.5 px-2 sm:px-3 transition leading-tight"
                        :class="payTab === 'card' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'">
                    Pago único
                    <span class="block text-[9px] font-medium text-slate-400">Tarjeta / Prueba gratis</span>
                </button>
                <button type="button" @click="switchPayTab('auto')"
                        class="rounded-xl py-2.5 px-2 sm:px-3 transition leading-tight"
                        :class="payTab === 'auto' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'">
                    Automático
                    <span class="block text-[9px] font-medium text-slate-400">Mercado Pago</span>
                </button>
                <button type="button" @click="switchPayTab('spei')"
                        class="hidden rounded-xl py-2.5 px-1.5 sm:px-2.5 transition leading-tight"
                        :class="payTab === 'spei' ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-500 hover:text-slate-800'">
                    SPEI
                    <span class="block text-[9px] font-medium text-slate-400">Transferencia</span>
                </button>
            </div>

            <p x-show="errors.general" class="mt-4 rounded-xl bg-rose-50 p-3 text-xs font-semibold text-rose-700" x-text="errors.general"></p>

            <!-- Tab A: Pago único (Prueba gratis X días para nuevos estudios | Tarjeta pago único en renovaciones) -->
            <div x-show="payTab === 'card'" class="mt-4 sm:mt-5 overflow-x-hidden space-y-3">
                <div x-show="isNewTrialEligible" class="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-4 sm:p-5 text-center space-y-3">
                    <span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-emerald-800">
                        <span x-text="trialDays"></span> días de prueba gratis · $0 hoy
                    </span>
                    <p class="text-sm font-extrabold text-slate-900">
                        Prueba MiStudio gratis durante <span x-text="trialDays"></span> días sin ingresar tarjeta hoy
                    </p>
                    <p class="text-xs text-slate-600 leading-relaxed max-w-md mx-auto">
                        Te enviaremos un recordatorio antes de terminar tu prueba. Al concluir tus <strong x-text="trialDays"></strong> días tendrás <strong>2 días de cortesía</strong> para activar tu plan (<span x-text="formatPlanAmount(selectedPlan?.transaction_amount || 0)"></span>) sin interrupciones; si prefieres no continuar, tu estudio se pausará al terminar esos días.
                    </p>

                    <!-- Paso de verificación OTP por correo obligatorio antes de activar prueba gratis -->
                    <div x-show="!registration?.email_verified" class="space-y-3 pt-1">
                        <div x-show="!trialOtpSent">
                            <p class="text-[11px] text-slate-500 mb-2">
                                Por seguridad, enviaremos un código de 6 dígitos a <strong x-text="registration?.owner_email"></strong> para confirmar tu correo.
                            </p>
                            <button type="button" @click="requestTrialOtp()" :disabled="trialOtpLoading"
                                    class="btn-primary mt-1 w-full sm:w-auto px-6 py-3">
                                <span x-text="trialOtpLoading ? 'Enviando código…' : ('Verificar correo y activar ' + trialDays + ' días gratis →')"></span>
                            </button>
                        </div>

                        <div x-show="trialOtpSent" class="mx-auto max-w-xs space-y-3 rounded-2xl border border-emerald-200 bg-white p-4 text-left">
                            <p class="text-xs text-slate-600">
                                Ingresa el código de 6 dígitos que enviamos a <strong class="break-all" x-text="registration?.owner_email"></strong>:
                            </p>
                            <input type="text" inputmode="numeric" maxlength="6" autocomplete="one-time-code"
                                   class="input text-center text-lg font-extrabold tracking-[0.35em]"
                                   x-model="trialOtpCode" placeholder="000000">
                            <p class="field-error" x-show="errors.code" x-text="errors.code"></p>
                            <div x-show="config.turnstile_site_key">
                                <div id="turnstile-trial-widget" class="flex justify-center"></div>
                                <p class="field-error text-center" x-show="errors.turnstile_token" x-text="errors.turnstile_token"></p>
                            </div>
                            <button type="button" @click="verifyAndStartTrial()" :disabled="startingTrial || (trialOtpCode || '').trim().length < 6"
                                    class="btn-primary w-full py-2.5 text-xs">
                                <span x-text="startingTrial ? 'Verificando y activando…' : ('Confirmar código y activar ' + trialDays + ' días gratis →')"></span>
                            </button>
                            <div class="text-center">
                                <button type="button" @click="requestTrialOtp()" :disabled="trialOtpLoading"
                                        class="text-[11px] font-semibold text-brand-ink hover:underline">
                                    <span x-text="trialOtpLoading ? 'Reenviando…' : '¿No llegó? Reenviar código'"></span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div x-show="registration?.email_verified" class="space-y-3 pt-1">
                        <div x-show="config.turnstile_site_key">
                            <div id="turnstile-trial-widget-verified" class="flex justify-center"></div>
                            <p class="field-error text-center" x-show="errors.turnstile_token" x-text="errors.turnstile_token"></p>
                        </div>
                        <button type="button" @click="startFreeTrial()" :disabled="startingTrial"
                                class="btn-primary mt-1 w-full sm:w-auto px-6 py-3">
                            <span x-text="startingTrial ? 'Activando tu estudio…' : ('Activar mis ' + trialDays + ' días gratis ahora →')"></span>
                        </button>
                    </div>
                </div>

                <div x-show="!isNewTrialEligible" class="space-y-3">
                    <div class="rounded-2xl border border-slate-200 bg-slate-50/80 px-3.5 py-2.5 text-[11px] text-slate-600 leading-relaxed">
                        <strong class="text-slate-800">Pago único con débito o crédito:</strong> activa tu periodo al instante sin cargos sorpresa. Te avisaremos por correo y en tu panel antes de vencer para renovar en 1 clic.
                    </div>

                    <div id="mp-card-brick-container" class="min-h-[220px]"></div>
                    <p x-show="brickError" class="mt-3 rounded-xl bg-amber-50 p-3 text-xs text-amber-800" x-text="brickError"></p>
                </div>
            </div>

            <!-- Tab B: Cargo automático oficial de Mercado Pago (init_point con 3DS / saldo MP / tarjetas guardadas) -->
            <div x-show="payTab === 'auto'" class="mt-4 sm:mt-5 space-y-4">
                <div x-show="autoCheckoutChecking" class="rounded-2xl border border-brand/35 bg-soft/45 p-5 text-center space-y-2">
                    <p class="text-sm font-extrabold text-slate-900">Verificando autorización de Mercado Pago…</p>
                    <p class="text-xs text-slate-600">En unos segundos activaremos tu estudio automáticamente.</p>
                </div>

                <div x-show="!autoCheckoutChecking" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5 text-center space-y-3">
                    <span class="inline-flex items-center rounded-full bg-sky-100 px-3 py-1 text-[10px] font-extrabold uppercase tracking-wider text-sky-800"
                          x-text="(trialDays > 0 && !registration?.is_renewal && regMode !== 'renew') ? (trialDays + ' días gratis · $0 hoy · Cancela cuando quieras') : 'Renovación automática · Cancela cuando quieras'">
                    </span>
                    <p class="text-sm font-extrabold text-slate-900">
                        <template x-if="trialDays > 0 && !registration?.is_renewal && regMode !== 'renew'">
                            <span>Empieza tus <span x-text="trialDays"></span> días de prueba gratis (hoy pagas $0)</span>
                        </template>
                        <template x-if="trialDays <= 0 || registration?.is_renewal || regMode === 'renew'">
                            <span>
                                Activa tu suscripción de <span x-text="selectedPlan?.billing_label || '1 Mes'"></span>
                                (<span x-text="formatPlanAmount(selectedPlan?.transaction_amount || 0)"></span>)
                            </span>
                        </template>
                    </p>
                    <p class="text-xs text-slate-600 leading-relaxed max-w-md mx-auto">
                        <template x-if="trialDays > 0 && !registration?.is_renewal && regMode !== 'renew'">
                            <span>
                                Te llevaremos a <strong>Mercado Pago</strong> para autorizar tu método de pago sin cobrarte hoy. Al terminar tus <strong x-text="trialDays"></strong> días de prueba se cobrará automáticamente <strong x-text="formatPlanAmount(selectedPlan?.transaction_amount || 0)"></strong> cada <strong x-text="selectedPlan?.billing_label || '1 Mes'"></strong>.
                            </span>
                        </template>
                        <template x-if="trialDays <= 0 || registration?.is_renewal || regMode === 'renew'">
                            <span>
                                Te llevaremos a la pantalla oficial de <strong>Mercado Pago</strong>, donde podrás autorizar el cargo automático con tu <strong>saldo de Mercado Pago</strong>, tarjetas guardadas o tarjeta de crédito/débito. Al terminar regresarás automáticamente a tu panel activo.
                            </span>
                        </template>
                    </p>
                    <button type="button" @click="startAutoCheckout()" :disabled="autoCheckoutBusy"
                            class="btn-primary mt-1 w-full sm:w-auto px-6 py-3">
                        <span x-text="autoCheckoutBusy ? 'Abriendo Mercado Pago…' : ((trialDays > 0 && !registration?.is_renewal && regMode !== 'renew') ? ('Iniciar ' + trialDays + ' días gratis en Mercado Pago ↗') : 'Activar cargo automático en Mercado Pago ↗')"></span>
                    </button>
                </div>
            </div>

            <!-- Tab B: Transferencia bancaria SPEI / CLABE -->
            <div x-show="payTab === 'spei'" class="mt-4 sm:mt-5 space-y-4">
                <div x-show="!speiData" class="rounded-2xl border border-slate-200 bg-slate-50 p-4 sm:p-5 text-center">
                    <p class="text-sm font-bold text-slate-900">Paga desde tu banca móvil con transferencia SPEI</p>
                    <p class="mt-1 text-xs text-slate-500">Generaremos una CLABE única para tu pago en línea. En cuanto detectemos tu transferencia, tu cuenta y tu panel se activarán automáticamente.</p>
                    <button type="button" @click="generateSpei()" :disabled="submitting" class="btn-primary mt-4 w-full sm:w-auto px-6 py-3">
                        <span x-text="submitting ? 'Generando datos SPEI…' : 'Generar CLABE SPEI'"></span>
                    </button>
                </div>

                <div x-show="speiData" class="rounded-2xl border border-brand/40 bg-soft/45 p-4 sm:p-5 space-y-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="badge bg-amber-100 text-amber-800">Esperando confirmación del pago…</span>
                        <span class="text-xs font-semibold text-slate-500" x-text="speiData?.bank || 'STP / Transferencia SPEI'"></span>
                    </div>
                    <div x-show="speiData?.clabe" class="rounded-xl bg-white p-3 sm:p-3.5 ring-1 ring-slate-200">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">CLABE interbancaria</p>
                        <div class="mt-1 flex items-center justify-between gap-2">
                            <span class="font-mono text-sm sm:text-base font-extrabold text-slate-900 break-all" x-text="speiData?.clabe"></span>
                            <button type="button" @click="copyText(speiData?.clabe, 'CLABE copiada')" class="btn-xs shrink-0 ring-brand/40 text-brand-ink hover:bg-soft">Copiar</button>
                        </div>
                    </div>
                    <div x-show="speiData?.reference" class="flex flex-wrap items-center justify-between gap-1 text-xs text-slate-600">
                        <span>Referencia:</span>
                        <strong class="font-mono text-slate-900 break-all" x-text="speiData?.reference"></strong>
                    </div>
                    <a x-show="speiData?.ticket_url" :href="speiData?.ticket_url" target="_blank" rel="noopener" class="btn-light w-full py-2.5 text-xs">
                        Ver ficha oficial de pago
                    </a>
                    <p class="text-center text-xs text-slate-500">Esta pantalla se actualizará automáticamente al validarse tu pago.</p>
                </div>
            </div>
        </section>

        <!-- ======================================================== PASO 3: ¡Pago validado! Mensaje + Acceso al Login/Panel -->
        <section x-show="step === 3" class="card p-5 sm:p-10 text-center">
            <div class="mx-auto grid h-14 w-14 sm:h-16 sm:w-16 place-items-center rounded-full bg-emerald-100 text-emerald-700 shadow-sm">
                <svg class="h-8 w-8 sm:h-9 sm:w-9" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5"><path stroke-linecap="round" stroke-linejoin="round" d="m5 13 4 4L19 7"/></svg>
            </div>
            <p class="mt-4 text-[11px] sm:text-xs font-extrabold uppercase tracking-widest text-brand-ink">Membresía MiStudio Activa</p>
            <h2 class="mt-1 text-xl sm:text-3xl font-extrabold text-slate-900"
                x-text="(registration?.is_renewal || regMode === 'renew') ? '¡Cuenta reanudada! Tu estudio está activo de nuevo' : '¡Pago validado! Ya eres miembro oficial'"></h2>
            <p class="mx-auto mt-2 max-w-lg text-xs sm:text-sm leading-relaxed text-slate-600"
               x-text="(registration?.is_renewal || regMode === 'renew')
                   ? 'Tu estudio se reactivó con todos tus datos, servicios y configuraciones intactas. Ingresa a tu Panel Administrativo con tus mismas credenciales.'
                   : (activation?.redirect_message || 'Tu estudio ya está activo. Revisa tu correo electrónico para ver tus credenciales de acceso e ingresa a tu Panel Administrativo.')"></p>

            <div class="mx-auto mt-5 sm:mt-6 max-w-md space-y-2.5 rounded-2xl border border-slate-200 bg-slate-50 p-3.5 sm:p-4 text-left text-xs">
                <div>
                    <p class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Acceso a tu Panel Administrativo</p>
                    <p class="mt-0.5 break-all font-mono text-[11px] sm:text-xs font-bold text-slate-900" x-text="activation?.entry_url || activation?.admin_url"></p>
                </div>
                <div class="border-t border-slate-200/80 pt-2.5">
                    <p class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">Enlace público para tus clientes</p>
                    <p class="mt-0.5 break-all font-mono text-[11px] sm:text-xs font-semibold text-brand-ink" x-text="activation?.public_url"></p>
                </div>
                <div x-show="activation?.payment_id || activation?.mp_preapproval_id" class="border-t border-slate-200/80 pt-2.5">
                    <p class="text-[10px] sm:text-xs font-bold uppercase tracking-wider text-slate-400">ID de pago (payment_id)</p>
                    <div class="mt-1 flex items-center justify-between gap-2">
                        <span class="break-all font-mono text-xs sm:text-sm font-extrabold text-emerald-700" x-text="activation?.payment_id || activation?.mp_preapproval_id"></span>
                        <button type="button" @click="copyText(activation?.payment_id || activation?.mp_preapproval_id, 'payment_id copiado')" class="btn-xs shrink-0 ring-brand/40 text-brand-ink hover:bg-soft">Copiar</button>
                    </div>
                </div>
            </div>

            <div class="mx-auto mt-5 sm:mt-6 flex max-w-md flex-col gap-2.5">
                <a :href="activation?.entry_url || activation?.admin_url || '#'" class="btn-primary w-full py-3.5 text-xs sm:text-sm font-extrabold shadow-lg">
                    <span x-text="activation?.auth_via_id ? 'Iniciar sesión en mi Panel Administrativo' : 'Ingresar a mi Panel Administrativo'"></span>
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                </a>
                <p x-show="redirectCountdown > 0" class="text-xs text-slate-500">
                    Te redirigiremos automáticamente en <strong class="text-slate-800" x-text="redirectCountdown + 's'"></strong> ·
                    <button type="button" @click="cancelAutoRedirect()" class="font-semibold text-brand-ink hover:underline">Permanecer aquí</button>
                </p>
            </div>
        </section>
    </main>

    <!-- ============================================================ PIE DE PÁGINA OFICIAL -->
    <footer class="border-t border-[#C5A880]/20 bg-[#121214] py-6 text-[11px] text-[#9CA3AF]"
            style="padding-bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px));">
        <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-3 px-4 text-center sm:flex-row sm:px-6 sm:text-left">
            <div class="flex flex-col items-center gap-1 sm:flex-row sm:gap-3">
                <p>© <?= date('Y') ?> <strong class="font-semibold text-[#FAF8F5]">MiStudio</strong> · Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V.</p>
                <span class="hidden sm:inline text-white/20">·</span>
                <a href="<?= $e($basePath) ?>/dossier" class="font-semibold text-[#FAF8F5] hover:text-[#C5A880] transition">Conoce más</a>
                <span class="hidden sm:inline text-white/20">·</span>
                <button type="button" @click="legalModal = 'terms'" class="font-semibold text-[#FAF8F5] hover:text-[#C5A880] transition">Términos y Condiciones</button>
                <span class="hidden sm:inline text-white/20">·</span>
                <a href="mailto:contacto@mistudio.style" class="font-semibold text-[#C5A880] hover:text-white transition">contacto@mistudio.style</a>
            </div>
            <a href="https://nagualstudio.tech/" target="_blank" rel="noopener noreferrer"
               class="inline-flex items-center gap-2 opacity-85 hover:opacity-100 transition">
                <span>Respaldado por</span>
                <img src="<?= $e($basePath) ?>/assets/brand/nagual-footer.png" alt="Nagual Tech Studio" class="h-4 w-auto object-contain">
            </a>
        </div>
    </footer>

    <!-- ============================================================ MODAL LEGAL (Términos y Condiciones / Privacidad) -->
    <div x-show="legalModal" x-cloak x-transition.opacity
         class="fixed inset-0 z-[75] flex items-end sm:items-center justify-center bg-[#121214]/70 p-0 sm:p-4 backdrop-blur-sm"
         @click.self="legalModal = null" @keydown.escape.window="legalModal = null">
        <div class="flex max-h-[88dvh] w-full sm:max-w-xl flex-col overflow-hidden rounded-t-3xl sm:rounded-3xl bg-white shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                <div>
                    <h2 class="text-base sm:text-lg font-extrabold text-slate-900"
                        x-text="legalModal === 'privacy' ? 'Política de Privacidad' : 'Términos y Condiciones de MiStudio'"></h2>
                    <p class="text-xs text-slate-500">Operado por Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio)</p>
                </div>
                <button type="button" @click="legalModal = null" class="grid h-9 w-9 shrink-0 place-items-center rounded-xl text-slate-400 hover:bg-slate-100" aria-label="Cerrar">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="flex-1 overflow-y-auto px-5 py-4 sm:px-6 text-xs sm:text-sm leading-relaxed text-slate-600 space-y-3">
                <template x-if="legalModal === 'terms'">
                    <div class="space-y-3">
                        <p><strong>1. Licencia y suscripción:</strong> El acceso al Panel Administrativo y Portal Público de <strong class="text-slate-800">MiStudio</strong> se otorga bajo suscripción activa (o periodo de prueba/cortesía autorizado). La falta de pago o cancelación puede suspender el acceso hasta regularizar la cuenta.</p>
                        <p><strong>2. Responsabilidad del Estudio:</strong> El titular del negocio es responsable de sus servicios, disponibilidad, precios, calidad de atención, entrega de productos y cumplimiento fiscal ante sus clientes finales.</p>
                        <div class="rounded-2xl border border-amber-200 bg-amber-50/75 p-3.5 text-amber-950 space-y-2">
                            <p class="font-extrabold text-slate-900">3. Procesamiento de Pagos en Línea y Comisiones de Terceros</p>
                            <ul class="ml-4 list-disc space-y-1.5">
                                <li><strong>Intermediación tecnológica:</strong> MiStudio proporciona la infraestructura tecnológica para gestionar reservas y ventas, pero no retiene ni procesa directamente los fondos de las ventas del Estudio; los pagos en línea se acreditan directamente en la cuenta de <strong>Mercado Pago</strong> vinculada por el Administrador.</li>
                                <li><strong>Comisiones exclusivas de Mercado Pago (0% para MiStudio / Nagual Tech Studio):</strong> Cada transacción aprobada en línea está sujeta a las tarifas y comisiones vigentes establecidas y cobradas <strong>única y exclusivamente por Mercado Pago México</strong> (como referencia estándar de Checkout Pro: entre <strong>2.95% y 3.49% + $4.00 MXN + 16% de IVA</strong> sobre la comisión según el plazo de liberación de dinero elegido en la cuenta del Estudio, más las sobretasas aplicables en caso de activar Meses Sin Intereses). <strong>Ni MiStudio ni Desarrollo Tecnológico de Antequera S.A.S. de C.V. (Nagual Tech Studio) cobran, retienen ni perciben comisión o porcentaje alguno sobre las ventas del Estudio.</strong></li>
                                <li><strong>Responsabilidad en fijación de precios:</strong> Es responsabilidad exclusiva del Administrador del Estudio contemplar dichas comisiones y retenciones fiscales aplicables al establecer los precios al público de sus servicios, membresías y productos dentro de la plataforma.</li>
                            </ul>
                        </div>
                        <p><strong>4. Soporte y contacto:</strong> Para soporte técnico, facturación o aclaraciones escribe a <a href="mailto:contacto@mistudio.style" class="font-bold text-brand-ink underline">contacto@mistudio.style</a>.</p>
                    </div>
                </template>
                <template x-if="legalModal === 'privacy'">
                    <div class="space-y-3">
                        <p>Los datos comerciales registrados en <strong>MiStudio</strong> se utilizan exclusivamente para provisionar tu estudio, gestionar tu suscripción y operar tu agenda en línea con aislamiento estricto por negocio.</p>
                        <p>Las credenciales OAuth de Mercado Pago se almacenan cifradas en el servidor (AES-256-GCM) y nunca se exponen públicamente. Para dudas de privacidad escribe a <a href="mailto:contacto@mistudio.style" class="font-bold text-brand-ink underline">contacto@mistudio.style</a>.</p>
                    </div>
                </template>
            </div>
            <div class="border-t border-slate-100 px-5 py-3.5 sm:px-6 flex justify-end">
                <button type="button" @click="legalModal = null" class="btn-primary min-h-[42px] px-6 text-xs font-bold">Entendido</button>
            </div>
        </div>
    </div>

    <!-- Toast unificado (parte superior con cierre táctil) -->
    <div x-show="toast"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 -translate-y-3"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 translate-y-0"
         x-transition:leave-end="opacity-0 -translate-y-3"
         class="pointer-events-none fixed inset-x-4 z-[80] flex justify-center sm:left-auto sm:right-5 sm:justify-end"
         style="top: calc(0.75rem + env(safe-area-inset-top, 0px));">
        <div class="pointer-events-auto flex max-w-md items-center gap-2.5 rounded-2xl bg-[#1E1E1E]/95 pl-4 pr-2 py-2 text-sm font-medium text-white shadow-2xl ring-1 ring-white/10 backdrop-blur-md">
            <span class="flex-1 leading-snug" x-text="toast"></span>
            <button type="button" @click="toast = null"
                    class="grid h-8 w-8 shrink-0 place-items-center rounded-xl text-white/75 hover:bg-white/15 hover:text-white transition"
                    aria-label="Cerrar notificación">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
    </div>
</div>

<script src="<?= $e($basePath) ?>/assets/js/onboarding.js?v=<?= $assetVer ?? '10' ?>"></script>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
</body>
</html>
