/**
 * Generador de imagen de calendario de disponibilidad (1080 x 1920 px · formato Historia 9:16)
 * para publicar en Instagram Stories, WhatsApp Status o Facebook.
 */
window.CalendarPoster = (() => {
    'use strict';

    const W = 1080;
    const H = 1920;
    const MONTHS = [
        'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
        'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
    ];
    const WEEKDAYS = ['LUN', 'MAR', 'MIÉ', 'JUE', 'VIE', 'SÁB', 'DOM'];

    const THEMES = {
        dark: {
            bgTop: '#121214',
            bgBottom: '#1C1B1E',
            glow: 'rgba(197, 168, 128, 0.16)',
            cardBg: '#1E1E1E',
            cardBorder: 'rgba(197, 168, 128, 0.24)',
            legendBg: 'rgba(255, 255, 255, 0.045)',
            legendBorder: 'rgba(197, 168, 128, 0.20)',
            title: '#FAF8F5',
            subtitle: '#C5A880',
            muted: '#9CA3AF',
            weekday: '#C5A880',
            todayRing: '#C5A880',
            logoFrame: '#2A2A2D',
            logoBorder: 'rgba(197, 168, 128, 0.35)',
            miColor: '#FFFFFF',
            studioColor: '#C5A880',
            watermarkAlpha: 0.42,
            isotipo: '/assets/brand/isotipo-gold.png',
            statuses: {
                available: { bg: 'rgba(107, 142, 120, 0.22)', border: 'rgba(126, 179, 146, 0.65)', text: '#FAF8F5', iconBg: '#4E8F69', iconFg: '#FFFFFF' },
                limited:   { bg: 'rgba(212, 163, 89, 0.22)',  border: 'rgba(212, 163, 89, 0.68)',  text: '#FAF8F5', iconBg: '#D4A359', iconFg: '#1E1E1E' },
                full:      { bg: 'rgba(200, 109, 109, 0.22)', border: 'rgba(200, 109, 109, 0.65)', text: '#FAF8F5', iconBg: '#C86D6D', iconFg: '#FFFFFF' },
                closed:    { bg: 'rgba(255, 255, 255, 0.03)', border: 'rgba(255, 255, 255, 0.08)', text: '#6B7280', iconBg: 'rgba(255,255,255,0.09)', iconFg: '#9CA3AF' },
                past:      { bg: 'rgba(255, 255, 255, 0.015)', border: 'rgba(255, 255, 255, 0.04)', text: '#4B5563', iconBg: 'transparent', iconFg: '#4B5563' },
            },
        },
        light: {
            bgTop: '#FAF8F5',
            bgBottom: '#EFE7DA',
            glow: 'rgba(197, 168, 128, 0.22)',
            cardBg: '#FFFFFF',
            cardBorder: 'rgba(197, 168, 128, 0.35)',
            legendBg: '#FFFFFF',
            legendBorder: 'rgba(197, 168, 128, 0.32)',
            title: '#1E1E1E',
            subtitle: '#8C6F47',
            muted: '#6B7280',
            weekday: '#8C6F47',
            todayRing: '#C5A880',
            logoFrame: '#FFFFFF',
            logoBorder: 'rgba(197, 168, 128, 0.45)',
            miColor: '#1E1E1E',
            studioColor: '#8C6F47',
            watermarkAlpha: 0.45,
            isotipo: '/assets/brand/isotipo-dark.png',
            statuses: {
                available: { bg: '#EAF3ED', border: '#9CC6AC', text: '#1E1E1E', iconBg: '#4E8F69', iconFg: '#FFFFFF' },
                limited:   { bg: '#FDF3E3', border: '#E4BC7E', text: '#1E1E1E', iconBg: '#C99342', iconFg: '#FFFFFF' },
                full:      { bg: '#FCEAEA', border: '#E3A4A4', text: '#1E1E1E', iconBg: '#C86D6D', iconFg: '#FFFFFF' },
                closed:    { bg: '#F3F4F6', border: '#E5E7EB', text: '#9CA3AF', iconBg: '#E5E7EB', iconFg: '#6B7280' },
                past:      { bg: '#F9F8F6', border: '#EFECE6', text: '#C7C1B8', iconBg: 'transparent', iconFg: '#C7C1B8' },
            },
        },
    };

    function loadImage(src) {
        return new Promise((resolve) => {
            if (!src) { resolve(null); return; }
            const img = new Image();
            if (/^https?:\/\//i.test(src) && !src.startsWith(window.location.origin)) {
                img.crossOrigin = 'anonymous';
            }
            img.onload = () => resolve(img);
            img.onerror = () => resolve(null);
            img.src = src;
        });
    }

    function roundRectPath(ctx, x, y, w, h, r) {
        const radius = Math.min(r, w / 2, h / 2);
        ctx.beginPath();
        ctx.moveTo(x + radius, y);
        ctx.arcTo(x + w, y, x + w, y + h, radius);
        ctx.arcTo(x + w, y + h, x, y + h, radius);
        ctx.arcTo(x, y + h, x, y, radius);
        ctx.arcTo(x, y, x + w, y, radius);
        ctx.closePath();
    }

    function drawStatusIcon(ctx, status, cx, cy, radius, palette) {
        const st = palette.statuses[status] || palette.statuses.closed;
        if (status === 'past') return;

        // Círculo base del ícono
        ctx.save();
        ctx.beginPath();
        ctx.arc(cx, cy, radius, 0, Math.PI * 2);
        ctx.fillStyle = st.iconBg;
        ctx.fill();

        ctx.strokeStyle = st.iconFg;
        ctx.fillStyle = st.iconFg;
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.lineWidth = Math.max(2.6, radius * 0.19);

        if (status === 'available') {
            // Checkmark nítido ✓
            ctx.beginPath();
            ctx.moveTo(cx - radius * 0.42, cy + radius * 0.04);
            ctx.lineTo(cx - radius * 0.10, cy + radius * 0.36);
            ctx.lineTo(cx + radius * 0.46, cy - radius * 0.30);
            ctx.stroke();
        } else if (status === 'limited') {
            // Reloj / pocos espacios ◷
            ctx.beginPath();
            ctx.moveTo(cx, cy - radius * 0.44);
            ctx.lineTo(cx, cy + radius * 0.04);
            ctx.lineTo(cx + radius * 0.34, cy + radius * 0.24);
            ctx.stroke();
        } else if (status === 'full') {
            // Equis nítida ×
            const d = radius * 0.36;
            ctx.beginPath();
            ctx.moveTo(cx - d, cy - d);
            ctx.lineTo(cx + d, cy + d);
            ctx.moveTo(cx + d, cy - d);
            ctx.lineTo(cx - d, cy + d);
            ctx.stroke();
        } else if (status === 'closed') {
            // Guion horizontal —
            ctx.beginPath();
            ctx.moveTo(cx - radius * 0.38, cy);
            ctx.lineTo(cx + radius * 0.38, cy);
            ctx.stroke();
        }
        ctx.restore();
    }

    function fitTextSize(ctx, text, maxWidth, startSize, minSize, weight = '700') {
        let size = startSize;
        while (size > minSize) {
            ctx.font = `${weight} ${size}px "Plus Jakarta Sans", "Inter", system-ui, sans-serif`;
            if (ctx.measureText(text).width <= maxWidth) break;
            size -= 2;
        }
        return size;
    }

    async function render(canvas, { availability, settings, theme = 'dark', staffName = null, basePath = '' }) {
        if (!canvas || !availability) return;
        if (document.fonts?.ready) {
            try { await document.fonts.ready; } catch (_) {}
        }

        const palette = THEMES[theme] || THEMES.dark;
        canvas.width = W;
        canvas.height = H;
        const ctx = canvas.getContext('2d');

        // 1. Fondo editorial con degradado y halo suave
        const bgGrad = ctx.createLinearGradient(0, 0, 0, H);
        bgGrad.addColorStop(0, palette.bgTop);
        bgGrad.addColorStop(1, palette.bgBottom);
        ctx.fillStyle = bgGrad;
        ctx.fillRect(0, 0, W, H);

        const glow = ctx.createRadialGradient(W / 2, 230, 30, W / 2, 230, 520);
        glow.addColorStop(0, palette.glow);
        glow.addColorStop(1, 'rgba(0,0,0,0)');
        ctx.fillStyle = glow;
        ctx.fillRect(0, 0, W, 800);

        // 2. Cabecera del estudio (Logo + Nombre + Mes/Año)
        const studioName = String(settings?.name || 'Mi Estudio').trim();
        const logoImg = await loadImage(settings?.logo_url || null);
        const logoSize = 144;
        const logoX = (W - logoSize) / 2;
        const logoY = 96;

        ctx.save();
        roundRectPath(ctx, logoX, logoY, logoSize, logoSize, 36);
        ctx.fillStyle = palette.logoFrame;
        ctx.fill();
        ctx.lineWidth = 3;
        ctx.strokeStyle = palette.logoBorder;
        ctx.stroke();

        if (logoImg) {
            ctx.save();
            roundRectPath(ctx, logoX + 10, logoY + 10, logoSize - 20, logoSize - 20, 26);
            ctx.clip();
            const scale = Math.min((logoSize - 20) / logoImg.width, (logoSize - 20) / logoImg.height);
            const dw = logoImg.width * scale;
            const dh = logoImg.height * scale;
            ctx.drawImage(logoImg, logoX + (logoSize - dw) / 2, logoY + (logoSize - dh) / 2, dw, dh);
            ctx.restore();
        } else {
            ctx.fillStyle = '#C5A880';
            roundRectPath(ctx, logoX, logoY, logoSize, logoSize, 36);
            ctx.fill();
            ctx.fillStyle = '#1E1E1E';
            ctx.font = '800 54px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            const initials = (window.Fmt ? Fmt.initials(studioName) : studioName.slice(0, 2).toUpperCase());
            ctx.fillText(initials, W / 2, logoY + logoSize / 2 + 2);
        }
        ctx.restore();

        // Nombre del estudio
        const nameSize = fitTextSize(ctx, studioName, 920, 56, 34, '800');
        ctx.fillStyle = palette.title;
        ctx.font = `800 ${nameSize}px "Plus Jakarta Sans", system-ui, sans-serif`;
        ctx.textAlign = 'center';
        ctx.textBaseline = 'alphabetic';
        ctx.fillText(studioName, W / 2, 314);

        // Mes y año (+ especialista opcional)
        const monthName = MONTHS[(availability.month_number || 1) - 1] || '';
        const monthLabel = `DISPONIBILIDAD · ${monthName.toUpperCase()} ${availability.year}`;
        ctx.fillStyle = palette.subtitle;
        ctx.font = '700 26px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillText(monthLabel, W / 2, 368);

        if (staffName) {
            ctx.fillStyle = palette.muted;
            ctx.font = '600 22px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.fillText(`Agenda de ${staffName}`, W / 2, 408);
        }

        // 3. Leyenda superior de íconos y colores (arriba del calendario)
        const legendX = 64;
        const legendY = staffName ? 446 : 426;
        const legendW = W - 128;
        const legendH = 104;

        ctx.save();
        roundRectPath(ctx, legendX, legendY, legendW, legendH, 28);
        ctx.fillStyle = palette.legendBg;
        ctx.fill();
        ctx.lineWidth = 2;
        ctx.strokeStyle = palette.legendBorder;
        ctx.stroke();

        const legendItems = [
            { status: 'available', label: 'Disponible' },
            { status: 'limited',   label: 'Pocos lugares' },
            { status: 'full',      label: 'Lleno' },
            { status: 'closed',    label: 'Cerrado' },
        ];
        const colW = legendW / legendItems.length;
        legendItems.forEach((item, idx) => {
            const cx = legendX + colW * idx + colW / 2;
            drawStatusIcon(ctx, item.status, cx, legendY + 36, 17, palette);
            ctx.fillStyle = palette.title;
            ctx.font = '600 20px "Plus Jakarta Sans", system-ui, sans-serif';
            ctx.textAlign = 'center';
            ctx.textBaseline = 'alphabetic';
            ctx.fillText(item.label, cx, legendY + 83);
        });
        ctx.restore();

        // 4. Tarjeta principal del calendario
        const days = availability.days || [];
        const firstDow = days.length ? ((days[0].day_of_week + 6) % 7) : 0; // Lunes=0 .. Domingo=6
        const totalCells = firstDow + days.length;
        const rows = Math.ceil(totalCells / 7);

        const cardX = 64;
        const cardY = legendY + legendH + 34;
        const cardW = W - 128;
        const padX = 32;
        const padTop = 34;
        const headerH = 44;
        const gapX = 14;
        const gapY = rows >= 6 ? 14 : 18;
        const cellW = Math.floor((cardW - padX * 2 - gapX * 6) / 7);
        const cellH = rows >= 6 ? 132 : 154;
        const cardH = padTop + headerH + 14 + rows * cellH + (rows - 1) * gapY + 34;

        ctx.save();
        if (theme === 'light') {
            ctx.shadowColor = 'rgba(30, 30, 30, 0.08)';
            ctx.shadowBlur = 32;
            ctx.shadowOffsetY = 12;
        }
        roundRectPath(ctx, cardX, cardY, cardW, cardH, 38);
        ctx.fillStyle = palette.cardBg;
        ctx.fill();
        ctx.shadowColor = 'transparent';
        ctx.lineWidth = 2;
        ctx.strokeStyle = palette.cardBorder;
        ctx.stroke();

        // Encabezados de días de la semana
        ctx.fillStyle = palette.weekday;
        ctx.font = '700 21px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        WEEKDAYS.forEach((wd, col) => {
            const cx = cardX + padX + col * (cellW + gapX) + cellW / 2;
            ctx.fillText(wd, cx, cardY + padTop + headerH / 2);
        });

        // Celdas de días
        const gridTop = cardY + padTop + headerH + 14;
        days.forEach((d, i) => {
            const cellIndex = firstDow + i;
            const col = cellIndex % 7;
            const row = Math.floor(cellIndex / 7);
            const x = cardX + padX + col * (cellW + gapX);
            const y = gridTop + row * (cellH + gapY);
            const st = palette.statuses[d.status] || palette.statuses.closed;
            const isToday = d.date === availability.today;

            roundRectPath(ctx, x, y, cellW, cellH, 22);
            ctx.fillStyle = st.bg;
            ctx.fill();
            ctx.lineWidth = isToday ? 3.5 : 2;
            ctx.strokeStyle = isToday ? palette.todayRing : st.border;
            ctx.stroke();

            // Número del día
            ctx.fillStyle = st.text;
            ctx.font = `${d.status === 'past' ? '600' : '800'} ${rows >= 6 ? 34 : 38}px "Plus Jakarta Sans", system-ui, sans-serif`;
            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';
            const numY = d.status === 'past' ? (y + cellH / 2) : (y + cellH * 0.36);
            ctx.fillText(String(d.day), x + cellW / 2, numY);

            // Ícono de estado
            if (d.status !== 'past') {
                drawStatusIcon(ctx, d.status, x + cellW / 2, y + cellH * 0.72, rows >= 6 ? 17 : 19, palette);
            }

            // Micro etiqueta HOY en esquina superior si corresponde
            if (isToday) {
                ctx.fillStyle = palette.todayRing;
                ctx.font = '800 13px "Plus Jakarta Sans", system-ui, sans-serif';
                ctx.fillText('HOY', x + cellW / 2, y + 16);
            }
        });
        ctx.restore();

        // 5. Llamado a la acción sutil debajo del calendario
        const ctaY = Math.min(H - 185, cardY + cardH + 74);
        ctx.save();
        ctx.strokeStyle = palette.cardBorder;
        ctx.lineWidth = 1.5;
        ctx.beginPath();
        ctx.moveTo(W / 2 - 110, ctaY - 38);
        ctx.lineTo(W / 2 + 110, ctaY - 38);
        ctx.stroke();

        ctx.fillStyle = palette.title;
        ctx.font = '700 28px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'alphabetic';
        ctx.fillText('Agenda tu cita en línea', W / 2, ctaY + 6);

        const portalHost = window.location.host || '';
        const ctaSub = settings?.tagline || portalHost;
        if (ctaSub) {
            ctx.fillStyle = palette.muted;
            ctx.font = '500 21px "Plus Jakarta Sans", system-ui, sans-serif';
            const clipped = ctaSub.length > 54 ? ctaSub.slice(0, 52) + '…' : ctaSub;
            ctx.fillText(clipped, W / 2, ctaY + 42);
        }
        ctx.restore();

        // 6. Firma discreta de MiStudio hasta abajo (poco notable)
        const isotipoImg = await loadImage(basePath + palette.isotipo);
        ctx.save();
        ctx.globalAlpha = palette.watermarkAlpha;
        const wmY = H - 64;
        const iconDim = 26;
        ctx.textBaseline = 'middle';
        ctx.textAlign = 'left';

        ctx.font = '400 24px "Plus Jakarta Sans", system-ui, sans-serif';
        const miWidth = ctx.measureText('Mi').width;
        ctx.font = '700 24px "Plus Jakarta Sans", system-ui, sans-serif';
        const studioWidth = ctx.measureText('Studio').width;
        const totalWmW = (isotipoImg ? iconDim + 9 : 0) + miWidth + studioWidth;
        let curX = (W - totalWmW) / 2;

        if (isotipoImg) {
            ctx.drawImage(isotipoImg, curX, wmY - iconDim / 2, iconDim, iconDim);
            curX += iconDim + 9;
        }
        ctx.font = '400 24px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = palette.miColor;
        ctx.fillText('Mi', curX, wmY + 1);
        curX += miWidth;

        ctx.font = '700 24px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.fillStyle = palette.studioColor;
        ctx.fillText('Studio', curX, wmY + 1);
        ctx.restore();
    }

    function toBlob(canvas) {
        return new Promise((resolve) => canvas.toBlob((blob) => resolve(blob), 'image/png', 1.0));
    }

    return { render, toBlob, MONTHS };
})();
