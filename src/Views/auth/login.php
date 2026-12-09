<?php

/**
 * Inicio de sesión de dueños de estudio (delegado a ID vía POST /auth/login).
 *
 * @var string      $basePath
 * @var string|null $studioName
 * @var string|null $studioSlug
 * @var callable    $e
 */

?>
<!doctype html>
<html lang="es">
<head>
    <?php include __DIR__ . '/../layouts/head.php'; ?>
    <style>
        .auth-bg {
            background:
                radial-gradient(620px 380px at 85% 15%, rgba(197, 168, 128, 0.2), transparent 62%),
                radial-gradient(480px 340px at 12% 88%, rgba(197, 168, 128, 0.12), transparent 60%),
                #121214;
        }
    </style>
</head>
<body class="auth-bg min-h-screen antialiased flex flex-col justify-center px-4 py-10">

<div class="mx-auto w-full max-w-md">
    <div class="mb-6 flex justify-center">
        <div>
            <?php
            $logoVariant = 'dark';
            $logoSize = 'lg';
            $logoIcon = true;
            include __DIR__ . '/../components/mistudio_logo.php';
            ?>
        </div>
    </div>

    <div class="rounded-3xl bg-white p-7 sm:p-8 shadow-2xl ring-1 ring-[#C5A880]/25">
        <div class="text-center">
            <?php if (!empty($studioName)): ?>
                <span class="inline-flex items-center rounded-full bg-soft px-3 py-1 text-[11px] font-bold text-soft-contrast mb-2">
                    Panel de <?= $e($studioName) ?>
                </span>
            <?php endif; ?>
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Iniciar sesión</h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-500">Accede a tu Panel Administrativo de MiStudio.</p>
        </div>

        <div id="auth-error" class="hidden mt-5 rounded-2xl bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"></div>

        <form id="login-form" class="mt-6 space-y-4">
            <div>
                <label class="label" for="identifier">Correo electrónico o usuario</label>
                <input id="identifier" name="identifier" type="text" class="input" required autocomplete="username" placeholder="tu@estudio.com">
            </div>

            <div>
                <div class="flex items-center justify-between">
                    <label class="label mb-0" for="password">Contraseña</label>
                    <a href="<?= $e($basePath) ?>/forgot-password" class="text-[11px] font-semibold text-brand-ink hover:underline">¿Olvidaste tu contraseña?</a>
                </div>
                <div class="relative mt-1">
                    <input id="password" name="password" type="password" class="input pr-10" required autocomplete="current-password" placeholder="••••••••">
                    <button type="button" data-pw-toggle="password" tabindex="-1"
                            class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition"
                            aria-label="Mostrar contraseña" title="Mostrar / ocultar contraseña">
                        <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <svg data-eye-off class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                    </button>
                </div>
            </div>

            <button id="login-btn" type="submit" class="btn-primary w-full py-3.5 text-sm font-extrabold shadow-md">
                Entrar a mi panel
            </button>
        </form>

        <div class="mt-6 border-t border-slate-100 pt-4 text-center text-xs text-slate-500">
            ¿Aún no tienes tu estudio en MiStudio?
            <a href="https://mistudio.style/#unirse" target="_blank" rel="noopener noreferrer" class="font-bold text-brand-ink hover:underline">Únete ahora ↗</a>
        </div>
    </div>
</div>

