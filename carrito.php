<?php
/**
 * Carrito de Pedido Cliente - D3IEM Soluciones PWA
 * Réplica fiel de mockups/cliente/Inicio Cliente - Carrito.png con Motor Reactivo 0ms:
 * - Incrementar/disminuir cantidad [- 1 +] actualiza al instante (0ms) Cantidad, Total de fila,
 *   Sub-total, IVA, Envío y Total en "Resumen Pedido" con animaciones de e-commerce y sincronización asíncrona.
 * - Confirmar/desmarcar ítem (confirm.Icon.svg / Delete Todo.svg) y eliminar ítem (Delete-icon.svg) con transición fluida.
 * - Modo Invitado: Permite armar el carrito y ver el resumen; para solicitar el pedido definitivo pide iniciar sesión o registrarse.
 * - Modo Registrado: El botón rojo "Solicitar" convierte el carrito en un pedido real y redirige a seguimiento_pedidos.php.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = get_logged_user();
$isGuest = ($currentUser === null);
if (!$isGuest && (strtolower((string)($currentUser['role'] ?? '')) === 'cliente' || !empty($_SESSION['client_id']))) {
    $_SESSION['view_mode'] = 'cliente';
}
$pdo = get_db();
$clientBilling = (!$isGuest && $currentUser !== null)
    ? get_user_billing_info($currentUser)
    : ['razon_social' => '', 'cuit_cuil' => ''];
$clientRazonSocial  = $clientBilling['razon_social'];
$clientCuitCuil     = $clientBilling['cuit_cuil'];
$hasCompleteBilling = ($clientRazonSocial !== '' && $clientCuitCuil !== '');
$mustShowCuitModal  = false;

function get_cart_summary_data(PDO $pdo, string $sessionKey): array {
    $stmtItems = $pdo->prepare("SELECT * FROM cart_items WHERE session_key = :sk ORDER BY id ASC");
    $stmtItems->execute([':sk' => $sessionKey]);
    $items = $stmtItems->fetchAll();
    $stmtItems->closeCursor();
    $subtotal = 0.0;
    $totalUnits = 0;
    foreach ($items as $it) {
        $subtotal += (float)$it['unit_price'] * (int)$it['quantity'];
        $totalUnits += (int)$it['quantity'];
    }
    $shipping = count($items) > 0 ? 3000.0 : 0.0;
    $total = $subtotal + $shipping;

    return [
        'items'              => $items,
        'total_units'        => $totalUnits,
        'subtotal'           => $subtotal,
        'shipping'           => $shipping,
        'total'              => $total,
        'subtotal_formatted' => '$ ' . number_format($subtotal, 0, ',', '.'),
        'iva_formatted'      => '$ 0.00',
        'shipping_formatted' => '$ ' . number_format($shipping, 0, ',', '.'),
        'total_formatted'    => '$ ' . number_format($total, 0, ',', '.'),
    ];
}

$cartSessionKey = get_cart_owner_key();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = sanitize_text($_POST['post_action'] ?? '');
    $isAjaxReq = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
    $csrf = $_POST['csrf_token'] ?? '';

    if (!verify_csrf($csrf)) {
        if ($isAjaxReq) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'message' => 'Token de seguridad inválido.']);
            exit;
        }
        header('Location: carrito.php');
        exit;
    }

    if (verify_csrf($csrf)) {
        // 1. Actualizar cantidad de un ítem del carrito
        if ($postAction === 'update_cart_qty') {
            $cid    = sanitize_int($_POST['cart_id'] ?? 0);
            $delta  = sanitize_int($_POST['delta'] ?? 0);
            $absQty = isset($_POST['new_qty']) ? sanitize_int($_POST['new_qty'], 0) : 0;
            $rowUpdated = null;

            if ($cid > 0) {
                $stmtCur = $pdo->prepare("SELECT * FROM cart_items WHERE id = :id AND session_key = :sk LIMIT 1");
                $stmtCur->execute([':id' => $cid, ':sk' => $cartSessionKey]);
                $cur = $stmtCur->fetch();
                $stmtCur->closeCursor();
                if ($cur) {
                    $newQty = ($absQty > 0) ? max(1, $absQty) : max(1, (int)$cur['quantity'] + $delta);
                    $stmtUp = $pdo->prepare("UPDATE cart_items SET quantity = :q WHERE id = :id AND session_key = :sk");
                    $stmtUp->execute([':q' => $newQty, ':id' => $cid, ':sk' => $cartSessionKey]);

                    $lineTotal = (float)$cur['unit_price'] * $newQty;
                    $rowUpdated = [
                        'id'                   => $cid,
                        'quantity'             => $newQty,
                        'qty_padded'           => str_pad((string)$newQty, 2, '0', STR_PAD_LEFT),
                        'line_total'           => $lineTotal,
                        'line_total_formatted' => '$' . number_format($lineTotal, 0, ',', '.')
                    ];
                }
            }

            if ($isAjaxReq) {
                $summary = get_cart_summary_data($pdo, $cartSessionKey);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok'      => true,
                    'row'     => $rowUpdated,
                    'summary' => $summary
                ]);
                exit;
            }
            header('Location: carrito.php');
            exit;
        }

        // 2. Alternar confirmación de ítem
        if ($postAction === 'toggle_cart_confirm') {
            $cid = sanitize_int($_POST['cart_id'] ?? 0);
            $newConf = 0;
            if ($cid > 0) {
                $stmtTg = $pdo->prepare("UPDATE cart_items SET is_confirmed = CASE WHEN is_confirmed = 1 THEN 0 ELSE 1 END WHERE id = :id AND session_key = :sk");
                $stmtTg->execute([':id' => $cid, ':sk' => $cartSessionKey]);
                $stmtCh = $pdo->prepare("SELECT is_confirmed FROM cart_items WHERE id = :id AND session_key = :sk");
                $stmtCh->execute([':id' => $cid, ':sk' => $cartSessionKey]);
                $newConf = (int)$stmtCh->fetchColumn();
                $stmtCh->closeCursor();
            }
            if ($isAjaxReq) {
                $summary = get_cart_summary_data($pdo, $cartSessionKey);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'is_confirmed' => $newConf, 'summary' => $summary]);
                exit;
            }
            header('Location: carrito.php');
            exit;
        }

        // 3. Eliminar un ítem del carrito
        if ($postAction === 'remove_cart_item') {
            $cid = sanitize_int($_POST['cart_id'] ?? 0);
            if ($cid > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM cart_items WHERE id = :id AND session_key = :sk");
                $stmtDel->execute([':id' => $cid, ':sk' => $cartSessionKey]);
            }
            if ($isAjaxReq) {
                $summary = get_cart_summary_data($pdo, $cartSessionKey);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'summary' => $summary]);
                exit;
            }
            header('Location: carrito.php');
            exit;
        }

        // 4. Botón "Solicitar": Requiere cliente registrado con Razón Social y CUIT/CUIL cargados
        if ($postAction === 'solicitar_pedido') {
            if ($isGuest) {
                header('Location: login.php?redirect=carrito.php&need_auth=1');
                exit;
            }

            $postedRazon = sanitize_text($_POST['modal_razon_social'] ?? '');
            $postedCuit  = sanitize_text($_POST['modal_cuit_cuil'] ?? ($_POST['cuit_razon_social'] ?? ''));
            if (is_placeholder_company_value($postedRazon)) {
                $postedRazon = '';
            }
            if (is_placeholder_company_value($postedCuit)) {
                $postedCuit = '';
            }

            if ($postedRazon !== '') {
                $clientRazonSocial = $postedRazon;
            }
            if ($postedCuit !== '') {
                $clientCuitCuil = $postedCuit;
            }
            if ($postedRazon !== '' || $postedCuit !== '') {
                save_user_billing_info($pdo, $currentUser, $clientRazonSocial, $clientCuitCuil);
            }

            $hasCompleteBilling = ($clientRazonSocial !== '' && $clientCuitCuil !== '');
            if (!$hasCompleteBilling) {
                $mustShowCuitModal = true;
            } else {
                $summary = get_cart_summary_data($pdo, $cartSessionKey);
                $items = $summary['items'];

                if (count($items) > 0) {
                    $totalQty = 0;
                    foreach ($items as $it) {
                        $totalQty += (int)$it['quantity'];
                    }

                    $identity = resolve_current_client_identity($pdo, $currentUser);
                    $nextNum = 30001 + (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM orders")->fetchColumn();
                    $orderCode = 'P-' . $nextNum;
                    $clientName = $identity['full_name'];
                    $address = !empty($currentUser['address']) ? $currentUser['address'] : 'Dirección Comercial';
                    $dateTimeLabel = date('d.m.Y - h.i A');

                    $stmtOrd = $pdo->prepare("
                        INSERT INTO orders (
                            user_id, client_id, order_code, client_name, client_email, client_avatar, address,
                            company, razon_social, cuit_cuil,
                            order_date, date_iso, quantity_label, amount, status
                        ) VALUES (
                            :uid, :cid, :c, :cn, :cem, 'assets/img/avatars/emanuel.webp', :ad,
                            :co, :rs, :cc,
                            :od, :iso, :ql, :am, 'Pendiente'
                        )
                    ");
                    $stmtOrd->execute([
                        ':uid' => (int)$identity['user_id'],
                        ':cid' => (int)$identity['client_id'],
                        ':c'   => $orderCode,
                        ':cn'  => $clientName,
                        ':cem' => $identity['email'],
                        ':ad'  => $address,
                        ':co'  => $clientRazonSocial,
                        ':rs'  => $clientRazonSocial,
                        ':cc'  => $clientCuitCuil,
                        ':od'  => $dateTimeLabel,
                        ':iso' => date('Y-m-d'),
                        ':ql'  => (string)$totalQty,
                        ':am'  => $summary['total']
                    ]);
                    $newOrderId = d3iem_last_insert_id($pdo, 'orders');

                    $stmtInsItem = $pdo->prepare("
                        INSERT INTO order_items (order_id, sku, product_name, quantity, unit_price, total_price)
                        VALUES (:oid, :sku, :pname, :qty, :uprice, :tprice)
                    ");
                    foreach ($items as $idx => $it) {
                        $lineTotal = (float)$it['unit_price'] * (int)$it['quantity'];
                        $stmtInsItem->execute([
                            ':oid'    => $newOrderId,
                            ':sku'    => (string)($idx + 1),
                            ':pname'  => $it['product_name'],
                            ':qty'    => (int)$it['quantity'],
                            ':uprice' => (float)$it['unit_price'],
                            ':tprice' => $lineTotal
                        ]);
                    }

                    // Actualizar contador de pedidos del cliente
                    if ($identity['client_id'] > 0) {
                        $stmtUpCli = $pdo->prepare("UPDATE clients SET orders_count = orders_count + 1 WHERE id = :cid");
                        $stmtUpCli->execute([':cid' => (int)$identity['client_id']]);
                    }

                    // Vaciar únicamente el carrito de la sesión/usuario actual
                    $stmtClearCart = $pdo->prepare("DELETE FROM cart_items WHERE session_key = :sk");
                    $stmtClearCart->execute([':sk' => $cartSessionKey]);

                    header('Location: seguimiento_pedidos.php?created=1');
                    exit;
                }
            }
        }
    }
}

$cartSummary = get_cart_summary_data($pdo, $cartSessionKey);
$cartItems = $cartSummary['items'];

$pageTitle = 'Carrito - D3IEM';
$activePage = 'carrito';
require_once __DIR__ . '/includes/header.php';
?>
<style>
/* Estilos críticos de Carrito + Micro-interacciones E-Commerce (réplica fiel de mockups/cliente/Inicio Cliente - Carrito.png) */
.cart-qty-stepper {
    display: inline-flex;
    align-items: center;
    justify-content: space-between;
    border: 1px solid #D5D7DE;
    border-radius: 8px;
    background: #FFFFFF;
    height: 32px;
    min-width: 88px;
    padding: 0 4px;
    user-select: none;
}
.cart-step-btn {
    width: 26px;
    height: 26px;
    border: none;
    background: transparent;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    border-radius: 6px;
    cursor: pointer;
    color: #202224;
    transition: background-color 0.15s ease, transform 0.12s ease;
    padding: 0;
}
.cart-step-btn:hover {
    background-color: #F2F4F8;
}
.cart-step-btn:active {
    transform: scale(0.88);
    background-color: #E6E9F0;
}
.cart-step-num {
    font-size: 13px;
    font-weight: 800;
    color: #202224;
    min-width: 24px;
    text-align: center;
    transition: transform 0.2s cubic-bezier(0.34, 1.56, 0.64, 1), color 0.2s ease;
}
.ecom-pop {
    transform: scale(1.28);
    color: #B7131E !important;
}
.ecom-price-pulse {
    animation: ecomPriceFlash 0.38s cubic-bezier(0.16, 1, 0.3, 1);
}
@keyframes ecomPriceFlash {
    0% { transform: scale(1); }
    40% { transform: scale(1.08); color: #B7131E; }
    100% { transform: scale(1); }
}
.cart-item-row {
    transition: opacity 0.28s ease, transform 0.28s ease, background-color 0.2s ease;
}
.cart-item-row:hover {
    background-color: #FAFBFC;
}
.cart-item-row.removing {
    opacity: 0;
    transform: translateX(24px);
}
</style>

<div class="harmony-layout <?php echo $isGuest ? 'harmony-layout-guest' : ''; ?>">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main <?php echo $isGuest ? 'harmony-main-guest' : ''; ?>">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <input type="hidden" id="cartPageCsrfToken" value="<?php echo e(get_csrf_token()); ?>">

            <!-- Cabecera Superior: Carrito + Botón Rojo "Solicitar" (mockups/cliente/Inicio Cliente - Carrito.png) -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div class="d-flex align-items-center gap-3">
                    <h1 class="page-heading mb-0">Carrito</h1>
                    <a href="catalogo.php" class="btn btn-outline-secondary btn-sm rounded-pill text-decoration-none px-3" style="font-size: 12.5px;">
                        ← Seguir comprando
                    </a>
                </div>

                <?php if ($isGuest): ?>
                    <button
                        type="button"
                        class="btn-cart-solicitar"
                        id="btnCartSolicitar"
                        data-bs-toggle="modal"
                        data-bs-target="#guestAuthModal"
                        <?php echo count($cartItems) === 0 ? 'disabled style="opacity:0.6;"' : ''; ?>
                    >
                        Solicitar
                    </button>
                <?php else: ?>
                    <form method="POST" action="carrito.php" class="m-0" id="formSolicitarPedido" data-has-cuit="<?php echo $hasCompleteBilling ? '1' : '0'; ?>">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="post_action" value="solicitar_pedido">
                        <input type="hidden" name="modal_razon_social" id="hiddenRazonSocialInput" value="<?php echo e($clientRazonSocial); ?>">
                        <input type="hidden" name="modal_cuit_cuil" id="hiddenCuitCuilInput" value="<?php echo e($clientCuitCuil); ?>">
                        <button type="submit" class="btn-cart-solicitar" id="btnCartSolicitar" <?php echo count($cartItems) === 0 ? 'disabled style="opacity:0.6;"' : ''; ?>>
                            Solicitar
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Tarjeta Blanca de Ítems del Carrito (mockups/Inicio Cliente - Carrito.png) -->
            <section class="cart-items-card pwa-surface mb-4" id="cartItemsContainer">
                <?php if (count($cartItems) === 0): ?>
                    <div class="text-center py-5 px-3" id="emptyCartBox">
                        <p class="text-secondary mb-3">Tu carrito de pedido está vacío actualmente.</p>
                        <a href="catalogo.php" class="btn-harmony-red text-decoration-none px-4 py-2">+ Ir al Catálogo de Productos</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($cartItems as $item):
                        $cid = (int)$item['id'];
                        $qty = max(1, (int)$item['quantity']);
                        $uPrice = (float)$item['unit_price'];
                        $lineTotal = $uPrice * $qty;
                        $isConfirmed = ((int)$item['is_confirmed'] === 1);
                        $qtyPadded = str_pad((string)$qty, 2, '0', STR_PAD_LEFT);
                    ?>
                    <div
                        class="cart-item-row"
                        id="cartRow-<?php echo $cid; ?>"
                        data-cart-id="<?php echo $cid; ?>"
                        data-unit-price="<?php echo htmlspecialchars((string)$uPrice, ENT_QUOTES, 'UTF-8'); ?>"
                        data-qty="<?php echo $qty; ?>"
                        data-confirmed="<?php echo $isConfirmed ? '1' : '0'; ?>"
                    >
                        <div class="cart-col-name">
                            <?php echo e($item['product_name']); ?>
                        </div>

                        <div class="cart-col-quote">
                            <span class="cart-meta-label">Cotización:</span>
                            <span class="cart-meta-val">$<?php echo number_format($uPrice, 0, ',', '.'); ?></span>
                        </div>

                        <div class="cart-col-total">
                            <span class="cart-meta-label">Total:</span>
                            <span class="cart-meta-val" id="cartRowTotal-<?php echo $cid; ?>">$<?php echo number_format($lineTotal, 0, ',', '.'); ?></span>
                        </div>

                        <div class="cart-col-actions">
                            <div class="cart-qty-text">
                                <span class="cart-meta-label">Cantidad:</span>
                                <span class="cart-meta-val" id="cartRowQtyPad-<?php echo $cid; ?>"><?php echo e($qtyPadded); ?></span>
                            </div>

                            <!-- Selector Reactivo [- 1 +] con iconos SVG nítidos -->
                            <div class="cart-qty-stepper">
                                <button type="button" class="cart-step-btn" onclick="updateCartItemQty(<?php echo $cid; ?>, -1)" title="Disminuir cantidad" aria-label="Disminuir">
                                    <svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M2.5 6H9.5" stroke="#202224" stroke-width="2" stroke-linecap="round"/></svg>
                                </button>
                                <span class="cart-step-num" id="cartRowStepNum-<?php echo $cid; ?>"><?php echo $qty; ?></span>
                                <button type="button" class="cart-step-btn" onclick="updateCartItemQty(<?php echo $cid; ?>, 1)" title="Aumentar cantidad" aria-label="Aumentar">
                                    <svg width="12" height="12" viewBox="0 0 12 12" fill="none"><path d="M6 2.5V9.5M2.5 6H9.5" stroke="#202224" stroke-width="2" stroke-linecap="round"/></svg>
                                </button>
                            </div>

                            <!-- Botón Circular: Eliminar fila del carrito -->
                            <button
                                type="button"
                                class="cart-circle-icon-btn"
                                onclick="removeCartItem(<?php echo $cid; ?>)"
                                title="Eliminar del carrito"
                                aria-label="Eliminar ítem"
                            >
                                <img src="icons/Delete-icon.svg" alt="Eliminar" width="31" height="31">
                            </button>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>

            <!-- Bloque Inferior Izquierdo: Resumen Pedido (mockups/Inicio Cliente - Carrito.png) -->
            <div class="row">
                <div class="col-12 col-md-5 col-lg-4">
                    <div class="cart-summary-box">
                        <h2 class="cart-summary-title">Resumen Pedido</h2>

                        <div class="cart-summary-line">
                            <span class="summary-label">Sub-total</span>
                            <strong class="summary-val" id="cartSummarySubtotal"><?php echo e($cartSummary['subtotal_formatted']); ?></strong>
                        </div>

                        <div class="cart-summary-line">
                            <span class="summary-label">IVA (21%)</span>
                            <strong class="summary-val" id="cartSummaryIva"><?php echo e($cartSummary['iva_formatted']); ?></strong>
                        </div>

                        <div class="cart-summary-line">
                            <span class="summary-label">Envio</span>
                            <strong class="summary-val" id="cartSummaryShipping"><?php echo e($cartSummary['shipping_formatted']); ?></strong>
                        </div>

                        <div class="cart-summary-divider"></div>

                        <div class="cart-summary-line summary-total-row">
                            <span class="summary-total-label">Total</span>
                            <strong class="summary-total-val" id="cartSummaryTotal"><?php echo e($cartSummary['total_formatted']); ?></strong>
                        </div>
                    </div>

                    <?php if ($isGuest && count($cartItems) > 0): ?>
                    <!-- Aviso y Botones para Invitados en el Resumen -->
                    <div class="pwa-surface p-3 mt-3 border rounded-3" id="guestCartNoticeBox" style="border-color: rgba(234,0,0,0.2) !important;">
                        <div class="d-flex align-items-center gap-2 mb-2 text-danger fw-bold" style="font-size: 13.5px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                            <span>Registro requerido para ordenar</span>
                        </div>
                        <p class="text-secondary small mb-3">Para enviar tu solicitud de pedido y realizar el seguimiento en vivo, ingresa a tu cuenta o regístrate.</p>
                        <div class="d-flex flex-column gap-2">
                            <a href="login.php?redirect=carrito.php" class="btn btn-harmony-red py-2 fw-bold text-center text-decoration-none">
                                Iniciar Sesión
                            </a>
                            <a href="registro.php?redirect=carrito.php" class="btn btn-outline-danger py-2 fw-bold text-center text-decoration-none">
                                Registrarse
                            </a>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>
</div>

<?php if ($isGuest): ?>
<!-- Modal de Autenticación para Invitados (mockup) -->
<div class="modal fade" id="guestAuthModal" tabindex="-1" aria-labelledby="guestAuthModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content pwa-surface border-0 p-4 shadow-lg rounded-4">
            <div class="text-center mb-3">
                <div class="harmony-logo-brand mb-3">
                    <img src="logo/logo-color.svg" alt="D3IEM Soluciones" width="160" height="56" style="max-width:100%;height:auto;">
                </div>
                <h2 class="h5 fw-bold text-dark mb-2" id="guestAuthModalLabel">Inicia sesión para solicitar tu pedido</h2>
                <p class="text-secondary small mb-0">Para registrar tu pedido formalmente y habilitar el panel de seguimiento de compras y mensajes, debes estar registrado.</p>
            </div>
            <div class="d-grid gap-2 mb-2 mt-3">
                <a href="login.php?redirect=carrito.php" class="btn btn-harmony-red py-2 fw-bold text-center">
                    Iniciar Sesión
                </a>
                <a href="registro.php?redirect=carrito.php" class="btn btn-outline-danger py-2 fw-bold text-center">
                    Registrarse
                </a>
            </div>
            <div class="text-center mt-2">
                <button type="button" class="btn btn-link text-secondary text-decoration-none small" data-bs-dismiss="modal">
                    Continuar revisando el carrito
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
/**
 * Motor Reactivo Instantáneo (0ms) para Carrito de Compras
 * Calcula Sub-total, Envío y Total en tiempo real al pulsar [-] o [+] sin esperar al servidor,
 * y sincroniza en segundo plano con la base de datos.
 */
function formatArsCurrency(num, withSpace) {
    var rounded = Math.round(Number(num) || 0);
    var formatted = rounded.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    return (withSpace ? '$ ' : '$') + formatted;
}

function pulseElement(el, cls) {
    if (!el) return;
    el.classList.remove(cls);
    void el.offsetWidth;
    el.classList.add(cls);
    setTimeout(function() { el.classList.remove(cls); }, 380);
}

function recalculateCartDOM() {
    var rows = document.querySelectorAll('#cartItemsContainer .cart-item-row:not(.removing)');
    var subtotal = 0;
    var totalUnits = 0;

    rows.forEach(function(r) {
        var uPrice = parseFloat(r.getAttribute('data-unit-price') || '0');
        var qty    = parseInt(r.getAttribute('data-qty') || '1', 10);
        if (isNaN(qty) || qty < 1) qty = 1;
        subtotal += (uPrice * qty);
        totalUnits += qty;
    });

    var shipping = rows.length > 0 ? 3000 : 0;
    var total = subtotal + shipping;

    var subEl = document.getElementById('cartSummarySubtotal');
    var ivaEl = document.getElementById('cartSummaryIva');
    var shpEl = document.getElementById('cartSummaryShipping');
    var totEl = document.getElementById('cartSummaryTotal');

    if (subEl) {
        subEl.textContent = formatArsCurrency(subtotal, true);
        pulseElement(subEl, 'ecom-price-pulse');
    }
    if (ivaEl) {
        ivaEl.textContent = '$ 0.00';
    }
    if (shpEl) {
        shpEl.textContent = formatArsCurrency(shipping, true);
    }
    if (totEl) {
        totEl.textContent = formatArsCurrency(total, true);
        pulseElement(totEl, 'ecom-price-pulse');
    }

    // Actualizar badge de carrito en topbar
    var guestBadge = document.getElementById('guestTopCartBadge');
    if (guestBadge) {
        guestBadge.textContent = String(rows.length);
        if (rows.length > 0) guestBadge.classList.remove('d-none');
        else guestBadge.classList.add('d-none');
    }
}

window.updateCartItemQty = function(cartId, delta) {
    var row = document.getElementById('cartRow-' + cartId);
    if (!row) return;

    var uPrice = parseFloat(row.getAttribute('data-unit-price') || '0');
    var curQty = parseInt(row.getAttribute('data-qty') || '1', 10);
    if (isNaN(curQty) || curQty < 1) curQty = 1;

    var newQty = Math.max(1, curQty + Number(delta));
    row.setAttribute('data-qty', String(newQty));

    var stepEl = document.getElementById('cartRowStepNum-' + cartId);
    var padEl  = document.getElementById('cartRowQtyPad-' + cartId);
    var totEl  = document.getElementById('cartRowTotal-' + cartId);

    if (stepEl) {
        stepEl.textContent = String(newQty);
        pulseElement(stepEl, 'ecom-pop');
    }
    if (padEl) {
        padEl.textContent = newQty < 10 ? ('0' + newQty) : String(newQty);
    }
    if (totEl) {
        totEl.textContent = formatArsCurrency(uPrice * newQty, false);
        pulseElement(totEl, 'ecom-price-pulse');
    }

    // Recalcular Resumen Pedido instantáneamente en 0ms
    recalculateCartDOM();

    // Sincronizar con el servidor en segundo plano
    var csrf = document.getElementById('cartPageCsrfToken')?.value ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    var formData = new FormData();
    formData.append('post_action', 'update_cart_qty');
    formData.append('cart_id', String(cartId));
    formData.append('delta', String(delta));
    formData.append('new_qty', String(newQty));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data && data.ok && data.summary) {
            updateCartSummaryUI(data.summary);
        }
    })
    .catch(function() {});
};

