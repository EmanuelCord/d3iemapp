<?php
/**
 * Productos - D3IEM Soluciones PWA
 * Réplica fiel de:
 * 1) mockups/Productos - Con Precio.png
 * 2) mockups/Productos - sin precio.png
 * 3) mockups/Productos - Detalle del Producto.png & mockups/detalle.png
 * 4) mockups/Productos - Agregar/Editar.png
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_admin();
$pdo = get_db();

$action = isset($_GET['action']) ? sanitize_text($_GET['action']) : 'list';
$editId = isset($_GET['id']) ? sanitize_int($_GET['id'], 0) : 0;
$showPrices = !isset($_GET['precio']) || $_GET['precio'] !== '0';
$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'toggle_fav') {
            $pid = sanitize_int($_POST['product_id'] ?? 0);
            if ($pid > 0) {
                $stmtFav = $pdo->prepare("UPDATE products SET is_favorite = CASE WHEN is_favorite = 1 THEN 0 ELSE 1 END WHERE id = :id");
                $stmtFav->execute([':id' => $pid]);
            }
            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                exit;
            }
            header('Location: productos.php');
            exit;
        }

        if ($postAction === 'save_product') {
            $pid         = sanitize_int($_POST['id'] ?? 0);
            $sku         = sanitize_text($_POST['sku'] ?? 'D3-NEW');
            $name        = sanitize_text($_POST['name'] ?? '');
            $price       = sanitize_float($_POST['price'] ?? 0);
            $stock       = sanitize_int($_POST['stock'] ?? 0);
            $category    = sanitize_text($_POST['category'] ?? 'Materiales de Construcción');
            $subcategory = sanitize_text($_POST['subcategory'] ?? 'General');
            $description = sanitize_text($_POST['description'] ?? '');
            $bullet1     = sanitize_text($_POST['bullet_1'] ?? '');
            $bullet2     = sanitize_text($_POST['bullet_2'] ?? '');
            $bullet3     = sanitize_text($_POST['bullet_3'] ?? '');
            $imagePath   = harmony_validate_local_image_path(sanitize_text($_POST['existing_image'] ?? ''), '');

            // Si no se proporcionaron bullets por separado, extraer posibles viñetas del detalle del producto
            if ($bullet1 === '' && $bullet2 === '' && $bullet3 === '' && $description !== '') {
                $lines = explode("\n", str_replace("\r", "", $description));
                $extractedBullets = [];
                $cleanedLines = [];
                foreach ($lines as $line) {
                    $trimL = trim($line);
                    if (preg_match('/^[\•\-\*]\s*(.+)$/u', $trimL, $m) || preg_match('/^\d+\.\s*(.+)$/u', $trimL, $m)) {
                        $extractedBullets[] = trim($m[1]);
                    } else {
                        $cleanedLines[] = $line;
                    }
                }
                if (count($extractedBullets) > 0) {
                    $bullet1 = $extractedBullets[0] ?? '';
                    $bullet2 = $extractedBullets[1] ?? '';
                    $bullet3 = $extractedBullets[2] ?? '';
                    $cleanDesc = trim(implode("\n", $cleanedLines));
                    if ($cleanDesc !== '') {
                        $description = $cleanDesc;
                    }
                }
            }
            $img2Path    = harmony_validate_local_image_path(sanitize_text($_POST['existing_image_2'] ?? ''), '');
            $img3Path    = harmony_validate_local_image_path(sanitize_text($_POST['existing_image_3'] ?? ''), '');
            $img4Path    = harmony_validate_local_image_path(sanitize_text($_POST['existing_image_4'] ?? ''), '');

            $slotPaths = [
                1 => (($_POST['remove_image_1'] ?? '0') === '1') ? '' : $imagePath,
                2 => (($_POST['remove_image_2'] ?? '0') === '1') ? '' : $img2Path,
                3 => (($_POST['remove_image_3'] ?? '0') === '1') ? '' : $img3Path,
                4 => (($_POST['remove_image_4'] ?? '0') === '1') ? '' : $img4Path,
            ];

            // Asegurar directorio de imágenes de productos
            $prodImgDir = __DIR__ . '/assets/img/products';
            if (!is_dir($prodImgDir)) {
                @mkdir($prodImgDir, 0755, true);
            }

            // Subida segura de las 4 imágenes (vía $_FILES o respaldo base64 comprimido en cliente)
            for ($i = 1; $i <= 4; $i++) {
                $field = 'imagen_' . $i;
                $b64Field = 'imagen_b64_' . $i;
                $savedRelPath = '';

                $validUp = harmony_validate_uploaded_image(
                    $_FILES[$field] ?? [],
                    8 * 1024 * 1024,
                    ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif']
                );
                if ($validUp !== null) {
                    $newFileName = 'prod-' . bin2hex(random_bytes(6)) . '-' . $i . '.' . $validUp['ext'];
                    $destRel = 'assets/img/products/' . $newFileName;
                    $savedUrl = d3iem_save_uploaded_image($validUp['tmp_name'], false, $destRel, (string)($validUp['mime'] ?? 'image/jpeg'));
                    if ($savedUrl !== '') {
                        $savedRelPath = $savedUrl;
                    }
                }

                // Respaldo si el archivo superó upload_max_filesize o se preprocesó en cliente
                if ($savedRelPath === '' && !empty($_POST[$b64Field])) {
                    $rawB64 = (string)$_POST[$b64Field];
                    if (preg_match('/^data:image\/(png|jpeg|jpg|webp|gif);base64,(.+)$/', $rawB64, $m)) {
                        $mimeSub = strtolower($m[1]);
                        $extB64 = 'jpg';
                        $mimeFull = 'image/jpeg';
                        if ($mimeSub === 'png') {
                            $extB64 = 'png';
                            $mimeFull = 'image/png';
                        } elseif ($mimeSub === 'webp') {
                            $extB64 = 'webp';
                            $mimeFull = 'image/webp';
                        } elseif ($mimeSub === 'gif') {
                            $extB64 = 'gif';
                            $mimeFull = 'image/gif';
                        }
                        $decodedBytes = base64_decode($m[2], true);
                        if ($decodedBytes !== false && strlen($decodedBytes) > 0 && @getimagesizefromstring($decodedBytes) !== false) {
                            $newFileName = 'prod-' . time() . '-' . mt_rand(100, 999) . '-' . $i . '.' . $extB64;
                            $destRel = 'assets/img/products/' . $newFileName;
                            $savedUrl = d3iem_save_uploaded_image($decodedBytes, true, $destRel, $mimeFull);
                            if ($savedUrl !== '') {
                                $savedRelPath = $savedUrl;
                            }
                        }
                    }
                }

                if ($savedRelPath !== '') {
                    $slotPaths[$i] = $savedRelPath;
                }
            }

            $compactedImgs = array_values(array_filter(array_map('trim', $slotPaths)));
            $imagePath = $compactedImgs[0] ?? '';
            $img2Path  = $compactedImgs[1] ?? '';
            $img3Path  = $compactedImgs[2] ?? '';
            $img4Path  = $compactedImgs[3] ?? '';

            if ($name !== '') {
                $cleanCat = $category !== '' ? $category : 'Materiales de Construcción';
                if ($pid > 0) {
                    $stmtUpd = $pdo->prepare("
                        UPDATE products
                        SET sku = :sku, name = :name, price = :price, stock = :stock,
                            category = :cat, subcategory = :sub, description = :desc,
                            bullet_1 = :b1, bullet_2 = :b2, bullet_3 = :b3,
                            image = :img, image_2 = :img2, image_3 = :img3, image_4 = :img4, in_catalog = 1
                        WHERE id = :id
                    ");
                    $stmtUpd->execute([
                        ':sku'   => $sku,
                        ':name'  => $name,
                        ':price' => $price,
                        ':stock' => $stock,
                        ':cat'   => $cleanCat,
                        ':sub'   => $subcategory,
                        ':desc'  => $description,
                        ':b1'    => $bullet1,
                        ':b2'    => $bullet2,
                        ':b3'    => $bullet3,
                        ':img'   => $imagePath,
                        ':img2'  => $img2Path,
                        ':img3'  => $img3Path,
                        ':img4'  => $img4Path,
                        ':id'    => $pid
                    ]);
                } else {
                    $stmtIns = $pdo->prepare("
                        INSERT INTO products (sku, name, price, stock, category, subcategory, rating, reviews_count, is_favorite, description, bullet_1, bullet_2, bullet_3, image, image_2, image_3, image_4, in_catalog)
                        VALUES (:sku, :name, :price, :stock, :cat, :sub, 4.5, 131, 0, :desc, :b1, :b2, :b3, :img, :img2, :img3, :img4, 1)
                    ");
                    $stmtIns->execute([
                        ':sku'   => $sku !== '' ? $sku : 'HAR-' . strtoupper(substr(md5($name), 0, 4)),
                        ':name'  => $name,
                        ':price' => $price,
                        ':stock' => $stock,
                        ':cat'   => $cleanCat,
                        ':sub'   => $subcategory,
                        ':desc'  => $description,
                        ':b1'    => $bullet1,
                        ':b2'    => $bullet2,
                        ':b3'    => $bullet3,
                        ':img'   => $imagePath,
                        ':img2'  => $img2Path,
                        ':img3'  => $img3Path,
                        ':img4'  => $img4Path
                    ]);
                }
                header('Location: productos.php?saved=1');
                exit;
            }
        }
    }
}

$editingProduct = null;
if (($action === 'form' || $action === 'edit') && $editId > 0) {
    $stmtEd = $pdo->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
    $stmtEd->execute([':id' => $editId]);
    $editingProduct = $stmtEd->fetch();
}

$selectedCat = isset($_GET['cat']) ? sanitize_text($_GET['cat']) : 'All';

// Categorías y Subcategorías reales gestionables existentes en la base de datos
$categoriesStructure = function_exists('get_categories_structure') ? get_categories_structure($pdo) : [];
$realCategories = array_keys($categoriesStructure);
if (count($realCategories) === 0) {
    $realCategories = $pdo->query("SELECT DISTINCT category FROM products WHERE TRIM(category) != '' ORDER BY category ASC")->fetchAll(PDO::FETCH_COLUMN);
}
$adminCategoryPills = array_merge(['All'], $realCategories);

$sqlList = "SELECT * FROM products WHERE 1=1";
$paramsList = [];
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
        $paramsList[$key] = '%' . mb_strtolower($v, 'UTF-8') . '%';
    }
    if (count($conds) > 0) {
        $sqlList .= " AND (" . implode(" OR ", $conds) . ")";
    }
}
if ($selectedCat !== '' && $selectedCat !== 'All') {
    $sqlList .= " AND LOWER(category) = LOWER(:cat)";
    $paramsList[':cat'] = $selectedCat;
}
$sqlList .= " ORDER BY id DESC";
$stmtList = $pdo->prepare($sqlList);
$stmtList->execute($paramsList);
$catalogProducts = $stmtList->fetchAll();

// Soporte para Endpoint AJAX en Admin (Buscador AJAX que responde en JSON)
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

$pageTitle = 'Productos - D3IEM';
$activePage = 'productos';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <?php if ($action === 'form' || $action === 'edit'): ?>
                <!-- VISTA AGREGAR / EDITAR PRODUCTO (Réplica fiel del nuevo mockups/Productos - Agregar/Editar.png) -->
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="page-heading mb-0">Productos</h1>
                    <a href="productos.php" class="btn-harmony-red text-decoration-none px-4 py-2">← Volver al cátalogo</a>
                </div>

                <style>
                .slot-remove-img-btn {
                    position: absolute;
                    top: -7px;
                    right: 2px;
                    z-index: 3;
                    width: 22px;
                    height: 22px;
                    border-radius: 50%;
                    border: 1.5px solid #FFFFFF;
                    background: #B7131E;
                    color: #FFFFFF;
                    display: inline-flex;
                    align-items: center;
                    justify-content: center;
                    padding: 0;
                    cursor: pointer;
                    box-shadow: 0 2px 6px rgba(234, 0, 0, 0.35);
                    transition: transform 0.14s ease, background-color 0.14s ease;
                }
                .slot-remove-img-btn:hover {
                    background: #C40000;
                    transform: scale(1.1);
                }
                </style>
                <form method="POST" action="productos.php" enctype="multipart/form-data" class="product-editor-form">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="post_action" value="save_product">
                    <input type="hidden" name="id" value="<?php echo (int)($editingProduct['id'] ?? 0); ?>">
                    <input type="hidden" name="existing_image" id="existingImgInput_1" value="<?php echo e($editingProduct['image'] ?? ''); ?>">
                    <input type="hidden" name="existing_image_2" id="existingImgInput_2" value="<?php echo e($editingProduct['image_2'] ?? ''); ?>">
                    <input type="hidden" name="existing_image_3" id="existingImgInput_3" value="<?php echo e($editingProduct['image_3'] ?? ''); ?>">
                    <input type="hidden" name="existing_image_4" id="existingImgInput_4" value="<?php echo e($editingProduct['image_4'] ?? ''); ?>">
                    <input type="hidden" name="remove_image_1" id="removeImgInput_1" value="0">
                    <input type="hidden" name="remove_image_2" id="removeImgInput_2" value="0">
                    <input type="hidden" name="remove_image_3" id="removeImgInput_3" value="0">
                    <input type="hidden" name="remove_image_4" id="removeImgInput_4" value="0">
                    <input type="hidden" name="imagen_b64_1" id="imagenB64_1" value="">
                    <input type="hidden" name="imagen_b64_2" id="imagenB64_2" value="">
                    <input type="hidden" name="imagen_b64_3" id="imagenB64_3" value="">
                    <input type="hidden" name="imagen_b64_4" id="imagenB64_4" value="">

                    <div class="row g-4 align-items-start">
                        <div class="col-12 col-xl-7">
                            <div class="dark-product-box pwa-surface">
                                <h2 class="dark-box-title">Información del Producto</h2>
                                <p class="dark-box-subtitle">Agregar/Editar información</p>

                                <div class="mb-3">
                                    <label class="dark-label" for="prodSku">SKU</label>
                                    <input type="text" id="prodSku" name="sku" class="dark-input" placeholder="codigo de producto" value="<?php echo e($editingProduct['sku'] ?? ''); ?>">
                                </div>

                                <div class="mb-3">
                                    <label class="dark-label" for="prodName">Nombre del Producto</label>
                                    <input type="text" id="prodName" name="name" class="dark-input" placeholder="Nombre del Producto" value="<?php echo e($editingProduct['name'] ?? ''); ?>" required>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="dark-label" for="prodPrice">Precio</label>
                                        <input type="text" inputmode="decimal" id="prodPrice" name="price" class="dark-input" placeholder="Precio" value="<?php echo isset($editingProduct['price']) ? e((string)$editingProduct['price']) : ''; ?>" required>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="dark-label" for="prodStock">Stock</label>
                                        <input type="number" id="prodStock" name="stock" class="dark-input" placeholder="Cantidad" value="<?php echo isset($editingProduct['stock']) ? e((string)$editingProduct['stock']) : ''; ?>" required>
                                    </div>
                                </div>

                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-sm-6">
                                        <label class="dark-label" for="prodCategory">Crear/ Editar Categoria</label>
                                        <input type="text" id="prodCategory" name="category" list="categoriesDatalist" class="dark-input" placeholder="Categoria" value="<?php echo e($editingProduct['category'] ?? ''); ?>" required>
                                        <datalist id="categoriesDatalist">
                                            <?php foreach ($realCategories as $sc): ?>
                                                <option value="<?php echo e($sc); ?>"></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>
                                    <div class="col-12 col-sm-6">
                                        <label class="dark-label" for="prodSubcategory">Crear/ Editar Subcategoria</label>
                                        <input type="text" id="prodSubcategory" name="subcategory" list="subcategoriesDatalist" class="dark-input" placeholder="Subcategoria" value="<?php echo e($editingProduct['subcategory'] ?? ''); ?>">
                                        <datalist id="subcategoriesDatalist">
                                            <?php
                                            $allSubsList = [];
                                            if (isset($categoriesStructure) && is_array($categoriesStructure)) {
                                                foreach ($categoriesStructure as $cSubs) {
                                                    if (is_array($cSubs)) {
                                                        foreach ($cSubs as $sub) { $allSubsList[] = $sub; }
                                                    }
                                                }
                                            }
                                            foreach (array_unique($allSubsList) as $subVal):
                                            ?>
                                                <option value="<?php echo e($subVal); ?>"></option>
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="dark-label mb-0" for="prodDescription">Detalle del Producto</label>
                                    <div class="dark-helper-text mb-2">Agrega el detalle o descripción de tu producto</div>
                                    <textarea id="prodDescription" name="description" rows="4" class="dark-input dark-textarea" placeholder="Describir Producto"><?php echo e($editingProduct['description'] ?? ''); ?></textarea>
                                </div>

                                <div class="mb-1">
                                    <label class="dark-label mb-0">Lista con dots (Características destacadas)</label>
                                    <div class="dark-helper-text mb-2">Puntos clave que forman parte del detalle y se muestran con viñetas (dots)</div>
                                    <div class="d-flex flex-column gap-2">
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-danger fw-bold" style="font-size:18px; line-height:1;">•</span>
                                            <input type="text" id="prodBullet1" name="bullet_1" class="dark-input flex-grow-1" placeholder="Característica 1 (ej: Respaldo y asiento ergonómicos)" value="<?php echo e($editingProduct['bullet_1'] ?? ''); ?>">
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-danger fw-bold" style="font-size:18px; line-height:1;">•</span>
                                            <input type="text" id="prodBullet2" name="bullet_2" class="dark-input flex-grow-1" placeholder="Característica 2 (ej: Construcción robusta para uso intensivo)" value="<?php echo e($editingProduct['bullet_2'] ?? ''); ?>">
                                        </div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="text-danger fw-bold" style="font-size:18px; line-height:1;">•</span>
                                            <input type="text" id="prodBullet3" name="bullet_3" class="dark-input flex-grow-1" placeholder="Característica 3 (ej: Compacto y funcional)" value="<?php echo e($editingProduct['bullet_3'] ?? ''); ?>">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-xl-5">
                            <div class="dark-product-box pwa-surface mb-4">
                                <h2 class="dark-box-title mb-1">Imagen</h2>
                                <p class="dark-box-note mb-3">
                                    <span class="fw-bold">Nota :</span> Formato de imagen SVG, PNG, or JPG (Max 4mb)
                                </p>

                                <div class="row g-2">
                                    <?php
                                    $existingImgs = [
                                        1 => $editingProduct['image'] ?? '',
                                        2 => $editingProduct['image_2'] ?? '',
                                        3 => $editingProduct['image_3'] ?? '',
                                        4 => $editingProduct['image_4'] ?? '',
                                    ];
                                    for ($imgIdx = 1; $imgIdx <= 4; $imgIdx++):
                                        $curSlotImg = $existingImgs[$imgIdx] ?? '';
                                    ?>
                                    <div class="col-6 col-sm-3 position-relative">
                                        <button
                                            type="button"
                                            id="btnRemoveSlotImg<?php echo $imgIdx; ?>"
                                            class="slot-remove-img-btn <?php echo $curSlotImg !== '' ? '' : 'd-none'; ?>"
                                            onclick="removeUploadSlotImage(<?php echo $imgIdx; ?>, event)"
                                            title="Eliminar imagen <?php echo $imgIdx; ?>"
                                            aria-label="Eliminar imagen <?php echo $imgIdx; ?>"
                                        >
                                            <svg width="11" height="11" viewBox="0 0 12 12" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><line x1="2" y1="2" x2="10" y2="10"/><line x1="10" y1="2" x2="2" y2="10"/></svg>
                                        </button>
                                        <label class="image-upload-slot" for="fileImg<?php echo $imgIdx; ?>">
                                            <input type="file" id="fileImg<?php echo $imgIdx; ?>" name="imagen_<?php echo $imgIdx; ?>" accept=".svg,.png,.jpg,.jpeg,.webp" class="d-none" onchange="previewUploadSlot(this, <?php echo $imgIdx; ?>)">
                                            <div class="upload-slot-inner" id="slotPreview<?php echo $imgIdx; ?>">
                                                <?php if ($curSlotImg !== ''): ?>
                                                    <img src="<?php echo e($curSlotImg); ?>" alt="Preview" class="slot-thumb-preview">
                                                <?php else: ?>
                                                    <svg width="26" height="26" viewBox="0 0 32 32" fill="none" xmlns="http://www.w3.org/2000/svg">
                                                        <path d="M5.33301 22.6666L10.5893 17.9359C11.3799 17.2244 12.5892 17.2562 13.3414 18.0083L15.333 19.9999L20.5855 14.7475C21.3665 13.9664 22.6328 13.9664 23.4139 14.7475L26.6663 17.9999M14.6663 11.9999C14.6663 12.7363 14.0694 13.3333 13.333 13.3333C12.5966 13.3333 11.9997 12.7363 11.9997 11.9999C11.9997 11.2635 12.5966 10.6666 13.333 10.6666C14.0694 10.6666 14.6663 11.2635 14.6663 11.9999ZM7.33301 26.6666H24.6663C25.7709 26.6666 26.6663 25.7712 26.6663 24.6666V7.33325C26.6663 6.22868 25.7709 5.33325 24.6663 5.33325H7.33301C6.22844 5.33325 5.33301 6.22869 5.33301 7.33325V24.6666C5.33301 25.7712 6.22844 26.6666 7.33301 26.6666Z" stroke="#B7131E" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                                    </svg>
                                                <?php endif; ?>
                                                <span class="upload-slot-label">Imagen <?php echo $imgIdx; ?></span>
                                            </div>
                                        </label>
                                    </div>
                                    <?php endfor; ?>
                                </div>
                            </div>

                            <div class="d-flex justify-content-end">
                                <button type="submit" class="btn-harmony-red px-4 py-2">Confirmar</button>
                            </div>
                        </div>
                    </div>
                </form>

            <?php else: ?>
                <!-- VISTA CATÁLOGO DE PRODUCTOS -->
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex align-items-center gap-3">
                        <h1 class="page-heading mb-0">Productos</h1>
                        <?php if (count($catalogProducts) > 0 || count($realCategories) > 0): ?>
                        <div class="price-mode-toggle d-inline-flex align-items-center bg-white rounded-pill p-1 border">
                            <a href="productos.php?precio=1<?php echo $selectedCat !== 'All' ? '&cat=' . urlencode($selectedCat) : ''; ?>" class="price-pill <?php echo $showPrices ? 'active' : ''; ?>">Con Precio</a>
                            <a href="productos.php?precio=0<?php echo $selectedCat !== 'All' ? '&cat=' . urlencode($selectedCat) : ''; ?>" class="price-pill <?php echo !$showPrices ? 'active' : ''; ?>">Sin Precio</a>
                        </div>
                        <?php endif; ?>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <a href="categorias.php" class="btn-harmony-red">Editar Categorías</a>
                        <a href="productos.php?action=form" class="btn-harmony-red">Cargar Producto</a>
                    </div>
                </div>

                <!-- Barra de Búsqueda AJAX en Admin/Productos (media_1794340935197_eb076d41.jpg) -->
                <div class="client-search-card pwa-surface mb-4">
                    <div class="client-machine-search-box">
                        <img src="icons/Navigation/Navigation/search.svg" alt="Buscar" width="15" height="15">
                        <input
                            type="search"
                            id="adminProductSearchInput"
                            placeholder="Buscar producto, material o herramienta..."
                            value="<?php echo e($q); ?>"
                            autocomplete="off"
                            oninput="handleAdminProductSearch(this.value)"
                            onkeyup="handleAdminProductSearch(this.value)"
                            onkeydown="if(event.key==='Enter'){event.preventDefault();handleAdminProductSearch(this.value);}"
                        >
                    </div>
                </div>

                <?php if (count($realCategories) > 0 || count($catalogProducts) > 0): ?>
                    <?php render_catalog_mobile_filter_trigger('Filtrar Productos'); ?>
                <?php endif; ?>

                <div class="catalog-desktop-split">
                    <?php render_catalog_filter_sidebar_html($pdo); ?>

                    <div class="flex-grow-1" style="min-width: 0;">
                        <?php if (count($catalogProducts) === 0): ?>
                            <div class="harmony-panel pwa-surface text-center py-5">
                                <div class="mb-3">
                                    <img src="icons/Productos - Agregar/image.svg" alt="Sin productos" width="44" height="44" style="opacity:0.65;">
                                </div>
                                <h2 class="h5 fw-bold text-dark mb-2">Aún no hay productos cargados</h2>
                                <p class="text-secondary small mb-4">Haz clic en <strong>Cargar Producto</strong> para agregar manualmente materiales, herramientas o servicios al catálogo y al inventario de Stock.</p>
                                <a href="productos.php?action=form" class="btn-harmony-red px-4 py-2">+ Cargar Primer Producto</a>
                            </div>
                        <?php else: ?>
                            <div class="row g-4" id="adminProductsGrid">
                                <?php foreach ($catalogProducts as $idx => $prod):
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
                                        'price'       => '$' . number_format((float)$prod['price'], 0, ',', '.'),
                                        'rating'      => number_format((float)$prod['rating'], 1, '.', ''),
                                        'reviews'     => (int)$prod['reviews_count'],
                                        'description' => $prod['description'] ?? '',
                                        'bullet_1'    => $prod['bullet_1'] ?? '',
                                        'bullet_2'    => $prod['bullet_2'] ?? '',
                                        'bullet_3'    => $prod['bullet_3'] ?? '',
                                        'bullets'     => $prodBullets,
                                        'image'       => $imgsArr[0],
                                        'images'      => $imgsArr,
                                        'is_favorite' => (int)$prod['is_favorite'],
                                    ]), ENT_QUOTES, 'UTF-8');
                                    $filterMeta = harmony_get_product_filter_meta($prod);
                                    $musclesAttr = implode('|', $filterMeta['muscles']);
                                    $searchHaystackAdmin = implode(' ', [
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
                                <div class="col-12 col-lg-6 col-xl-4 admin-prod-col"
                                    data-id="<?php echo (int)$prod['id']; ?>"
                                    data-name="<?php echo e($prod['name'] ?? ''); ?>"
                                    data-category="<?php echo e($prod['category'] ?? ''); ?>"
                                    data-subcategory="<?php echo e($prod['subcategory'] ?? ''); ?>"
                                    data-line="<?php echo e($filterMeta['line']); ?>"
                                    data-subline="<?php echo e($filterMeta['subline']); ?>"
                                    data-muscles="<?php echo e($musclesAttr); ?>"
                                    data-description="<?php echo e($prod['description'] ?? ''); ?>"
                                    data-search="<?php echo e($searchHaystackAdmin); ?>"
                                >
                                    <article class="product-card pwa-surface">
                                        <div class="product-img-wrap position-relative" data-images='<?php echo $imgsJsonAttr; ?>' data-idx="0" onclick='openProductDetailModal(<?php echo $prodJson; ?>, this)' role="button">
                                            <img src="<?php echo e($imgsArr[0]); ?>" alt="<?php echo e($prod['name']); ?>" class="product-img" loading="<?php echo $idx < 9 ? 'eager' : 'lazy'; ?>" decoding="async" <?php echo $idx < 6 ? 'fetchpriority="high"' : ''; ?>>
                                            <?php if (count($imgsArr) > 1): ?>
                                            <span class="prod-carousel-arrow prev" onclick="event.stopPropagation(); cycleProductCardImage(this, -1)">‹</span>
                                            <span class="prod-carousel-arrow next" onclick="event.stopPropagation(); cycleProductCardImage(this, 1)">›</span>
                                            <?php endif; ?>
                                        </div>

                                        <div class="product-card-body">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <h2 class="product-card-title" onclick='openProductDetailModal(<?php echo $prodJson; ?>)' role="button">
                                                        <?php echo e($prod['name']); ?>
                                                    </h2>
                                                    <?php if ($showPrices): ?>
                                                        <div class="product-card-price">$<?php echo number_format((float)$prod['price'], 0, ',', '.'); ?></div>
                                                    <?php endif; ?>
                                                </div>

                                                <button type="button" class="btn-fav-circle <?php echo ((int)$prod['is_favorite'] === 1) ? 'active' : ''; ?>" data-product-id="<?php echo (int)$prod['id']; ?>" onclick="toggleFavoriteProduct(<?php echo (int)$prod['id']; ?>, this)" aria-label="Favorito">
                                                    <img src="<?php echo ((int)$prod['is_favorite'] === 1) ? 'icons/activity-heart-on.svg' : 'icons/activity-heart-off.svg'; ?>" alt="Favorito" class="fav-heart-img" width="44" height="44">
                                                </button>
                                            </div>

                                            <div class="product-rating-row mt-1 mb-3">
                                                <div class="stars-group">
                                                    <?php
                                                    $filledStars = (int)round((float)$prod['rating']);
                                                    for ($s = 1; $s <= 5; $s++):
                                                    ?>
                                                        <span class="star-icon <?php echo ($s <= $filledStars) ? 'filled' : 'empty'; ?>">★</span>
                                                    <?php endfor; ?>
                                                </div>
                                                <span class="reviews-count">(<?php echo (int)$prod['reviews_count']; ?>)</span>
                                            </div>

                                            <div class="d-flex align-items-center gap-2">
                                                <a href="productos.php?action=edit&id=<?php echo (int)$prod['id']; ?>" class="btn-product-edit">
                                                    <?php
                                                    if (!$showPrices) {
                                                        echo 'Editar Producto';
                                                    } else {
                                                        echo 'Editar';
                                                    }
                                                    ?>
                                                </a>
                                                <button type="button" class="btn-product-detail-trigger" onclick='openProductDetailModal(<?php echo $prodJson; ?>)'>
                                                    Ver Detalle
                                                </button>
                                            </div>
                                        </div>
                                    </article>
                                </div>
                                <?php endforeach; ?>
                            </div>

                            <!-- Mensaje de Búsqueda Sin Resultados Admin -->
                            <div id="adminProductsNoResults" class="text-center py-5 px-3 d-none">
                                <div class="mb-2">
                                    <img src="icons/Navigation/Navigation/search.svg" alt="Sin resultados" width="36" height="36" style="opacity:0.4;">
                                </div>
                                <h3 class="h6 fw-bold text-dark mb-1">No se encontraron productos</h3>
                                <p class="text-secondary small mb-3">No hay coincidencias para el término o filtros aplicados.</p>
                                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill px-3" onclick="clearAdminSearch()">Limpiar filtros</button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php render_catalog_mobile_drawer_html($pdo); ?>
            <?php endif; ?>
        </main>
    </div>
</div>

<!-- MODAL DETALLES DEL PRODUCTO (Con Carrusel de Imágenes funcional y Scroll adaptativo para descripciones largas) -->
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
                        <span class="prod-carousel-arrow prev" id="detailModalPrevBtn" onclick="cycleDetailModalImage(-1)" role="button" aria-label="Imagen anterior">‹</span>
                        <span class="prod-carousel-arrow next" id="detailModalNextBtn" onclick="cycleDetailModalImage(1)" role="button" aria-label="Siguiente imagen">›</span>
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

            <!-- Footer Fijo Pinned con Acción -->
            <div class="detail-modal-footer">
                <a id="detailModalEditLink" href="productos.php?action=edit&id=1" class="btn-detail-red">
                    Editar Producto
                </a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
