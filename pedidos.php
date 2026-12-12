<?php
/**
 * Pedidos - D3IEM Soluciones PWA
 * - Muestra todos los pedidos reales de la base de datos (y permite crear nuevos pedidos reales).
 * - Si no hay pedidos registrados, la tabla aparece vacía y las ventas en 0.
 * - Incluye Popovers de Filtro Fecha, Filtro Estado y Vista Pedidos - Detalle.
 * - Diseño responsivo sin desbordamiento en pantallas reducidas.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();
$isAdminOrders = is_admin_user();
if (!$isAdminOrders && empty($_GET['detalle']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: seguimiento_pedidos.php');
    exit;
}
if (is_client_mode() && empty($_GET['detalle']) && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: seguimiento_pedidos.php');
    exit;
}
$pdo = get_db();

$detalleId = isset($_GET['detalle']) ? sanitize_int($_GET['detalle'], 0) : 0;
$estadoFilter = isset($_GET['estado']) ? sanitize_text($_GET['estado']) : '';
$fechaFilter = isset($_GET['fecha']) ? sanitize_text($_GET['fecha']) : '14 Feb 2026';
$hasActiveFilter = isset($_GET['filtrar']) && $_GET['filtrar'] === '1';
$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';

// Procesar creación de un pedido real exclusivamente por Administradores
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$isAdminOrders) {
        http_response_code(403);
        exit('Acceso denegado.');
    }
    $csrf = $_POST['csrf_token'] ?? '';
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'create_order') {
            $clientName = sanitize_text($_POST['client_name'] ?? 'Emanuel Cordova');
            $address    = sanitize_text($_POST['address'] ?? '6096 Marjolaine Landing');
            $orderDate  = sanitize_text($_POST['order_date'] ?? '14 Feb 2026');
            $qtyLabel   = sanitize_text($_POST['quantity_label'] ?? '1 Producto');
            $amount     = sanitize_float($_POST['amount'] ?? 0);
            $status     = sanitize_text($_POST['status'] ?? 'Completo');

            $nextNum = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn() + 1;
            $code = str_pad((string)$nextNum, 5, '0', STR_PAD_LEFT);

            $stmtOrd = $pdo->prepare("
                INSERT INTO orders (order_code, client_name, client_avatar, address, order_date, date_iso, quantity_label, amount, status)
                VALUES (:c, :cn, 'assets/img/avatars/emanuel.webp', :ad, :od, :iso, :ql, :am, :st)
            ");
            $stmtOrd->execute([
                ':c'   => $code,
                ':cn'  => $clientName,
                ':ad'  => $address,
                ':od'  => $orderDate,
                ':iso' => date('Y-m-d'),
                ':ql'  => $qtyLabel,
                ':am'  => $amount,
                ':st'  => $status
            ]);
            $newOrderId = d3iem_last_insert_id($pdo, 'orders');

            // Crear ítem asociado para el detalle
            $stmtIt = $pdo->prepare("
                INSERT INTO order_items (order_id, sku, product_name, quantity, unit_price, total_price)
                VALUES (:oid, '1', :pname, 1, :u, :t)
            ");
            $stmtIt->execute([
                ':oid'   => $newOrderId,
                ':pname' => $qtyLabel,
                ':u'     => $amount,
                ':t'     => $amount
            ]);

            header('Location: pedidos.php');
            exit;
        }
    }
}

$orderDetail = null;
$orderItems = [];
if ($detalleId > 0) {
    $stmtDet = $pdo->prepare("SELECT * FROM orders WHERE id = :id LIMIT 1");
    $stmtDet->execute([':id' => $detalleId]);
    $orderDetail = $stmtDet->fetch();
    $stmtDet->closeCursor();

    if (!$isAdminOrders && (!$orderDetail || !can_user_access_order($pdo, $currentUser, $orderDetail))) {
        header('Location: seguimiento_pedidos.php');
        exit;
    }

    $stmtIt = $pdo->prepare("SELECT * FROM order_items WHERE order_id = :oid ORDER BY id ASC");
    $stmtIt->execute([':oid' => $detalleId]);
    $orderItems = $stmtIt->fetchAll();
    $stmtIt->closeCursor();
}

$sql = "SELECT * FROM orders WHERE 1=1";
$params = [];

if ($estadoFilter !== '') {
    $estadosArr = array_filter(array_map('trim', explode(',', $estadoFilter)));
    if (count($estadosArr) > 0) {
        $placeholders = [];
        foreach ($estadosArr as $i => $stVal) {
            $key = ':st' . $i;
            $placeholders[] = $key;
            $params[$key] = $stVal;
        }
        $sql .= " AND status IN (" . implode(',', $placeholders) . ")";
    }
}

if ($q !== '') {
    $sql .= " AND (LOWER(COALESCE(client_name, '')) LIKE LOWER(:q) OR LOWER(COALESCE(address, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(order_code, '')) LIKE LOWER(:q3))";
    $params[':q'] = "%$q%";
    $params[':q2'] = "%$q%";
    $params[':q3'] = "%$q%";
}

$sql .= " ORDER BY id ASC";
$stmtOrd = $pdo->prepare($sql);
$stmtOrd->execute($params);
$ordersList = $stmtOrd->fetchAll();

$pageTitle = ($detalleId > 0) ? 'Pedidos - Detalle - D3IEM' : 'Pedidos - D3IEM';
$activePage = 'pedidos';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <?php if ($detalleId > 0): ?>
                <!-- VISTA PEDIDOS - DETALLE -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="page-heading mb-0">Pedidos - Detalle</h1>
                    <a href="<?php echo $isAdminOrders ? 'pedidos.php' : 'seguimiento_pedidos.php'; ?>" class="btn btn-sm btn-outline-secondary rounded-3 px-3">← Volver a Pedidos</a>
                </div>

                <section class="harmony-invoice-card pwa-surface">
                    <div class="row g-4 invoice-meta-row mb-5">
                        <div class="col-12 col-md-4">
                            <div class="invoice-meta-label">De :</div>
                            <div class="invoice-meta-title">D3IEM</div>
                            <div class="invoice-meta-sub">Soluciones</div>
                        </div>

                        <?php
                        $orderRazonSocial = trim((string)($orderDetail['razon_social'] ?? ''));
                        if ($orderRazonSocial === '' || is_placeholder_company_value($orderRazonSocial)) {
                            $orderRazonSocial = trim((string)($orderDetail['company'] ?? ''));
                        }
                        if (is_placeholder_company_value($orderRazonSocial)) {
                            $orderRazonSocial = '';
                        }
                        $orderCuitCuil = trim((string)($orderDetail['cuit_cuil'] ?? ''));
                        if (is_placeholder_company_value($orderCuitCuil)) {
                            $orderCuitCuil = '';
                        }
                        $detClientName = trim((string)($orderDetail['client_name'] ?? ''));
                        if (($orderRazonSocial === '' || $orderCuitCuil === '') && $detClientName !== '') {
                            $stmtFindCo = $pdo->prepare("SELECT razon_social, cuit_cuil, company FROM clients WHERE LOWER(name) = LOWER(:cn) ORDER BY id ASC LIMIT 1");
                            $stmtFindCo->execute([':cn' => $detClientName]);
                            $foundRow = $stmtFindCo->fetch();
                            $stmtFindCo->closeCursor();
                            if ($foundRow) {
                                if ($orderRazonSocial === '') {
                                    $candRs = trim((string)(($foundRow['razon_social'] ?? '') ?: ($foundRow['company'] ?? '')));
                                    if (!is_placeholder_company_value($candRs)) {
                                        $orderRazonSocial = $candRs;
                                    }
                                }
                                if ($orderCuitCuil === '') {
                                    $candCc = trim((string)($foundRow['cuit_cuil'] ?? ''));
                                    if (!is_placeholder_company_value($candCc)) {
                                        $orderCuitCuil = $candCc;
                                    }
                                }
                            }
                        }
                        ?>
                        <div class="col-12 col-md-4">
                            <div class="invoice-meta-label">Para :</div>
                            <div class="invoice-meta-title"><?php echo e($orderDetail['client_name'] ?? 'Austin Miller'); ?></div>
                            <div class="invoice-meta-sub"><?php echo e($orderDetail['address'] ?? 'Brookview'); ?></div>
                            <div class="invoice-meta-sub"><?php echo e($orderRazonSocial !== '' ? $orderRazonSocial : 'Razon Social'); ?></div>
                            <?php if ($orderCuitCuil !== ''): ?>
                            <div class="invoice-meta-sub">CUIT/CUIL: <?php echo e($orderCuitCuil); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12 col-md-4 text-md-start">
                            <div class="invoice-date-line mb-2">Fecha : <?php echo e($orderDetail['order_date'] ?? '12 Nov 2026'); ?></div>
                            <div class="invoice-date-line">Expira : 25 Dec 2026</div>
                        </div>
                    </div>

                    <div class="harmony-responsive-table-wrap mb-4">
                        <table class="table invoice-items-table harmony-rtable align-middle mb-0">
                            <thead>
                                <tr>
                                    <th class="text-md-center" style="width: 120px;">SKU</th>
                                    <th class="text-md-center">Productos</th>
                                    <th class="text-md-center">Cantidad</th>
                                    <th class="text-md-center">Unidad</th>
                                    <th class="text-md-center">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $grandTotal = 0;
                                foreach ($orderItems as $item):
                                    $grandTotal += (float)$item['total_price'];
                                ?>
                                <tr>
                                    <td data-label="SKU" class="text-md-center"><?php echo e($item['sku']); ?></td>
                                    <td data-label="Producto" class="text-md-center"><?php echo e($item['product_name']); ?></td>
                                    <td data-label="Cantidad" class="text-md-center"><?php echo (int)$item['quantity']; ?></td>
                                    <td data-label="Unidad" class="text-md-center">$<?php echo number_format((float)$item['unit_price'], 0, ',', '.'); ?></td>
                                    <td data-label="Total" class="text-md-center">$<?php echo number_format((float)$item['total_price'], 0, ',', '.'); ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end pe-md-5 mb-5">
                        <div class="invoice-grand-total">
                            <span>Total</span>
                            <span class="mx-3">=</span>
                            <span>$<?php echo number_format($grandTotal > 0 ? $grandTotal : (float)($orderDetail['amount'] ?? 0), 0, '', ''); ?></span>
                        </div>
                    </div>

                    <div class="d-flex justify-content-end align-items-center gap-3 pe-md-3">
                        <button type="button" class="btn-invoice-print" onclick="window.print()" title="Imprimir detalle">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="#202224"><path d="M19 8H5c-1.66 0-3 1.34-3 3v6h4v4h12v-4h4v-6c0-1.66-1.34-3-3-3zm-3 11H8v-5h8v5zm3-7c-.55 0-1-.45-1-1s.45-1 1-1 1 .45 1 1-.45 1-1 1zm-1-9H6v4h12V3z"/></svg>
                        </button>

                        <button type="button" class="btn-invoice-send" onclick="alert('Detalle del pedido enviado correctamente.')">
                            <span>Enviar</span>
                            <span class="send-icon-box">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
                            </span>
                        </button>
                    </div>
                </section>

            <?php else: ?>
                <!-- VISTA LISTADO DE PEDIDOS REALES -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 pb-2 border-bottom">
                    <h1 class="page-heading mb-0">Pedidos</h1>
                    <button type="button" class="btn-harmony-red" data-bs-toggle="modal" data-bs-target="#newOrderModal">+ Nuevo Pedido</button>
                </div>

                <!-- Barra de Filtros con Popovers Interactivos -->
                <div class="orders-filter-bar-wrap position-relative mb-4">
                    <div class="orders-filter-bar pwa-surface d-inline-flex flex-wrap align-items-stretch">
                        <div class="filter-cell filter-icon-cell">
                            <svg width="18" height="20" viewBox="0 0 20 22" fill="none" stroke="#202224" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M19 3H1L8.2 11.46V17.3L11.8 19.1V11.46L19 3Z"/>
                            </svg>
                        </div>

                        <div class="filter-cell filter-label-cell">
                            Filtrar
                        </div>

                        <button type="button" class="filter-cell filter-trigger-btn" id="btnFilterDate" onclick="toggleOrderPopover('datePopover')">
                            <span id="selectedDateLabel" class="<?php echo $hasActiveFilter ? 'text-danger' : ''; ?>"><?php echo e($fechaFilter); ?></span>
                            <svg width="12" height="8" viewBox="0 0 12 8" fill="none" class="ms-3"><path d="M1 1.5L6 6.5L11 1.5" stroke="#202224" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>

                        <button type="button" class="filter-cell filter-trigger-btn" id="btnFilterStatus" onclick="toggleOrderPopover('statusPopover')">
                            <span id="selectedStatusLabel" class="<?php echo ($estadoFilter !== '') ? 'text-danger' : ''; ?>">Estado</span>
                            <svg width="12" height="8" viewBox="0 0 12 8" fill="none" class="ms-3"><path d="M1 1.5L6 6.5L11 1.5" stroke="<?php echo ($estadoFilter !== '') ? '#EA5455' : '#202224'; ?>" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>

                        <a href="pedidos.php" class="filter-cell filter-reset-btn" id="btnClearOrderFilters">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#B7131E" stroke-width="2" class="me-2"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/></svg>
                            <span>Borrar Filtro</span>
                        </a>
                    </div>

                    <!-- POPOVER 1: CALENDARIO FECHA -->
                    <div id="datePopover" class="harmony-popover date-popover pwa-surface d-none">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                            <span class="fw-bold text-dark">February 2026</span>
                            <div class="d-flex gap-1">
                                <button type="button" class="cal-nav-btn"><img src="icons/Left.svg" alt="Anterior" width="7" height="11"></button>
                                <button type="button" class="cal-nav-btn"><img src="icons/Right arrow.svg" alt="Siguiente" width="7" height="11"></button>
                            </div>
                        </div>

                        <div class="cal-grid cal-weekdays mb-2">
                            <span>D</span><span>L</span><span>M</span><span>M</span><span>J</span><span>V</span><span>S</span>
                        </div>

                        <div class="cal-grid cal-days mb-3">
                            <button type="button" class="cal-day muted">27</button>
                            <button type="button" class="cal-day muted">28</button>
                            <button type="button" class="cal-day muted">29</button>
                            <button type="button" class="cal-day muted">30</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">1</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">2</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">3</button>

                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">4</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">5</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">6</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">7</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">8</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">9</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">10</button>

                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">11</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">12</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">13</button>
                            <button type="button" class="cal-day selected" onclick="toggleCalDay(this)">14</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">15</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">16</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">17</button>

                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">18</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">19</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">20</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">21</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">22</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">23</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">24</button>

                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">25</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">26</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">27</button>
                            <button type="button" class="cal-day" onclick="toggleCalDay(this)">28</button>
                            <button type="button" class="cal-day muted">29</button>
                            <button type="button" class="cal-day muted">30</button>
                            <button type="button" class="cal-day muted">31</button>
                        </div>

                        <div class="popover-helper-note pt-2 border-top mb-3">*Puedes seleccionar varias fechas</div>

                        <div class="text-center">
                            <button type="button" class="btn-popover-apply" onclick="applyDatePopover()">Aplicar</button>
                        </div>
                    </div>

                    <!-- POPOVER 2: SELECCIONAR ESTADO -->
                    <div id="statusPopover" class="harmony-popover status-popover pwa-surface d-none">
                        <h3 class="popover-heading mb-3">Seleccionar Estado</h3>

                        <div class="status-pills-grid mb-3">
                            <?php
                            $allStatuses = ['Completo', 'Procesado', 'Cancelado', 'En Espera', 'En Transito'];
                            $activeStats = array_filter(array_map('trim', explode(',', $estadoFilter)));
                            foreach ($allStatuses as $stOpt):
                                $isStSel = in_array($stOpt, $activeStats, true);
                            ?>
                            <button type="button" class="status-filter-pill <?php echo $isStSel ? 'selected' : ''; ?>" data-status="<?php echo e($stOpt); ?>" onclick="this.classList.toggle('selected')">
                                <?php echo e($stOpt); ?>
                            </button>
                            <?php endforeach; ?>
                        </div>

                        <div class="popover-helper-note pt-2 border-top mb-3">*Puedes seleccionar varios</div>

                        <div class="text-center">
                            <button type="button" class="btn-popover-apply" onclick="applyStatusPopover()">Aplicar</button>
                        </div>
                    </div>
                </div>

                <!-- Tabla de Pedidos Reales -->
                <section class="harmony-table-card pwa-surface">
                    <?php if (count($ordersList) === 0): ?>
                        <div class="text-center py-5 px-3">
                            <p class="text-secondary mb-3">No hay pedidos registrados actualmente.</p>
                            <button type="button" class="btn-harmony-red px-4 py-2" data-bs-toggle="modal" data-bs-target="#newOrderModal">+ Registrar Primer Pedido</button>
                        </div>
                    <?php else: ?>
                        <div class="harmony-responsive-table-wrap">
                            <table class="table harmony-list-table harmony-rtable align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-md-4">ID</th>
                                        <th>Cliente</th>
                                        <th>Dirección</th>
                                        <th>Fecha</th>
                                        <th>Cantidad</th>
                                        <th class="text-md-center">Estado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($ordersList as $ord):
                                        $st = $ord['status'];
                                        $stClass = 'ord-badge-completo';
                                        $stDisplay = $st;
                                        if (stripos($st, 'Proces') !== false || stripos($st, 'Proses') !== false) {
                                            $stClass = 'ord-badge-procesado';
                                            $stDisplay = 'Prosesado';
                                        } elseif (stripos($st, 'Cancel') !== false) {
                                            $stClass = 'ord-badge-cancelado';
                                        } elseif (stripos($st, 'Pendiente') !== false || stripos($st, 'Espera') !== false) {
                                            $stClass = 'ord-badge-procesado';
                                        }
                                    ?>
                                    <tr onclick="window.location.href='pedidos.php?detalle=<?php echo (int)$ord['id']; ?>'" style="cursor:pointer;">
                                        <td data-label="ID" class="ps-md-4 py-3 text-dark"><?php echo e($ord['order_code']); ?></td>
                                        <td data-label="Cliente" class="text-dark fw-semibold"><?php echo e($ord['client_name']); ?></td>
                                        <td data-label="Dirección" class="text-dark"><?php echo e($ord['address']); ?></td>
                                        <td data-label="Fecha" class="text-dark"><?php echo e($ord['order_date']); ?></td>
                                        <td data-label="Cantidad" class="text-dark"><?php echo e($ord['quantity_label']); ?></td>
                                        <td data-label="Estado" class="text-md-center">
                                            <span class="ord-status-badge <?php echo $stClass; ?>"><?php echo e($stDisplay); ?></span>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </section>

                <div class="d-flex justify-content-between align-items-center mt-3">
                    <a href="pedidos.php" class="btn-harmony-page">
                        <span class="me-2">‹</span> Anterior
                    </a>
                    <a href="pedidos.php" class="btn-harmony-page">
                        Siguiente <span class="ms-2">›</span>
                    </a>
                </div>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- Modal Nuevo Pedido Real -->
<div class="modal fade" id="newOrderModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 p-3 pwa-surface">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Registrar Pedido / Venta</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="POST" action="pedidos.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="post_action" value="create_order">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Cliente</label>
                        <input type="text" name="client_name" class="form-control rounded-3" placeholder="Ej: Emanuel Cordova" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Dirección</label>
                        <input type="text" name="address" class="form-control rounded-3" placeholder="Ej: 6096 Marjolaine Landing" required>
                    </div>
                    <div class="row g-3 mb-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Cantidad / Detalle</label>
                            <input type="text" name="quantity_label" class="form-control rounded-3" placeholder="Ej: 10 Bolsas de Cemento" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Monto de Venta ($)</label>
                            <input type="number" step="0.01" name="amount" class="form-control rounded-3" placeholder="1200000" required>
                        </div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Fecha</label>
                            <input type="text" name="order_date" class="form-control rounded-3" value="14 Feb 2026">
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold">Estado</label>
                            <select name="status" class="form-select rounded-3">
                                <option value="Completo">Completo (Suma a Ventas)</option>
                                <option value="Procesado">Procesado (Suma a Pendientes)</option>
                                <option value="Pendiente">Pendiente (Suma a Pendientes)</option>
                                <option value="Cancelado">Cancelado</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-harmony-red px-4">Guardar Pedido</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
