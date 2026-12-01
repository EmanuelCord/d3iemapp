<?php
/**
 * Barra Superior (Topbar) - D3IEM Soluciones PWA
 * - Modo Invitado (Réplica exacta de media_1794240417784_63684ecf.jpg):
 *   Logo en caja negra a la izquierda, buscador "Buscar", Carrito con badge, y botones rojos "Iniciar Sesión" y "Registrarse".
 * - Modo Registrado:
 *   Topbar completo con avatar de usuario, campanita de notificaciones, menú desplegable y conmutador si es Admin.
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

$searchQuery = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';
$currentPageFile = basename($_SERVER['PHP_SELF'] ?? 'index.php');
$clientModeTop = function_exists('is_client_mode') ? is_client_mode() : false;
$isGuestTop = !function_exists('is_user_logged_in') || !is_user_logged_in();

$pdoTop = get_db();
$cartOwnerKeyTop = function_exists('get_cart_owner_key') ? get_cart_owner_key() : '';
$stmtTopCart = $pdoTop->prepare("SELECT COUNT(*) FROM cart_items WHERE session_key = :sk");
$stmtTopCart->execute([':sk' => $cartOwnerKeyTop]);
$cartCountTop = (int)$stmtTopCart->fetchColumn();
$stmtTopCart->closeCursor();

$unreadMsgCount = 0;
if (!$isGuestTop) {
    if (function_exists('is_admin_user') && is_admin_user()) {
        $unreadMsgCount = (int)$pdoTop->query("SELECT COUNT(*) FROM messages WHERE is_unread = 1 AND folder = 'Principal'")->fetchColumn();
    } elseif (function_exists('resolve_current_client_identity') && function_exists('build_message_owner_filter') && !empty($currentUser)) {
        $topMsgIdentity = resolve_current_client_identity($pdoTop, $currentUser);
        $topMsgFilter   = build_message_owner_filter($topMsgIdentity, 'top_');
        $stmtTopUnread  = $pdoTop->prepare("SELECT COUNT(*) FROM messages WHERE is_unread = 1 AND folder = 'Principal' AND " . $topMsgFilter['sql']);
        $stmtTopUnread->execute($topMsgFilter['params']);
        $unreadMsgCount = (int)$stmtTopUnread->fetchColumn();
        $stmtTopUnread->closeCursor();
    }
}

$topNotifyAll      = isset($currentUser['notify_all']) ? (int)$currentUser['notify_all'] : 0;
$topNotifyOrders   = isset($currentUser['notify_orders']) ? (int)$currentUser['notify_orders'] : 0;
$topNotifyMessages = isset($currentUser['notify_messages']) ? (int)$currentUser['notify_messages'] : 0;
$topNotifyLowStock = isset($currentUser['notify_low_stock']) ? (int)$currentUser['notify_low_stock'] : 1;

$isClientUser = !empty($_SESSION['client_id']) || strtolower((string)($currentUser['role'] ?? '')) === 'cliente';
$isAdminUser  = function_exists('is_admin_user') && is_admin_user();

$userDisplayName = 'D3IEM';
$userDisplayRole = 'Admin';
if ($isClientUser) {
    $userDisplayName = trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? '')) ?: ($currentUser['username'] ?? 'Cliente');
    $userDisplayRole = 'Cliente';
} elseif (!empty($currentUser['first_name'])) {
    $userDisplayName = trim($currentUser['first_name'] . ' ' . ($currentUser['last_name'] ?? ''));
    $userDisplayRole = $currentUser['role'] ?? 'Admin';
}
$userAvatar = !empty($currentUser['avatar']) ? $currentUser['avatar'] : '';
?>
<header class="harmony-topbar pwa-glass-bar <?php echo $isGuestTop ? 'harmony-topbar-guest' : ''; ?>">
    <?php echo csrf_field(); ?>

    <?php if ($isGuestTop): ?>
        <!-- TOPBAR MODO INVITADO D3IEM -->
        <div class="guest-topbar-left d-flex align-items-center">
            <a href="catalogo.php" class="guest-brand-box text-decoration-none">
                <img src="logo/logo-color.svg" alt="D3IEM Soluciones" class="harmony-brand-logo-img d3iem-topbar-logo" width="136" height="47">
            </a>
        </div>

        <div class="guest-topbar-actions d-flex align-items-center flex-shrink-0 ms-auto">
            <!-- Icono de Carrito para Invitados (Carrito off.svg / carrito on.svg) -->
            <a href="carrito.php" id="guestTopCartBtn" class="topbar-cart-btn <?php echo ($cartCountTop > 0) ? 'has-items' : ''; ?>" title="Ver Pedido" aria-label="Ver Pedido">
                <img id="topbarCartIconImg" src="<?php echo ($cartCountTop > 0) ? 'icons/carrito on.svg' : 'icons/Carrito off.svg'; ?>" alt="Carrito" class="topbar-cart-svg-img" width="50" height="48">
            </a>

            <!-- Botones Rojos de Inicio de Sesión y Registro (mockups/Inicio Onboarding.png) -->
            <a href="login.php<?php echo ($currentPageFile === 'carrito.php') ? '?redirect=carrito.php' : ''; ?>" class="btn btn-harmony-red guest-auth-btn">
                Iniciar Sesión
            </a>
            <a href="registro.php<?php echo ($currentPageFile === 'carrito.php') ? '?redirect=carrito.php' : ''; ?>" class="btn btn-harmony-red guest-auth-btn">
                Registrarse
            </a>
        </div>

    <?php else: ?>
        <!-- TOPBAR MODO REGISTRADO (Admin o Cliente) -->
        <div class="d-flex align-items-center gap-3">
            <button type="button" class="btn-sidebar-toggle d-lg-none" id="btnSidebarToggle" aria-label="Abrir menú">
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#202224" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
        </div>

        <div class="d-flex align-items-center gap-3 position-relative flex-shrink-0">
            <!-- Icono Carrito para Cliente / Admin -->
            <a href="carrito.php" id="userTopCartBtn" class="topbar-cart-btn <?php echo ($cartCountTop > 0) ? 'has-items' : ''; ?>" title="Carrito" aria-label="Carrito">
                <img id="topbarCartIconImg" src="<?php echo ($cartCountTop > 0) ? 'icons/carrito on.svg' : 'icons/Carrito off.svg'; ?>" alt="Carrito" class="topbar-cart-svg-img" width="50" height="48">
            </a>

            <!-- Conmutador rápido Vista Admin / Vista Cliente (solo Admin) -->
            <?php if ($isAdminUser): ?>
            <div class="d-none d-md-inline-flex align-items-center bg-light rounded-pill p-1 border" style="font-size:11.5px;">
                <a href="index.php?switch_view=admin" class="px-2 py-1 rounded-pill text-decoration-none fw-bold <?php echo !$clientModeTop ? 'bg-danger text-white' : 'text-secondary'; ?>">
                    Admin
                </a>
                <a href="catalogo.php?switch_view=cliente" class="px-2 py-1 rounded-pill text-decoration-none fw-bold <?php echo $clientModeTop ? 'bg-danger text-white' : 'text-secondary'; ?>">
                    Vista Cliente
                </a>
            </div>
            <?php endif; ?>

            <!-- Indicador de Estado Online / Offline -->
            <button
                type="button"
                id="topbarConnectionDot"
                class="topbar-status-dot is-online"
                onclick="toggleOnlineOfflineState()"
                title="Estado: Online"
                aria-label="Estado de conexión Online/Offline"
            ></button>

            <div class="d-flex align-items-center gap-2 user-profile-bar">
                <a href="configuracion.php?tab=cuenta" class="user-avatar-circle text-decoration-none overflow-hidden" title="Perfil <?php echo e($userDisplayName); ?>" style="overflow:hidden; padding:0;">
                    <?php 
                    $hasCustomAvatar = !empty($userAvatar) && $userAvatar !== 'assets/img/avatars/cameron.webp';
                    $showImg = !empty($userAvatar) && ($isClientUser || $hasCustomAvatar);
                    ?>
                    <img src="<?php echo e($userAvatar ?: 'assets/img/avatars/cameron.webp'); ?>" 
                         alt="<?php echo e($userDisplayName); ?>" 
                         id="topbarAvatarImg" 
                         class="topbar-profile-avatar <?php echo $showImg ? '' : 'd-none'; ?>" 
                         style="width:100%; height:100%; object-fit:cover; border-radius:50%; display:<?php echo $showImg ? 'block' : 'none'; ?>;"
                         onerror="this.style.display='none'; document.getElementById('topbarAvatarFallback')?.classList.remove('d-none');">
                    <span id="topbarAvatarFallback" class="topbar-avatar-fallback <?php echo $showImg ? 'd-none' : 'd-flex'; ?>" style="flex-direction:column; align-items:center; justify-content:center; width:100%; height:100%; display:<?php echo $showImg ? 'none' : 'flex'; ?>;">
                        <span class="brand-d3iem-mini">D3</span>
                    </span>
                </a>
                <div class="user-info-text d-none d-sm-block me-1">
                    <div class="user-name"><?php echo e($userDisplayName); ?></div>
                    <div class="user-role"><?php echo e($userDisplayRole); ?></div>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <!-- Botón Campana -->
                    <button
                        type="button"
                        class="topbar-circle-btn position-relative <?php echo ($unreadMsgCount > 0) ? 'has-unread active' : ''; ?>"
                        id="btnTopbarNotif"
                        onclick="toggleTopbarCard('topbarNotifCard', 'btnTopbarNotif', event)"
                        aria-label="Notificaciones"
                        title="<?php echo ($unreadMsgCount > 0) ? $unreadMsgCount . ' mensaje(s) nuevo(s)' : 'Notificaciones'; ?>"
                    >
                        <svg width="11" height="12" viewBox="0 0 11 12" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M5.50013 9.765C4.33513 9.765 3.17013 9.58 2.06513 9.21C1.64513 9.065 1.32513 8.77 1.18513 8.385C1.04013 8 1.09013 7.575 1.32013 7.195L1.89513 6.24C2.01513 6.04 2.12513 5.64 2.12513 5.405V3.96C2.12513 2.1 3.64013 0.585 5.50013 0.585C7.36013 0.585 8.87513 2.1 8.87513 3.96V5.405C8.87513 5.635 8.98513 6.04 9.10513 6.245L9.67513 7.195C9.89013 7.555 9.93013 7.99 9.78513 8.385C9.64013 8.78 9.32513 9.08 8.93013 9.21C7.83013 9.58 6.66513 9.765 5.50013 9.765Z" stroke="currentColor" stroke-width="1.1"/>
                            <path d="M5.5 11.1C4.7 11.1 4.1 10.5 4.1 9.8H6.9C6.9 10.5 6.3 11.1 5.5 11.1Z" fill="currentColor"/>
                        </svg>
                        <span id="topbarUnreadBadge" class="topbar-bell-badge <?php echo ($unreadMsgCount > 0) ? '' : 'd-none'; ?>">
                            <?php echo (int)$unreadMsgCount; ?>
                        </span>
                    </button>

                    <!-- Botón Flecha -->
                    <button
                        type="button"
                        class="topbar-circle-btn"
                        id="btnTopbarConfig"
                        onclick="toggleTopbarCard('topbarConfigCard', 'btnTopbarConfig', event)"
                        aria-label="Menú de configuración"
                        title="Menú de configuración"
                    >
                        <svg width="9" height="6" viewBox="0 0 9 6" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M4.5 4.3L1.7 1.2C1.5 1.0 1.2 1.0 1.0 1.2C0.8 1.4 0.8 1.7 1.0 1.9L4.1 5.3C4.3 5.5 4.7 5.5 4.9 5.3L8.0 1.9C8.2 1.7 8.2 1.4 8.0 1.2C7.8 1.0 7.5 1.0 7.3 1.2L4.5 4.3Z" fill="currentColor"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- TARJETA 1: NOTIFICACIONES DEL TOPBAR -->
            <div id="topbarNotifCard" class="topbar-floating-card topbar-notif-card pwa-surface d-none" onclick="event.stopPropagation();">
                <div class="topbar-card-header d-flex justify-content-between align-items-center">
                    <span>Notificaciones</span>
                    <span id="topbarNotifAlertText" class="badge bg-danger rounded-pill <?php echo ($unreadMsgCount > 0) ? '' : 'd-none'; ?>" style="font-size:10px;">
                        <?php echo (int)$unreadMsgCount; ?> nuevo(s)
                    </span>
                </div>

                <?php if ($unreadMsgCount > 0): ?>
                <div id="topbarUnreadBanner" class="px-3 py-2 bg-danger-subtle border-bottom d-flex justify-content-between align-items-center">
                    <a href="mensajes.php?folder=Principal" class="text-danger fw-bold text-decoration-none" style="font-size:11.5px;">
                        Tienes <?php echo (int)$unreadMsgCount; ?> mensaje(s) sin leer
                    </a>
                    <button type="button" class="btn btn-link btn-sm p-0 text-secondary text-decoration-none" style="font-size:11px;" onclick="markAllMessagesRead()">✓ Leído</button>
                </div>
                <?php else: ?>
                <div id="topbarUnreadBanner" class="px-3 py-2 bg-danger-subtle border-bottom d-flex justify-content-between align-items-center d-none">
                    <a href="mensajes.php?folder=Principal" class="text-danger fw-bold text-decoration-none" style="font-size:11.5px;" id="topbarUnreadLink">
                        Tienes mensajes sin leer
                    </a>
                    <button type="button" class="btn btn-link btn-sm p-0 text-secondary text-decoration-none" style="font-size:11px;" onclick="markAllMessagesRead()">✓ Leído</button>
                </div>
                <?php endif; ?>

                <div class="topbar-notif-body">
                    <div class="topbar-notif-row">
                        <span class="topbar-notif-label">Activar Push</span>
                        <label class="harmony-switch">
                            <input type="checkbox" id="topSwitchPush" <?php echo ($topNotifyAll === 1) ? 'checked' : ''; ?> onchange="syncTopbarNotifications()">
                            <span class="harmony-slider"></span>
                        </label>
                    </div>

                    <div class="topbar-notif-row">
                        <span class="topbar-notif-label">Mensajes</span>
                        <label class="harmony-switch">
                            <input type="checkbox" id="topSwitchMessages" <?php echo ($topNotifyMessages === 1) ? 'checked' : ''; ?> onchange="syncTopbarNotifications()">
                            <span class="harmony-slider"></span>
                        </label>
                    </div>
                </div>
            </div>

            <!-- TARJETA 2: CONFIGURACIÓN DEL TOPBAR -->
            <div id="topbarConfigCard" class="topbar-floating-card topbar-config-card pwa-surface d-none" onclick="event.stopPropagation();">
                <a href="configuracion.php?tab=cuenta" class="topbar-menu-item">
                    <span class="topbar-menu-icon">
                        <img src="icons/icon-administrar.svg" alt="Configuración" width="18" height="14">
                    </span>
                    <span class="topbar-menu-text">Configuración</span>
                </a>

                <a href="configuracion.php?tab=seguridad" class="topbar-menu-item">
                    <span class="topbar-menu-icon">
                        <img src="icons/icon-cambiar-contraseña.svg" alt="Cambiar Contraseña" width="14" height="14">
                    </span>
                    <span class="topbar-menu-text">Cambiar Contraseña</span>
                </a>

                <?php if ($clientModeTop): ?>
                    <a href="seguimiento_pedidos.php" class="topbar-menu-item">
                        <span class="topbar-menu-icon">
                            <img src="icons/icon-actividad.svg" alt="Pedidos" width="14" height="14">
                        </span>
                        <span class="topbar-menu-text">Pedidos</span>
                    </a>
                <?php else: ?>
                    <a href="stock.php" class="topbar-menu-item">
                        <span class="topbar-menu-icon">
                            <img src="icons/icon-actividad.svg" alt="Stock" width="14" height="14">
                        </span>
                        <span class="topbar-menu-text">Stock</span>
                    </a>
                <?php endif; ?>

                <?php if ($isAdminUser): ?>
                    <?php if ($clientModeTop): ?>
                        <a href="index.php?switch_view=admin" class="topbar-menu-item">
                            <span class="topbar-menu-icon">
                                <img src="icons/icon-administrar.svg" alt="Vista Admin" width="16" height="14">
                            </span>
                            <span class="topbar-menu-text">Panel Admin</span>
                        </a>
                    <?php else: ?>
                        <a href="catalogo.php?switch_view=cliente" class="topbar-menu-item">
                            <span class="topbar-menu-icon">
                                <img src="icons/icon-administrar.svg" alt="Vista Cliente" width="16" height="14">
                            </span>
                            <span class="topbar-menu-text">Vista Cliente</span>
                        </a>
                    <?php endif; ?>
                <?php endif; ?>

                <a href="logout.php" class="topbar-menu-item">
                    <span class="topbar-menu-icon">
                        <img src="icons/icon-desconectarse.svg" alt="Desconectarse" width="14" height="11">
                    </span>
                    <span class="topbar-menu-text">Desconectarse</span>
                </a>
            </div>
        </div>
    <?php endif; ?>
</header>
