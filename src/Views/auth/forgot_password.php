<?php

/**
 * Solicitud de recuperación de contraseña (delegada a ID vía POST /auth/forgot-password).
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
            <h1 class="text-2xl font-extrabold tracking-tight text-slate-900">Recuperar contraseña</h1>
            <p class="mt-1 text-xs sm:text-sm text-slate-500">Te enviaremos un enlace seguro a tu correo registrado.</p>
        </div>

        <div id="fp-error" class="hidden mt-4 rounded-2xl bg-rose-50 px-3.5 py-2.5 text-xs font-semibold text-rose-700"></div>
        <div id="fp-ok" class="hidden mt-4 rounded-2xl bg-emerald-50 px-3.5 py-2.5 text-xs font-semibold text-emerald-800"></div>

        <form id="fp-form" class="mt-5 space-y-4">
            <div>
                <label class="label" for="email">Correo electrónico</label>
                <input id="email" type="email" class="input" required autocomplete="email" placeholder="tu@estudio.com">
            </div>
            <label class="flex items-start gap-2.5 rounded-2xl border border-slate-200 bg-slate-50/70 p-3 text-xs text-slate-600 cursor-pointer select-none">
                <input id="useRecoveryEmail" type="checkbox" class="mt-0.5 rounded border-slate-300 text-brand focus:ring-brand/30">
                <span><strong>¿Perdiste acceso a tu correo principal?</strong> Enviar el enlace a mi correo de recuperación registrado.</span>
            </label>
            <button id="fp-btn" type="submit" class="btn-primary w-full py-3.5 text-sm font-extrabold shadow-md">
                Enviar instrucciones
            </button>
        </form>

        <div class="mt-6 border-t border-slate-100 pt-4 text-center text-xs">
            <a href="<?= $e($basePath) ?>/login" class="font-bold text-brand-ink hover:underline">← Volver a iniciar sesión</a>
        </div>
    </div>
</div>

<script>
(function () {
    const base = (window.APP && window.APP.basePath) || '';
    const errBox = document.getElementById('fp-error');
    const okBox = document.getElementById('fp-ok');
    const btn = document.getElementById('fp-btn');

    document.getElementById('fp-form').addEventListener('submit', async (e) => {
        e.preventDefault();
        errBox.classList.add('hidden');
        okBox.classList.add('hidden');
        btn.disabled = true;
        btn.textContent = 'Enviando…';

        try {
            const res = await fetch(base + '/auth/forgot-password', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({
                    email: document.getElementById('email').value.trim(),
                    useRecoveryEmail: Boolean(document.getElementById('useRecoveryEmail')?.checked),
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                errBox.textContent = data.error || data.message || 'No se pudo procesar la solicitud.';
                errBox.classList.remove('hidden');
                return;
            }
            okBox.textContent = 'Si el correo está registrado, enviamos un enlace de recuperación válido por 15 minutos.';
            okBox.classList.remove('hidden');
        } catch {
            errBox.textContent = 'Error de conexión. Intenta de nuevo.';
            errBox.classList.remove('hidden');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Enviar instrucciones';
        }
    });
})();
</script>
</body>
</html>
