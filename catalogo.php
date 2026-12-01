<?php
/**
 * Cliente Dashboard Inicio - Catálogo (Réplica fiel de mockups/Inicio Cliente.png & mockups/Inicio Catalogo - Detalle de producto.png)
 * - Navegación lateral Cliente: Catálogo, Pedidos, Mensajes | Configuración, Salir.
 * - Buscador superior "Buscar maquina...".
 * - Barra horizontal de categorías (All, Bancos, Press, Dorsaleras, Categoria 4, Categoria 5, Categoria 6, Categoria 7 + categorías creadas).
 * - Grilla responsiva de 5 columnas en escritorio sin desbordamiento en móviles.
 * - Modal "Detalles" con selector de cantidad [- 1 +] y botón "Agregar al Pedido" que envía el producto a carrito.php.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = get_logged_user();
$isGuest = ($currentUser === null);
if (!$isGuest && (strtolower((string)($currentUser['role'] ?? '')) === 'cliente' || !empty($_SESSION['client_id']))) {
    $_SESSION['view_mode'] = 'cliente';
}
$pdo = get_db();

$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';
$selectedCat = isset($_GET['cat']) ? sanitize_text($_GET['cat']) : 'All';

// Procesar "Agregar al Pedido" desde el Modal Detalles (mockups/Inicio Catalogo - Detalle de producto.png)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'toggle_fav') {
            $productId = sanitize_int($_POST['product_id'] ?? 0);
            $newFav = 0;
            if ($productId > 0) {
                if (!isset($_SESSION['fav_products']) || !is_array($_SESSION['fav_products'])) {
                    $_SESSION['fav_products'] = [];
                }
                if (!empty($_SESSION['fav_products'][$productId])) {
                    unset($_SESSION['fav_products'][$productId]);
                    $newFav = 0;
                } else {
                    $_SESSION['fav_products'][$productId] = true;
                    $newFav = 1;
                }
            }
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['ok' => true, 'is_favorite' => $newFav]);
                exit;
            }
            header('Location: catalogo.php');
            exit;
        }

        if ($postAction === 'add_to_cart') {
            $prodId = sanitize_int($_POST['product_id'] ?? 0);
            $qty    = max(1, sanitize_int($_POST['quantity'] ?? 1));
            $cartSessionKey = get_cart_owner_key();

            $stmtP = $pdo->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
            $stmtP->execute([':id' => $prodId]);
            $prod = $stmtP->fetch();
            $stmtP->closeCursor();

            if ($prod) {
                $stmtExist = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE product_id = :pid AND session_key = :sk LIMIT 1");
                $stmtExist->execute([':pid' => (int)$prod['id'], ':sk' => $cartSessionKey]);
                $existingCartRow = $stmtExist->fetch();
                $stmtExist->closeCursor();

                if ($existingCartRow) {
                    $newCartQty = (int)$existingCartRow['quantity'] + $qty;
                    $stmtUpdCart = $pdo->prepare("UPDATE cart_items SET quantity = :qty, unit_price = :uprice WHERE id = :id AND session_key = :sk");
                    $stmtUpdCart->execute([
                        ':qty'    => $newCartQty,
                        ':uprice' => (float)$prod['price'],
                        ':id'     => (int)$existingCartRow['id'],
                        ':sk'     => $cartSessionKey
                    ]);
                } else {
                    $stmtInsCart = $pdo->prepare("
                        INSERT INTO cart_items (session_key, product_id, product_name, unit_price, stock_available, quantity, is_confirmed)
                        VALUES (:sk, :pid, :pname, :uprice, :stk, :qty, 1)
                    ");
                    $stmtInsCart->execute([
                        ':sk'     => $cartSessionKey,
                        ':pid'    => (int)$prod['id'],
                        ':pname'  => $prod['name'],
                        ':uprice' => (float)$prod['price'],
                        ':stk'    => max(1, (int)$prod['stock']),
                        ':qty'    => $qty
                    ]);
                }

                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                    $stmtCartCnt = $pdo->prepare("SELECT COALESCE(SUM(quantity), 0) FROM cart_items WHERE session_key = :sk");
                    $stmtCartCnt->execute([':sk' => $cartSessionKey]);
                    $cartCount = (int)$stmtCartCnt->fetchColumn();
                    $stmtCartCnt->closeCursor();
                    header('Content-Type: application/json; charset=utf-8');
                    echo json_encode(['ok' => true, 'cart_count' => $cartCount]);
                    exit;
                }

                header('Location: catalogo.php');
                exit;
            }
        }
    }
}

// Pastillas de Categorías reales según la gestión de categorías
$catStruct = function_exists('get_categories_structure') ? get_categories_structure($pdo) : [];
$dbCats = array_keys($catStruct);
if (count($dbCats) === 0) {
    $dbCatsStmt = $pdo->query("SELECT DISTINCT category FROM products WHERE TRIM(category) != '' ORDER BY category ASC");
    $dbCats = $dbCatsStmt ? $dbCatsStmt->fetchAll(PDO::FETCH_COLUMN) : [];
}
$baseCategories = array_merge(['All'], $dbCats);

$cartSessionKeyView = get_cart_owner_key();
$stmtCartView = $pdo->prepare("SELECT COUNT(*) FROM cart_items WHERE session_key = :sk");
$stmtCartView->execute([':sk' => $cartSessionKeyView]);
$cartCount = (int)$stmtCartView->fetchColumn();
$stmtCartView->closeCursor();

// Consultar productos reales de la base de datos (Búsqueda insensible a mayúsculas, minúsculas y mixto)
$sql = "SELECT * FROM products WHERE 1=1";
$params = [];
if ($q !== '') {
    $qClean = trim($q);
    $variants = function_exists('get_search_variants') ? get_search_variants($qClean) : [$qClean];
    $conds = [];
    foreach ($variants as $idx => $v) {
        $key = ':q' . $idx;
        $conds[] = "(
            LOWER(name) LIKE $key
            OR LOWER(category) LIKE $key
            OR LOWER(subcategory) LIKE $key
            OR LOWER(description) LIKE $key
            OR LOWER(bullet_1) LIKE $key
            OR LOWER(bullet_2) LIKE $key
            OR LOWER(bullet_3) LIKE $key
            OR LOWER(sku) LIKE $key
        )";
        $params[$key] = '%' . mb_strtolower($v, 'UTF-8') . '%';
    }
    if (count($conds) > 0) {
        $sql .= " AND (" . implode(" OR ", $conds) . ")";
    }
}
$sql .= " ORDER BY id ASC";
$stmtProds = $pdo->prepare($sql);
$stmtProds->execute($params);
$catalogProducts = $stmtProds->fetchAll();

// Sincronizar estado de favoritos del catálogo por sesión (por defecto todos desactivados hasta hacer tap)
$favSession = (isset($_SESSION['fav_products']) && is_array($_SESSION['fav_products'])) ? $_SESSION['fav_products'] : [];
foreach ($catalogProducts as &$pItem) {
    $pidItem = (int)($pItem['id'] ?? 0);
    $pItem['is_favorite'] = !empty($favSession[$pidItem]) ? 1 : 0;
}
unset($pItem);

// Soporte para Endpoint AJAX (Buscador AJAX que responde en JSON)
if (isset($_GET['ajax_search']) || (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && isset($_GET['q']))) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'ok' => true,
        'count' => count($catalogProducts),
        'products' => array_map(function($p) {
            return [
                'id'              => (int)$p['id'],
                'sku'             => $p['sku'],
                'name'            => $p['name'],
                'category'        => $p['category'],
                'subcategory'     => $p['subcategory'] ?? '',
                'price'           => (float)$p['price'],
                'price_formatted' => '$' . number_format((float)$p['price'], 0, ',', '.'),
                'description'     => $p['description'],
                'bullet_1'        => $p['bullet_1'],
                'bullet_2'        => $p['bullet_2'],
                'bullet_3'        => $p['bullet_3'],
                'rating'          => (float)$p['rating'],
                'reviews_count'   => (int)$p['reviews_count'],
                'image'           => $p['image'],
                'images'          => array_values(array_filter([$p['image'], $p['image_2'] ?? '', $p['image_3'] ?? '', $p['image_4'] ?? ''])),
                'is_favorite'     => (int)$p['is_favorite'],
            ];
        }, $catalogProducts)
    ]);
    exit;
}

$pageTitle = 'Catálogo - D3IEM';
$activePage = 'catalogo';

require_once __DIR__ . '/includes/header.php';
?>
<style>
/* Estilos específicos de grilla de Catálogo */
.catalog-6col-grid {
    display: grid;
    grid-template-columns: repeat(6, minmax(0, 1fr));
    gap: 18px;
}
@media (max-width: 1399.98px) {
    .catalog-6col-grid {
        grid-template-columns: repeat(4, minmax(0, 1fr));
    }
}
@media (max-width: 991.98px) {
    .catalog-6col-grid {
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }
}
@media (max-width: 767.98px) {
    .catalog-6col-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 12px;
    }
}
</style>

