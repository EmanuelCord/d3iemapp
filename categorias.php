<?php
/**
 * Gestión de Categorías y Subcategorías - D3IEM Soluciones PWA
 * Réplica fiel de la vista mockups/Productos - categorias.png
 * - Botón "Editar Categorías" desde Productos.
 * - Tabla con dos columnas: "Categorías" y "Subcategoría" y líneas divisorias horizontales.
 * - Pastillas verdes para Categorías (#CCF0EB / #00B69B) con botones circulares verdes (-) arriba y (+) abajo.
 * - Pastillas moradas para Subcategorías (#E0D4FC / #6226EF) con botón circular morado (-) al lado y (+) al final.
 * - Popup flotante "Agregar Nueva" con input redondeado y botón rojo "Guardar".
 * - Botón rojo "Actualizar" que persiste los cambios en la base de datos.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_admin();
$pdo = get_db();

// Procesar guardado o actualización de Categorías y Subcategorías vía AJAX o POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        if ($postAction === 'save_all_categories') {
            $rawJson = $_POST['categories_json'] ?? '';
            $catsData = json_decode($rawJson, true);
            $success = false;
            if (is_array($catsData)) {
                $success = save_categories_structure($pdo, $catsData);
            }

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok'      => $success,
                    'message' => $success ? 'Categorías y subcategorías actualizadas correctamente.' : 'Error al guardar categorías.'
                ]);
                exit;
            }

            header('Location: categorias.php?saved=' . ($success ? '1' : '0'));
            exit;
        }
    }
}

$categoriesStructure = get_categories_structure($pdo);
$pageTitle = 'Categorías - D3IEM';
$activePage = 'categorias';
require_once __DIR__ . '/includes/header.php';
?>
<style>
/* Estilos críticos de Categorías (réplica 100% de mockups/Productos - categorias.png) */
.cat-table-panel {
    background: #ffffff;
    border-radius: 16px;
    border: 1px solid #EBECEF;
    min-height: 580px;
    position: relative;
    overflow: visible;
}
.cat-table-header {
    display: flex;
    align-items: center;
    padding: 18px 28px 14px 28px;
    border-bottom: 1px solid #EBECEF;
    font-size: 14px;
    font-weight: 700;
    color: #202224;
}
.cat-col-left {
    width: 210px;
    min-width: 190px;
    flex-shrink: 0;
}
.cat-col-right {
    flex-grow: 1;
}
.cat-top-plus-row {
    display: flex;
    align-items: center;
    padding: 14px 28px;
    border-bottom: 1px solid #EBECEF;
}
.cat-top-plus-inner {
    width: 110px;
    display: flex;
    justify-content: center;
}
.cat-row-item {
    display: flex;
    align-items: center;
    padding: 12px 28px;
    border-bottom: 1px solid #EBECEF;
    flex-wrap: wrap;
    gap: 12px 0;
}
.cat-left-stack {
    display: inline-flex;
    flex-direction: column;
    align-items: center;
    gap: 5px;
    min-width: 110px;
}
.cat-left-middle {
    display: inline-flex;
    align-items: center;
    gap: 8px;
}
.pill-category-green {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #CCF0EB !important;
    color: #00B69B !important;
    font-weight: 700;
    font-size: 12.5px;
    padding: 6px 18px;
    border-radius: 6px;
    min-width: 105px;
    text-align: center;
    line-height: 1.25;
}
.pill-subcategory-purple {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background-color: #E0D4FC !important;
    color: #6226EF !important;
    font-weight: 700;
    font-size: 12.5px;
    padding: 6px 16px;
    border-radius: 6px;
    text-align: center;
    line-height: 1.25;
}
.subcat-item-pair {
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.cat-circle-btn {
    width: 19px;
    height: 19px;
    border-radius: 50% !important;
    border: none !important;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 12px;
    font-weight: 800;
    line-height: 1;
    cursor: pointer;
    padding: 0;
    transition: transform 0.15s ease, filter 0.15s ease;
    flex-shrink: 0;
}
.cat-circle-btn:hover {
    transform: scale(1.14);
    filter: brightness(0.95);
}
.cat-circle-btn-green {
    background-color: #CCF0EB !important;
    color: #00B69B !important;
}
.cat-circle-btn-purple {
    background-color: #E0D4FC !important;
    color: #6226EF !important;
}
.popup-add-card {
    position: absolute;
    z-index: 1055;
    width: 480px;
    max-width: calc(100vw - 40px);
    background: #ffffff;
    border-radius: 14px;
    padding: 18px 22px;
    border: 1px solid #EBECEF;
    box-shadow: 0 12px 34px rgba(0, 0, 0, 0.12);
}
.popup-add-title {
    font-size: 14px;
    font-weight: 700;
    color: #202224;
}
.popup-add-input {
    border-radius: 50px !important;
    background-color: #F5F6FA !important;
    border: 1px solid #D5D5D5 !important;
    font-size: 13px !important;
    padding: 9px 18px !important;
    color: #202224 !important;
}
.popup-add-input:focus {
    background-color: #ffffff !important;
    border-color: #E60000 !important;
    box-shadow: 0 0 0 3px rgba(230, 0, 0, 0.1) !important;
}
.popup-add-save-btn {
    border-radius: 10px !important;
    padding: 9px 28px !important;
    font-size: 13.5px !important;
    font-weight: 700 !important;
}
.btn-edit-cat-ghost {
    background: transparent;
    border: none;
    color: #888;
    font-size: 12.5px;
    font-weight: 600;
    padding: 6px 12px;
    opacity: 0.7;
}
@media (max-width: 767.98px) {
    .cat-table-header, .cat-row-item, .cat-top-plus-row {
        padding-left: 16px;
        padding-right: 16px;
    }
    .cat-col-left {
        width: 100%;
    }
}
</style>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <!-- Cabecera de la Vista Categorías -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div class="d-flex align-items-center gap-3">
                    <h1 class="page-heading mb-0">Categorías</h1>
                </div>

                <div class="d-flex align-items-center gap-3">
                    <span class="btn-edit-cat-ghost d-none d-sm-inline">Editar Categorías</span>
                    <button type="button" class="btn-harmony-red px-4" id="btnActualizarCategorias" onclick="saveCategoriesToServer()" style="border-radius: 6px; min-width: 125px;">
                        Actualizar
                    </button>
                </div>
            </div>

            <!-- Toast / Alerta de Guardado Exitoso -->
            <div id="catSaveAlert" class="alert alert-success alert-dismissible fade show d-none" role="alert">
                <span id="catSaveAlertText">Categorías y subcategorías actualizadas correctamente.</span>
                <button type="button" class="btn-close" onclick="document.getElementById('catSaveAlert').classList.add('d-none')"></button>
            </div>

            <?php if (isset($_GET['saved']) && $_GET['saved'] === '1'): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                Categorías y subcategorías guardadas correctamente en la base de datos.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>

            <!-- Panel Principal de Categorías y Subcategorías (Réplica fiel de mockups/Productos - categorias.png) -->
            <div class="cat-table-panel harmony-panel pwa-surface">
                <input type="hidden" id="categoriesCsrfToken" value="<?php echo e(get_csrf_token()); ?>">

                <!-- Encabezado de Columnas: Categorías | Subcategoría -->
                <div class="cat-table-header">
                    <div class="cat-col-left">Categorías</div>
                    <div class="cat-col-right">Subcategoría</div>
                </div>

                <!-- Fila Superior con Botón (+) verde centrado bajo Categorías -->
                <div class="cat-top-plus-row">
                    <div class="cat-top-plus-inner">
                        <button
                            type="button"
                            class="cat-circle-btn cat-circle-btn-green"
                            onclick="openAddPopup('category', '', this)"
                            title="Agregar nueva categoría"
                            aria-label="Agregar categoría"
                        >+</button>
                    </div>
                </div>

                <!-- Lista de Filas de Categorías -->
                <div id="categoriesListWrap">
                    <?php foreach ($categoriesStructure as $catName => $subsList): ?>
                    <div class="cat-row-item" data-cat-name="<?php echo e($catName); ?>">
                        <!-- Columna Categoría: botón (-) verde arriba, pastilla verde en medio, botón (+) verde abajo -->
                        <div class="cat-col-left">
                            <div class="cat-left-middle">
                                <div class="cat-left-stack">
                                    <button
                                        type="button"
                                        class="cat-circle-btn cat-circle-btn-green"
                                        onclick="removeCategory(this.closest('.cat-row-item')?.dataset.catName || '')"
                                        title="Eliminar categoría <?php echo e($catName); ?>"
                                        aria-label="Eliminar categoría"
                                    >−</button>

                                    <span class="pill-category-green">
                                        <span class="pill-cat-text"><?php echo e($catName); ?></span>
                                    </span>

                                    <button
                                        type="button"
                                        class="cat-circle-btn cat-circle-btn-green"
                                        onclick="openAddPopup('category', '', this)"
                                        title="Agregar nueva categoría"
                                        aria-label="Agregar categoría"
                                    >+</button>
                                </div>

                                <!-- Botón (+) morado a la derecha de la pastilla verde -->
                                <button
                                    type="button"
                                    class="cat-circle-btn cat-circle-btn-purple"
                                    onclick="openAddPopup('subcategory', this.closest('.cat-row-item')?.dataset.catName || '', this)"
                                    title="Añadir subcategoría a <?php echo e($catName); ?>"
                                    aria-label="Añadir subcategoría"
                                >+</button>
                            </div>
                        </div>

                        <!-- Columna Subcategoría: Pastillas Moradas + Botón (-) morado + Botón (+) morado al final -->
                        <div class="cat-col-right">
                            <div class="d-flex flex-wrap align-items-center gap-2 subcategories-pill-box" data-cat="<?php echo e($catName); ?>">
                                <?php if (is_array($subsList)): foreach ($subsList as $subName): ?>
                                    <span class="subcat-item-pair" data-sub-name="<?php echo e($subName); ?>">
                                        <span class="pill-subcategory-purple">
                                            <span class="pill-subcat-text"><?php echo e($subName); ?></span>
                                        </span>
                                        <button
                                            type="button"
                                            class="cat-circle-btn cat-circle-btn-purple"
                                            onclick="removeSubcategory(this.closest('.subcategories-pill-box')?.dataset.cat || '', this.closest('.subcat-item-pair')?.dataset.subName || '')"
                                            title="Eliminar subcategoría <?php echo e($subName); ?>"
                                            aria-label="Eliminar subcategoría"
                                        >−</button>
                                    </span>
                                <?php endforeach; endif; ?>

                                <!-- Botón (+) morado al final de las subcategorías -->
                                <button
                                    type="button"
                                    class="cat-circle-btn cat-circle-btn-purple subcat-plus-end"
                                    onclick="openAddPopup('subcategory', this.closest('.subcategories-pill-box')?.dataset.cat || '', this)"
                                    title="Añadir subcategoría a <?php echo e($catName); ?>"
                                    aria-label="Añadir subcategoría"
                                >+</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- POPUP FLOTANTE "Agregar Nueva" (Réplica fiel de mockups/Productos - categorias.png) -->
                <div id="popupAddCard" class="popup-add-card pwa-surface d-none">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4 class="popup-add-title mb-0" id="popupAddTitle">Agregar Nueva</h4>
                        <button type="button" class="btn-close" style="font-size: 10px;" onclick="closeAddPopup()" aria-label="Cerrar"></button>
                    </div>
                    <div class="d-flex flex-wrap flex-sm-nowrap align-items-center gap-3">
                        <input
                            type="text"
                            id="popupAddInput"
                            class="form-control popup-add-input flex-grow-1"
                            placeholder="Escribe nueva categoría o subcategoría..."
                            autocomplete="off"
                            onkeydown="if(event.key==='Enter'){event.preventDefault();submitAddPopup();}"
                        >
                        <button type="button" class="btn-harmony-red popup-add-save-btn flex-shrink-0" onclick="submitAddPopup()">
                            Guardar
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>
</div>

<script>
// Estado de la estructura de categorías en memoria del cliente
let clientCategoriesData = <?php echo json_encode($categoriesStructure, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?> || {};
let activePopupTargetType = 'category'; // 'category' o 'subcategory'
let activePopupTargetCategory = '';
let activeTriggerButton = null;

/**
 * Abre el popup flotante para añadir categoría o subcategoría
 */
function openAddPopup(targetType, categoryName, triggerBtn) {
    activePopupTargetType = targetType;
    activePopupTargetCategory = categoryName || '';
    activeTriggerButton = triggerBtn;

    const popup = document.getElementById('popupAddCard');
    const titleEl = document.getElementById('popupAddTitle');
    const inputEl = document.getElementById('popupAddInput');

    if (!popup || !inputEl) return;

    if (titleEl) {
        titleEl.textContent = 'Agregar Nueva';
    }

    inputEl.value = '';
    inputEl.placeholder = 'Escribe nueva categoría o subcategoría...';

    popup.classList.remove('d-none');
    if (triggerBtn) {
        const rect = triggerBtn.getBoundingClientRect();
        const panel = document.querySelector('.cat-table-panel');
        const containerRect = panel.getBoundingClientRect();

        let top = (rect.bottom - containerRect.top) + 6;
        let left = (rect.left - containerRect.left) + 24;

        if (left + 480 > containerRect.width) {
            left = Math.max(16, containerRect.width - 495);
        }
        if (left < 16) left = 16;

        popup.style.top = top + 'px';
        popup.style.left = left + 'px';
    }

    setTimeout(() => {
        inputEl.focus();
    }, 40);
}

/**
 * Cierra el popup flotante
 */
function closeAddPopup() {
    const popup = document.getElementById('popupAddCard');
    if (popup) popup.classList.add('d-none');
    activePopupTargetType = 'category';
    activePopupTargetCategory = '';
    activeTriggerButton = null;
}

/**
 * Procesa la acción de guardar en el popup y persiste automáticamente en BD
 */
function submitAddPopup() {
    const inputEl = document.getElementById('popupAddInput');
    if (!inputEl) return;

    const val = inputEl.value.trim();
    if (val === '') {
        inputEl.focus();
        return;
    }

    if (activePopupTargetType === 'category') {
        if (!clientCategoriesData[val]) {
            clientCategoriesData[val] = [];
            renderNewCategoryRow(val);
        }
    } else if (activePopupTargetType === 'subcategory') {
        const catName = activePopupTargetCategory;
        if (catName && clientCategoriesData[catName]) {
            if (!clientCategoriesData[catName].includes(val)) {
                clientCategoriesData[catName].push(val);
                renderNewSubcategoryPill(catName, val);
            }
        }
    }

    closeAddPopup();
    saveCategoriesSilently();
}

/**
 * Renderiza dinámicamente una nueva fila de categoría en la tabla
 */
function renderNewCategoryRow(catName) {
    const listWrap = document.getElementById('categoriesListWrap');
    if (!listWrap) return;

    const row = document.createElement('div');
    row.className = 'cat-row-item';
    row.setAttribute('data-cat-name', catName);

    row.innerHTML = `
        <div class="cat-col-left">
            <div class="cat-left-middle">
                <div class="cat-left-stack">
                    <button type="button" class="cat-circle-btn cat-circle-btn-green" onclick="removeCategory(this.closest('.cat-row-item')?.dataset.catName || '')" title="Eliminar categoría">−</button>
                    <span class="pill-category-green">
                        <span class="pill-cat-text">${escapeHtml(catName)}</span>
                    </span>
                    <button type="button" class="cat-circle-btn cat-circle-btn-green" onclick="openAddPopup('category', '', this)" title="Agregar nueva categoría">+</button>
                </div>
                <button type="button" class="cat-circle-btn cat-circle-btn-purple" onclick="openAddPopup('subcategory', this.closest('.cat-row-item')?.dataset.catName || '', this)" title="Añadir subcategoría">+</button>
            </div>
        </div>
        <div class="cat-col-right">
            <div class="d-flex flex-wrap align-items-center gap-2 subcategories-pill-box" data-cat="${escapeHtml(catName)}">
                <button type="button" class="cat-circle-btn cat-circle-btn-purple subcat-plus-end" onclick="openAddPopup('subcategory', this.closest('.subcategories-pill-box')?.dataset.cat || '', this)" title="Añadir subcategoría">+</button>
            </div>
        </div>
    `;

    listWrap.appendChild(row);
}

/**
 * Renderiza dinámicamente una pastilla morada de subcategoría con su botón (-) externo
 */
function renderNewSubcategoryPill(catName, subName) {
    const box = document.querySelector(`.subcategories-pill-box[data-cat="${CSS.escape(catName)}"]`);
    if (!box) return;

    const pair = document.createElement('span');
    pair.className = 'subcat-item-pair';
    pair.setAttribute('data-sub-name', subName);
    pair.innerHTML = `
        <span class="pill-subcategory-purple">
            <span class="pill-subcat-text">${escapeHtml(subName)}</span>
        </span>
        <button type="button" class="cat-circle-btn cat-circle-btn-purple" onclick="removeSubcategory(this.closest('.subcategories-pill-box')?.dataset.cat || '', this.closest('.subcat-item-pair')?.dataset.subName || '')" title="Eliminar subcategoría">−</button>
    `;

    const plusBtn = box.querySelector('.subcat-plus-end');
    if (plusBtn) {
        box.insertBefore(pair, plusBtn);
    } else {
        box.appendChild(pair);
    }
}

/**
 * Elimina una categoría completa
 */
function removeCategory(catName) {
    if (clientCategoriesData[catName]) {
        delete clientCategoriesData[catName];
    }
    const row = document.querySelector(`.cat-row-item[data-cat-name="${CSS.escape(catName)}"]`);
    if (row) row.remove();
    saveCategoriesSilently();
}

/**
 * Elimina una subcategoría de una categoría
 */
function removeSubcategory(catName, subName) {
    if (clientCategoriesData[catName]) {
        clientCategoriesData[catName] = clientCategoriesData[catName].filter(s => s !== subName);
    }
    const box = document.querySelector(`.subcategories-pill-box[data-cat="${CSS.escape(catName)}"]`);
    if (box) {
        const pair = box.querySelector(`.subcat-item-pair[data-sub-name="${CSS.escape(subName)}"]`);
        if (pair) pair.remove();
    }
    saveCategoriesSilently();
}

/**
 * Guardado silencioso automático al añadir o quitar categorías/subcategorías
 */
function saveCategoriesSilently() {
    const csrfToken = document.getElementById('categoriesCsrfToken')?.value || '';
    const formData = new FormData();
    formData.append('csrf_token', csrfToken);
    formData.append('post_action', 'save_all_categories');
    formData.append('categories_json', JSON.stringify(clientCategoriesData));

    fetch('categorias.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    }).catch(() => {});
}

/**
 * Guarda todas las categorías y subcategorías en el servidor
 */
function saveCategoriesToServer() {
    const btn = document.getElementById('btnActualizarCategorias');
    const csrfToken = document.getElementById('categoriesCsrfToken')?.value || '';

    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Guardando...';
    }

    const formData = new FormData();
    formData.append('csrf_token', csrfToken);
    formData.append('post_action', 'save_all_categories');
    formData.append('categories_json', JSON.stringify(clientCategoriesData));

    fetch('categorias.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Actualizar';
        }
        const alertBox = document.getElementById('catSaveAlert');
        const alertText = document.getElementById('catSaveAlertText');
        if (alertBox && alertText) {
            alertText.textContent = data.message || 'Categorías actualizadas correctamente.';
            alertBox.classList.remove('d-none');
            setTimeout(() => {
                alertBox.classList.add('d-none');
            }, 3500);
        }
    })
    .catch(err => {
        console.error('Error guardando categorías:', err);
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Actualizar';
        }
        alert('Ocurrió un error al guardar las categorías.');
    });
}

function escapeHtml(text) {
    return String(text)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function escapeJsString(str) {
    return String(str)
        .replace(/\\/g, '\\\\')
        .replace(/'/g, "\\'")
        .replace(/"/g, '\\"')
        .replace(/\r/g, '\\r')
        .replace(/\n/g, '\\n')
        .replace(/</g, '\\u003C')
        .replace(/>/g, '\\u003E');
}

// Cerrar popup al presionar ESC o hacer clic fuera
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') closeAddPopup();
});

document.addEventListener('click', (e) => {
    const popup = document.getElementById('popupAddCard');
    if (!popup || popup.classList.contains('d-none')) return;
    if (!popup.contains(e.target) && (!activeTriggerButton || !activeTriggerButton.contains(e.target))) {
        closeAddPopup();
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
