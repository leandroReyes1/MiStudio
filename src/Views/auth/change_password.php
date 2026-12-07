<?php

/**
 * Cambio de contraseña de dueño de estudio (obligatorio o recomendado tras contraseña temporal de ID).
 *
 * @var string   $basePath
 * @var callable $e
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
                #121214;
        }
    </style>
</head>
<body class="auth-bg min-h-screen antialiased flex flex-col justify-center px-4 py-10">

<div class="mx-auto w-full max-w-md">
    <div class="mb-6 flex justify-center">
        <?php
        $logoVariant = 'dark';
        $logoSize = 'lg';
        $logoIcon = true;
        include __DIR__ . '/../components/mistudio_logo.php';
        ?>
    </div>

    <div class="rounded-3xl bg-white p-7 sm:p-8 shadow-2xl ring-1 ring-[#C5A880]/25">
        <div class="text-center">
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Cambiar contraseña</h1>
            <p id="pw-subtitle" class="mt-1 text-xs sm:text-sm text-slate-500">Elige una contraseña personal y segura para tu cuenta.</p>
        </div>

        <div id="recommended-notice" class="hidden mt-4 rounded-2xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 leading-relaxed">
            Estás usando la contraseña temporal enviada a tu correo. Por tu seguridad te recomendamos personalizarla ahora, aunque también puedes hacerlo más tarde desde tu panel.
        </div>

        <div id="pw-error" class="hidden mt-4 rounded-2xl bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"></div>
        <div id="pw-ok" class="hidden mt-4 rounded-2xl bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800"></div>

        <form id="pw-form" class="mt-5 space-y-4">
            <div>
                <label class="label" for="currentPassword">Contraseña actual (o temporal)</label>
                <div class="relative">
                    <input id="currentPassword" type="password" class="input pr-10" required autocomplete="current-password" placeholder="••••••••">
                    <button type="button" data-pw-toggle="currentPassword" tabindex="-1" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Mostrar contraseña">
                        <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <svg data-eye-off class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                    </button>
                </div>
            </div>
            <div>
                <label class="label" for="newPassword">Nueva contraseña</label>
                <div class="relative">
                    <input id="newPassword" type="password" class="input pr-10" required minlength="8" autocomplete="new-password" placeholder="Mínimo 8 caracteres">
                    <button type="button" data-pw-toggle="newPassword" tabindex="-1" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Mostrar contraseña">
                        <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <svg data-eye-off class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                    </button>
                </div>
            </div>
            <div>
                <label class="label" for="confirmPassword">Confirmar nueva contraseña</label>
                <div class="relative">
                    <input id="confirmPassword" type="password" class="input pr-10" required minlength="8" autocomplete="new-password" placeholder="Repite tu nueva contraseña">
                    <button type="button" data-pw-toggle="confirmPassword" tabindex="-1" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Mostrar contraseña">
                        <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <svg data-eye-off class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                    </button>
                </div>
            </div>

            <button id="pw-btn" type="submit" class="btn-primary w-full py-3.5 text-sm font-extrabold shadow-md">
                Guardar nueva contraseña
            </button>
        </form>

        <button id="skip-btn" type="button" class="hidden btn-light mt-3 w-full py-3 text-xs font-bold">
            Más tarde, continuar al panel
        </button>
    </div>
</div>

<script>
(function () {
    const base = (window.APP && window.APP.basePath) || '';
    const baseDomain = ((window.APP && window.APP.baseDomain) || '').toLowerCase();
    const params = new URLSearchParams(window.location.search);
    const isRecommended = params.get('recommended') === '1';
    const isRequired = params.get('required') === '1' || params.get('first') === '1';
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
    let nextUrl = safeNext(params.get('next')) || (base + '/admin');

    window.addEventListener('pageshow', (e) => {
        if (e.persisted) {
            document.documentElement.style.visibility = 'hidden';
            fetch(base + '/auth/me', { credentials: 'same-origin', cache: 'no-store' })
                .then((r) => {
                    if (!r.ok) window.location.replace(base + '/login');
                    else document.documentElement.style.visibility = '';
                })
                .catch(() => window.location.replace(base + '/login'));
        }
    });

    const recBox = document.getElementById('recommended-notice');
    const skipBtn = document.getElementById('skip-btn');
    const errBox = document.getElementById('pw-error');
    const okBox = document.getElementById('pw-ok');
    const btn = document.getElementById('pw-btn');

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

    if (isRecommended && !isRequired) {
        recBox.classList.remove('hidden');
        skipBtn.classList.remove('hidden');
    } else if (!isRequired) {
        skipBtn.classList.remove('hidden');
        skipBtn.textContent = 'Volver al panel';
    }

    // Resuelve el panel real del dueño vía /auth/me si no venía ?next=
    fetch(base + '/auth/me', { credentials: 'same-origin' })
        .then((r) => r.ok ? r.json() : null)
        .then((d) => {
            if (d?.studio?.admin_url && !params.get('next')) {
                nextUrl = d.studio.admin_url;
            }
        }).catch(() => {});

    skipBtn.addEventListener('click', () => {
        window.location.replace(nextUrl);
    });

    document.getElementById('pw-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        errBox.classList.add('hidden');
        okBox.classList.add('hidden');

        const cur = document.getElementById('currentPassword').value;
        const next = document.getElementById('newPassword').value;
        const conf = document.getElementById('confirmPassword').value;
        if (next !== conf) {
            errBox.textContent = 'Las contraseñas nuevas no coinciden.';
            errBox.classList.remove('hidden');
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Actualizando…';
        try {
            const res = await fetch(base + '/auth/change-password', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ currentPassword: cur, newPassword: next }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                errBox.textContent = data.error || data.message || 'No se pudo cambiar la contraseña.';
                errBox.classList.remove('hidden');
                return;
            }
            sessionStorage.removeItem('auth_pw_banner_dismissed');
            okBox.textContent = '¡Contraseña actualizada! Redirigiendo a tu panel…';
            okBox.classList.remove('hidden');
            setTimeout(() => { window.location.replace(nextUrl); }, 900);
        } catch {
            errBox.textContent = 'Error de conexión. Intenta de nuevo.';
            errBox.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Guardar nueva contraseña';
        }
    });
})();
</script>
</body>
</html>