<div class="harmony-layout <?php echo $isGuest ? 'harmony-layout-guest' : ''; ?>">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main <?php echo $isGuest ? 'harmony-main-guest' : ''; ?>">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h1 class="page-heading mb-0">Catálogo</h1>
            </div>

            <!-- Barra de Búsqueda de Productos -->
            <div class="client-search-card pwa-surface mb-3">
                <div class="client-machine-search-box">
                    <img src="icons/Navigation/Navigation/search.svg" alt="Buscar" width="15" height="15">
                    <input
                        type="search"
                        id="clientCatalogSearch"
                        placeholder="Buscar productos, herramientas, materiales o servicios..."
                        value="<?php echo e($q); ?>"
                        onkeyup="filterClientCatalog()"
                    >
                    <button type="button" class="client-mic-btn d-md-none" id="btnCatalogVoiceSearch" onclick="startCatalogVoiceSearch()" aria-label="Buscar por voz" title="Buscar por voz">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                            <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                            <line x1="12" y1="19" x2="12" y2="23"/>
                            <line x1="8" y1="23" x2="16" y2="23"/>
                        </svg>
                    </button>
                </div>
            </div>

            <!-- Botón Mobile: Filtrar Catálogo (Despliega Drawer Lateral de Categorías, Subcategorías y Grupo Muscular) -->
            <?php render_catalog_mobile_filter_trigger('Filtrar Catálogo'); ?>

            <!-- Layout Split en Tablet y Desktop (>= 768px): Sidebar Lateral de Filtros + Grilla -->
            <div class="catalog-desktop-split">
                <?php render_catalog_filter_sidebar_html($pdo); ?>

                <!-- Contenedor Principal de Grilla de Productos -->
                <section class="client-catalog-panel pwa-surface flex-grow-1" style="min-width: 0;">
                <?php if (count($catalogProducts) === 0): ?>
                    <div class="text-center py-5 px-3">
                        <div class="mb-3">
                            <img src="icons/Productos - Agregar/image.svg" alt="Catálogo vacío" width="44" height="44" style="opacity:0.6;">
                        </div>
                        <h2 class="h6 fw-bold text-dark mb-1">No hay productos disponibles en el catálogo</h2>
                        <p class="text-secondary small mb-0">Próximamente encontrarás nuevos materiales, herramientas y servicios disponibles aquí.</p>
                    </div>
                <?php else: ?>
                    <div class="<?php echo $isGuest ? 'catalog-6col-grid' : 'catalog-5col-grid'; ?>" id="clientCatalogGrid">
                        <?php foreach ($catalogProducts as $idx => $prod):
                            $isFav = ((int)$prod['is_favorite'] === 1);
                            $formattedPrice = '$' . number_format((float)$prod['price'], 0, ',', '.');
                            $reviewsNum = (int)$prod['reviews_count'] > 0 ? (int)$prod['reviews_count'] : 131;
                            $imgsArr = array_values(array_filter([
                                $prod['image'] ?? '',
                                $prod['image_2'] ?? '',
                                $prod['image_3'] ?? '',
                                $prod['image_4'] ?? '',
                            ]));
                            $hasRealPhotos = (count($imgsArr) > 0);
                            if (!$hasRealPhotos) {
                                $imgsArr = ['logo/logo-color.svg'];
                            }
                            $imgsJsonAttr = htmlspecialchars(json_encode($imgsArr), ENT_QUOTES, 'UTF-8');

                            $prodBullets = array_values(array_filter([
                                trim((string)($prod['bullet_1'] ?? '')),
                                trim((string)($prod['bullet_2'] ?? '')),
                                trim((string)($prod['bullet_3'] ?? '')),
                            ]));
                            $prodJson = htmlspecialchars(json_encode([
                                'id'          => (int)$prod['id'],
                                'sku'         => $prod['sku'],
                                'name'        => $prod['name'],
                                'price'       => $formattedPrice,
                                'rating'      => number_format((float)$prod['rating'], 1, '.', ''),
                                'reviews'     => $reviewsNum,
                                'description' => $prod['description'] ?? '',
                                'bullet_1'    => $prod['bullet_1'] ?? '',
                                'bullet_2'    => $prod['bullet_2'] ?? '',
                                'bullet_3'    => $prod['bullet_3'] ?? '',
                                'bullets'     => $prodBullets,
                                'image'       => $imgsArr[0],
                                'images'      => $imgsArr,
                                'is_favorite' => $isFav ? 1 : 0,
                            ]), ENT_QUOTES, 'UTF-8');
                            $filterMeta = harmony_get_product_filter_meta($prod);
                            $musclesAttr = implode('|', $filterMeta['muscles']);
                            $searchHaystack = implode(' ', [
                                $prod['name'] ?? '',
                                $prod['category'] ?? '',
                                $prod['subcategory'] ?? '',
                                $filterMeta['line'],
                                $filterMeta['subline'],
                                implode(' ', $filterMeta['muscles']),
                                $prod['description'] ?? '',
                                $prod['bullet_1'] ?? '',
                                $prod['bullet_2'] ?? '',
                                $prod['bullet_3'] ?? '',
                                $prod['sku'] ?? '',
                            ]);
                        ?>
                        <article
                            class="client-catalog-card"
                            data-name="<?php echo e($prod['name'] ?? ''); ?>"
                            data-category="<?php echo e($prod['category'] ?? ''); ?>"
                            data-subcategory="<?php echo e($prod['subcategory'] ?? ''); ?>"
                            data-line="<?php echo e($filterMeta['line']); ?>"
                            data-subline="<?php echo e($filterMeta['subline']); ?>"
                            data-muscles="<?php echo e($musclesAttr); ?>"
                            data-description="<?php echo e($prod['description'] ?? ''); ?>"
                            data-search="<?php echo e($searchHaystack); ?>"
                        >
                            <div class="client-card-img-box" data-images='<?php echo $imgsJsonAttr; ?>' data-idx="0" onclick='openProductDetailModal(<?php echo $prodJson; ?>, this)' role="button">
                                <img src="<?php echo e($imgsArr[0]); ?>" alt="<?php echo e($prod['name']); ?>" class="client-card-img" loading="<?php echo $idx < 12 ? 'eager' : 'lazy'; ?>" decoding="async" <?php echo $idx < 6 ? 'fetchpriority="high"' : ''; ?>>

                                <!-- Botón Favorito Flotante Superior Derecho -->
                                <button
                                    type="button"
                                    class="client-card-fav-btn <?php echo $isFav ? 'active' : ''; ?>"
                                    data-product-id="<?php echo (int)$prod['id']; ?>"
                                    onclick="event.stopPropagation(); toggleFavoriteProduct(<?php echo (int)$prod['id']; ?>, this)"
                                    aria-label="Favorito"
                                >
                                    <img src="<?php echo $isFav ? 'icons/activity-heart-on.svg' : 'icons/activity-heart-off.svg'; ?>" alt="Favorito" class="fav-heart-img" width="44" height="44">
                                </button>

                                <!-- Flechas Laterales de Imagen (< >) -->
                                <?php if (count($imgsArr) > 1): ?>
                                <span class="client-card-arrow client-card-img-arrow arrow-left" onclick="event.stopPropagation(); cycleProductCardImage(this, -1)" role="button" aria-label="Imagen anterior">
                                    <img src="icons/Left.svg" alt="Anterior" width="28" height="28">
                                </span>
                                <span class="client-card-arrow client-card-img-arrow arrow-right" onclick="event.stopPropagation(); cycleProductCardImage(this, 1)" role="button" aria-label="Siguiente imagen">
                                    <img src="icons/Right arrow.svg" alt="Siguiente" width="28" height="28">
                                </span>
                                <?php endif; ?>
                            </div>

                            <div class="client-card-info">
                                <h2 class="client-card-title" onclick='openProductDetailModal(<?php echo $prodJson; ?>, this)' role="button">
                                    <?php echo e($prod['name']); ?>
                                </h2>

                                <div class="client-card-meta-row">
                                    <div class="client-card-stars">
                                        <span class="stars-orange">★★★★</span><span class="stars-gray">★</span>
                                        <span class="client-card-reviews">(<?php echo $reviewsNum; ?>)</span>
                                    </div>
                                    <button type="button" class="client-card-blue-link" onclick='openProductDetailModal(<?php echo $prodJson; ?>, this)'>
                                        <?php echo ((float)$prod['price'] > 0) ? e($formattedPrice) : 'Detalles'; ?>
                                    </button>
                                </div>

                                <div class="client-card-order-row" onclick="event.stopPropagation();">
                                    <div class="client-card-qty-stepper" data-product-id="<?php echo (int)$prod['id']; ?>">
                                        <button type="button" class="client-card-qty-btn" onclick="changeCardQty(this, -1)" aria-label="Disminuir unidades">
                                            <img src="icons/Minus.svg" alt="-" width="24" height="23">
                                        </button>
                                        <span class="client-card-qty-num" data-qty="1">1</span>
                                        <button type="button" class="client-card-qty-btn" onclick="changeCardQty(this, 1)" aria-label="Aumentar unidades">
                                            <img src="icons/Plus.svg" alt="+" width="24" height="23">
                                        </button>
                                    </div>
                                    <button type="button" class="btn-card-add-order" onclick="addCardProductToOrder(<?php echo (int)$prod['id']; ?>, this)">
                                        Agregar
                                    </button>
                                </div>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>

                    <!-- Mensaje de Búsqueda Sin Resultados -->
                    <div id="catalogNoResults" class="text-center py-5 px-3 d-none">
                        <div class="mb-2">
                            <img src="icons/Navigation/Navigation/search.svg" alt="Sin resultados" width="36" height="36" style="opacity:0.4;">
                        </div>
                        <h3 class="h6 fw-bold text-dark mb-1">No se encontraron productos</h3>
                        <p class="text-secondary small mb-3">No hay coincidencias para el término buscado en título, detalle, categoría o subcategoría.</p>
                        <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="clearCatalogSearch()">Limpiar búsqueda</button>
                    </div>
                <?php endif; ?>
            </section>
            </div>
        </main>
    </div>
