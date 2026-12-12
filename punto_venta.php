<?php
/**
 * Punto de Venta - D3IEM Soluciones PWA
 * Portado desde el módulo Punto de Venta de Fullness y adaptado a la identidad D3IEM.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_admin();
$pdo = get_db();

$posVouchers = [
    'D3-10'   => ['code' => 'D3-10',   'title' => '10% Descuento D3IEM',    'pct' => 10.0, 'fixed' => 0.0],
    'D3-15'   => ['code' => 'D3-15',   'title' => '15% Descuento D3IEM',    'pct' => 15.0, 'fixed' => 0.0],
    'D3-20'   => ['code' => 'D3-20',   'title' => '20% Descuento D3IEM',    'pct' => 20.0, 'fixed' => 0.0],
    'D3-5000' => ['code' => 'D3-5000', 'title' => '$5.000 Descuento Fijo',  'pct' => 0.0,  'fixed' => 5000.0],
];

$error = '';
$q = sanitize_text($_GET['q'] ?? '');
$clientParam = sanitize_int($_GET['cliente'] ?? 0, 0);
$consumidorFinal = !empty($_GET['cf']);
$okFlag = !empty($_GET['ok']);
$createdOrderId = sanitize_int($_GET['order_id'] ?? 0, 0);

// Procesar registro de venta en Punto de Venta
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $error = 'Token de seguridad inválido. Por favor, recarga la página.';
    } else {
        $postClientId = sanitize_int($_POST['cliente_id'] ?? 0, 0);
        $isCfPost     = !empty($_POST['consumidor_final']);
        $concepto     = sanitize_text($_POST['concepto'] ?? '');
        $metodoPago   = sanitize_text($_POST['metodo_pago'] ?? 'Efectivo');
        $monto        = sanitize_float($_POST['monto'] ?? 0, 0.0);
        $voucherRaw   = strtoupper(trim(sanitize_text($_POST['voucher'] ?? '')));
        $comprobante  = sanitize_text($_POST['comprobante'] ?? '');
        $productId    = sanitize_int($_POST['product_id'] ?? 0, 0);

        if ($postClientId <= 0 && !$isCfPost) {
            $error = 'Primero selecciona un cliente o elige Venta a Consumidor Final.';
        } elseif ($monto <= 0) {
            $error = 'El monto de la compra debe ser mayor a 0.';
        } else {
            if ($concepto === '') {
                $concepto = 'Venta en Punto de Venta D3IEM';
            }
            if ($metodoPago === '') {
                $metodoPago = 'Efectivo';
            }

            // Calcular descuento desde voucher o expresión directa (ej. 15% o $5000)
            $discountAmount = 0.0;
            if ($voucherRaw !== '') {
                if (isset($posVouchers[$voucherRaw])) {
                    $meta = $posVouchers[$voucherRaw];
                    if ($meta['pct'] > 0) {
                        $discountAmount = round($monto * ($meta['pct'] / 100.0), 2);
                    } elseif ($meta['fixed'] > 0) {
                        $discountAmount = min($monto, $meta['fixed']);
                    }
                } elseif (preg_match('/^(\d+(?:[.,]\d+)?)\s*%$/', $voucherRaw, $mPct)) {
                    $pctVal = min(100.0, max(0.0, (float)str_replace(',', '.', $mPct[1])));
                    $discountAmount = round($monto * ($pctVal / 100.0), 2);
                } elseif (preg_match('/^\$?\s*(\d+(?:[.,]\d+)?)$/', $voucherRaw, $mFix)) {
                    $fixVal = max(0.0, (float)str_replace(',', '.', $mFix[1]));
                    $discountAmount = min($monto, $fixVal);
                }
            }
            $discountAmount = min($monto, max(0.0, $discountAmount));
            $netAmount = round(max(0.0, $monto - $discountAmount), 2);

            // Resolver datos del cliente si fue seleccionado
            $clientName   = 'Consumidor Final';
            $clientEmail  = '';
            $clientAvatar = 'assets/img/avatars/emanuel.webp';
            $clientAddr   = 'Mostrador D3IEM';
            $clientComp   = '';
            $resolvedCid  = 0;

            if ($postClientId > 0) {
                $stmtCl = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
                $stmtCl->execute([':id' => $postClientId]);
                $clRow = $stmtCl->fetch();
                $stmtCl->closeCursor();
                if ($clRow) {
                    $resolvedCid  = (int)$clRow['id'];
                    $clientName   = trim((string)($clRow['name'] ?? '')) ?: 'Cliente D3IEM';
                    $clientEmail  = trim((string)($clRow['email'] ?? ''));
                    $clientAvatar = !empty($clRow['avatar']) ? (string)$clRow['avatar'] : 'assets/img/avatars/emanuel.webp';
                    $clientAddr   = trim((string)($clRow['address'] ?? '')) ?: 'Mostrador D3IEM';
                    $clientComp   = trim((string)(($clRow['razon_social'] ?? '') ?: ($clRow['company'] ?? '')));
                }
            }

            // Resolver producto del catálogo si aplica (por product_id o nombre exacto)
            $matchedProduct = null;
            if ($productId > 0) {
                $stmtPr = $pdo->prepare("SELECT id, sku, name, stock FROM products WHERE id = :id LIMIT 1");
                $stmtPr->execute([':id' => $productId]);
                $matchedProduct = $stmtPr->fetch() ?: null;
                $stmtPr->closeCursor();
            }
            if (!$matchedProduct && $concepto !== '') {
                $stmtPr2 = $pdo->prepare("SELECT id, sku, name, stock FROM products WHERE LOWER(name) = LOWER(:nm) LIMIT 1");
                $stmtPr2->execute([':nm' => $concepto]);
                $matchedProduct = $stmtPr2->fetch() ?: null;
                $stmtPr2->closeCursor();
            }

            try {
                $pdo->beginTransaction();

                $nextNum = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn() + 1;
                $orderCode = str_pad((string)$nextNum, 5, '0', STR_PAD_LEFT);
                $orderDateLabel = date('d M Y - H:i');
                $dateIso = date('Y-m-d');
                $qtyLabel = 'POS · ' . mb_substr($concepto, 0, 60);

                $stmtOrd = $pdo->prepare("
                    INSERT INTO orders (
                        user_id, client_id, order_code, client_name, client_email,
                        client_avatar, address, company, order_date, date_iso,
                        quantity_label, amount, status
                    ) VALUES (
                        0, :cid, :code, :cname, :cemail,
                        :cavatar, :addr, :comp, :odate, :iso,
                        :qlabel, :amt, 'Completo'
                    )
                ");
                $stmtOrd->execute([
                    ':cid'     => $resolvedCid,
                    ':code'    => $orderCode,
                    ':cname'   => $clientName,
                    ':cemail'  => $clientEmail,
                    ':cavatar' => $clientAvatar,
                    ':addr'    => $clientAddr,
                    ':comp'    => $clientComp,
                    ':odate'   => $orderDateLabel,
                    ':iso'     => $dateIso,
                    ':qlabel'  => $qtyLabel,
                    ':amt'     => $netAmount,
                ]);
                $newOrderId = d3iem_last_insert_id($pdo, 'orders');

                $itemSku = $matchedProduct ? (string)$matchedProduct['sku'] : ('POS-' . $orderCode);
                $stmtItem = $pdo->prepare("
                    INSERT INTO order_items (order_id, sku, product_name, quantity, unit_price, total_price)
                    VALUES (:oid, :sku, :pname, 1, :uprice, :tprice)
                ");
                $stmtItem->execute([
                    ':oid'    => $newOrderId,
                    ':sku'    => $itemSku,
                    ':pname'  => $concepto,
                    ':uprice' => $netAmount,
                    ':tprice' => $netAmount,
                ]);

                $stmtPos = $pdo->prepare("
                    INSERT INTO pos_sales (
                        order_id, client_id, client_name, client_email,
                        product_id, concept, quantity, payment_method,
                        gross_amount, discount_amount, voucher_code, net_amount, receipt_number
                    ) VALUES (
                        :oid, :cid, :cname, :cemail,
                        :pid, :concept, 1, :pmethod,
                        :gross, :disc, :vcode, :net, :rec
                    )
                ");
                $stmtPos->execute([
                    ':oid'     => $newOrderId,
                    ':cid'     => $resolvedCid,
                    ':cname'   => $clientName,
                    ':cemail'  => $clientEmail,
                    ':pid'     => $matchedProduct ? (int)$matchedProduct['id'] : 0,
                    ':concept' => $concepto,
                    ':pmethod' => $metodoPago,
                    ':gross'   => $monto,
                    ':disc'    => $discountAmount,
                    ':vcode'   => $voucherRaw,
                    ':net'     => $netAmount,
                    ':rec'     => $comprobante,
                ]);

                if ($resolvedCid > 0) {
                    $stmtUpdCl = $pdo->prepare("UPDATE clients SET orders_count = COALESCE(orders_count, 0) + 1 WHERE id = :id");
                    $stmtUpdCl->execute([':id' => $resolvedCid]);
                }

                if ($matchedProduct && (int)$matchedProduct['stock'] > 0) {
                    $stmtUpdSt = $pdo->prepare("UPDATE products SET stock = stock - 1 WHERE id = :id AND stock > 0");
                    $stmtUpdSt->execute([':id' => (int)$matchedProduct['id']]);
                }

                $pdo->commit();
                header('Location: punto_venta.php?ok=1&order_id=' . $newOrderId);
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $error = 'No se pudo registrar la venta en este momento. Intenta nuevamente.';
            }
        }
    }
}

// Búsqueda de clientes
$selectedClient = null;
$searchResults  = [];

if ($clientParam > 0) {
    $stmtOne = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
    $stmtOne->execute([':id' => $clientParam]);
    $selectedClient = $stmtOne->fetch() ?: null;
    $stmtOne->closeCursor();
} elseif ($q !== '') {
    if (ctype_digit($q)) {
        $stmtById = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
        $stmtById->execute([':id' => (int)$q]);
        $byId = $stmtById->fetch();
        $stmtById->closeCursor();
        if ($byId) {
            $searchResults[] = $byId;
        }
    }

    $like = '%' . $q . '%';
    $stmtSearch = $pdo->prepare("
        SELECT * FROM clients
        WHERE LOWER(COALESCE(name, '')) LIKE LOWER(:q1)
           OR LOWER(COALESCE(first_name, '')) LIKE LOWER(:q2)
           OR LOWER(COALESCE(last_name, '')) LIKE LOWER(:q3)
           OR LOWER(COALESCE(email, '')) LIKE LOWER(:q4)
           OR LOWER(COALESCE(phone, '')) LIKE LOWER(:q5)
           OR LOWER(COALESCE(cuit_cuil, '')) LIKE LOWER(:q6)
           OR LOWER(COALESCE(razon_social, '')) LIKE LOWER(:q7)
        ORDER BY id DESC
        LIMIT 20
    ");
    $stmtSearch->execute([
        ':q1' => $like, ':q2' => $like, ':q3' => $like,
        ':q4' => $like, ':q5' => $like, ':q6' => $like, ':q7' => $like,
    ]);
    $foundRows = $stmtSearch->fetchAll();
    $stmtSearch->closeCursor();

    $seenIds = [];
    foreach ($searchResults as $sr) {
        $seenIds[(int)$sr['id']] = true;
    }
    foreach ($foundRows as $fr) {
        if (!isset($seenIds[(int)$fr['id']])) {
            $searchResults[] = $fr;
            $seenIds[(int)$fr['id']] = true;
        }
    }

    if (count($searchResults) === 1) {
        $selectedClient = $searchResults[0];
    }
}

// Productos del catálogo para el datalist y autocompletado de precio
$catalogProducts = [];
try {
    $stmtProds = $pdo->query("SELECT id, sku, name, price, stock FROM products ORDER BY name ASC");
    $catalogProducts = $stmtProds ? $stmtProds->fetchAll() : [];
} catch (Throwable $e) {}

// Últimas 10 ventas del Punto de Venta
$recentSales = [];
try {
    $stmtRecent = $pdo->query("SELECT * FROM pos_sales ORDER BY id DESC LIMIT 10");
    $recentSales = $stmtRecent ? $stmtRecent->fetchAll() : [];
} catch (Throwable $e) {}

$canSubmitPos = ($selectedClient !== null || $consumidorFinal);

$pageTitle = 'Punto de venta - D3IEM';
$activePage = 'punto_venta';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
                <h1 class="page-heading mb-0">Punto de venta</h1>
                <?php if (!$selectedClient && !$consumidorFinal): ?>
                    <a href="punto_venta.php?cf=1" class="d3-pos-client__change">
                        Venta a Consumidor Final
                    </a>
                <?php endif; ?>
            </div>

            <?php if ($okFlag): ?>
                <div class="alert alert-success border-0 rounded-4 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4 px-4 py-3" role="alert">
                    <div>
                        <strong>Venta registrada correctamente.</strong> El pedido quedó asentado en el sistema D3IEM.
                    </div>
                    <?php if ($createdOrderId > 0): ?>
                        <a href="pedidos.php?detalle=<?php echo (int)$createdOrderId; ?>" class="btn btn-sm btn-dark rounded-3 fw-semibold">
                            Ver Comprobante / Detalle
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger border-0 rounded-4 shadow-sm mb-4 px-4 py-3" role="alert">
                    <?php echo e($error); ?>
                </div>
            <?php endif; ?>

            <section class="d3-pos-card mb-4">
                <!-- Barra superior de búsqueda (estilo Fullness) -->
                <form action="punto_venta.php" method="get" class="d3-pos-searchbar">
                    <label for="pos-search-q" class="d3-pos-searchbar__label">Buscar Cliente por DNI, Email o Nombre.</label>
                    <div class="d3-pos-searchbar__input-wrap">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#9B9B9B" stroke-width="2" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input
                            type="search"
                            id="pos-search-q"
                            name="q"
                            value="<?php echo e($q); ?>"
                            placeholder="Buscar Cliente ej. nombre, DNI/CUIT, email, ID"
                            autocomplete="off"
                        >
                    </div>
                    <button type="submit" class="d3-pos-btn-dark">Buscar</button>
                </form>

                <!-- Resultados múltiples de búsqueda -->
                <?php if (!$selectedClient && count($searchResults) > 0): ?>
                    <div class="d3-pos-results">
                        <p class="mb-2 small fw-bold text-dark">
                            Selecciona el cliente para cargar la venta (<?php echo count($searchResults); ?> coincidencias):
                        </p>
                        <div class="d-flex flex-column gap-2">
                            <?php foreach ($searchResults as $res):
                                $resName = trim((string)($res['name'] ?? 'Cliente'));
                                $resInit = mb_strtoupper(mb_substr($resName, 0, 2, 'UTF-8'), 'UTF-8');
                                $resAvatar = !empty($res['avatar']) ? (string)$res['avatar'] : '';
                            ?>
                            <div class="d3-pos-result-row">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="d3-pos-thumb" style="width:42px;height:42px;border-radius:8px;font-size:0.85rem;">
                                        <?php if ($resAvatar !== ''): ?>
                                            <img src="<?php echo e($resAvatar); ?>" alt="<?php echo e($resName); ?>" onerror="this.remove();">
                                        <?php else: ?>
                                            <span><?php echo e($resInit); ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div>
                                        <div class="fw-bold text-dark" style="font-size:0.92rem;"><?php echo e($resName); ?></div>
                                        <div class="text-secondary" style="font-size:0.78rem;">
                                            CUIT/DNI: <?php echo e(!empty($res['cuit_cuil']) ? $res['cuit_cuil'] : '—'); ?>
                                            · <?php echo e(!empty($res['email']) ? $res['email'] : 'Sin email'); ?>
                                            · <?php echo e(!empty($res['phone']) ? $res['phone'] : 'Sin teléfono'); ?>
                                        </div>
                                    </div>
                                </div>
                                <a href="punto_venta.php?cliente=<?php echo (int)$res['id']; ?>&q=<?php echo urlencode($q); ?>" class="d3-pos-btn-dark" style="min-width:110px;height:36px;">
                                    Seleccionar
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php elseif (!$selectedClient && $q !== ''): ?>
                    <div class="d3-pos-results text-secondary small">
                        No se encontraron clientes para "<strong><?php echo e($q); ?></strong>".
                        Intenta con otro nombre, CUIT/DNI o
                        <a href="clientes.php?action=create" class="fw-bold" style="color:#B7131E;">agrega un cliente nuevo</a>
                        o <a href="punto_venta.php?cf=1" class="fw-bold" style="color:#565656;">vende a Consumidor Final</a>.
                    </div>
                <?php endif; ?>

                <!-- Franja de Cliente Seleccionado -->
                <?php if ($selectedClient):
                    $cName = trim((string)($selectedClient['name'] ?? 'Cliente'));
                    $cInit = mb_strtoupper(mb_substr($cName, 0, 2, 'UTF-8'), 'UTF-8');
                    $cAvatar = !empty($selectedClient['avatar']) ? (string)$selectedClient['avatar'] : '';
                    $cOrders = (int)($selectedClient['orders_count'] ?? 0);
                ?>
                    <div class="d3-pos-client">
                        <div class="d3-pos-client__grid">
                            <div class="d3-pos-thumb">
                                <?php if ($cAvatar !== ''): ?>
                                    <img src="<?php echo e($cAvatar); ?>" alt="<?php echo e($cName); ?>" onerror="this.remove();">
                                <?php else: ?>
                                    <span><?php echo e($cInit); ?></span>
                                <?php endif; ?>
                            </div>
                            <strong style="font-size:0.96rem;color:#202224;"><?php echo e($cName); ?></strong>
                            <span style="font-size:0.86rem;color:#565656;"><?php echo e(!empty($selectedClient['email']) ? $selectedClient['email'] : 'Sin correo'); ?></span>
                            <span style="font-size:0.86rem;color:#565656;"><?php echo e(!empty($selectedClient['phone']) ? $selectedClient['phone'] : 'Sin teléfono'); ?></span>
                            <span class="d3-pos-badge">
                                <?php echo !empty($selectedClient['cuit_cuil']) ? e($selectedClient['cuit_cuil']) . ' · ' : ''; ?><?php echo $cOrders; ?> pedido(s)
                            </span>
                        </div>
                        <a href="punto_venta.php" class="d3-pos-client__change">Cambiar Cliente</a>
                    </div>
                <?php elseif ($consumidorFinal): ?>
                    <div class="d3-pos-client">
                        <div class="d3-pos-client__grid">
                            <div class="d3-pos-thumb">CF</div>
                            <strong style="font-size:0.96rem;color:#202224;">Consumidor Final</strong>
                            <span style="font-size:0.86rem;color:#565656;">Venta directa en mostrador</span>
                            <span class="d3-pos-badge">Mostrador D3IEM</span>
                        </div>
                        <a href="punto_venta.php" class="d3-pos-client__change">Cambiar Cliente</a>
                    </div>
                <?php else: ?>
                    <div class="d3-pos-client">
                        <div class="d3-pos-client__grid">
                            <div class="d3-pos-thumb">?</div>
                            <span style="font-size:0.9rem;color:#565656;">
                                Busca un cliente arriba por DNI/CUIT, Email o Nombre para asociar la venta, o usa
                                <a href="punto_venta.php?cf=1" class="fw-bold text-decoration-underline" style="color:#B7131E;">Consumidor Final</a>.
                            </span>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Formulario POS (idéntico al flujo Fullness) -->
                <form action="punto_venta.php<?php echo $selectedClient ? '?cliente=' . (int)$selectedClient['id'] : ($consumidorFinal ? '?cf=1' : ''); ?>" method="post" class="d3-pos-form" novalidate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="cliente_id" value="<?php echo (int)($selectedClient['id'] ?? 0); ?>">
                    <input type="hidden" name="consumidor_final" value="<?php echo $consumidorFinal ? '1' : '0'; ?>">
                    <input type="hidden" name="product_id" id="pos-product-id" value="0">

                    <div class="d3-pos-row-2">
                        <div class="d3-pos-field">
                            <label for="pos-concepto">Producto / Concepto</label>
                            <input
                                type="text"
                                id="pos-concepto"
                                name="concepto"
                                list="pos-productos-list"
                                class="d3-pos-input"
                                placeholder="Ej. Producto o servicio D3IEM"
                                value="<?php echo e($_POST['concepto'] ?? ''); ?>"
                            >
                            <datalist id="pos-productos-list">
                                <?php foreach ($catalogProducts as $cp): ?>
                                    <option value="<?php echo e($cp['name']); ?>" data-id="<?php echo (int)$cp['id']; ?>" data-price="<?php echo e((string)$cp['price']); ?>">
                                        <?php echo e($cp['sku'] . ' — $' . number_format((float)$cp['price'], 2, '.', ',')); ?>
                                    </option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>

                        <div class="d3-pos-field">
                            <label for="pos-metodo-pago">Método de Pago</label>
                            <input
                                type="text"
                                id="pos-metodo-pago"
                                name="metodo_pago"
                                list="pos-metodos-list"
                                class="d3-pos-input"
                                placeholder="Transferencia, Mercado Pago, Tarjeta, Efectivo, Etc"
                                value="<?php echo e($_POST['metodo_pago'] ?? ''); ?>"
                            >
                            <datalist id="pos-metodos-list">
                                <option value="Efectivo"></option>
                                <option value="Transferencia"></option>
                                <option value="Mercado Pago"></option>
                                <option value="Tarjeta de Débito / Crédito"></option>
                                <option value="Mixto"></option>
                            </datalist>
                        </div>
                    </div>

                    <div class="d3-pos-row-3">
                        <div class="d3-pos-field">
                            <label for="pos-monto">Monto $</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                id="pos-monto"
                                name="monto"
                                class="d3-pos-input"
                                placeholder="00.00"
                                value="<?php echo e($_POST['monto'] ?? ''); ?>"
                                required
                            >
                        </div>

                        <div class="d3-pos-field">
                            <label for="pos-voucher">Aplicar Voucher / Descuento</label>
                            <input
                                type="text"
                                id="pos-voucher"
                                name="voucher"
                                list="pos-vouchers-list"
                                class="d3-pos-input"
                                placeholder="Ej. D3-10, 15% o $5000"
                                value="<?php echo e($_POST['voucher'] ?? ''); ?>"
                            >
                            <datalist id="pos-vouchers-list">
                                <?php foreach ($posVouchers as $vm): ?>
                                    <option value="<?php echo e($vm['code']); ?>"><?php echo e($vm['title']); ?></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>

                        <div class="d3-pos-field">
                            <label for="pos-comprobante">N° de Comprobante</label>
                            <input
                                type="text"
                                id="pos-comprobante"
                                name="comprobante"
                                class="d3-pos-input"
                                placeholder="N° de Ticket o N° de Operación"
                                value="<?php echo e($_POST['comprobante'] ?? ''); ?>"
                            >
                        </div>
                    </div>

                    <div class="d3-pos-summary" aria-live="polite">
                        <h2 class="d3-pos-summary__title">Resumen Pedido</h2>
                        <div class="d3-pos-summary__row">
                            <span>Monto colocado de la compra:</span>
                            <strong id="pos-sum-monto">$ 0.00</strong>
                        </div>
                        <div class="d3-pos-summary__row">
                            <span>Descuento realizado:</span>
                            <strong id="pos-sum-desc">$ 0.00</strong>
                        </div>
                        <div class="d3-pos-summary__row d3-pos-summary__row--total">
                            <span>TOTAL A COBRAR AL CLIENTE:</span>
                            <strong id="pos-sum-total">$ 0.00</strong>
                        </div>
                        <div class="d3-pos-summary__row">
                            <span>Método de pago:</span>
                            <strong id="pos-sum-method">Efectivo</strong>
                        </div>

                        <div class="mt-2">
                            <button
                                type="submit"
                                class="d3-pos-submit"
                                <?php echo $canSubmitPos ? '' : 'disabled title="Primero selecciona un cliente o Consumidor Final"'; ?>
                            >Confirmar</button>
                        </div>
                    </div>
                </form>
            </section>

            <!-- Últimas Ventas registradas desde Punto de Venta -->
            <section class="harmony-panel pwa-surface">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="panel-title mb-0">Últimas Ventas - Punto de Venta</h2>
                    <a href="pedidos.php" class="small fw-bold text-decoration-none" style="color:#B7131E;">Ver todos los pedidos →</a>
                </div>

                <?php if (count($recentSales) === 0): ?>
                    <div class="text-center py-4 text-secondary small">
                        Aún no hay ventas registradas desde el Punto de Venta.
                    </div>
                <?php else: ?>
                    <div class="harmony-responsive-table-wrap">
                        <table class="table harmony-dashboard-table harmony-rtable align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Cliente</th>
                                    <th>Producto / Concepto</th>
                                    <th>Método</th>
                                    <th>Comprobante</th>
                                    <th>Total</th>
                                    <th class="text-center">Detalle</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recentSales as $sale): ?>
                                <tr>
                                    <td data-label="Fecha" class="text-secondary small"><?php echo e((string)($sale['created_at'] ?? '')); ?></td>
                                    <td data-label="Cliente" class="fw-semibold text-dark"><?php echo e((string)($sale['client_name'] ?? 'Consumidor Final')); ?></td>
                                    <td data-label="Concepto" class="text-secondary"><?php echo e((string)($sale['concept'] ?? '')); ?></td>
                                    <td data-label="Método" class="text-secondary"><?php echo e((string)($sale['payment_method'] ?? 'Efectivo')); ?></td>
                                    <td data-label="Comprobante" class="text-secondary"><?php echo e(!empty($sale['receipt_number']) ? (string)$sale['receipt_number'] : '—'); ?></td>
                                    <td data-label="Total" class="fw-bold" style="color:#B7131E;">$<?php echo number_format((float)($sale['net_amount'] ?? 0), 2, '.', ','); ?></td>
                                    <td data-label="Detalle" class="text-md-center">
                                        <?php if (!empty($sale['order_id'])): ?>
                                            <a href="pedidos.php?detalle=<?php echo (int)$sale['order_id']; ?>" class="btn btn-sm btn-outline-secondary rounded-3 px-2 py-1" style="font-size:12px;">Ver</a>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</div>

<script>
(function () {
    var vouchers = <?php echo json_encode($posVouchers, JSON_UNESCAPED_UNICODE); ?>;
    var productsMap = {};
    <?php foreach ($catalogProducts as $cp): ?>
    productsMap[<?php echo json_encode((string)$cp['name'], JSON_UNESCAPED_UNICODE); ?>] = {
        id: <?php echo (int)$cp['id']; ?>,
        price: <?php echo (float)$cp['price']; ?>
    };
    <?php endforeach; ?>

    var conceptoInput = document.getElementById('pos-concepto');
    var productIdInput = document.getElementById('pos-product-id');
    var methodInput = document.getElementById('pos-metodo-pago');
    var montoInput = document.getElementById('pos-monto');
    var voucherInput = document.getElementById('pos-voucher');

    var sumMonto = document.getElementById('pos-sum-monto');
    var sumDesc = document.getElementById('pos-sum-desc');
    var sumTotal = document.getElementById('pos-sum-total');
    var sumMethod = document.getElementById('pos-sum-method');

    function fmtMoney(n) {
        return '$ ' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function onConceptChange() {
        if (!conceptoInput) return;
        var val = (conceptoInput.value || '').trim();
        if (val && Object.prototype.hasOwnProperty.call(productsMap, val)) {
            var prod = productsMap[val];
            if (productIdInput) productIdInput.value = String(prod.id);
            if (montoInput && (!montoInput.value || parseFloat(montoInput.value) <= 0) && prod.price > 0) {
                montoInput.value = Number(prod.price).toFixed(2);
            }
        } else if (productIdInput) {
            productIdInput.value = '0';
        }
        recalc();
    }

    function recalc() {
        var monto = Math.max(0, parseFloat(montoInput ? montoInput.value : '0') || 0);
        var code = voucherInput ? voucherInput.value.trim().toUpperCase() : '';
        var desc = 0;

        if (code) {
            if (Object.prototype.hasOwnProperty.call(vouchers, code)) {
                var meta = vouchers[code];
                if (meta.pct > 0) {
                    desc = monto * (meta.pct / 100);
                } else if (meta.fixed > 0) {
                    desc = Math.min(monto, meta.fixed);
                }
            } else {
                var mPct = code.match(/^(\d+(?:[.,]\d+)?)\s*%$/);
                var mFix = code.match(/^\$?\s*(\d+(?:[.,]\d+)?)$/);
                if (mPct) {
                    var pct = Math.min(100, Math.max(0, parseFloat(mPct[1].replace(',', '.')) || 0));
                    desc = monto * (pct / 100);
                } else if (mFix) {
                    var fix = Math.max(0, parseFloat(mFix[1].replace(',', '.')) || 0);
                    desc = Math.min(monto, fix);
                }
            }
        }

        desc = Math.min(monto, Math.max(0, desc));
        var total = Math.max(0, monto - desc);

        if (sumMonto) sumMonto.textContent = fmtMoney(monto);
        if (sumDesc) sumDesc.textContent = fmtMoney(desc);
        if (sumTotal) sumTotal.textContent = fmtMoney(total);
        if (sumMethod) {
            var mText = methodInput ? methodInput.value.trim() : '';
            sumMethod.textContent = mText !== '' ? mText : 'Efectivo';
        }
    }

    if (conceptoInput) {
        conceptoInput.addEventListener('change', onConceptChange);
        conceptoInput.addEventListener('input', onConceptChange);
    }
    if (montoInput) montoInput.addEventListener('input', recalc);
    if (methodInput) methodInput.addEventListener('input', recalc);
    if (voucherInput) {
        voucherInput.addEventListener('input', recalc);
        voucherInput.addEventListener('change', recalc);
    }
    recalc();
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
