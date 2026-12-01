<?php
/**
 * Sidebar Lateral (Desktop + Offcanvas Mobile)
 * Adapta automáticamente la navegación entre:
 * - Panel Administrador (Panel General, Productos, Clientes, Mensajes, Pedidos, Stock)
 * - Dashboard Cliente (Catálogo, Pedidos, Mensajes) según mockups/Inicio Cliente*.png
 * Sin íconos ni barra en el footer inferior por requerimiento del usuario.
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$activePage = $activePage ?? 'dashboard';
$clientMode = function_exists('is_client_mode') ? is_client_mode() : false;

// Para invitados sin sesión iniciada no se muestra la barra lateral
if (!function_exists('is_user_logged_in') || !is_user_logged_in()) {
    return;
}
?>
<aside class="harmony-sidebar" id="harmonySidebar">
    <div class="sidebar-top">
        <a href="<?php echo $clientMode ? 'catalogo.php' : 'index.php'; ?>" class="sidebar-brand text-decoration-none">
            <img src="logo/logo-color.svg" alt="D3IEM Soluciones" class="harmony-brand-logo-img d3iem-sidebar-logo" width="158" height="55">
        </a>

        <?php if ($clientMode): ?>
            <!-- Navegación Dashboard Cliente -->
            <nav class="sidebar-nav mt-3">
                <a href="catalogo.php" class="sidebar-link <?php echo ($activePage === 'catalogo' || $activePage === 'dashboard') ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Catálogo</span>
                </a>
                <a href="seguimiento_pedidos.php" class="sidebar-link <?php echo ($activePage === 'seguimiento_pedidos' || $activePage === 'pedidos') ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Pedidos</span>
                </a>
                <a href="carrito.php" class="sidebar-link <?php echo $activePage === 'carrito' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Carrito</span>
                </a>
                <a href="mensajes.php" class="sidebar-link <?php echo $activePage === 'mensajes' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Mensajes</span>
                </a>
            </nav>
        <?php else: ?>
            <!-- Navegación Panel Administrador -->
            <nav class="sidebar-nav mt-3">
                <a href="index.php" class="sidebar-link <?php echo $activePage === 'dashboard' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Panel General</span>
                </a>
                <a href="punto_venta.php" class="sidebar-link <?php echo $activePage === 'punto_venta' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Punto de venta</span>
                </a>
                <a href="productos.php" class="sidebar-link <?php echo ($activePage === 'productos' || $activePage === 'categorias') ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Productos</span>
                </a>
                <a href="clientes.php" class="sidebar-link <?php echo $activePage === 'clientes' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Clientes</span>
                </a>
                <a href="mensajes.php" class="sidebar-link <?php echo $activePage === 'mensajes' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Mensajes</span>
                </a>
                <a href="pedidos.php" class="sidebar-link <?php echo $activePage === 'pedidos' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Pedidos</span>
                </a>
                <a href="stock.php" class="sidebar-link <?php echo $activePage === 'stock' ? 'active' : ''; ?>">
                    <span class="sidebar-indicator"></span>
                    <span class="sidebar-text">Stock</span>
                </a>
            </nav>
        <?php endif; ?>
    </div>

    <div class="sidebar-bottom">
        <div class="sidebar-divider"></div>
        <nav class="sidebar-nav">
            <a href="configuracion.php" class="sidebar-link <?php echo $activePage === 'configuracion' ? 'active' : ''; ?>">
                <span class="sidebar-indicator"></span>
                <span class="sidebar-text">Configuración</span>
            </a>
            <a href="logout.php" class="sidebar-link">
                <span class="sidebar-indicator"></span>
                <span class="sidebar-text">Salir</span>
            </a>
        </nav>
    </div>
</aside>

<!-- Overlay para cerrar el menú lateral en móviles -->
<div class="sidebar-backdrop" id="sidebarBackdrop"></div>
