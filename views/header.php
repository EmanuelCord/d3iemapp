<?php
/**
 * Header Maestro Reusable - D3IEM Soluciones PWA
 * Incluye detección bimodal serverside (platform-ios / platform-android), Bootstrap 5 y estilos adaptativos.
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/../pwa_platform_detector.php';
require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? 'D3IEM - Panel de Administración';
$activePage = $activePage ?? 'dashboard';
$isAuthPage = $isAuthPage ?? false;
?>
<!DOCTYPE html>
<html lang="es" class="<?php echo e($pwa_platform); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#B7131E">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="D3IEM">
    <meta name="description" content="Sistema PWA de Gestión y Administración D3IEM">
    <title><?php echo e($pageTitle); ?></title>

    <!-- PWA Manifest & Icons -->
    <link rel="manifest" href="manifest.json">
    <link rel="icon" type="image/svg+xml" href="logo/logo-color.svg">
    <link rel="apple-touch-icon" href="assets/img/icon-192.png">

    <!-- Google Fonts: Nunito Sans & Montserrat -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:ital,wght@0,800;0,900;1,800;1,900&family=Nunito+Sans:opsz,wght@6..12,400;6..12,600;6..12,700;6..12,800&display=swap" rel="stylesheet">

    <!-- Bootstrap 5.3 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <!-- Estilos Bimodales PWA + D3IEM (Cache-busting automático con filemtime) -->
    <?php $cssVer = @filemtime(__DIR__ . '/../assets/css/estilos.min.css') ?: time(); ?>
    <link rel="stylesheet" href="assets/css/estilos.min.css?v=<?php echo $cssVer; ?>">

    <!-- Limpieza automática de Cache Storage PWA y actualización de Service Worker al ingresar -->
    <script>
    (function clearAppCacheOnEntry() {
        try {
            if (sessionStorage.getItem('d3iem_cache_cleared')) return;
            sessionStorage.setItem('d3iem_cache_cleared', '1');
            if ('caches' in window) {
                caches.keys().then(function (keys) {
                    return Promise.all(keys.map(function (key) { return caches.delete(key); }));
                }).catch(function () {});
            }
            if ('serviceWorker' in navigator) {
                navigator.serviceWorker.getRegistrations().then(function (regs) {
                    return Promise.all(regs.map(function (reg) { return reg.update(); }));
                }).catch(function () {});
            }
        } catch (e) {}
    })();
    </script>
</head>
<body class="<?php echo $isAuthPage ? 'auth-body' : 'app-body'; ?> platform-android:bg-[#fef7ff] platform-ios:bg-[#f2f2f7]">

<?php if (!$isAuthPage): ?>
<!-- Splash Screen D3IEM -->
<div id="harmony-splash" class="harmony-splash" style="background-image: none; background-color: #FFFFFF;">
    <svg class="position-absolute w-100 h-100" style="inset:0; pointer-events:none; opacity:0.18;" viewBox="0 0 1440 900" fill="none" preserveAspectRatio="xMidYMid slice">
        <path d="M900 -100 C 750 150, 1150 350, 950 600 C 750 850, 600 950, 700 1100" stroke="#9B9B9B" stroke-width="1.5"/>
        <path d="M940 -100 C 790 150, 1190 350, 990 600 C 790 850, 640 950, 740 1100" stroke="#9B9B9B" stroke-width="1.5"/>
        <path d="M980 -100 C 830 150, 1230 350, 1030 600 C 830 850, 680 950, 780 1100" stroke="#B7131E" stroke-width="1.5"/>
        <path d="M1020 -100 C 870 150, 1270 350, 1070 600 C 870 850, 720 950, 820 1100" stroke="#565656" stroke-width="1.5"/>
    </svg>
    <div class="splash-content text-center position-relative" style="z-index: 2;">
        <div class="harmony-logo-brand splash-brand">
            <img src="logo/logo-color.svg" alt="D3IEM Soluciones" width="220" height="76" style="max-width:72vw;height:auto;">
        </div>
        <div class="splash-spinner-wrap mt-4">
            <div class="splash-spinner"></div>
        </div>
    </div>
</div>
<script>
(function() {
    function hideHarmonySplash() {
        var s = document.getElementById('harmony-splash');
        if (s && !s.classList.contains('splash-hidden')) {
            s.classList.add('splash-hidden');
            s.style.opacity = '0';
            s.style.visibility = 'hidden';
            s.style.pointerEvents = 'none';
            setTimeout(function() { s.style.display = 'none'; }, 350);
        }
    }
    if (document.readyState === 'complete' || document.readyState === 'interactive') {
        setTimeout(hideHarmonySplash, 250);
    } else {
        document.addEventListener('DOMContentLoaded', function() { setTimeout(hideHarmonySplash, 250); });
        window.addEventListener('load', function() { setTimeout(hideHarmonySplash, 250); });
    }
    setTimeout(hideHarmonySplash, 900);
    if ('caches' in window) {
        caches.keys().then(function(keys) {
            keys.forEach(function(k) {
                if (k !== 'd3iem-pwa-v1.0') caches.delete(k);
            });
        }).catch(function(){});
    }
})();
</script>
<?php endif; ?>