</div>

<!-- MODAL DETALLES DEL PRODUCTO EN CATÁLOGO CLIENTE (Con Carrusel y Scroll adaptativo para descripciones largas) -->
<div class="modal fade" id="productDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered product-detail-dialog">
        <div class="modal-content product-detail-modal-content pwa-surface">
            <!-- Header Fijo Pinned -->
            <div class="detail-modal-header">
                <button type="button" class="detail-nav-btn" data-bs-dismiss="modal" aria-label="Volver">
                    <img src="icons/back-arrow.svg" alt="Atrás" width="18" height="15">
                </button>
                <h3 class="detail-modal-title mb-0">Detalles</h3>
                <button type="button" class="detail-nav-btn" data-bs-dismiss="modal" aria-label="Cerrar">
                    <svg width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="#1A1A1A" stroke-width="2" stroke-linecap="round"><line x1="2" y1="2" x2="14" y2="14"/><line x1="14" y1="2" x2="2" y2="14"/></svg>
                </button>
            </div>

            <!-- Contenedor con Scroll y Flechas Indicadoras de Desplazamiento -->
            <div class="detail-modal-scroll-wrap position-relative">
                <button type="button" class="detail-scroll-arrow detail-scroll-up" id="detailScrollUpBtn" onclick="scrollDetailModal(-1)" aria-label="Desplazar hacia arriba">
                    <svg width="12" height="7" viewBox="0 0 12 7" fill="none" stroke="#606060" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 6L6 1L11 6"/>
                    </svg>
                </button>

                <div class="detail-modal-body" id="detailModalBody" onscroll="updateDetailScrollArrows(this)">
                    <div class="detail-image-box position-relative mb-3" id="detailModalImageBox" data-images="[]" data-idx="0">
                        <img id="detailModalImg" src="logo/logo-color.svg" alt="Producto" class="detail-main-img">
                        <span class="client-card-arrow arrow-left detail-modal-arrow" id="detailModalPrevBtn" onclick="cycleDetailModalImage(-1)" role="button" aria-label="Imagen anterior">‹</span>
                        <span class="client-card-arrow arrow-right detail-modal-arrow" id="detailModalNextBtn" onclick="cycleDetailModalImage(1)" role="button" aria-label="Siguiente imagen">›</span>
                        <button type="button" class="detail-fav-floating" id="detailModalFavBtn" aria-label="Favorito">
                            <img src="icons/activity-heart-off.svg" alt="Favorito" class="fav-heart-img" id="detailModalFavImg" width="44" height="44">
                        </button>
                    </div>

                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h4 id="detailModalName" class="detail-prod-name mb-1">Abductor Parado</h4>
                            <div class="d-flex align-items-center gap-1">
                                <span class="star-icon filled" style="font-size:16px;">★</span>
                                <span id="detailModalRating" class="fw-bold text-decoration-underline small text-dark">4.0/5</span>
                                <span id="detailModalReviews" class="text-secondary small">(45 reviews)</span>
                            </div>
                        </div>

                        <div class="text-start" style="min-width: 95px;">
                            <div class="detail-meta-label">SKU</div>
                            <div id="detailModalSku" class="detail-meta-sku">HAR-ABD-P</div>
                            <div class="detail-meta-label mt-1">PRECIO</div>
                            <div id="detailModalPrice" class="detail-meta-price">$1.200.000</div>
                        </div>
                    </div>

                    <div id="detailModalDesc" class="detail-prod-desc mt-2 mb-2"></div>

                    <ul class="detail-prod-bullets mb-3 d-none" id="detailModalBullets"></ul>

                    <div id="detailModalDescExtra" class="detail-prod-desc mb-2 d-none"></div>
                </div>

                <button type="button" class="detail-scroll-arrow detail-scroll-down" id="detailScrollDownBtn" onclick="scrollDetailModal(1)" aria-label="Desplazar hacia abajo">
                    <svg width="12" height="7" viewBox="0 0 12 7" fill="none" stroke="#606060" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M1 1L6 6L11 1"/>
                    </svg>
                </button>
            </div>

            <!-- Footer Fijo Pinned: Selector [- 1 +] + Botón Rojo "Agregar al Pedido" -->
            <div class="detail-modal-footer">
                <form method="POST" action="catalogo.php" class="detail-add-order-bar mb-0">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="post_action" value="add_to_cart">
                    <input type="hidden" name="product_id" id="detailModalProductId" value="0">
                    <input type="hidden" name="quantity" id="detailModalQtyInput" value="1">

                    <div class="detail-qty-stepper">
                        <button type="button" class="detail-step-btn" onclick="changeDetailModalQty(-1)" aria-label="Disminuir cantidad">
                            <img src="icons/Minus.svg" alt="-" width="24" height="23">
                        </button>
                        <span class="detail-step-num" id="detailModalQtyDisplay">1</span>
                        <button type="button" class="detail-step-btn" onclick="changeDetailModalQty(1)" aria-label="Aumentar cantidad">
                            <img src="icons/Plus.svg" alt="+" width="24" height="23">
                        </button>
                    </div>

                    <button type="submit" class="btn-detail-add-order">
                        Agregar al Pedido
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- DRAWER LATERAL MOBILE: FILTROS DE CATÁLOGO (Línea, Subcategoría/Tren y Grupo Muscular) -->
<?php render_catalog_mobile_drawer_html($pdo); ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
