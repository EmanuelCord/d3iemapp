<?php
/**
 * Gestionar Stock - D3IEM Soluciones PWA
 * Réplica fiel de:
 * 1) mockups/Stock.png
 * 2) mockups/Stock - dropdown cambiar categorias.png (Popover Seleccionar Categoria con grilla de píldoras)
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_admin();
$pdo = get_db();

$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';
$selectedCat = isset($_GET['cat']) ? sanitize_text($_GET['cat']) : 'All';

// Pastillas de Categorías reales gestionables desde la base de datos
$catStruct = function_exists('get_categories_structure') ? get_categories_structure($pdo) : [];
$realStockCategories = array_keys($catStruct);
if (count($realStockCategories) === 0) {
    $realStockCategories = $pdo->query("SELECT DISTINCT category FROM products WHERE TRIM(category) != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
}
$stockFilterPills = array_merge(['All'], $realStockCategories);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'update_qty') {
            $pid   = sanitize_int($_POST['product_id'] ?? 0);
            $delta = sanitize_int($_POST['delta'] ?? 0);
            if ($pid > 0) {
                // Compatible con MySQL y SQLite (en MySQL, MAX(a, b) con 2 argumentos falla al ser función de agregación)
                $stmtQty = $pdo->prepare("UPDATE products SET stock = CASE WHEN (stock + :d) < 0 THEN 0 ELSE (stock + :d) END WHERE id = :id");
                $stmtQty->execute([':d' => $delta, ':id' => $pid]);
                $stmtGet = $pdo->prepare("SELECT stock FROM products WHERE id = :id");
                $stmtGet->execute([':id' => $pid]);
                $newStock = (int)$stmtGet->fetchColumn();
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'stock' => $newStock]);
                    exit;
                }
            }
            header('Location: stock.php');
            exit;
        }

        if ($postAction === 'update_category') {
            $pid = sanitize_int($_POST['product_id'] ?? 0);
            $cat = sanitize_text($_POST['category'] ?? 'Materiales de Construcción');
            if ($pid > 0 && $cat !== '') {
                $stmtCat = $pdo->prepare("UPDATE products SET category = :c WHERE id = :id");
                $stmtCat->execute([':c' => $cat, ':id' => $pid]);
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    header('Content-Type: application/json');
                    echo json_encode(['ok' => true, 'category' => $cat]);
                    exit;
                }
            }
            header('Location: stock.php');
            exit;
        }

        if ($postAction === 'delete_stock') {
            $pid = sanitize_int($_POST['product_id'] ?? 0);
            if ($pid > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM products WHERE id = :id");
                $stmtDel->execute([':id' => $pid]);
            }
            header('Location: stock.php');
            exit;
        }
    }
}

if ($q !== '') {
    $stmtStk = $pdo->prepare("SELECT * FROM products WHERE LOWER(COALESCE(name, '')) LIKE LOWER(:q) OR LOWER(COALESCE(category, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(sku, '')) LIKE LOWER(:q3) ORDER BY id DESC");
    $stmtStk->execute([':q' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]);
} else {
    $stmtStk = $pdo->query("SELECT * FROM products ORDER BY id DESC");
}
$stockItems = $stmtStk->fetchAll();

$pageTitle = 'Gestionar Stock - D3IEM';
$activePage = 'stock';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                <h1 class="page-heading mb-0">Gestionar Stock</h1>

                <div class="d-flex align-items-center gap-3">
                    <div class="stock-search-pill">
                        <img src="icons/Navigation/Navigation/search.svg" alt="Buscar" width="15" height="15">
                        <input type="search" id="stockSearchInput" placeholder="Buscar producto" value="<?php echo e($q); ?>" oninput="filterStockTable(this.value)" onkeyup="filterStockTable(this.value)">
                    </div>
                    <a href="productos.php?action=form" class="btn-harmony-red">+ Cargar Producto</a>
                </div>
            </div>

            <?php render_catalog_mobile_filter_trigger('Filtrar Productos'); ?>

            <div class="catalog-desktop-split">
                <?php render_catalog_filter_sidebar_html($pdo); ?>

                <div class="flex-grow-1" style="min-width: 0;">
                    <section class="harmony-table-card pwa-surface position-relative">
                        <?php if (count($stockItems) === 0): ?>
                            <div class="text-center py-5 px-3">
                                <p class="text-secondary mb-3">No hay productos en el inventario de stock todavía.</p>
                                <a href="productos.php?action=form" class="btn-harmony-red px-4 py-2">Cargar Producto Manualmente</a>
                            </div>
                        <?php else: ?>
                            <div class="harmony-responsive-table-wrap">
                                <table class="table harmony-list-table harmony-rtable align-middle mb-0" id="stockTable">
                                    <thead>
                                        <tr>
                                            <th class="ps-md-4" style="width: 110px;">Imagen</th>
                                            <th>Producto</th>
                                            <th>Categoria</th>
                                            <th>Precio</th>
                                            <th>Cantidad</th>
                                            <th class="text-md-center" style="width: 240px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        foreach ($stockItems as $item):
                                            $filterMeta = harmony_get_product_filter_meta($item);
                                            $musclesAttr = implode('|', $filterMeta['muscles']);
                                            $searchStock = implode(' ', [
                                                $item['name'] ?? '',
                                                $item['category'] ?? '',
                                                $item['subcategory'] ?? '',
                                                $filterMeta['line'],
                                                $filterMeta['subline'],
                                                implode(' ', $filterMeta['muscles']),
                                                $item['description'] ?? '',
                                                $item['sku'] ?? '',
                                            ]);
                                        ?>
                                        <tr class="stock-row"
                                            data-name="<?php echo e($item['name'] ?? ''); ?>"
                                            data-category="<?php echo e($item['category'] ?? ''); ?>"
                                            data-subcategory="<?php echo e($item['subcategory'] ?? ''); ?>"
                                            data-line="<?php echo e($filterMeta['line']); ?>"
                                            data-subline="<?php echo e($filterMeta['subline']); ?>"
                                            data-muscles="<?php echo e($musclesAttr); ?>"
                                            data-description="<?php echo e($item['description'] ?? ''); ?>"
                                            data-search="<?php echo e($searchStock); ?>"
                                        >
                                            <td data-label="Imagen" class="ps-md-4 py-3">
                                                <?php $thumbImg = trim((string)($item['image'] ?? '')) !== '' ? (string)$item['image'] : 'logo/logo-color.svg'; ?>
                                                <img src="<?php echo e($thumbImg); ?>" alt="<?php echo e($item['name']); ?>" class="stock-thumb-img">
                                            </td>
                                            <td data-label="Producto" class="text-dark fw-semibold"><?php echo e($item['name']); ?></td>
                                            <td data-label="Categoría">
                                                <button type="button" class="stock-cat-trigger" data-cat="<?php echo e($item['category']); ?>" onclick="openCategoryPopover(<?php echo (int)$item['id']; ?>, this.dataset.cat, this)">
                                                    <span class="cat-trigger-text" id="catText-<?php echo (int)$item['id']; ?>"><?php echo e($item['category']); ?></span>
                                                    <svg width="11" height="7" viewBox="0 0 12 8" fill="none" class="ms-2"><path d="M1 1.5L6 6.5L11 1.5" stroke="#202224" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                </button>
                                            </td>
                                            <td data-label="Precio" class="text-dark">$<?php echo number_format((float)$item['price'], 2, '.', ','); ?></td>
                                            <td data-label="Cantidad" class="text-dark">
                                                <span id="stockQty-<?php echo (int)$item['id']; ?>"><?php echo (int)$item['stock']; ?></span>
                                            </td>
                                            <td data-label="Acción" class="text-md-center">
                                                <div class="stock-action-bar d-inline-flex align-items-center">
                                                    <button type="button" class="stk-btn" onclick="changeStockQty(<?php echo (int)$item['id']; ?>, -1)" title="Restar">
                                                        <img src="icons/Minus.svg" alt="-" width="12" height="12">
                                                    </button>
                                                    <span class="stk-step-num">1</span>
                                                    <button type="button" class="stk-btn" onclick="changeStockQty(<?php echo (int)$item['id']; ?>, 1)" title="Sumar">
                                                        <img src="icons/Plus.svg" alt="+" width="12" height="12">
                                                    </button>
                                                    <a href="productos.php?action=edit&id=<?php echo (int)$item['id']; ?>" class="stk-btn" title="Editar producto">
                                                        <img src="icons/pencil-write.svg" alt="Editar" width="14" height="14">
                                                    </a>
                                                    <form method="POST" action="stock.php" class="d-inline" onsubmit="return confirm('¿Eliminar producto del inventario?');">
                                                        <?php echo csrf_field(); ?>
                                                        <input type="hidden" name="post_action" value="delete_stock">
                                                        <input type="hidden" name="product_id" value="<?php echo (int)$item['id']; ?>">
                                                        <button type="submit" class="stk-btn stk-btn-del" title="Eliminar">
                                                            <img src="icons/bin.svg" alt="Eliminar" width="14" height="14">
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>

                            <!-- Mensaje Sin Resultados Stock -->
                            <div id="stockNoResults" class="text-center py-5 px-3 d-none">
                                <div class="mb-2">
                                    <img src="icons/Navigation/Navigation/search.svg" alt="Sin resultados" width="36" height="36" style="opacity:0.4;">
                                </div>
                                <h3 class="h6 fw-bold text-dark mb-1">No se encontraron productos</h3>
                                <p class="text-secondary small mb-3">No hay coincidencias para el filtro o búsqueda aplicada.</p>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="clearStockFilters()">Limpiar filtros</button>
                            </div>
                        <?php endif; ?>

                        <!-- POPOVER SELECCIONAR CATEGORIA (Pastillas 100% Reales de la Base de Datos) -->
                        <div id="stockCategoryPopover" class="harmony-popover stock-cat-popover pwa-surface d-none">
                            <h3 class="popover-heading mb-3">Seleccionar Categoria</h3>
                            <input type="hidden" id="activeStockProductId" value="0">

                            <div class="stock-cat-pills-grid mb-3">
                                <?php
                                $popoverCategories = count($realStockCategories) > 0 ? $realStockCategories : ['Materiales de Construcción'];
                                foreach ($popoverCategories as $idxP => $catVal):
                                ?>
                                <button
                                    type="button"
                                    class="stock-cat-pill <?php echo ($idxP === 0) ? 'selected' : ''; ?>"
                                    data-cat-value="<?php echo e($catVal); ?>"
                                    onclick="selectStockCategoryPill(this)"
                                >
                                    <?php echo e($catVal); ?>
                                </button>
                                <?php endforeach; ?>
                            </div>

                            <div class="popover-helper-note pt-2 border-top mb-3">*Puedes seleccionar varios</div>

                            <div class="text-center">
                                <button type="button" class="btn-popover-apply" onclick="applyStockCategoryPopover()">Aplicar</button>
                            </div>
                        </div>
                    </section>

                    <div class="d-flex justify-content-between align-items-center mt-3">
                        <a href="stock.php" class="btn-harmony-page">
                            <span class="me-2">‹</span> Anterior
                        </a>
                        <a href="stock.php" class="btn-harmony-page">
                            Siguiente <span class="ms-2">›</span>
                        </a>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<?php render_catalog_mobile_drawer_html($pdo); ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
