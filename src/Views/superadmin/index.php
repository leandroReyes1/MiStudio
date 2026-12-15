<?php
/**
 * Panel privado MiStudio Control (https://control.mistudio.style)
 *
 * @var array<string, mixed> $tenant
 * @var string               $title
 * @var string               $basePath
 * @var array<string, mixed> $appConfig
 * @var callable             $e
 */
$assetVer = (string) ($appConfig['appVersion'] ?? '1');
?>
<!doctype html>
<html lang="es" class="dark">
<head>
    <?php require dirname(__DIR__) . '/layouts/head.php'; ?>
</head>
<body class="min-h-screen !bg-[#0D0D10] !text-zinc-100 antialiased selection:bg-[#C5A880]/30 selection:text-white" x-data="superAdminApp()" x-init="init()" x-effect="syncBodyScroll()">

    <!-- Toast flotante -->
    <div x-show="toast.show" x-cloak x-transition
         class="fixed bottom-4 right-4 left-4 sm:left-auto z-[80] max-w-md rounded-2xl border px-4 py-3 text-sm font-medium shadow-2xl backdrop-blur-xl"
         :class="toast.type === 'error' ? 'bg-rose-950/90 border-rose-500/40 text-rose-100' : 'bg-[#18181D]/95 border-[#C5A880]/40 text-zinc-100'">
        <div class="flex items-start gap-2.5">
            <span class="mt-0.5 inline-block h-2 w-2 shrink-0 rounded-full"
                  :class="toast.type === 'error' ? 'bg-rose-400' : 'bg-emerald-400'"></span>
            <p class="leading-snug" x-text="toast.text"></p>
        </div>
    </div>

    <!-- Estado 1: Verificando sesión -->
    <div x-show="authState === 'checking'" class="min-h-screen grid place-items-center p-6">
        <div class="text-center space-y-3">
            <div class="mx-auto h-10 w-10 rounded-full border-2 border-[#C5A880]/30 border-t-[#C5A880] animate-spin"></div>
            <p class="text-sm text-zinc-400">Verificando acceso privado…</p>
        </div>
    </div>

    <!-- Estado 2: Login privado con ID -->
    <div x-show="authState === 'login'" x-cloak class="min-h-screen grid place-items-center px-4 py-10">
        <div class="w-full max-w-md rounded-3xl border border-white/10 bg-[#15151A] p-6 sm:p-8 shadow-2xl">
            <div class="flex items-center gap-3 mb-6">
                <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio" class="h-11 w-11 rounded-2xl border border-[#C5A880]/30">
                <div>
                    <div class="flex items-center gap-2">
                        <h1 class="text-lg font-bold tracking-tight text-white">MiStudio Control</h1>
                        <span class="rounded-full bg-[#C5A880]/15 border border-[#C5A880]/30 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-[#E8D5B7]">Privado</span>
                    </div>
                    <p class="text-xs text-zinc-400">Gestión de suscriptores y plataforma</p>
                </div>
            </div>

            <form @submit.prevent="submitLogin()" class="space-y-4">
                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1.5">Correo de tu cuenta ID</label>
                    <input type="email" x-model="loginForm.identifier" required autocomplete="username"
                           placeholder="tu-correo@dominio.com"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white placeholder-zinc-500 focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>
                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1.5">Contraseña</label>
                    <div class="relative">
                        <input :type="showPassword ? 'text' : 'password'" x-model="loginForm.password" required autocomplete="current-password"
                               placeholder="••••••••"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 pr-16 text-sm text-white placeholder-zinc-500 focus:border-[#C5A880] focus:ring-[#C5A880]">
                        <button type="button" @click="showPassword = !showPassword"
                                class="absolute right-2.5 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-400 hover:text-white">
                            <span x-text="showPassword ? 'Ocultar' : 'Ver'"></span>
                        </button>
                    </div>
                </div>

                <div x-show="authError" x-cloak class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs text-rose-200" x-text="authError"></div>

                <button type="submit" :disabled="loginBusy"
                        class="w-full rounded-xl bg-[#C5A880] px-4 py-2.5 text-sm font-semibold text-[#111113] transition hover:bg-[#d2b894] disabled:opacity-60">
                    <span x-text="loginBusy ? 'Validando acceso…' : 'Ingresar con ID'"></span>
                </button>
            </form>

            <p class="mt-5 text-center text-[11px] text-zinc-500">
                Acceso restringido únicamente a cuentas autorizadas en <code class="text-zinc-400">SUPERADMIN_EMAILS</code>.
            </p>
        </div>
    </div>

    <!-- Estado 3: Sesión válida en ID pero sin permiso SuperAdmin -->
    <div x-show="authState === 'forbidden'" x-cloak class="min-h-screen grid place-items-center px-4 py-10">
        <div class="w-full max-w-md rounded-3xl border border-rose-500/25 bg-[#15151A] p-7 text-center shadow-2xl space-y-4">
            <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-rose-500/15 border border-rose-500/30 text-rose-300 text-xl font-bold">!</div>
            <h1 class="text-lg font-bold text-white">Acceso restringido</h1>
            <p class="text-sm text-zinc-400 leading-relaxed" x-text="forbiddenMessage"></p>
            <div class="pt-2 flex flex-col sm:flex-row gap-2.5 justify-center">
                <button type="button" @click="logout()"
                        class="rounded-xl bg-white/10 hover:bg-white/15 px-4 py-2.5 text-sm font-semibold text-white transition">
                    Cambiar de cuenta
                </button>
                <a href="https://mistudio.style"
                   class="rounded-xl border border-white/10 px-4 py-2.5 text-sm font-medium text-zinc-300 hover:bg-white/5 transition">
                    Ir a MiStudio
                </a>
            </div>
        </div>
    </div>

    <!-- Estado 4: Panel MiStudio Control -->
    <div x-show="authState === 'ready'" x-cloak class="min-h-screen flex flex-col">
        <!-- Topbar -->
        <header class="sticky top-0 z-30 border-b border-white/10 bg-[#0D0D10]/85 backdrop-blur-xl">
            <div class="mx-auto max-w-7xl px-3 sm:px-6 h-16 flex items-center justify-between gap-3">
                <div class="flex items-center gap-2.5 min-w-0">
                    <img src="<?= $e($basePath) ?>/assets/brand/app-icon-192.png" alt="MiStudio" class="h-9 w-9 rounded-xl border border-[#C5A880]/30 shrink-0">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-bold tracking-tight text-white text-sm sm:text-base truncate">MiStudio Control</span>
                            <span class="hidden sm:inline-flex items-center rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                  :class="mpIsSandbox ? 'bg-amber-500/15 border-amber-500/30 text-amber-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                                  x-text="mpIsSandbox ? 'MP Sandbox' : 'MP Producción'"></span>
                        </div>
                        <p class="text-[11px] text-zinc-400 truncate" x-text="user?.email || ''"></p>
                    </div>
                </div>

                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="openCreate()"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#C5A880] hover:bg-[#d2b894] px-3 sm:px-3.5 py-2 text-xs sm:text-sm font-semibold text-[#111113] transition">
                        <span>+</span>
                        <span class="hidden sm:inline">Nuevo suscriptor</span>
                        <span class="sm:hidden">Alta</span>
                    </button>
                    <button type="button" @click="loadOverview()" :disabled="loading"
                            title="Actualizar datos"
                            class="rounded-xl border border-white/10 bg-white/5 hover:bg-white/10 px-2.5 py-2 text-xs font-medium text-zinc-200 transition">
                        <span class="inline-block" :class="loading ? 'animate-spin' : ''">↻</span>
                    </button>
                    <button type="button" @click="logout()"
                            class="rounded-xl border border-white/10 hover:bg-white/10 px-2.5 sm:px-3 py-2 text-xs font-medium text-zinc-300 transition">
                        Salir
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-7xl flex-1 px-3 sm:px-6 py-5 sm:py-7 space-y-6">
            <!-- Tabs -->
            <div class="flex items-center justify-between gap-3 flex-wrap">
                <div class="inline-flex rounded-2xl border border-white/10 bg-[#15151A] p-1">
                    <button type="button" @click="tab = 'subscribers'"
                            class="rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold transition"
                            :class="tab === 'subscribers' ? 'bg-[#C5A880] text-[#111113]' : 'text-zinc-400 hover:text-white'">
                        Suscriptores (<span x-text="stats.total"></span>)
                    </button>
                    <button type="button" @click="tab = 'plans'"
                            class="rounded-xl px-4 py-2 text-xs sm:text-sm font-semibold transition"
                            :class="tab === 'plans' ? 'bg-[#C5A880] text-[#111113]' : 'text-zinc-400 hover:text-white'">
                        Planes y Precios
                    </button>
                </div>

                <div class="sm:hidden">
                    <span class="inline-flex items-center rounded-full border px-2.5 py-1 text-[11px] font-semibold"
                          :class="mpIsSandbox ? 'bg-amber-500/15 border-amber-500/30 text-amber-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                          x-text="mpIsSandbox ? 'MP Sandbox' : 'MP Producción'"></span>
                </div>
            </div>

            <!-- ================= TAB 1: SUSCRIPTORES ================= -->
            <section x-show="tab === 'subscribers'" class="space-y-5">
                <!-- KPIs -->
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5 sm:gap-3.5">
                    <div class="rounded-2xl border border-white/10 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-zinc-400">Estudios totales</p>
                        <p class="mt-1 text-2xl font-bold text-white" x-text="stats.total"></p>
                    </div>
                    <div class="rounded-2xl border border-emerald-500/20 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-emerald-300/80">Activos (pago)</p>
                        <p class="mt-1 text-2xl font-bold text-emerald-300" x-text="stats.active"></p>
                    </div>
                    <div class="rounded-2xl border border-[#C5A880]/25 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-[#E8D5B7]/80">Cortesías</p>
                        <p class="mt-1 text-2xl font-bold text-[#E8D5B7]" x-text="stats.courtesy"></p>
                    </div>
                    <div class="rounded-2xl border border-amber-500/20 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-amber-300/80">Por vencer / Vencidos</p>
                        <p class="mt-1 text-2xl font-bold text-amber-300" x-text="(stats.expiring_soon || 0) + (stats.expired || 0)"></p>
                    </div>
                    <div class="rounded-2xl border border-rose-500/20 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-rose-300/80">Inactivos</p>
                        <p class="mt-1 text-2xl font-bold text-rose-300" x-text="stats.suspended_cancelled"></p>
                    </div>
                    <div class="rounded-2xl border border-white/10 bg-[#15151A] p-3.5 sm:p-4">
                        <p class="text-[11px] text-zinc-400">Cobrado este mes</p>
                        <p class="mt-1 text-xl sm:text-2xl font-bold text-white truncate" x-text="formatMoney(stats.revenue_month)"></p>
                        <p class="text-[10px] text-zinc-500 truncate">Total: <span x-text="formatMoney(stats.revenue_total)"></span></p>
                    </div>
                </div>

                <!-- Filtros y búsqueda -->
                <div class="flex flex-col md:flex-row gap-3 md:items-center md:justify-between">
                    <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1 md:pb-0">
                        <template x-for="opt in [
                            { id: 'all', label: 'Todos' },
                            { id: 'active', label: 'Activos' },
                            { id: 'courtesy', label: 'Cortesía' },
                            { id: 'expiring', label: 'Por vencer' },
                            { id: 'inactive', label: 'Suspendidos / Cancelados' }
                        ]" :key="opt.id">
                            <button type="button" @click="setStatusFilter(opt.id)"
                                    class="shrink-0 rounded-full border px-3 py-1.5 text-xs font-medium transition"
                                    :class="filters.status === opt.id
                                        ? 'bg-[#C5A880]/20 border-[#C5A880]/50 text-[#E8D5B7]'
                                        : 'bg-[#15151A] border-white/10 text-zinc-400 hover:text-white'">
                                <span x-text="opt.label"></span>
                            </button>
                        </template>
                    </div>

                    <div class="relative w-full md:w-80">
                        <input type="search" x-model="filters.q" @input="onSearchInput()"
                               placeholder="Buscar negocio, slug, correo o teléfono…"
                               class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3.5 py-2 text-sm text-white placeholder-zinc-500 focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                </div>

                <!-- Vacío -->
                <div x-show="!loading && subscribers.length === 0" x-cloak
                     class="rounded-3xl border border-dashed border-white/15 bg-[#15151A]/60 p-10 text-center space-y-2">
                    <p class="text-sm font-medium text-zinc-300">No hay suscriptores con ese filtro.</p>
                    <p class="text-xs text-zinc-500">Puedes crear uno manualmente con el botón «Nuevo suscriptor».</p>
                </div>

                <!-- Vista Móvil / Tablet (tarjetas) -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 lg:hidden" x-show="subscribers.length > 0">
                    <template x-for="sub in subscribers" :key="sub.id">
                        <article class="rounded-2xl border border-white/10 bg-[#15151A] p-4 space-y-3">
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <h3 class="font-semibold text-white truncate" x-text="sub.name"></h3>
                                    <p class="text-xs text-[#C5A880] truncate" x-text="sub.slug + '.mistudio.style'"></p>
                                </div>
                                <span class="shrink-0 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                      :class="statusBadgeClass(sub.subscription_status)"
                                      x-text="statusLabel(sub.subscription_status)"></span>
                            </div>

                            <div class="text-xs text-zinc-400 space-y-1">
                                <p class="truncate"><span class="text-zinc-500">Dueño:</span> <span class="text-zinc-200" x-text="sub.owner_name || '—'"></span></p>
                                <p class="truncate"><span class="text-zinc-500">Correo:</span> <span class="text-zinc-300" x-text="sub.owner_email || '—'"></span></p>
                                <div class="flex flex-wrap items-center gap-2 pt-1">
                                    <span class="rounded-lg bg-white/5 border border-white/10 px-2 py-0.5 text-[11px] text-zinc-200" x-text="'Plan: ' + sub.plan_label"></span>
                                    <span class="rounded-lg px-2 py-0.5 text-[11px] font-medium"
                                          :class="sub.is_expired ? 'bg-rose-500/15 text-rose-300' : (sub.is_expiring_soon ? 'bg-amber-500/15 text-amber-300' : 'bg-white/5 text-zinc-300')"
                                          x-text="daysLabel(sub)"></span>
                                    <span x-show="sub.billing_label" class="rounded-lg border px-2 py-0.5 text-[11px] font-medium"
                                          :class="billingBadgeClass(sub.billing_type)"
                                          x-text="sub.billing_label"></span>
                                    <span x-show="sub.mp_connected" class="rounded-lg bg-sky-500/15 text-sky-300 px-2 py-0.5 text-[11px]">MP conectado</span>
                                </div>
                                <p class="text-[11px] text-zinc-500">
                                    Vence: <span class="text-zinc-300" x-text="formatDate(sub.subscription_expires_at)"></span> · Pagado: <span class="text-zinc-200" x-text="formatMoney(sub.total_paid)"></span>
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-white/10">
                                <button type="button" @click="openRecordPayment(sub)"
                                        class="flex-1 rounded-xl border border-emerald-500/35 bg-emerald-500/15 hover:bg-emerald-500/25 px-3 py-2 text-xs font-semibold text-emerald-300 transition">
                                    Pagado
                                </button>
                                <button type="button" @click="openManage(sub)"
                                        class="rounded-xl bg-[#C5A880] hover:bg-[#d2b894] p-2 text-[#111113] transition"
                                        title="Editar suscriptor" aria-label="Editar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>
                                </button>
                                <button type="button" @click="deleteSubscriber(sub)"
                                        class="rounded-xl border border-rose-500/35 bg-rose-500/10 hover:bg-rose-500/25 p-2 text-rose-300 transition"
                                        title="Eliminar estudio permanentemente" aria-label="Eliminar">
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                </button>
                                <button type="button" @click="openPayments(sub)"
                                        class="rounded-xl border border-white/10 bg-white/5 hover:bg-white/10 px-3 py-2 text-xs font-medium text-zinc-200 transition">
                                    Pagos (<span x-text="sub.payments_count"></span>)
                                </button>
                                <a :href="sub.public_url" target="_blank" rel="noopener"
                                   class="rounded-xl border border-white/10 px-2.5 py-2 text-xs text-zinc-300 hover:bg-white/5">Portal</a>
                                <a x-show="sub.owner_phone" :href="whatsappUrl(sub.owner_phone, sub.name)" target="_blank" rel="noopener"
                                   class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-2 text-xs text-emerald-300">WA</a>
                            </div>
                        </article>
                    </template>
                </div>

                <!-- Vista Desktop (tabla completa) -->
                <div class="hidden lg:block overflow-hidden rounded-3xl border border-white/10 bg-[#15151A]" x-show="subscribers.length > 0">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="border-b border-white/10 bg-white/[0.02] text-[11px] uppercase tracking-wider text-zinc-400">
                                <tr>
                                    <th class="px-5 py-3.5">Estudio</th>
                                    <th class="px-4 py-3.5">Dueño y contacto</th>
                                    <th class="px-4 py-3.5">Plan y periodo</th>
                                    <th class="px-4 py-3.5">Estado</th>
                                    <th class="px-4 py-3.5">Cobros</th>
                                    <th class="px-5 py-3.5 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/[0.06]">
                                <template x-for="sub in subscribers" :key="sub.id">
                                    <tr class="hover:bg-white/[0.02] transition">
                                        <td class="px-5 py-4 align-top">
                                            <div class="font-semibold text-white" x-text="sub.name"></div>
                                            <div class="mt-0.5 flex items-center gap-2 text-xs">
                                                <a :href="sub.public_url" target="_blank" rel="noopener" class="text-[#C5A880] hover:underline" x-text="sub.slug"></a>
                                                <span class="text-zinc-600">·</span>
                                                <a :href="sub.admin_url" target="_blank" rel="noopener" class="text-zinc-400 hover:text-white">Admin ↗</a>
                                            </div>
                                            <div class="mt-1 text-[11px] text-zinc-500">
                                                Alta: <span x-text="formatDate(sub.created_at)"></span> · <span x-text="sub.appointments_count"></span> citas
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 align-top">
                                            <div class="text-sm text-zinc-200" x-text="sub.owner_name || '—'"></div>
                                            <div class="text-xs text-zinc-400" x-text="sub.owner_email || '—'"></div>
                                            <div class="mt-1 flex items-center gap-2 text-xs">
                                                <a x-show="sub.owner_phone" :href="whatsappUrl(sub.owner_phone, sub.name)" target="_blank" rel="noopener"
                                                   class="text-emerald-400 hover:underline" x-text="sub.owner_phone"></a>
                                                <span x-show="sub.mp_connected" class="rounded-md bg-sky-500/15 px-1.5 py-0.5 text-[10px] font-medium text-sky-300">MP OAuth ✓</span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 align-top">
                                            <div class="font-medium text-zinc-100" x-text="sub.plan_label"></div>
                                            <div class="text-xs text-zinc-400">Vence: <span class="text-zinc-200" x-text="formatDate(sub.subscription_expires_at)"></span></div>
                                            <div class="mt-1 inline-flex rounded-md px-2 py-0.5 text-[11px] font-medium"
                                                 :class="sub.is_expired ? 'bg-rose-500/15 text-rose-300' : (sub.is_expiring_soon ? 'bg-amber-500/15 text-amber-300' : 'bg-white/5 text-zinc-300')"
                                                 x-text="daysLabel(sub)"></div>
                                        </td>
                                        <td class="px-4 py-4 align-top">
                                            <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-semibold"
                                                  :class="statusBadgeClass(sub.subscription_status)"
                                                  x-text="statusLabel(sub.subscription_status)"></span>
                                            <div x-show="sub.billing_label" class="mt-1.5">
                                                <span class="inline-flex rounded-md border px-2 py-0.5 text-[10px] font-medium"
                                                      :class="billingBadgeClass(sub.billing_type)"
                                                      x-text="sub.billing_label"></span>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 align-top">
                                            <div class="font-semibold text-white" x-text="formatMoney(sub.total_paid)"></div>
                                            <button type="button" @click="openPayments(sub)"
                                                    class="mt-1 text-xs text-[#C5A880] hover:underline">
                                                Ver historial (<span x-text="sub.payments_count"></span>)
                                            </button>
                                        </td>
                                        <td class="px-5 py-4 align-top text-right">
                                            <div class="inline-flex items-center gap-1.5">
                                                <button type="button" @click="openRecordPayment(sub)"
                                                        class="rounded-xl border border-emerald-500/35 bg-emerald-500/15 hover:bg-emerald-500/25 px-2.5 py-1.5 text-xs font-semibold text-emerald-300 transition"
                                                        title="Registrar pago externo (efectivo o transferencia) y extender vigencia">
                                                    Pagado
                                                </button>
                                                <button type="button" @click="openManage(sub)"
                                                        class="rounded-xl bg-[#C5A880] hover:bg-[#d2b894] p-1.5 text-[#111113] transition"
                                                        title="Editar suscriptor" aria-label="Editar">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"/></svg>
                                                </button>
                                                <button type="button" @click="deleteSubscriber(sub)"
                                                        class="rounded-xl border border-rose-500/35 bg-rose-500/10 hover:bg-rose-500/25 p-1.5 text-rose-300 transition"
                                                        title="Eliminar estudio permanentemente" aria-label="Eliminar">
                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                                </button>
                                                <button type="button"
                                                        x-show="['active', 'courtesy'].includes(sub.subscription_status)"
                                                        @click="quickAction(sub, 'suspended')"
                                                        class="rounded-xl border border-amber-500/35 bg-amber-500/10 hover:bg-amber-500/20 px-2.5 py-1.5 text-xs font-medium text-amber-300 transition"
                                                        title="Suspende acceso y pausa cobros en Mercado Pago">
                                                    Suspender
                                                </button>
                                                <button type="button"
                                                        x-show="sub.subscription_status !== 'cancelled'"
                                                        @click="quickAction(sub, 'cancelled')"
                                                        class="rounded-xl border border-rose-500/30 bg-rose-500/10 hover:bg-rose-500/20 px-2.5 py-1.5 text-xs font-medium text-rose-300 transition"
                                                        title="Cancela definitivamente la membresía y cobros recurrentes">
                                                    Cancelar
                                                </button>
                                                <button type="button"
                                                        x-show="!['active', 'courtesy'].includes(sub.subscription_status)"
                                                        @click="quickAction(sub, 'active')"
                                                        class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 hover:bg-emerald-500/20 px-2.5 py-1.5 text-xs font-medium text-emerald-300 transition">
                                                    Reactivar
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            <!-- ================= TAB 2: PLANES Y PRECIOS GLOBALES ================= -->
            <section x-show="tab === 'plans'" x-cloak class="space-y-5">
                <div class="rounded-3xl border border-white/10 bg-[#15151A] p-5 sm:p-7 space-y-5">
                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                        <div>
                            <h2 class="text-lg font-bold text-white">Precios globales de MiStudio Plus</h2>
                            <p class="text-xs sm:text-sm text-zinc-400 mt-1">
                                Estos son los 3 planes de suscripción que cobra <strong>tu cuenta de Mercado Pago</strong> en <code class="text-zinc-300">mistudio.style</code>. Al guardar, se actualizan en tu base de datos y en Mercado Pago automáticamente.
                            </p>
                        </div>
                        <span class="self-start rounded-full border px-3 py-1 text-xs font-semibold shrink-0"
                              :class="mpIsSandbox ? 'bg-amber-500/15 border-amber-500/30 text-amber-300' : 'bg-emerald-500/15 border-emerald-500/30 text-emerald-300'"
                              x-text="mpIsSandbox ? 'Modo Sandbox (Pruebas)' : 'Modo Producción Activo'"></span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <template x-for="p in planEdits" :key="p.id">
                            <div class="rounded-2xl border border-white/10 bg-[#0E0E12] p-4 space-y-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="text-sm font-bold text-white" x-text="planDurationLabel(p)"></span>
                                    <span class="text-[11px] text-zinc-500" x-text="p.slug"></span>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-zinc-400 mb-1">Precio (MXN)</label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-sm text-zinc-400">$</span>
                                        <input type="number" step="0.01" min="1" max="100000" x-model="p.transaction_amount"
                                               class="w-full rounded-xl border border-white/10 bg-[#15151A] pl-7 pr-12 py-2.5 text-base font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                                        <span class="absolute right-3 top-1/2 -translate-y-1/2 text-[11px] text-zinc-500">MXN</span>
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-[11px] font-medium text-zinc-400 mb-1">Duración de la suscripción</label>
                                    <div class="grid grid-cols-2 gap-2">
                                        <input type="number" min="1" :max="p.frequency_type === 'days' ? 255 : 36" step="1"
                                               x-model.number="p.frequency"
                                               class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                                        <select x-model="p.frequency_type"
                                                class="w-full rounded-xl border border-white/10 bg-[#15151A] px-2.5 py-2 text-xs font-semibold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                                            <option value="months">Meses</option>
                                            <option value="days">Días</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="text-[11px] text-zinc-500 break-all">
                                    ID MP: <span class="text-zinc-300 font-mono" x-text="p.mercado_pago_plan_id || 'Sin sincronizar'"></span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="rounded-2xl border border-[#C5A880]/25 bg-[#0E0E12] p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div class="space-y-1">
                            <p class="text-sm font-bold text-white">Días de prueba gratuita para nuevos estudios</p>
                            <p class="text-xs text-zinc-400 leading-relaxed max-w-2xl">
                                Aplica solo en la <strong>primera suscripción</strong>: avisos por correo a 5d y 3d, aviso en panel a 1d y <strong>2 días de cortesía</strong> al terminar la prueba en ambos métodos (3 días de cortesía en meses pagados). Pon <strong>0</strong> para desactivar.
                            </p>
                        </div>
                        <div class="flex items-center gap-2 shrink-0">
                            <div class="flex items-center gap-1">
                                <template x-for="preset in [0, 7, 15, 30]" :key="'td-' + preset">
                                    <button type="button" @click="planTrialDays = preset"
                                            class="rounded-lg border px-2 py-1.5 text-xs font-semibold transition"
                                            :class="Number(planTrialDays) === preset ? 'border-[#C5A880] bg-[#C5A880]/20 text-[#E8D5B7]' : 'border-white/10 text-zinc-400 hover:bg-white/5'">
                                        <span x-text="preset + 'd'"></span>
                                    </button>
                                </template>
                            </div>
                            <input type="number" min="0" max="90" step="1" x-model.number="planTrialDays"
                                   class="w-20 rounded-xl border border-white/15 bg-[#15151A] px-3 py-2 text-center text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <span class="text-xs text-zinc-400">días</span>
                        </div>
                    </div>

                    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pt-2 border-t border-white/10">
                        <label class="inline-flex items-start gap-2.5 text-xs text-zinc-300 cursor-pointer">
                            <input type="checkbox" x-model="plansForceCreate" class="mt-0.5 rounded border-white/20 bg-[#0E0E12] text-[#C5A880] focus:ring-[#C5A880]">
                            <span>Crear nuevos IDs de plan limpios en Mercado Pago (recomendado al pasar de precios de prueba a precios definitivos).</span>
                        </label>

                        <button type="button" @click="syncPlans()" :disabled="plansBusy"
                                class="w-full sm:w-auto rounded-xl bg-[#C5A880] hover:bg-[#d2b894] px-5 py-2.5 text-sm font-semibold text-[#111113] transition disabled:opacity-60 shrink-0">
                            <span x-text="plansBusy ? 'Sincronizando…' : 'Guardar y sincronizar con Mercado Pago'"></span>
                        </button>
                    </div>
                </div>
            </section>
        </main>
    </div>

    <!-- ================= MODAL: NUEVO SUSCRIPTOR ================= -->
    <div x-show="createOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 p-0 sm:p-4 backdrop-blur-sm"
         @keydown.escape.window="createOpen = false">
        <div class="w-full max-w-lg max-h-[92vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-white/10 bg-[#15151A] p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-base sm:text-lg font-bold text-white">Dar de alta nuevo suscriptor</h3>
                    <p class="text-xs text-zinc-400">Crea el negocio, su cuenta en ID y envía el correo de bienvenida.</p>
                </div>
                <button type="button" @click="createOpen = false" class="rounded-xl p-2 text-zinc-400 hover:bg-white/5 hover:text-white">✕</button>
            </div>

            <!-- Resultado creado -->
            <div x-show="createResult" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 p-4 space-y-2.5 text-xs">
                <p class="font-semibold text-emerald-300 text-sm">¡Suscriptor dado de alta correctamente!</p>
                <p class="text-zinc-200" x-text="createResult?.message"></p>
                <div class="space-y-1 text-zinc-300 break-all">
                    <div>Portal: <a :href="createResult?.public_url" target="_blank" class="text-[#C5A880] underline" x-text="createResult?.public_url"></a></div>
                    <div>Admin: <a :href="createResult?.admin_url" target="_blank" class="text-[#C5A880] underline" x-text="createResult?.admin_url"></a></div>
                </div>
                <button type="button" @click="createOpen = false"
                        class="mt-2 w-full rounded-xl bg-[#C5A880] px-4 py-2 text-xs font-semibold text-[#111113]">Listo</button>
            </div>

            <form x-show="!createResult" @submit.prevent="submitCreate()" class="space-y-3.5">
                <div x-show="createError" x-cloak class="rounded-xl border border-rose-500/40 bg-rose-500/15 px-3.5 py-2.5 text-xs font-medium text-rose-200" x-text="createError"></div>
                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Nombre del negocio *</label>
                    <input type="text" x-model="createForm.business_name" required placeholder="Ej. Studio Bella"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Nombre del dueño *</label>
                        <input type="text" x-model="createForm.owner_name" required placeholder="Nombre completo"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">WhatsApp / Teléfono</label>
                        <input type="tel" x-model="createForm.owner_phone" placeholder="5215512345678"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Correo de acceso (ID) *</label>
                        <input type="email" x-model="createForm.owner_email" required placeholder="dueno@estudio.com"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Correo recuperación (opcional)</label>
                        <input type="email" x-model="createForm.recovery_email" placeholder="respaldo@gmail.com"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Tipo de alta</label>
                        <select x-model="createForm.status" @change="onCreateStatusChange()"
                                class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <option value="courtesy">Cortesía / Prueba</option>
                            <option value="active">Activo (pago externo / efectivo)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Periodo / Vigencia</label>
                        <select x-model="createForm.period" @change="onCreatePeriodChange()"
                                class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <option value="trial" x-show="Number(planTrialDays) > 0" x-text="'Prueba configurada (' + planTrialDays + ' días)'"></option>
                            <option value="days">Personalizar días…</option>
                            <option value="1m">1 Mes</option>
                            <option value="3m">3 Meses</option>
                            <option value="12m">1 Año</option>
                            <option value="custom">Fecha exacta</option>
                            <option value="unlimited">Sin vencimiento</option>
                        </select>
                    </div>
                </div>

                <!-- Días personalizados -->
                <div x-show="createForm.period === 'days'" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">¿Cuántos días dar? *</label>
                        <input type="number" min="1" max="365" step="1" x-model.number="createForm.custom_days" :required="createForm.period === 'days'"
                               class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                    </div>
                </div>

                <!-- Fecha exacta -->
                <div x-show="createForm.period === 'custom'">
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Fecha de vencimiento *</label>
                    <input type="date" x-model="createForm.expires_at" :required="createForm.period === 'custom'"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>

                <!-- Opciones exclusivas de Pago externo (efectivo / transferencia): días de prueba extra + monto -->
                <div x-show="createForm.status === 'active'" class="rounded-2xl border border-emerald-500/25 bg-emerald-500/5 p-3.5 space-y-3">
                    <div x-show="['1m', '3m', '12m'].includes(createForm.period)" class="flex flex-wrap items-center justify-between gap-2">
                        <label class="inline-flex items-center gap-2 text-xs text-zinc-200 cursor-pointer">
                            <input type="checkbox" x-model="createForm.include_trial_days" class="rounded border-white/20 bg-[#0E0E12] text-[#C5A880] focus:ring-[#C5A880]">
                            <span>Sumar días de prueba gratis de regalo (mes + prueba)</span>
                        </label>
                        <div x-show="createForm.include_trial_days" class="flex items-center gap-1.5">
                            <input type="number" min="0" max="90" step="1" x-model.number="createForm.bonus_trial_days"
                                   class="w-16 rounded-lg border border-white/15 bg-[#0E0E12] px-2 py-1 text-center text-xs font-bold text-white">
                            <span class="text-[11px] text-zinc-400">días</span>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">Monto recibido (MXN)</label>
                            <input type="number" min="0" max="100000" step="0.01" x-model="createForm.payment_amount" placeholder="0.00"
                                   class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3 py-2 text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">Forma de pago</label>
                            <select x-model="createForm.payment_method"
                                    class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                                <option value="external_cash">Efectivo</option>
                                <option value="external_transfer">Transferencia directa</option>
                                <option value="external_other">Otro pago externo</option>
                            </select>
                        </div>
                    </div>
                </div>

                <div class="pt-2 flex flex-col-reverse sm:flex-row gap-2.5 sm:justify-end">
                    <button type="button" @click="createOpen = false"
                            class="rounded-xl border border-white/10 px-4 py-2.5 text-sm font-medium text-zinc-300 hover:bg-white/5">Cancelar</button>
                    <button type="submit" :disabled="createBusy"
                            class="rounded-xl bg-[#C5A880] hover:bg-[#d2b894] px-5 py-2.5 text-sm font-semibold text-[#111113] transition disabled:opacity-60">
                        <span x-text="createBusy ? 'Creando estudio…' : 'Crear y enviar accesos'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL: EDITAR SUSCRIPTOR ================= -->
    <div x-show="manageOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 p-0 sm:p-4 backdrop-blur-sm"
         @keydown.escape.window="manageOpen = false">
        <div class="w-full max-w-lg max-h-[92vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-white/10 bg-[#15151A] p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div class="min-w-0">
                    <h3 class="text-base sm:text-lg font-bold text-white truncate">Editar suscriptor</h3>
                    <p class="text-xs text-zinc-400 truncate" x-text="(manageTarget?.slug || '') + '.mistudio.style · Vence: ' + formatDate(manageTarget?.subscription_expires_at)"></p>
                </div>
                <button type="button" @click="manageOpen = false" class="rounded-xl p-2 text-zinc-400 hover:bg-white/5 hover:text-white">✕</button>
            </div>

            <form @submit.prevent="submitManage()" class="space-y-4">
                <!-- Datos del estudio y dueño -->
                <div class="rounded-2xl border border-white/10 bg-[#0E0E12] p-3.5 space-y-3">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-zinc-400">Datos del estudio y contacto</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">Nombre del negocio</label>
                            <input type="text" x-model="manageForm.name" required
                                   class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">Nombre del dueño</label>
                            <input type="text" x-model="manageForm.owner_name" required
                                   class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">Correo electrónico</label>
                            <input type="email" x-model="manageForm.owner_email" required
                                   class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>
                        <div>
                            <label class="block text-[11px] font-medium text-zinc-300 mb-1">WhatsApp / Teléfono</label>
                            <input type="tel" x-model="manageForm.owner_phone"
                                   class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center justify-between gap-2 border-t border-white/10 pt-2.5">
                        <p class="text-[11px] text-zinc-400">¿Olvidó su contraseña? Regenera acceso sin borrar sus datos.</p>
                        <button type="button" @click="resendCredentials()" :disabled="resendCredsBusy"
                                class="rounded-xl border border-sky-500/35 bg-sky-500/15 hover:bg-sky-500/25 px-3 py-1.5 text-xs font-semibold text-sky-200 transition disabled:opacity-60">
                            <span x-text="resendCredsBusy ? 'Enviando…' : 'Enviar credenciales ✉'"></span>
                        </button>
                    </div>
                </div>

                <!-- Estado de la suscripción (única sección limpia) -->
                <div class="rounded-2xl border border-white/10 bg-[#0E0E12] p-4 space-y-3.5">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Estado de la suscripción</label>
                        <select x-model="manageForm.status"
                                class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <option value="active">Activo (con acceso)</option>
                            <option value="courtesy">Cortesía / Prueba (con acceso)</option>
                            <option value="past_due">Pago vencido (bloqueado)</option>
                            <option value="suspended">Suspendido (bloqueado)</option>
                            <option value="cancelled">Cancelado (bloqueado)</option>
                        </select>
                    </div>

                    <div class="border-t border-white/10 pt-3 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <p class="text-xs font-medium text-zinc-300">Periodo de suscripción</p>
                            <span class="text-[11px] text-zinc-400">
                                Actual: <strong class="text-zinc-200" x-text="formatDate(manageTarget?.subscription_expires_at)"></strong>
                            </span>
                        </div>

                        <!-- Botones dinámicos según las suscripciones configuradas + Personalizada -->
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                            <template x-for="plan in plans" :key="'mp-' + plan.slug">
                                <button type="button" @click="selectManagePlan(plan)"
                                        class="rounded-xl border px-2.5 py-2 text-xs font-semibold transition"
                                        :class="manageForm.period_mode === plan.slug
                                            ? 'bg-[#C5A880]/20 border-[#C5A880] text-[#E8D5B7]'
                                            : 'border-white/10 bg-[#15151A] text-zinc-300 hover:border-white/25'">
                                    <span x-text="plan.billing_label"></span>
                                </button>
                            </template>
                            <button type="button" @click="selectManageCustom()"
                                    class="rounded-xl border px-2.5 py-2 text-xs font-semibold transition"
                                    :class="manageForm.period_mode === 'custom'
                                        ? 'bg-[#C5A880]/20 border-[#C5A880] text-[#E8D5B7]'
                                        : 'border-white/10 bg-[#15151A] text-zinc-300 hover:border-white/25'">
                                Personalizada
                            </button>
                        </div>

                        <!-- Cuando elige uno de los planes (1 Mes / 3 Meses / 1 Año): elegir Desde hoy o Sumar al corte -->
                        <div x-show="manageForm.period_mode && manageForm.period_mode !== 'custom'" class="space-y-2.5 pt-1">
                            <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-[#15151A] p-1 border border-white/10">
                                <button type="button" @click="setManageApplyMode('from_today')"
                                        class="rounded-lg py-1.5 px-2 text-[11px] font-semibold transition"
                                        :class="manageForm.apply_mode === 'from_today' ? 'bg-[#C5A880] text-[#111113]' : 'text-zinc-400 hover:text-zinc-200'">
                                    Fijar desde hoy
                                </button>
                                <button type="button" @click="setManageApplyMode('extend')"
                                        class="rounded-lg py-1.5 px-2 text-[11px] font-semibold transition"
                                        :class="manageForm.apply_mode === 'extend' ? 'bg-[#C5A880] text-[#111113]' : 'text-zinc-400 hover:text-zinc-200'">
                                    Sumar al vencimiento actual
                                </button>
                            </div>
                            <p class="text-[11px] text-[#E8D5B7]" x-show="managePreviewDate()">
                                Nueva fecha de vencimiento: <strong x-text="managePreviewDate()"></strong>
                            </p>
                        </div>

                        <!-- Cuando elige Personalizada: poner fecha exacta manualmente (hacia atrás o hacia adelante) -->
                        <div x-show="manageForm.period_mode === 'custom'" class="space-y-2 pt-1">
                            <label class="block text-[11px] text-zinc-400">Fecha exacta de vencimiento (puedes adelantarla o acortarla)</label>
                            <input type="date" x-model="manageForm.expires_at"
                                   @input="onManageCustomDate()" @change="onManageCustomDate()"
                                   class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-2 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                        </div>

                        <!-- Opcional: registrar pago en efectivo/transferencia -->
                        <div x-show="manageForm.period_mode" class="border-t border-white/10 pt-2.5 space-y-2.5">
                            <label class="inline-flex items-center gap-2 text-xs text-emerald-300 cursor-pointer">
                                <input type="checkbox" x-model="manageForm.record_payment" class="rounded border-white/20 bg-[#15151A] text-emerald-500 focus:ring-emerald-500">
                                <span>Registrar también este pago externo en mis ingresos</span>
                            </label>
                            <div x-show="manageForm.record_payment" class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="block text-[11px] text-zinc-400 mb-1">Monto (MXN)</label>
                                    <input type="number" min="0" max="100000" step="0.01" x-model="manageForm.payment_amount" placeholder="0.00"
                                           class="w-full rounded-xl border border-white/10 bg-[#15151A] px-3 py-1.5 text-sm font-bold text-white">
                                </div>
                                <div>
                                    <label class="block text-[11px] text-zinc-400 mb-1">Método</label>
                                    <select x-model="manageForm.payment_method"
                                            class="w-full rounded-xl border border-white/10 bg-[#15151A] px-2.5 py-1.5 text-xs text-white">
                                        <option value="external_cash">Efectivo</option>
                                        <option value="external_transfer">Transferencia</option>
                                        <option value="external_other">Otro</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Motivo de suspensión visible para el dueño -->
                <div x-show="manageForm.status === 'suspended'" class="rounded-2xl border border-amber-500/30 bg-amber-500/10 p-3.5 space-y-1.5">
                    <label class="block text-xs font-semibold text-amber-200">Motivo de suspensión (visible al intentar iniciar sesión)</label>
                    <input type="text" x-model="manageForm.suspension_reason" maxlength="255"
                           placeholder="Ej. Incumplimiento de términos, solicitud del titular…"
                           class="w-full rounded-xl border border-amber-400/30 bg-[#0E0E12] px-3 py-2 text-xs text-white placeholder-zinc-500 focus:border-[#C5A880] focus:ring-[#C5A880]">
                    <p class="text-[11px] text-amber-200/75">Se mostrará al dueño junto con el correo <strong>contacto@mistudio.style</strong> para que solicite revisión.</p>
                </div>

                <!-- Cancelar cobro recurrente en Mercado Pago si aplica -->
                <div x-show="['suspended', 'cancelled'].includes(manageForm.status) && manageTarget?.mp_preapproval_id"
                     class="rounded-2xl border border-rose-500/30 bg-rose-500/10 p-3.5 space-y-1.5">
                    <label class="flex items-start gap-2.5 text-xs text-rose-100 cursor-pointer">
                        <input type="checkbox" x-model="manageForm.cancel_mp" class="mt-0.5 rounded border-rose-400/50 bg-[#0E0E12] text-rose-500 focus:ring-rose-500">
                        <span>
                            <strong>Cancelar también el cobro recurrente en Mercado Pago</strong>
                            <span class="block text-[11px] text-rose-200/80 mt-0.5">Detiene los cobros automáticos futuros en la tarjeta del suscriptor (<span class="font-mono" x-text="manageTarget?.mp_preapproval_id"></span>).</span>
                        </span>
                    </label>
                </div>

                <p class="text-[11px] text-zinc-400 leading-relaxed">
                    Al guardar se sincroniza automáticamente con <strong>ID · Access &amp; Identity</strong> y Mercado Pago: al <strong>Suspender</strong> se pausan los cobros automáticos para no cobrar mientras no usa la cuenta; al <strong>Reactivar</strong> se reanudan; al <strong>Cancelar</strong> se cancela definitivamente la suscripción (deberá suscribirse de nuevo para reanudar su estudio).
                </p>

                <div class="flex flex-col-reverse sm:flex-row gap-2.5 sm:justify-end">
                    <button type="button" @click="manageOpen = false"
                            class="rounded-xl border border-white/10 px-4 py-2.5 text-sm font-medium text-zinc-300 hover:bg-white/5">Cerrar</button>
                    <button type="submit" :disabled="manageBusy"
                            class="rounded-xl bg-[#C5A880] hover:bg-[#d2b894] px-5 py-2.5 text-sm font-semibold text-[#111113] transition disabled:opacity-60">
                        <span x-text="manageBusy ? 'Guardando cambios…' : 'Guardar cambios'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL: REGISTRAR PAGO EXTERNO ("PAGADO") ================= -->
    <div x-show="payModalOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 p-0 sm:p-4 backdrop-blur-sm"
         @keydown.escape.window="payModalOpen = false">
        <div class="w-full max-w-md max-h-[90vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-white/10 bg-[#15151A] p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold text-white">Registrar pago externo</h3>
                    <p class="text-xs text-zinc-400">
                        <span class="text-zinc-200 font-semibold" x-text="payModalTarget?.name"></span> · Vence: <span x-text="formatDate(payModalTarget?.subscription_expires_at)"></span>
                    </p>
                </div>
                <button type="button" @click="payModalOpen = false" class="rounded-xl p-2 text-zinc-400 hover:bg-white/5 hover:text-white">✕</button>
            </div>

            <form @submit.prevent="submitRecordPayment()" class="space-y-3.5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Periodo pagado</label>
                        <select x-model="payModalForm.period" @change="onPayModalPeriodChange()"
                                class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <option value="1m">1 Mes</option>
                            <option value="3m">3 Meses</option>
                            <option value="12m">1 Año</option>
                            <option value="days">Días personalizados…</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-zinc-300 mb-1">Forma de pago</label>
                        <select x-model="payModalForm.method"
                                class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                            <option value="external_cash">Efectivo</option>
                            <option value="external_transfer">Transferencia directa</option>
                            <option value="external_other">Otro</option>
                        </select>
                    </div>
                </div>

                <div x-show="payModalForm.period === 'days'">
                    <label class="block text-xs font-medium text-zinc-300 mb-1">¿Cuántos días sumar?</label>
                    <input type="number" min="1" max="365" step="1" x-model.number="payModalForm.custom_days"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Monto recibido (MXN)</label>
                    <input type="number" min="0" max="100000" step="0.01" x-model="payModalForm.amount" placeholder="0.00"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm font-bold text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>

                <div>
                    <label class="block text-xs font-medium text-zinc-300 mb-1">Nota (opcional)</label>
                    <input type="text" x-model="payModalForm.note" placeholder="Ej. Pagó en efectivo"
                           class="w-full rounded-xl border border-white/10 bg-[#0E0E12] px-3.5 py-2.5 text-sm text-white focus:border-[#C5A880] focus:ring-[#C5A880]">
                </div>

                <p class="text-[11px] text-zinc-400 leading-relaxed">
                    Suma el periodo a su vigencia actual (o desde hoy si ya venció), activa su estudio en MiStudio e ID si estaba pausado, y registra el ingreso en tus totales.
                </p>

                <div class="flex flex-col-reverse sm:flex-row gap-2.5 sm:justify-end pt-1">
                    <button type="button" @click="payModalOpen = false"
                            class="rounded-xl border border-white/10 px-4 py-2.5 text-sm font-medium text-zinc-300 hover:bg-white/5">Cancelar</button>
                    <button type="submit" :disabled="payModalBusy"
                            class="rounded-xl bg-emerald-500 hover:bg-emerald-400 px-5 py-2.5 text-sm font-semibold text-[#0E0E12] transition disabled:opacity-60">
                        <span x-text="payModalBusy ? 'Registrando…' : 'Confirmar pago'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- ================= MODAL: HISTORIAL DE PAGOS ================= -->
    <div x-show="paymentsOpen" x-cloak class="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/75 p-0 sm:p-4 backdrop-blur-sm"
         @keydown.escape.window="paymentsOpen = false">
        <div class="w-full max-w-lg max-h-[88vh] overflow-y-auto rounded-t-3xl sm:rounded-3xl border border-white/10 bg-[#15151A] p-5 sm:p-6 shadow-2xl space-y-4">
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold text-white">Pagos de suscripción</h3>
                    <p class="text-xs text-zinc-400" x-text="paymentsTarget?.name"></p>
                </div>
                <button type="button" @click="paymentsOpen = false" class="rounded-xl p-2 text-zinc-400 hover:bg-white/5 hover:text-white">✕</button>
            </div>

            <div x-show="paymentsLoading" class="py-8 text-center text-xs text-zinc-400">Cargando historial…</div>

            <div x-show="!paymentsLoading && paymentsList.length === 0" class="rounded-2xl border border-dashed border-white/10 p-6 text-center text-xs text-zinc-400">
                Este estudio no tiene cobros de suscripción registrados en Mercado Pago (p. ej. alta de cortesía o pago externo).
            </div>

            <div x-show="!paymentsLoading && paymentsList.length > 0" class="space-y-2.5">
                <template x-for="pay in paymentsList" :key="pay.id">
                    <div class="rounded-2xl border border-white/10 bg-[#0E0E12] p-3.5 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="text-sm font-bold text-white" x-text="formatMoney(pay.amount) + ' ' + (pay.currency || 'MXN')"></span>
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold uppercase"
                                      :class="['approved', 'authorized'].includes(pay.status) ? 'bg-emerald-500/15 text-emerald-300' : (pay.status === 'cancelled' || pay.status === 'rejected' ? 'bg-rose-500/15 text-rose-300' : 'bg-amber-500/15 text-amber-300')"
                                      x-text="pay.status"></span>
                            </div>
                            <p class="text-[11px] text-zinc-400 mt-0.5" x-text="(pay.payment_method || 'suscripción') + ' · ' + formatDateTime(pay.created_at)"></p>
                            <p x-show="pay.mp_payment_id || pay.mp_preapproval_id" class="text-[10px] text-zinc-500 font-mono truncate"
                               x-text="pay.mp_payment_id ? ('Pago #' + pay.mp_payment_id) : ('Preapproval: ' + pay.mp_preapproval_id)"></p>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <script defer src="<?= $e($basePath) ?>/assets/js/superadmin.js?v=<?= $e($assetVer) ?>"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.8/dist/cdn.min.js"></script>
</body>
</html>
