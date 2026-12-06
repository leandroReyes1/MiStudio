<?php

/**
 * Restablecimiento de contraseña mediante token enviado por ID (POST /auth/reset-password).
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
            background: radial-gradient(620px 380px at 85% 15%, rgba(197, 168, 128, 0.2), transparent 62%), #121214;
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
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Nueva contraseña</h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-500">Define tu nueva contraseña para volver a entrar a MiStudio.</p>
        </div>

        <div id="rp-error" class="hidden mt-4 rounded-2xl bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"></div>
        <div id="rp-ok" class="hidden mt-4 rounded-2xl bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800"></div>

        <form id="rp-form" class="mt-5 space-y-4">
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
                <label class="label" for="confirmPassword">Confirmar contraseña</label>
                <div class="relative">
                    <input id="confirmPassword" type="password" class="input pr-10" required minlength="8" autocomplete="new-password" placeholder="Repite tu contraseña">
                    <button type="button" data-pw-toggle="confirmPassword" tabindex="-1" class="absolute right-2 top-1/2 -translate-y-1/2 grid h-8 w-8 place-items-center rounded-lg text-slate-400 hover:bg-slate-100 hover:text-slate-700 transition" aria-label="Mostrar contraseña">
                        <svg data-eye-open class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
                        <svg data-eye-off class="hidden h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3.98 8.223A10.477 10.477 0 0 0 1.934 12C3.226 16.338 7.244 19.5 12 19.5c.993 0 1.953-.138 2.863-.395M6.228 6.228A10.451 10.451 0 0 1 12 4.5c4.756 0 8.773 3.162 10.065 7.498a10.522 10.522 0 0 1-4.293 5.774M6.228 6.228 3 3m3.228 3.228 3.65 3.65m7.894 7.894L21 21m-3.228-3.228-3.65-3.65m0 0a3 3 0 1 0-4.243-4.243m4.242 4.242L9.88 9.88"/></svg>
                    </button>
                </div>
            </div>
            <button id="rp-btn" type="submit" class="btn-primary w-full py-3.5 text-sm font-extrabold shadow-md">
                Restablecer contraseña
            </button>
        </form>

        <div class="mt-6 border-t border-slate-100 pt-4 text-center text-xs">
            <a href="<?= $e($basePath) ?>/login" class="font-bold text-brand-ink hover:underline">← Ir a iniciar sesión</a>
        </div>
    </div>
</div>

<script>
(function () {
    const base = (window.APP && window.APP.basePath) || '';
    const token = new URLSearchParams(window.location.search).get('token') || '';
    const errBox = document.getElementById('rp-error');
    const okBox = document.getElementById('rp-ok');
    const btn = document.getElementById('rp-btn');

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

    if (!token) {
        errBox.textContent = 'Falta el token de recuperación en el enlace.';
        errBox.classList.remove('hidden');
        btn.disabled = true;
    }

    document.getElementById('rp-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        errBox.classList.add('hidden');
        okBox.classList.add('hidden');

        const next = document.getElementById('newPassword').value;
        const conf = document.getElementById('confirmPassword').value;
        if (next !== conf) {
            errBox.textContent = 'Las contraseñas no coinciden.';
            errBox.classList.remove('hidden');
            return;
        }

        btn.disabled = true;
        btn.textContent = 'Guardando…';
        try {
            const res = await fetch(base + '/auth/reset-password', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ token, newPassword: next }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                errBox.textContent = data.error || data.message || 'El enlace expiró o no es válido.';
                errBox.classList.remove('hidden');
                return;
            }
            okBox.textContent = '¡Contraseña restablecida! Redirigiendo al inicio de sesión…';
            okBox.classList.remove('hidden');
            setTimeout(() => { window.location.href = base + '/login'; }, 1200);
        } catch {
            errBox.textContent = 'Error de conexión. Intenta de nuevo.';
            errBox.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Restablecer contraseña';
        }
    });
})();
</script>
</body>
</html>
