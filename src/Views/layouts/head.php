<?php

/**
 * <head> compartido por el portal y el panel.
 *
 * @var array<string, mixed> $tenant
 * @var string               $title
 * @var string               $basePath
 * @var array<string, mixed> $appConfig
 * @var callable             $e
 */

?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= $e($title) ?></title>
<?php
    $seoData = is_array($seo ?? null) ? $seo : [];
    $seoDesc = (string) ($seoData['description'] ?? 'MiStudio · Reservas de citas en línea, pagos y tienda para estéticas, barberías, estudios de uñas, pestañas y cejas, spas y estudios de arte corporal (tatuajes, piercing y micropigmentación).');
    $seoKeywords = $seoData['keywords'] ?? null;
    $seoAuthor = $seoData['author'] ?? null;
    $seoPublisher = $seoData['publisher'] ?? null;
    $seoAppName = $seoData['application_name'] ?? null;
    $seoThemeColor = (string) ($seoData['theme_color'] ?? '#161616');
    $seoRobots = (string) ($seoData['robots'] ?? 'index, follow');
    $seoGooglebot = $seoData['googlebot'] ?? null;
    $seoCanonical = $seoData['canonical'] ?? null;
    $seoHreflangs = is_array($seoData['hreflangs'] ?? null) ? $seoData['hreflangs'] : [];
    $seoSiteName = (string) ($seoData['site_name'] ?? 'MiStudio');
    $seoOgType = (string) ($seoData['og_type'] ?? 'website');
    $seoOgTitle = (string) ($seoData['og_title'] ?? $title);
    $seoOgDesc = (string) ($seoData['og_description'] ?? $seoDesc);
    $seoImage = $seoData['image'] ?? null;
    $seoImageW = (int) ($seoData['image_width'] ?? 1200);
    $seoImageH = (int) ($seoData['image_height'] ?? 630);
    $seoImageAlt = (string) ($seoData['image_alt'] ?? $title);
    $seoTwitterSite = $seoData['twitter_site'] ?? null;
    $seoTwitterTitle = (string) ($seoData['twitter_title'] ?? $title);
    $seoTwitterDesc = (string) ($seoData['twitter_description'] ?? $seoDesc);
    $seoTwitterImageAlt = (string) ($seoData['twitter_image_alt'] ?? $seoImageAlt);
    $seoJsonLd = $seoData['json_ld'] ?? null;
    $customFavicon = !empty($seoData['favicon']) ? (string) $seoData['favicon'] : null;
?>
<meta name="description" content="<?= $e($seoDesc) ?>">
<?php if (is_string($seoKeywords) && $seoKeywords !== '') { ?>
<meta name="keywords" content="<?= $e($seoKeywords) ?>">
<?php } ?>
<?php if (is_string($seoAuthor) && $seoAuthor !== '') { ?>
<meta name="author" content="<?= $e($seoAuthor) ?>">
<?php } ?>
<?php if (is_string($seoPublisher) && $seoPublisher !== '') { ?>
<meta name="publisher" content="<?= $e($seoPublisher) ?>">
<?php } ?>
<?php if (is_string($seoAppName) && $seoAppName !== '') { ?>
<meta name="application-name" content="<?= $e($seoAppName) ?>">
<?php } ?>
<meta name="robots" content="<?= $e($seoRobots) ?>">
<?php if (is_string($seoGooglebot) && $seoGooglebot !== '') { ?>
<meta name="googlebot" content="<?= $e($seoGooglebot) ?>">
<?php } ?>
<?php if (is_string($seoCanonical) && $seoCanonical !== '') { ?>
<link rel="canonical" href="<?= $e($seoCanonical) ?>">
<?php } ?>
<?php foreach ($seoHreflangs as $hl => $href) { ?>
<link rel="alternate" hreflang="<?= $e((string) $hl) ?>" href="<?= $e((string) $href) ?>">
<?php } ?>

<!-- Open Graph (WhatsApp, Facebook, Instagram, LinkedIn, Telegram) -->
<meta property="og:type" content="<?= $e($seoOgType) ?>">
<meta property="og:site_name" content="<?= $e($seoSiteName) ?>">
<meta property="og:locale" content="es_MX">
<?php if (is_string($seoCanonical) && $seoCanonical !== '') { ?>
<meta property="og:url" content="<?= $e($seoCanonical) ?>">
<?php } ?>
<meta property="og:title" content="<?= $e($seoOgTitle) ?>">
<meta property="og:description" content="<?= $e($seoOgDesc) ?>">
<?php if (is_string($seoImage) && $seoImage !== '') { ?>
<meta property="og:image" content="<?= $e($seoImage) ?>">
<meta property="og:image:secure_url" content="<?= $e($seoImage) ?>">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="<?= $seoImageW ?>">
<meta property="og:image:height" content="<?= $seoImageH ?>">
<meta property="og:image:alt" content="<?= $e($seoImageAlt) ?>">
<?php } ?>

