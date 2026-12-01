<?php
/**
 * Footer Maestro Reusable - D3IEM Soluciones PWA
 * Carga Bootstrap 5 Bundle, lógica interactiva y registro del Service Worker (sw.js)
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}
?>
    <!-- Bootstrap 5.3 JS Bundle -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <!-- Alpine.js 3.14 (Framework Reactivo Ligero compatible con Hostinger) -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.3/dist/cdn.min.js"></script>
    <!-- Instant.page 5.2 (Pre-carga predictiva de enlaces en hover/touch para fluidez SPA) -->
    <script src="https://cdn.jsdelivr.net/npm/instant.page@5.2.0/instantpage.min.js" type="module" defer></script>
    <!-- App JS Minificado (Cache-busting automático con filemtime) -->
    <?php $jsVer = @filemtime(__DIR__ . '/../assets/js/app.min.js') ?: time(); ?>
    <script src="assets/js/app.min.js?v=<?php echo $jsVer; ?>"></script>
</body>
</html>
