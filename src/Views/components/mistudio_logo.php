<?php

/**
 * Componente reutilizable de marca tipográfica: MiStudio.
 *
 * Props opcionales antes del include:
 *   @var string $logoVariant  'auto' | 'dark' | 'dark-mono' | 'light' | 'light-mono' | 'gold' (default: 'auto')
 *   @var string $logoSize     'sm' | 'md' | 'lg' | 'xl' (default: 'md')
 *   @var bool   $logoIcon     Mostrar isotipo calendario a la izquierda (default: true)
 *   @var bool   $logoSurface  Aplicar contenedor con fondo oficial (#1E1E1E o #FFFFFF) (default: false)
 *   @var string $logoClass    Clases CSS adicionales opcionales
 *   @var string $basePath     Ruta base de la aplicación
 *   @var callable $e          Helper de escape HTML
 */

$variant = $logoVariant ?? 'auto';
$size = $logoSize ?? 'md';
$showIcon = $logoIcon ?? true;
$surface = $logoSurface ?? false;
$extraClass = $logoClass ?? '';

$allowedVariants = ['auto', 'dark', 'dark-mono', 'light', 'light-mono', 'gold'];
if (!in_array($variant, $allowedVariants, true)) {
    $variant = 'auto';
}
$allowedSizes = ['sm', 'md', 'lg', 'xl'];
if (!in_array($size, $allowedSizes, true)) {
    $size = 'md';
}

$classes = trim(sprintf(
    'mistudio-brand mistudio-brand--%s mistudio-brand--%s %s %s',
    $variant,
    $size,
    $surface ? 'mistudio-brand--surface' : '',
    $extraClass,
));

$brandDir = ($basePath ?? '') . '/assets/brand';
$isDarkSurface = in_array($variant, ['dark', 'dark-mono', 'gold'], true);
?>
<span class="<?= $e($classes) ?>" aria-label="MiStudio">
    <?php if ($showIcon): ?>
        <?php if ($variant === 'auto'): ?>
            <img src="<?= $e($brandDir) ?>/isotipo-dark.png" alt="" aria-hidden="true" class="mistudio-isotipo mistudio-isotipo--dark">
            <img src="<?= $e($brandDir) ?>/isotipo-gold.png" alt="" aria-hidden="true" class="mistudio-isotipo mistudio-isotipo--gold">
        <?php elseif ($isDarkSurface): ?>
            <img src="<?= $e($brandDir) ?>/isotipo-gold.png" alt="" aria-hidden="true" class="mistudio-isotipo">
        <?php else: ?>
            <img src="<?= $e($brandDir) ?>/isotipo-dark.png" alt="" aria-hidden="true" class="mistudio-isotipo">
        <?php endif; ?>
    <?php endif; ?>
    <span class="mistudio-wordmark"><span class="mistudio-mi">Mi</span><span class="mistudio-studio">Studio</span></span>
</span>
<?php
// Limpia props para que futuros includes en la misma vista no hereden valores previos.
unset($logoVariant, $logoSize, $logoIcon, $logoSurface, $logoClass);
