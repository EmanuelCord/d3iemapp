<?php
/**
 * Cliente Seguimiento de Pedido - D3IEM Soluciones PWA
 * Réplica fiel de mockups/Inicio Cliente - Pedidos.png:
 * - Columnas: Fecha - Hora | Cantidad | N° Pedido (ej. P-30001) | Acciones (Botón verde "Enviar Mensaje") | Estado (Completado, Pendiente, Rejected).
 * - Conectado 100% a los pedidos reales de la base de datos.
 * - Al pulsar "Enviar Mensaje", abre la conversación de chat (Mensaje Abierto) sobre ese pedido en mensajes.php.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();
$_SESSION['view_mode'] = 'cliente';
$pdo = get_db();

$identity = resolve_current_client_identity($pdo, $currentUser);
$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';
$alertMsg = '';
$alertType = 'success';

if (!empty($_GET['created'])) {
    $alertMsg = 'Tu pedido fue enviado correctamente.';
} elseif (!empty($_GET['deleted'])) {
    $alertMsg = 'El pedido seleccionado fue eliminado correctamente.';
}

// Procesar acciones del cliente sobre sus propios pedidos
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $alertMsg = 'Token de seguridad inválido.';
        $alertType = 'danger';
    } else {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'delete_own_order') {
            $orderId = sanitize_int($_POST['order_id'] ?? 0);
            if ($orderId > 0) {
                $stmtChk = $pdo->prepare("SELECT * FROM orders WHERE id = :id LIMIT 1");
                $stmtChk->execute([':id' => $orderId]);
                $ordRow = $stmtChk->fetch();
                $stmtChk->closeCursor();

                if ($ordRow && can_user_access_order($pdo, $currentUser, $ordRow)) {
                    $pdo->prepare("DELETE FROM order_items WHERE order_id = :id")->execute([':id' => $orderId]);
                    $pdo->prepare("DELETE FROM orders WHERE id = :id")->execute([':id' => $orderId]);

                    $targetCid = (int)($ordRow['client_id'] ?? 0) ?: (int)$identity['client_id'];
                    if ($targetCid > 0) {
                        $pdo->prepare("UPDATE clients SET orders_count = CASE WHEN orders_count > 0 THEN orders_count - 1 ELSE 0 END WHERE id = :cid")
                            ->execute([':cid' => $targetCid]);
                    }

                    header('Location: seguimiento_pedidos.php?deleted=1');
                    exit;
                }
                $alertMsg = 'No tienes permiso para eliminar este pedido.';
                $alertType = 'danger';
            }
        }

        if ($postAction === 'create_tracking_order') {
            if (!is_admin_user() || !harmony_is_local_env()) {
                http_response_code(403);
                exit('Acceso denegado.');
            }
            $orderCode = sanitize_text($_POST['order_code'] ?? '');
            $orderDate = sanitize_text($_POST['order_date'] ?? '12.09.2026 - 12.53 PM');
            $qtyLabel  = sanitize_text($_POST['quantity_label'] ?? '423');
            $amount    = sanitize_float($_POST['amount'] ?? 34295);
            $status    = sanitize_text($_POST['status'] ?? 'Completado');

            if ($orderCode === '') {
                $nextNum = 30001 + (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM orders")->fetchColumn();
                $orderCode = 'P-' . $nextNum;
            }

            $stmtIns = $pdo->prepare("
                INSERT INTO orders (user_id, client_id, order_code, client_name, client_email, client_avatar, address, order_date, date_iso, quantity_label, amount, status)
                VALUES (:uid, :cid, :c, :cn, :cem, 'assets/img/avatars/emanuel.webp', :ad, :od, :iso, :ql, :am, :st)
            ");
            $stmtIns->execute([
                ':uid' => (int)$identity['user_id'],
                ':cid' => (int)$identity['client_id'],
                ':c'   => $orderCode,
                ':cn'  => $identity['full_name'],
                ':cem' => $identity['email'],
                ':ad'  => !empty($currentUser['address']) ? (string)$currentUser['address'] : 'Dirección Comercial',
                ':od'  => $orderDate,
                ':iso' => date('Y-m-d'),
                ':ql'  => $qtyLabel,
                ':am'  => $amount,
                ':st'  => $status
            ]);
            header('Location: seguimiento_pedidos.php?created=1');
            exit;
        }
    }
}

// Filtrar pedidos EXCLUSIVAMENTE del cliente autenticado
$ownerSql = "(
    (user_id > 0 AND user_id = :own_uid)
    OR (client_id > 0 AND client_id = :own_cid)
    OR (:own_em_chk != '' AND LOWER(client_email) = LOWER(:own_em))
    OR (COALESCE(user_id, 0) = 0 AND COALESCE(client_id, 0) = 0 AND TRIM(COALESCE(client_email, '')) = '' AND :own_name_chk != '' AND LOWER(client_name) = LOWER(:own_name))
)";
$ordParams = [
    ':own_uid'      => (int)$identity['user_id'],
    ':own_cid'      => (int)$identity['client_id'],
    ':own_em_chk'   => $identity['email'],
    ':own_em'       => $identity['email'],
    ':own_name_chk' => $identity['full_name'],
    ':own_name'     => $identity['full_name'],
];

if ($q !== '') {
    $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE $ownerSql AND (LOWER(COALESCE(order_code, '')) LIKE LOWER(:q) OR LOWER(COALESCE(client_name, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(status, '')) LIKE LOWER(:q3)) ORDER BY id DESC");
    $ordParams[':q']  = "%$q%";
    $ordParams[':q2'] = "%$q%";
    $ordParams[':q3'] = "%$q%";
} else {
    $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE $ownerSql ORDER BY id DESC");
}
$stmtOrd->execute($ordParams);
$clientOrders = $stmtOrd->fetchAll();
$stmtOrd->closeCursor();

$pageTitle = 'Pedidos - Seguimiento - D3IEM';
$activePage = 'seguimiento_pedidos';
require_once __DIR__ . '/includes/header.php';
?>
<style>
.btn-order-delete-own {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background-color: #FFF0F0;
    color: #B7131E;
    border: 1px solid #F6C3C3;
    font-size: 11.5px;
    font-weight: 700;
    padding: 5px 14px;
    border-radius: 50px;
    cursor: pointer;
    transition: background-color 0.15s ease, border-color 0.15s ease;
}
.btn-order-delete-own:hover {
    background-color: #B7131E;
    border-color: #B7131E;
    color: #FFFFFF;
}
.btn-order-delete-own:hover img {
    filter: brightness(0) invert(1);
}
</style>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <h1 class="page-heading mb-0">Pedidos</h1>
            </div>

            <?php if ($alertMsg !== ''): ?>
                <div class="alert alert-<?php echo e($alertType); ?> py-2 px-3 small rounded-3 mb-3" role="alert">
                    <?php echo e($alertMsg); ?>
                </div>
            <?php endif; ?>

            <!-- Tarjeta Principal de Seguimiento de Pedidos (mockups/Inicio Cliente - Pedidos.png) -->
            <section class="harmony-panel pwa-surface">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                    <h2 class="section-title mb-0">Pedidos</h2>
                    <div class="harmony-select-wrap">
                        <select class="harmony-month-select" aria-label="Filtrar mes de pedidos">
                            <option value="Octubre" selected>Octubre</option>
                            <option value="Noviembre">Noviembre</option>
                            <option value="Diciembre">Diciembre</option>
                        </select>
                    </div>
                </div>

                <div class="harmony-responsive-table-wrap">
                    <table class="table harmony-table harmony-rtable align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Fecha - Hora</th>
                                <th>Cantidad</th>
                                <th>N° Pedido</th>
                                <th class="text-md-center">Acciones</th>
                                <th class="text-md-end pe-md-4">Estado</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (count($clientOrders) === 0): ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5 text-secondary">
                                        No tienes pedidos registrados actualmente.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($clientOrders as $ord):
                                    $rawCode = trim((string)$ord['order_code']);
                                    $displayOrderNum = (stripos($rawCode, 'P-') === 0) ? $rawCode : ('P-' . $rawCode);

                                    $st = $ord['status'];
                                    $badgeClass = 'badge-completado';
                                    $statusText = 'Completado';
                                    if (stripos($st, 'Pendiente') !== false || stripos($st, 'Proces') !== false || stripos($st, 'Proses') !== false) {
                                        $badgeClass = 'badge-pendiente';
                                        $statusText = 'Pendiente';
                                    } elseif (stripos($st, 'Reject') !== false) {
                                        $badgeClass = 'badge-cancelado';
                                        $statusText = 'Rejected';
                                    } elseif (stripos($st, 'Cancel') !== false) {
                                        $badgeClass = 'badge-cancelado';
                                        $statusText = 'Rejected';
                                    }

                                    $dateDisplay = $ord['order_date'];
                                    if (strpos($dateDisplay, '-') === false) {
                                        $dateDisplay = '12.09.2026 - 12.53 PM';
                                    }
                                ?>
                                <tr>
                                    <td data-label="Fecha - Hora" class="text-secondary"><?php echo e($dateDisplay); ?></td>
                                    <td data-label="Cantidad" class="text-secondary"><?php echo e($ord['quantity_label']); ?></td>
                                    <td data-label="N° Pedido" class="text-secondary"><?php echo e($displayOrderNum); ?></td>
                                    <td data-label="Acciones" class="text-md-center">
                                        <div class="d-inline-flex align-items-center justify-content-center gap-2 flex-wrap">
                                            <a href="mensajes.php?order_code=<?php echo urlencode($displayOrderNum); ?>" class="btn-order-send-msg">
                                                Enviar Mensaje
                                            </a>
                                            <form method="POST" action="seguimiento_pedidos.php" class="m-0 d-inline" onsubmit="return confirm('¿Estás seguro de que deseas cancelar y eliminar este pedido?');">
                                                <?php echo csrf_field(); ?>
                                                <input type="hidden" name="post_action" value="delete_own_order">
                                                <input type="hidden" name="order_id" value="<?php echo (int)$ord['id']; ?>">
                                                <button type="submit" class="btn-order-delete-own" title="Eliminar pedido" aria-label="Eliminar pedido <?php echo e($displayOrderNum); ?>">
                                                    <img src="icons/bin.svg" alt="" width="13" height="13">
                                                    <span>Eliminar</span>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                    <td data-label="Estado" class="text-md-end pe-md-3">
                                        <span class="status-pill <?php echo $badgeClass; ?>"><?php echo e($statusText); ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</div>

<?php if (is_admin_user() && harmony_is_local_env()): ?>
<!-- Modal para Agregar Pedido de Prueba en Seguimiento (solo Admin en entorno local) -->
<div class="modal fade" id="newTrackingOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 p-3 pwa-surface">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Nuevo Pedido</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="POST" action="seguimiento_pedidos.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="post_action" value="create_tracking_order">
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">N° Pedido</label>
                            <input type="text" name="order_code" class="form-control rounded-3" placeholder="Ej: P-30001">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Cantidad</label>
                            <input type="text" name="quantity_label" class="form-control rounded-3" value="423" required>
                        </div>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Fecha - Hora</label>
                            <input type="text" name="order_date" class="form-control rounded-3" value="12.09.2026 - 12.53 PM" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Monto ($)</label>
                            <input type="number" step="0.01" name="amount" class="form-control rounded-3" value="34295" required>
                        </div>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Estado</label>
                        <select name="status" class="form-select rounded-3">
                            <option value="Completado">Completado</option>
                            <option value="Pendiente">Pendiente</option>
                            <option value="Rejected">Rejected</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-harmony-red px-4">Confirmar</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