window.toggleCartItemConfirm = function(cartId, btn) {
    if (!btn) return;
    var row = document.getElementById('cartRow-' + cartId);
    var curConf = row ? (row.getAttribute('data-confirmed') === '1') : false;
    var nextConf = !curConf;
    if (row) row.setAttribute('data-confirmed', nextConf ? '1' : '0');

    var img = btn.querySelector('img');
    if (img) {
        img.src = nextConf ? 'icons/confirm.Icon.svg' : 'icons/Delete Todo.svg';
        pulseElement(btn, 'ecom-pop');
    }
    btn.title = nextConf ? 'Confirmado' : 'Marcar como confirmado';

    var csrf = document.getElementById('cartPageCsrfToken')?.value ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    var formData = new FormData();
    formData.append('post_action', 'toggle_cart_confirm');
    formData.append('cart_id', String(cartId));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(function() {});
};

window.removeCartItem = function(cartId) {
    var row = document.getElementById('cartRow-' + cartId);
    if (row) {
        row.classList.add('removing');
        recalculateCartDOM();
        setTimeout(function() {
            row.remove();
            var remaining = document.querySelectorAll('#cartItemsContainer .cart-item-row');
            if (remaining.length === 0) {
                var container = document.getElementById('cartItemsContainer');
                if (container) {
                    container.innerHTML = '<div class="text-center py-5 px-3" id="emptyCartBox">' +
                        '<p class="text-secondary mb-3">Tu carrito de pedido está vacío actualmente.</p>' +
                        '<a href="catalogo.php" class="btn-harmony-red text-decoration-none px-4 py-2">+ Ir al Catálogo de Productos</a>' +
                        '</div>';
                }
                var btnSol = document.getElementById('btnCartSolicitar') || document.querySelector('.btn-cart-solicitar');
                if (btnSol) {
                    btnSol.disabled = true;
                    btnSol.style.opacity = '0.6';
                }
                var noticeBox = document.getElementById('guestCartNoticeBox');
                if (noticeBox) noticeBox.classList.add('d-none');
            }
        }, 260);
    }

    var csrf = document.getElementById('cartPageCsrfToken')?.value ||
               document.querySelector('input[name="csrf_token"]')?.value || '';
    var formData = new FormData();
    formData.append('post_action', 'remove_cart_item');
    formData.append('cart_id', String(cartId));
    formData.append('csrf_token', csrf);

    fetch('carrito.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(function(r) { return r.json(); })
    .then(function(data) {
        if (data && data.ok && data.summary) {
            updateCartSummaryUI(data.summary);
        }
    })
    .catch(function() {});
};

<?php if (!$isGuest): ?>
document.addEventListener('DOMContentLoaded', function() {
    var orderForm  = document.getElementById('formSolicitarPedido');
    var hiddenRazon = document.getElementById('hiddenRazonSocialInput');
    var hiddenCuit  = document.getElementById('hiddenCuitCuilInput');
    var modalEl     = document.getElementById('cuitRazonModal');
    var modalForm   = document.getElementById('modalCuitRazonForm');
    var inputRazon  = document.getElementById('modalRazonSocialInput');
    var inputCuit   = document.getElementById('modalCuitCuilInput');
    var modalError  = document.getElementById('modalCuitRazonError');

    function openCuitPopup(showValidationError) {
        if (!modalEl) return;
        if (inputRazon && hiddenRazon && !inputRazon.value) {
            inputRazon.value = hiddenRazon.value || '';
        }
        if (inputCuit && hiddenCuit && !inputCuit.value) {
            inputCuit.value = hiddenCuit.value || '';
        }
        if (modalError) {
            modalError.classList.toggle('d-none', !showValidationError);
        }
        if (window.bootstrap && bootstrap.Modal) {
            var inst = bootstrap.Modal.getOrCreateInstance(modalEl);
            inst.show();
            setTimeout(function() {
                if (inputRazon && !(inputRazon.value || '').trim()) {
                    inputRazon.focus();
                } else if (inputCuit) {
                    inputCuit.focus();
                }
            }, 250);
        }
    }

    if (orderForm && hiddenRazon && hiddenCuit) {
        orderForm.addEventListener('submit', function(ev) {
            var rVal = (hiddenRazon.value || '').trim();
            var cVal = (hiddenCuit.value || '').trim();
            if (rVal === '' || cVal === '') {
                ev.preventDefault();
                openCuitPopup(false);
            }
        });
    }

    if (modalForm && inputRazon && inputCuit && orderForm && hiddenRazon && hiddenCuit) {
        modalForm.addEventListener('submit', function(ev) {
            ev.preventDefault();
            var typedRazon = (inputRazon.value || '').trim();
            var typedCuit  = (inputCuit.value || '').trim();
            if (typedRazon === '' || typedCuit === '') {
                if (modalError) modalError.classList.remove('d-none');
                if (typedRazon === '') inputRazon.focus();
                else inputCuit.focus();
                return;
            }
            if (modalError) modalError.classList.add('d-none');
            hiddenRazon.value = typedRazon;
            hiddenCuit.value  = typedCuit;
            orderForm.setAttribute('data-has-cuit', '1');
            if (window.bootstrap && bootstrap.Modal) {
                var inst = bootstrap.Modal.getInstance(modalEl);
                if (inst) inst.hide();
            }
            orderForm.submit();
        });
    }

    <?php if ($mustShowCuitModal): ?>
    openCuitPopup(true);
    <?php endif; ?>
});
<?php endif; ?>
</script>

<?php if (!$isGuest): ?>
<!-- Modal Popup obligatorio si falta Razón Social o CUIT/CUIL -->
<div class="modal fade" id="cuitRazonModal" tabindex="-1" aria-labelledby="cuitRazonModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 460px;">
        <div class="modal-content pwa-surface border-0 p-4 shadow-lg rounded-4">
            <div class="d-flex justify-content-between align-items-start mb-2">
                <h2 class="h5 fw-bold text-dark mb-0" id="cuitRazonModalLabel">Información de facturación / contacto</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <p class="text-secondary small mb-3">
                Antes de enviar tu pedido, confirma tu <strong>Razón Social</strong> y tu <strong>CUIT/CUIL</strong>. Estos datos quedarán guardados en tu configuración de cuenta.
            </p>
            <form id="modalCuitRazonForm" novalidate>
                <div class="mb-3">
                    <label for="modalRazonSocialInput" class="form-label small fw-semibold text-dark">Razón Social</label>
                    <input
                        type="text"
                        id="modalRazonSocialInput"
                        class="form-control rounded-3"
                        value="<?php echo e($clientRazonSocial); ?>"
                        placeholder="Nombre de razón social"
                        maxlength="140"
                        required
                    >
                </div>
                <div class="mb-3">
                    <label for="modalCuitCuilInput" class="form-label small fw-semibold text-dark">CUIT/CUIL</label>
                    <input
                        type="text"
                        id="modalCuitCuilInput"
                        class="form-control rounded-3"
                        value="<?php echo e($clientCuitCuil); ?>"
                        placeholder="20-34370717-8"
                        maxlength="60"
                        required
                    >
                    <div id="modalCuitRazonError" class="<?php echo $mustShowCuitModal ? '' : 'd-none '; ?>text-danger small mt-1">
                        Por favor, completa ambos campos (Razón Social y CUIT/CUIL) para enviar el pedido.
                    </div>
                </div>
                <div class="d-flex justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-harmony-red rounded-3 px-4 fw-bold" id="btnGuardarEnviarCuit">Guardar y Enviar Pedido</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