<!-- Twitter / X Cards -->
<meta name="twitter:card" content="summary_large_image">
<?php if (is_string($seoTwitterSite) && $seoTwitterSite !== '') { ?>
<meta name="twitter:site" content="<?= $e($seoTwitterSite) ?>">
<?php } ?>
<meta name="twitter:title" content="<?= $e($seoTwitterTitle) ?>">
<meta name="twitter:description" content="<?= $e($seoTwitterDesc) ?>">
<?php if (is_string($seoImage) && $seoImage !== '') { ?>
<meta name="twitter:image" content="<?= $e($seoImage) ?>">
<meta name="twitter:image:alt" content="<?= $e($seoTwitterImageAlt) ?>">
<?php } ?>

<?php if (is_array($seoJsonLd) && $seoJsonLd !== []) { ?>
<script type="application/ld+json"><?= json_encode($seoJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php } ?>

<meta name="theme-color" content="<?= $e($seoThemeColor) ?>">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<?php
    $pwaScope = (string) ($appConfig['scope'] ?? 'portal');
    $pwaSlug = (string) ($appConfig['tenantSlug'] ?? '');
    $appleTitle = $pwaScope === 'admin' ? 'MiStudio Admin' : 'MiStudio';
?>
<meta name="apple-mobile-web-app-title" content="<?= $e($appleTitle) ?>">
<?php
    // Dos PWAs independientes con scope e id separados:
    //  - Portal Cliente ('portal'): /manifest.webmanifest (id: /mistudio-client, scope: /)
    //  - Panel Admin ('admin'):     /admin/manifest.webmanifest (id: /mistudio-admin, scope: /admin)
    if ($pwaScope === 'portal' && $pwaSlug !== '') {
?>
<link rel="manifest" href="<?= $e($basePath) ?>/manifest.webmanifest">
<?php } elseif ($pwaScope === 'admin' && $pwaSlug !== '') { ?>
<link rel="manifest" href="<?= $e($basePath) ?>/admin/manifest.webmanifest">
<?php } ?>
<?php if ($customFavicon !== null && $pwaSlug !== '') { ?>
<link rel="icon" type="image/png" sizes="192x192" href="<?= $e($basePath) ?>/pwa-icon-192.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $e($basePath) ?>/pwa-icon-180.png">
<?php } else { ?>
<link rel="icon" href="<?= $e($basePath) ?>/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="48x48" href="<?= $e($basePath) ?>/favicon-48x48.png">
<link rel="icon" type="image/png" sizes="96x96" href="<?= $e($basePath) ?>/favicon-96x96.png">
<link rel="icon" type="image/png" sizes="192x192" href="<?= $e($basePath) ?>/favicon-192x192.png">
<link rel="apple-touch-icon" sizes="180x180" href="<?= $e($basePath) ?>/apple-touch-icon.png">
<?php } ?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@400;700&display=swap" rel="stylesheet">

<script>
    window.APP = <?= json_encode($appConfig, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;
    window.__pwaDeferredPrompt = null;
    window.addEventListener('beforeinstallprompt', function (event) {
        event.preventDefault();
        window.__pwaDeferredPrompt = event;
        window.dispatchEvent(new CustomEvent('pwa-install-ready'));
    });
    if ('serviceWorker' in navigator && window.isSecureContext && (window.APP.scope === 'portal' || window.APP.scope === 'admin')) {
        window.addEventListener('load', function () {
            var swBase = window.APP.basePath || '';
            navigator.serviceWorker.register(swBase + '/sw.js', { scope: swBase + '/' }).catch(function () {});
        });
    }
    // En iOS standalone, mantiene los enlaces internos DENTRO de su propio scope (admin vs portal)
    // para que MiStudio Admin nunca capture enlaces públicos del Portal Cliente ni viceversa.
    if (window.navigator && window.navigator.standalone === true) {
        document.addEventListener('click', function (ev) {
            if (ev.defaultPrevented || ev.button !== 0 || ev.metaKey || ev.ctrlKey || ev.shiftKey || ev.altKey) return;
            var link = ev.target && ev.target.closest ? ev.target.closest('a[href]') : null;
            if (!link) return;
            var href = link.getAttribute('href');
            if (!href || href.charAt(0) === '#' || /^(mailto:|tel:|javascript:)/i.test(href) || link.hasAttribute('download')) return;
            if (link.getAttribute('target') === '_blank') return;
            try {
                var targetUrl = new URL(link.href, window.location.href);
                if (targetUrl.origin !== window.location.origin) return;
                var isAdminTarget = /^\/admin(\/|$)/.test(targetUrl.pathname) || /\/admin(\/|$)/.test(targetUrl.pathname);
                if (window.APP && window.APP.scope === 'admin' && !isAdminTarget) return;
                if (window.APP && window.APP.scope === 'portal' && isAdminTarget) return;
                ev.preventDefault();
                window.location.href = targetUrl.href;
            } catch (e) {}
        }, false);
    }
    (function () {
        var key = 'citas_theme_' + (window.APP.scope || 'portal') + '_' + (window.APP.tenantSlug || 'default');
        var saved = null;
        try { saved = localStorage.getItem(key); } catch (e) {}
        if (saved === 'dark') document.documentElement.classList.add('dark');
    })();
    (function () {
        var root = document.documentElement;
        var syncViewport = function () {
            var vv = window.visualViewport;
            var h = vv ? Math.round(vv.height) : window.innerHeight;
            var t = vv ? Math.max(0, Math.round(vv.offsetTop)) : 0;
            root.style.setProperty('--vvh', h + 'px');
            root.style.setProperty('--vvt', t + 'px');
            window.dispatchEvent(new CustomEvent('mistudio-viewport-resize', { detail: { height: h, top: t } }));
        };
        syncViewport();
        if (window.visualViewport) {
            window.visualViewport.addEventListener('resize', syncViewport);
            window.visualViewport.addEventListener('scroll', syncViewport);
        }
        window.addEventListener('resize', syncViewport);
        window.addEventListener('orientationchange', function () { setTimeout(syncViewport, 120); });
    })();
</script>
<script src="https://cdn.tailwindcss.com?plugins=forms"></script>
<script>
    tailwind.config = {
        darkMode: 'class',
        theme: {
            extend: {
                fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                colors: {
                    brand: {
                        DEFAULT: 'rgb(var(--brand) / <alpha-value>)',
                        hover: 'rgb(var(--brand-hover) / <alpha-value>)',
                        ink: 'rgb(var(--brand-ink) / <alpha-value>)',
                        contrast: 'rgb(var(--brand-contrast) / <alpha-value>)',
                    },
                    soft: {
                        DEFAULT: 'rgb(var(--soft) / <alpha-value>)',
                        contrast: 'rgb(var(--soft-contrast) / <alpha-value>)',
                    },
                },
            },
        },
    };
</script>
<style>
    /* ================================================================
       Paleta de Marca: Negro Carbón · Blanco Hueso · Dorado Arena
       ================================================================ */
    :root {
        /* 1. Negro Carbón */
        --charcoal: #1E1E1E;
        --oled: #121214;
        --elevated: #2A2A2D;
        --ink-muted: #4B5563;

        /* 2. Gris Claro */
        --gray-border: #D1D5DB;
        --gray-canvas: #F9FAFB;
        --gray-soft: #F3F4F6;
        --gray-icon: #9CA3AF;

        /* 3. Blanco y Glassmorphism */
        --pure-white: #FFFFFF;
        --bone: #FAF8F5;
        --glass-light: rgba(255, 255, 255, 0.85);
        --glass-dark: rgba(30, 30, 30, 0.86);

        /* 4. Dorado Arena (RGB para Tailwind con opacidad) */
        --brand: 197 168 128;          /* #C5A880 Dorado Arena */
        --brand-hover: 179 147 104;    /* #B39368 Dorado Medio */
        --brand-ink: 140 111 71;       /* #8C6F47 Bronce Oscuro (legible sobre blanco) */
        --brand-contrast: 30 30 30;    /* #1E1E1E Negro Carbón sobre dorado */
        --soft: 243 236 225;           /* #F3ECE1 Champán Claro */
        --soft-contrast: 140 111 71;   /* #8C6F47 Bronce Oscuro */

        /* 5. Semánticos armonizados */
        --sage: #6B8E78;
        --sage-soft: #ECF2EE;
        --sage-ink: #466652;
        --amber-warm: #D99B52;
        --amber-soft: #FBF3E8;
        --amber-ink: #996426;
        --terracotta: #C86D6D;
        --terracotta-soft: #F9ECEC;
        --terracotta-ink: #9B4444;
    }

    html.dark {
        color-scheme: dark;
        --brand: 197 168 128;          /* #C5A880 Dorado Arena */
        --brand-hover: 179 147 104;    /* #B39368 Dorado Medio */
        --brand-ink: 197 168 128;      /* #C5A880 Dorado Arena brillante sobre oscuro */
        --brand-contrast: 30 30 30;    /* #1E1E1E */
        --soft: 54 47 38;              /* Champán oscuro translúcido */
        --soft-contrast: 243 236 225;  /* #F3ECE1 Champán Claro */
    }

    [x-cloak] { display: none !important; }
    .no-scrollbar::-webkit-scrollbar { display: none; }
    .no-scrollbar { scrollbar-width: none; }
    @media (max-width: 639px) {
        .chat-sheet-viewport {
            top: var(--vvt, 0px) !important;
            left: 0 !important;
            right: 0 !important;
            bottom: auto !important;
            height: var(--vvh, 100dvh) !important;
        }
    }
    @keyframes mistudioLogoShimmer {
        0% { transform: translateX(-120%) skewX(-18deg); }
        100% { transform: translateX(220%) skewX(-18deg); }
    }
    .mistudio-logo-shimmer {
        animation: mistudioLogoShimmer 1.35s ease-in-out infinite;
    }
    #mp-appt-brick, #mp-order-brick {
        width: 100%;
        max-width: 100%;
        box-sizing: border-box;
    }
    #mp-appt-brick iframe, #mp-order-brick iframe {
        max-width: 100% !important;
    }

    /* ================================================================ Modo Claro (Base Editorial) */
    html, body { overflow-x: clip; max-width: 100%; }
    html.modal-scroll-lock, body.modal-scroll-lock {
        overflow: hidden !important;
        overscroll-behavior: none !important;
        touch-action: none;
    }
    html.modal-scroll-lock .ms-modal-body,
    html.modal-scroll-lock .overflow-y-auto,
    html.modal-scroll-lock .overflow-auto {
        overscroll-behavior: contain !important;
        touch-action: pan-y;
    }
    .overflow-y-auto {
        overscroll-behavior: contain;
        scrollbar-width: thin;
        scrollbar-color: rgba(156, 163, 175, 0.45) transparent;
    }
    .overflow-y-auto::-webkit-scrollbar { width: 5px; height: 5px; }
    .overflow-y-auto::-webkit-scrollbar-track { background: transparent; margin: 12px 0; }
    .overflow-y-auto::-webkit-scrollbar-thumb { background-color: rgba(156, 163, 175, 0.45); border-radius: 9999px; }
    .overflow-y-auto::-webkit-scrollbar-thumb:hover { background-color: rgba(197, 168, 128, 0.85); }
    .overflow-y-auto::-webkit-scrollbar-button { display: none; width: 0; height: 0; }
    html.dark .overflow-y-auto { scrollbar-color: rgba(197, 168, 128, 0.35) transparent; }
    html.dark .overflow-y-auto::-webkit-scrollbar-thumb { background-color: rgba(197, 168, 128, 0.32); }
    body { background-color: var(--bone); color: var(--charcoal); }
    .admin-body { background-color: var(--gray-canvas); color: var(--charcoal); }
    .admin-sidebar { background-color: var(--bone); border-color: rgba(209, 213, 219, 0.85); }
    .glass-header {
        background-color: var(--glass-light) !important;
        backdrop-filter: blur(16px);
        -webkit-backdrop-filter: blur(16px);
        border-color: rgba(209, 213, 219, 0.75) !important;
    }
    .mobile-dock {
        background-color: rgba(255, 255, 255, 0.92);
        backdrop-filter: blur(18px);
        -webkit-backdrop-filter: blur(18px);
        border: 1px solid rgba(209, 213, 219, 0.85);
        box-shadow: 0 12px 34px -8px rgba(30, 30, 30, 0.18), 0 2px 8px -2px rgba(30, 30, 30, 0.08);
    }
    .mobile-dock-fab {
        box-shadow: 0 10px 24px -6px rgba(197, 168, 128, 0.65), 0 0 0 4px var(--bone);
    }

    /* Texto dorado legible sobre fondo claro (#8C6F47 Bronce Oscuro) */
    .text-brand { color: rgb(var(--brand-ink)) !important; }

    /* Neutros armonizados en Modo Claro (contraste AA reforzado) */
    .text-slate-900, .text-slate-800 { color: #1E1E1E !important; }
    .text-slate-700, .text-slate-600, .text-slate-500 { color: #4B5563 !important; }
    .text-slate-400 { color: #6B7280 !important; }
    .bg-slate-50 { background-color: #F9FAFB !important; }
    .bg-slate-100 { background-color: #F3F4F6 !important; }
    .bg-slate-200 { background-color: #E5E7EB !important; }
    .bg-slate-900 { background-color: #1E1E1E !important; }
    .border-slate-200, .border-slate-200\/80, .border-slate-200\/90, .border-slate-300 { border-color: #D1D5DB !important; }
    .border-slate-100 { border-color: #ECEAE5 !important; }
    .ring-slate-200 { --tw-ring-color: #D1D5DB !important; }

    /* Estados Semánticos Armonizados (Modo Claro) */
    /* Confirmada / Éxito · Verde Salvia */
    .bg-emerald-50, .bg-emerald-50\/70, .bg-emerald-100, .bg-sky-50, .bg-sky-100 { background-color: var(--sage-soft) !important; }
    .bg-emerald-200 { background-color: #DCE8E0 !important; }
    .bg-emerald-500, .bg-emerald-600, .bg-sky-500 { background-color: var(--sage) !important; }
    .hover\:bg-emerald-700:hover { background-color: #5A7B66 !important; }
    .hover\:bg-emerald-50:hover, .hover\:bg-emerald-100:hover, .hover\:bg-sky-50:hover { background-color: #E1ECE5 !important; }
    .border-emerald-200, .ring-emerald-200, .ring-sky-200 { border-color: #C4D9CC !important; --tw-ring-color: #C4D9CC !important; }
    .text-emerald-900, .text-emerald-800, .text-emerald-700, .text-emerald-600,
    .text-sky-900, .text-sky-800, .text-sky-700 { color: var(--sage-ink) !important; }

    /* Pendiente / Aviso · Ámbar Cálido */
    .bg-amber-50, .bg-amber-100 { background-color: var(--amber-soft) !important; }
    .bg-amber-200, .bg-amber-200\/80 { background-color: #F4E1C6 !important; }
    .bg-amber-400, .bg-amber-500 { background-color: var(--amber-warm) !important; }
    .hover\:bg-amber-50:hover { background-color: #F6E9D5 !important; }
    .border-amber-200, .border-amber-300, .ring-amber-200 { border-color: #EBD0AB !important; --tw-ring-color: #EBD0AB !important; }
    .text-amber-950, .text-amber-900, .text-amber-900\/90,
    .text-amber-800, .text-amber-800\/90, .text-amber-700, .text-amber-600 { color: var(--amber-ink) !important; }

    /* Cancelada / Error · Terracota Suave */
    .bg-rose-50, .bg-rose-100 { background-color: var(--terracotta-soft) !important; }
    .bg-rose-500, .bg-rose-600 { background-color: var(--terracotta) !important; }
    .hover\:bg-rose-50:hover { background-color: #F3DFDF !important; }
    .hover\:bg-rose-700:hover { background-color: #B45A5A !important; }
    .border-rose-200, .ring-rose-200 { border-color: #E8C5C5 !important; --tw-ring-color: #E8C5C5 !important; }
    .text-rose-800, .text-rose-700, .text-rose-600 { color: var(--terracotta-ink) !important; }

    /* ================================================================ Modo Nocturno (OLED #121214 · Carbón #1E1E1E · Elevada #2A2A2D) */
    html.dark body,
    html.dark .admin-body { background-color: var(--oled) !important; color: #FAF8F5 !important; }
    html.dark .admin-sidebar { background-color: var(--charcoal) !important; border-color: rgba(255, 255, 255, 0.08) !important; }
    html.dark .glass-header {
        background-color: var(--glass-dark) !important;
        border-color: rgba(255, 255, 255, 0.08) !important;
    }
    html.dark .mobile-dock {
        background-color: rgba(30, 30, 30, 0.92) !important;
        border-color: rgba(255, 255, 255, 0.10) !important;
        box-shadow: 0 14px 36px -6px rgba(0, 0, 0, 0.65), 0 0 0 1px rgba(197, 168, 128, 0.14) !important;
    }
    html.dark .mobile-dock-fab {
        box-shadow: 0 10px 26px -6px rgba(197, 168, 128, 0.45), 0 0 0 4px var(--oled) !important;
    }

    html.dark .card {
        background-color: var(--elevated) !important;
        border-color: rgba(255, 255, 255, 0.07) !important;
        box-shadow: 0 2px 14px -4px rgba(0, 0, 0, 0.45) !important;
    }
    html.dark .bg-white { background-color: var(--elevated) !important; }
    html.dark .bg-white\/95,
    html.dark .bg-white\/90 { background-color: var(--glass-dark) !important; }
    html.dark .bg-slate-50,
    html.dark .bg-slate-50\/50,
    html.dark .bg-slate-50\/60,
    html.dark .bg-slate-50\/70,
    html.dark .bg-slate-50\/80 { background-color: var(--charcoal) !important; }
    html.dark .bg-slate-100,
    html.dark .bg-slate-100\/70,
    html.dark .bg-slate-100\/80 { background-color: #242427 !important; }
    html.dark .bg-slate-200 { background-color: #343438 !important; }
    html.dark .bg-slate-200\/60 { background-color: rgba(52, 52, 56, 0.65) !important; }
    html.dark .hover\:bg-slate-50:hover,
    html.dark .hover\:bg-slate-100:hover { background-color: #323236 !important; }
    html.dark .hover\:bg-slate-200:hover { background-color: #3D3D42 !important; }
    html.dark .hover\:bg-pink-100:hover { background-color: rgba(232, 121, 169, 0.24) !important; }
    html.dark .hover\:bg-blue-100:hover { background-color: rgba(96, 165, 250, 0.24) !important; }

    html.dark .border-slate-100,
    html.dark .border-slate-200,
    html.dark .border-slate-200\/80,
    html.dark .border-slate-200\/90,
    html.dark .border-\[\#D1D5DB\],
    html.dark .border-\[\#D1D5DB\]\/80,
    html.dark .border-black\/5 { border-color: rgba(255, 255, 255, 0.08) !important; }
    html.dark .border-slate-300 { border-color: rgba(255, 255, 255, 0.16) !important; }
    html.dark .divide-slate-100 > :not([hidden]) ~ :not([hidden]) { border-color: rgba(255, 255, 255, 0.08) !important; }
    html.dark .ring-slate-200,
    html.dark .ring-slate-100,
    html.dark .ring-black\/5 { --tw-ring-color: rgba(255, 255, 255, 0.12) !important; }

    html.dark .text-slate-900 { color: #FAF8F5 !important; }
    html.dark .text-slate-800 { color: #F3F4F6 !important; }
    html.dark .text-slate-700 { color: #E5E7EB !important; }
    html.dark .text-slate-600 { color: #D1D5DB !important; }
    html.dark .text-slate-500 { color: #B4BAC4 !important; }
    html.dark .text-slate-400 { color: #9CA3AF !important; }
    html.dark .hover\:text-slate-900:hover,
    html.dark .hover\:text-slate-800:hover,
    html.dark .hover\:text-slate-700:hover { color: #FAF8F5 !important; }

    html.dark .input { background-color: var(--charcoal) !important; border-color: #3A3A3F !important; color: #FAF8F5 !important; }
    html.dark .input:focus { background-color: #18181B !important; border-color: #C5A880 !important; }
    html.dark .input::placeholder { color: #9CA3AF !important; }
    html.dark select.input option { background-color: var(--elevated); color: #FAF8F5; }
    html.dark .dropdown-trigger { background-color: var(--charcoal) !important; border-color: #3A3A3F !important; color: #FAF8F5 !important; }
    html.dark .dropdown-trigger:hover { border-color: rgba(197, 168, 128, 0.55) !important; background-color: #242427 !important; }
    html.dark .dropdown-panel { background-color: var(--elevated) !important; border-color: rgba(255, 255, 255, 0.12) !important; }
    html.dark .btn-light { background-color: var(--elevated) !important; color: #FAF8F5 !important; --tw-ring-color: rgba(255, 255, 255, 0.14) !important; }
    html.dark .btn-light:hover { background-color: #343438 !important; --tw-ring-color: rgba(197, 168, 128, 0.45) !important; }

    /* Semánticos armonizados en Modo Nocturno */
    html.dark .bg-emerald-50, html.dark .bg-emerald-50\/70,
    html.dark .bg-sky-50 { background-color: rgba(107, 142, 120, 0.16) !important; }
    html.dark .bg-emerald-100, html.dark .bg-emerald-200,
    html.dark .bg-sky-100 { background-color: rgba(107, 142, 120, 0.24) !important; }
    html.dark .border-emerald-200, html.dark .ring-emerald-200,
    html.dark .ring-sky-200 { border-color: rgba(107, 142, 120, 0.42) !important; --tw-ring-color: rgba(107, 142, 120, 0.42) !important; }
    html.dark .text-emerald-900, html.dark .text-emerald-800, html.dark .text-emerald-700, html.dark .text-emerald-600,
    html.dark .text-sky-900, html.dark .text-sky-800, html.dark .text-sky-700 { color: #A6C8B3 !important; }

    html.dark .bg-amber-50 { background-color: rgba(217, 155, 82, 0.15) !important; }
    html.dark .bg-amber-100, html.dark .bg-amber-200,
    html.dark .bg-amber-200\/80 { background-color: rgba(217, 155, 82, 0.24) !important; }
    html.dark .border-amber-200, html.dark .border-amber-300,
    html.dark .ring-amber-200 { border-color: rgba(217, 155, 82, 0.42) !important; --tw-ring-color: rgba(217, 155, 82, 0.42) !important; }
    html.dark .text-amber-950, html.dark .text-amber-900, html.dark .text-amber-900\/90,
    html.dark .text-amber-800, html.dark .text-amber-800\/90, html.dark .text-amber-700,
    html.dark .text-amber-600 { color: #EDC38E !important; }

    html.dark .bg-rose-50 { background-color: rgba(200, 109, 109, 0.16) !important; }
    html.dark .bg-rose-100 { background-color: rgba(200, 109, 109, 0.24) !important; }
    html.dark .border-rose-200, html.dark .ring-rose-200 { border-color: rgba(200, 109, 109, 0.42) !important; --tw-ring-color: rgba(200, 109, 109, 0.42) !important; }
    html.dark .text-rose-800, html.dark .text-rose-700, html.dark .text-rose-600 { color: #E5A4A4 !important; }

    html.dark .bg-pink-50 { background-color: rgba(232, 121, 169, 0.16) !important; }
    html.dark .text-pink-700 { color: #F5B8D2 !important; }
    html.dark .bg-blue-50 { background-color: rgba(96, 165, 250, 0.16) !important; }
    html.dark .text-blue-700 { color: #93C5FD !important; }
    html.dark .bg-violet-50 { background-color: rgba(196, 181, 253, 0.14) !important; }
    html.dark .text-violet-700 { color: #D4C8F7 !important; }

    /* ================================================================
       Componente reutilizable de marca: MiStudio (Plus Jakarta Sans 400/700)
       ================================================================ */
    .mistudio-brand {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        font-family: 'Plus Jakarta Sans', 'Clear Sans', sans-serif;
        line-height: 1;
        text-decoration: none;
        user-select: none;
    }
    .mistudio-brand--sm { font-size: 1rem; }
    .mistudio-brand--md { font-size: 1.45rem; }
    .mistudio-brand--lg { font-size: 1.65rem; }
    @media (min-width: 640px) { .mistudio-brand--lg { font-size: 1.95rem; } }
    .mistudio-brand--xl { font-size: 2.25rem; }

    .mistudio-brand--surface {
        padding: 0.45rem 0.85rem;
        border-radius: 0.875rem;
    }

    .mistudio-isotipo {
        height: 0.92em;
        width: auto;
        flex-shrink: 0;
        display: block;
        transform: translateY(-0.06em);
    }

    .mistudio-wordmark {
        display: inline-flex;
        align-items: baseline;
        font-family: 'Plus Jakarta Sans', 'Clear Sans', sans-serif;
        letter-spacing: -0.02em;
        line-height: 1;
    }
    .mistudio-mi { font-weight: 400; }
    .mistudio-studio { font-weight: 700; }

    /* Variante: Auto (sigue el modo claro/nocturno de la interfaz) */
    .mistudio-brand--auto .mistudio-mi { color: #1E1E1E; }
    .mistudio-brand--auto .mistudio-studio { color: #C5A880; }
    .mistudio-brand--auto .mistudio-isotipo--dark { display: block; }
    .mistudio-brand--auto .mistudio-isotipo--gold { display: none; }
    html.dark .mistudio-brand--auto .mistudio-mi { color: #FFFFFF !important; }
    html.dark .mistudio-brand--auto .mistudio-studio { color: #C5A880 !important; }
    html.dark .mistudio-brand--auto .mistudio-isotipo--dark { display: none; }
    html.dark .mistudio-brand--auto .mistudio-isotipo--gold { display: block; }

    /* Variante: Modo Oscuro (Principal) */
    .mistudio-brand--dark.mistudio-brand--surface { background-color: #1E1E1E; }
    .mistudio-brand--dark .mistudio-mi { color: #FFFFFF !important; }
    .mistudio-brand--dark .mistudio-studio { color: #C5A880 !important; }

    /* Variante: Modo Oscuro Monocromo */
    .mistudio-brand--dark-mono.mistudio-brand--surface { background-color: #1E1E1E; }
    .mistudio-brand--dark-mono .mistudio-mi,
    .mistudio-brand--dark-mono .mistudio-studio { color: #FFFFFF !important; }

    /* Variante: Modo Claro */
    .mistudio-brand--light.mistudio-brand--surface { background-color: #FFFFFF; }
    .mistudio-brand--light .mistudio-mi { color: #1E1E1E !important; }
    .mistudio-brand--light .mistudio-studio { color: #C5A880 !important; }

    /* Variante: Modo Claro Monocromo */
    .mistudio-brand--light-mono.mistudio-brand--surface { background-color: #FFFFFF; }
    .mistudio-brand--light-mono .mistudio-mi,
    .mistudio-brand--light-mono .mistudio-studio { color: #1E1E1E !important; }

    /* Variante: Acento Dorado */
    .mistudio-brand--gold.mistudio-brand--surface { background-color: #1E1E1E; }
    .mistudio-brand--gold .mistudio-mi,
    .mistudio-brand--gold .mistudio-studio { color: #C5A880 !important; }

    /* Logo Nagual del footer adaptable a modo claro / nocturno */
    .nagual-logo--light { display: block; }
    .nagual-logo--dark { display: none; }
    html.dark .nagual-logo--light { display: none; }
    html.dark .nagual-logo--dark { display: block; }

    /* ================================================================
       Modales y Bottom-Sheets unificados (.ms-modal-sheet / .ms-modal-dialog)
       ================================================================ */
    .ms-modal-sheet,
    .ms-modal-dialog {
        width: 100%;
        height: 84dvh;
        max-height: 700px;
        border-radius: 1.5rem 1.5rem 0 0;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    @media (min-width: 768px) {
        .ms-modal-sheet,
        .ms-modal-dialog {
            width: 100%;
            max-width: 580px;
            height: 640px;
            max-height: 88vh;
            border-radius: 1.5rem;
        }
    }
    .ms-modal-header {
        flex-shrink: 0;
    }
    .ms-modal-body {
        flex: 1 1 0%;
        min-height: 0;
        overflow-y: auto;
        overflow-x: hidden;
    }
    .ms-modal-footer {
        flex-shrink: 0;
    }
    @media (max-width: 767px) {
        .ms-modal-footer {
            padding-bottom: max(0.85rem, env(safe-area-inset-bottom, 0px)) !important;
        }
        .ms-modal-sheet,
        .ms-modal-dialog {
            padding-bottom: env(safe-area-inset-bottom, 0px);
        }
    }
    /* Evitar desbordamientos horizontales en tablas pequeñas */
    .overflow-x-auto {
        -webkit-overflow-scrolling: touch;
        max-width: 100%;
    }
    /* Modal de Chat unificado para móvil, tablet y escritorio */
    .ms-chat-dialog {
        width: 100%;
        height: 86dvh;
        max-height: 86dvh;
        border-radius: 1.5rem 1.5rem 0 0;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }
    @media (min-width: 768px) {
        .ms-chat-dialog {
            width: 100%;
            max-width: 680px;
            height: 80vh;
            max-height: 680px;
            border-radius: 20px;
            margin: auto;
        }
    }
    /* Campos en modo solo lectura (fieldset disabled) */
    fieldset:disabled input:not([type="checkbox"]):not([type="radio"]),
    fieldset:disabled textarea,
    fieldset:disabled select {
        opacity: 0.88;
        cursor: default;
        background-color: #F8FAFC;
        border-color: #E2E8F0;
    }
    fieldset:disabled button.dropdown-trigger {
        opacity: 0.88;
        cursor: default;
        pointer-events: none;
    }
    html.dark fieldset:disabled input:not([type="checkbox"]):not([type="radio"]),
    html.dark fieldset:disabled textarea,
    html.dark fieldset:disabled select {
        background-color: rgba(255, 255, 255, 0.04);
        border-color: rgba(255, 255, 255, 0.08);
    }
</style>
<style type="text/tailwindcss">
    @layer components {
        .btn { @apply inline-flex min-h-[40px] items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold transition duration-150 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand/50 disabled:cursor-not-allowed disabled:opacity-50; }
        .btn-primary { @apply btn bg-brand text-brand-contrast shadow-sm hover:bg-brand-hover active:scale-[0.99]; }
        .btn-light { @apply btn bg-white text-[#1E1E1E] ring-1 ring-[#D1D5DB] hover:bg-[#FAF8F5] hover:ring-[#C5A880]/70; }
        .btn-danger { @apply btn bg-[#C86D6D] text-white hover:bg-[#B45A5A] shadow-sm; }
        .btn-xs { @apply inline-flex min-h-[32px] items-center gap-1 rounded-lg px-2.5 py-1 text-xs font-semibold ring-1 transition; }
        .input { @apply block min-h-[42px] w-full rounded-xl border-[#D1D5DB] bg-[#F3F4F6] text-sm text-[#1E1E1E] shadow-sm placeholder:text-[#6B7280] focus:border-brand focus:bg-white focus:ring-brand/35 transition; }
        .label { @apply mb-1 block text-xs font-semibold uppercase tracking-wide text-[#4B5563]; }
        .field-error { @apply mt-1 text-xs font-medium text-[#9B4444]; }
        .card { @apply rounded-2xl border border-[#D1D5DB]/80 bg-white shadow-[0_2px_12px_-4px_rgba(30,30,30,0.06)]; }
        .badge { @apply inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold; }
        .dropdown-trigger { @apply flex min-h-[42px] w-full items-center justify-between gap-2 rounded-xl border border-[#D1D5DB] bg-[#F3F4F6] px-3.5 py-2 text-left text-sm font-medium text-[#1E1E1E] shadow-sm transition hover:border-[#C5A880]/70 hover:bg-white focus:border-brand focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand/35; }
        .dropdown-panel { @apply absolute left-0 z-40 mt-1.5 w-full overflow-hidden rounded-2xl border border-[#D1D5DB] bg-white shadow-2xl; }
        .dropdown-item { @apply flex w-full items-center justify-between gap-2 rounded-xl px-3 py-2 text-left text-sm transition; }
    }
</style>
<?php $assetVer = rawurlencode((string) ($appConfig['appVersion'] ?? '12')); ?>
<script src="<?= $e($basePath) ?>/assets/js/app.js?v=<?= $assetVer ?>"></script>
<script src="<?= $e($basePath) ?>/assets/js/call-manager.js?v=<?= $assetVer ?>"></script>