<script>
(function () {
    const base = (window.APP && window.APP.basePath) || '';
    const baseDomain = ((window.APP && window.APP.baseDomain) || '').toLowerCase();
    const useSubdomains = Boolean(window.APP && window.APP.useSubdomains);
    const studioSlug = <?= json_encode($studioSlug) ?>;
    const params = new URLSearchParams(window.location.search);
    const safeNext = (u) => {
        if (!u || typeof u !== 'string' || /[\r\n\0]/.test(u)) return null;
        if (/^\/(?!\/|\\)/.test(u) && !u.includes('://')) return u;
        if (baseDomain && /^https?:\/\//i.test(u)) {
            try {
                const parsed = new URL(u);
                const h = parsed.hostname.toLowerCase();
                if (h === baseDomain || h.endsWith('.' + baseDomain)) return parsed.toString();
            } catch (_) {}
        }
        return null;
    };
    const nextUrl = safeNext(params.get('next'));
    const form = document.getElementById('login-form');
    const btn = document.getElementById('login-btn');
    const errBox = document.getElementById('auth-error');

    window.addEventListener('pageshow', (e) => {
        if (e.persisted && form) form.reset();
    });

    const showErr = (msg, extraHtml = '') => {
        errBox.innerHTML = '';
        const p = document.createElement('p');
        p.textContent = msg;
        errBox.appendChild(p);
        if (extraHtml) {
            const wrap = document.createElement('div');
            wrap.className = 'mt-2.5 flex flex-wrap gap-2';
            wrap.innerHTML = extraHtml;
            errBox.appendChild(wrap);
        }
        errBox.classList.remove('hidden');
    };

    document.querySelectorAll('[data-pw-toggle]').forEach((toggle) => {
        toggle.addEventListener('click', () => {
            const inp = document.getElementById(toggle.getAttribute('data-pw-toggle'));
            if (!inp) return;
            const visible = inp.type === 'password';
            inp.type = visible ? 'text' : 'password';
            toggle.querySelector('[data-eye-open]')?.classList.toggle('hidden', visible);
            toggle.querySelector('[data-eye-off]')?.classList.toggle('hidden', !visible);
            toggle.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
        });
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        errBox.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Verificando…';

        try {
            const res = await fetch(base + '/auth/login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
                body: JSON.stringify({
                    identifier: document.getElementById('identifier').value.trim(),
                    password: document.getElementById('password').value,
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                if (res.status === 429) {
                    showErr(data.error || 'Demasiados intentos fallidos. Espera 15 minutos e intenta de nuevo.');
                } else if (data.code === 'SUBSCRIPTION_EXPIRED' || res.status === 402) {
                    const rUrl = data.renew_url || 'https://mistudio.style/?renew=1';
                    showErr(
                        data.error || 'Tu cuenta está suspendida por falta de pago. Renueva tu plan para reactivarla.',
                        `<a href="${rUrl.replace(/"/g, '&quot;')}" target="_blank" rel="noopener noreferrer" class="inline-flex items-center rounded-xl bg-[#1E1E1E] px-3 py-1.5 text-[11px] font-extrabold text-[#FAF8F5] hover:bg-[#C5A880] hover:text-[#121214] transition">Renovar / Suscribirme ↗</a>`
                    );
                } else if (data.code === 'ACCOUNT_SUSPENDED' || res.status === 403) {
                    const sup = data.support_email || 'contacto@mistudio.style';
                    showErr(
                        data.error || ('Tu cuenta se encuentra suspendida. Comunícate a ' + sup + ' para valorar su reactivación.'),
                        `<a href="mailto:${sup}?subject=${encodeURIComponent('Revisión de cuenta suspendida · MiStudio')}" class="inline-flex items-center rounded-xl bg-rose-700 px-3 py-1.5 text-[11px] font-extrabold text-white hover:bg-rose-800 transition">Escribir a ${sup} ✉</a>`
                    );
                } else if (res.status === 401) {
                    showErr(data.error || 'Credenciales inválidas o cuenta bloqueada temporalmente.');
                } else {
                    showErr(data.error || data.message || 'No se pudo iniciar sesión.');
                }
                return;
            }

            const targetAdmin = nextUrl
                || (data.studio?.admin_url ? (data.studio.admin_url.replace(/\/+$/, '') + '/') : null)
                || (useSubdomains && studioSlug && baseDomain
                    ? (`${window.location.protocol}//${studioSlug}.${baseDomain}/admin/`)
                    : (studioSlug ? (base + '/' + studioSlug + '/admin/') : (base + '/admin/')));

            if (data.mustChangePassword) {
                const inAdminScope = /\/admin\/login\/?$/.test(window.location.pathname);
                const cpPath = inAdminScope
                    ? window.location.pathname.replace(/\/login\/?$/, '/change-password')
                    : (base + '/change-password');
                window.location.replace(cpPath + '?first=1&required=1&next=' + encodeURIComponent(targetAdmin));
                return;
            }
            window.location.replace(targetAdmin);
        } catch {
            showErr('No se pudo conectar con el servidor. Intenta de nuevo.');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Entrar a mi panel';
        }
    });
})();
</script>
</body>
</html>
