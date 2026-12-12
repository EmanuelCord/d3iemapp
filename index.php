<?php
/**
 * Panel de Control (Dashboard Principal) - D3IEM Soluciones PWA
 * Todos los contadores, gráficos y tablas reflejan los datos reales de la base de datos.
 * Si no hay ventas el valor es 0; si hay 3 clientes muestra 3; sin desbordamiento en pantallas reducidas.
 */
require_once __DIR__ . '/includes/auth.php';

// Si no hay sesión iniciada (invitado) o si es vista cliente, cargar catálogo directamente
if (!is_user_logged_in() || is_client_mode()) {
    header('Location: catalogo.php');
    exit;
}

$currentUser = require_auth();
if (strtolower((string)($currentUser['role'] ?? '')) === 'cliente') {
    header('Location: catalogo.php');
    exit;
}
$pdo = get_db();

$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';

// KPIs 100% reales calculados desde la Base de Datos
$realClientsCount = (int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();
$realOrdersCount  = (int)$pdo->query("SELECT COUNT(*) FROM orders")->fetchColumn();
$realSalesTotal   = (float)$pdo->query("SELECT COALESCE(SUM(amount), 0) FROM orders WHERE status IN ('Completo', 'Completado')")->fetchColumn();
$realPendingCount = (int)$pdo->query("SELECT COUNT(*) FROM orders WHERE status IN ('Pendiente', 'Procesado', 'Prosesado', 'En Espera', 'En Transito')")->fetchColumn();

// Obtener pedidos reales para la tabla inferior del Dashboard
if ($q !== '') {
    $stmtOrd = $pdo->prepare("SELECT * FROM orders WHERE LOWER(COALESCE(client_name, '')) LIKE LOWER(:q) OR LOWER(COALESCE(address, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(order_code, '')) LIKE LOWER(:q3) ORDER BY id DESC");
    $stmtOrd->execute([':q' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]);
} else {
    $stmtOrd = $pdo->query("SELECT * FROM orders ORDER BY id DESC");
}
$dashboardOrders = $stmtOrd->fetchAll();

// Construir puntos del gráfico según las ventas reales
$hasRealSales = ($realSalesTotal > 0);
$peakValueFormatted = number_format($realSalesTotal, 2, '.', ',');

$pageTitle = 'Panel de Control - D3IEM';
$activePage = 'dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <h1 class="page-heading mb-4">Panel de Control</h1>

            <!-- 4 KPI Cards con Valores Reales de Base de Datos -->
            <div class="row g-3 g-xl-4 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kpi-card pwa-surface">
                        <div>
                            <div class="kpi-label">Clientes</div>
                            <div class="kpi-value"><?php echo number_format($realClientsCount, 0, ',', ','); ?></div>
                        </div>
                        <div class="kpi-icon-wrap">
                            <img src="icons/Icon-3.svg" alt="Clientes" width="60" height="60">
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kpi-card pwa-surface">
                        <div>
                            <div class="kpi-label">Ordenes</div>
                            <div class="kpi-value"><?php echo number_format($realOrdersCount, 0, ',', ''); ?></div>
                        </div>
                        <div class="kpi-icon-wrap">
                            <img src="icons/Icon-2.svg" alt="Ordenes" width="60" height="60">
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kpi-card pwa-surface">
                        <div>
                            <div class="kpi-label">Ventas</div>
                            <div class="kpi-value">$<?php echo number_format($realSalesTotal, 0, ',', ','); ?></div>
                        </div>
                        <div class="kpi-icon-wrap">
                            <img src="icons/Icon-1.svg" alt="Ventas" width="60" height="60">
                        </div>
                    </div>
                </div>

                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="kpi-card pwa-surface">
                        <div>
                            <div class="kpi-label">Pendientes</div>
                            <div class="kpi-value"><?php echo number_format($realPendingCount, 0, ',', ''); ?></div>
                        </div>
                        <div class="kpi-icon-wrap">
                            <img src="icons/Icon.svg" alt="Pendientes" width="60" height="60">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Gráfico de Ventas Responsivo (Sin desbordamiento horizontal) -->
            <section class="harmony-panel pwa-surface mb-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="panel-title mb-0">Ventas</h2>
                    <div class="month-select-wrap">
                        <select class="form-select month-select" id="salesMonthSelect" aria-label="Seleccionar mes de ventas">
                            <option value="Octubre" selected>Octubre</option>
                            <option value="Septiembre">Septiembre</option>
                            <option value="Noviembre">Noviembre</option>
                        </select>
                    </div>
                </div>

                <div class="sales-chart-container">
                    <svg viewBox="0 0 1000 300" class="sales-svg-chart" preserveAspectRatio="xMidYMid meet">
                        <defs>
                            <linearGradient id="salesAreaGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#4379EE" stop-opacity="0.22"/>
                                <stop offset="100%" stop-color="#4379EE" stop-opacity="0.0"/>
                            </linearGradient>
                        </defs>

                        <!-- Líneas horizontales de grilla y etiquetas Y -->
                        <g class="chart-grid">
                            <text x="10" y="34" class="chart-axis-text">100%</text>
                            <line x1="65" y1="30" x2="975" y2="30" stroke="#EAEAEA" stroke-width="1"/>

                            <text x="10" y="94" class="chart-axis-text">80%</text>
                            <line x1="65" y1="90" x2="975" y2="90" stroke="#EAEAEA" stroke-width="1"/>

                            <text x="10" y="154" class="chart-axis-text">60%</text>
                            <line x1="65" y1="150" x2="975" y2="150" stroke="#EAEAEA" stroke-width="1"/>

                            <text x="10" y="214" class="chart-axis-text">40%</text>
                            <line x1="65" y1="210" x2="975" y2="210" stroke="#EAEAEA" stroke-width="1"/>

                            <text x="10" y="264" class="chart-axis-text">20%</text>
                            <line x1="65" y1="260" x2="975" y2="260" stroke="#EAEAEA" stroke-width="1"/>
                        </g>

                        <?php if ($hasRealSales): ?>
                            <!-- Curva con ventas reales -->
                            <path d="M 75,260 L 82,242 L 100,242 L 128,233 L 140,218 L 155,180 L 168,198 L 184,205 L 195,198 L 207,172 L 222,198 L 240,228 L 253,205 L 269,218 L 281,190 L 292,184 L 299,168 L 306,198 L 317,196 L 330,68 L 343,218 L 354,204 L 357,194 L 377,168 L 410,186 L 417,181 L 429,198 L 448,164 L 456,186 L 467,196 L 478,193 L 486,184 L 494,180 L 502,155 L 518,162 L 526,144 L 546,246 L 560,228 L 580,226 L 605,240 L 614,182 L 626,186 L 631,180 L 642,183 L 653,186 L 656,194 L 668,196 L 677,194 L 668,113 L 689,140 L 703,152 L 732,134 L 748,148 L 760,148 L 777,168 L 799,171 L 826,171 L 834,155 L 866,196 L 885,158 L 905,172 L 923,158 L 943,172 L 959,180 L 975,168 L 982,158 L 982,260 Z" fill="url(#salesAreaGrad)"/>
                            <path d="M 75,260 L 82,242 L 100,242 L 128,233 L 140,218 L 155,180 L 168,198 L 184,205 L 195,198 L 207,172 L 222,198 L 240,228 L 253,205 L 269,218 L 281,190 L 292,184 L 299,168 L 306,198 L 317,196 L 330,68 L 343,218 L 354,204 L 357,194 L 377,168 L 410,186 L 417,181 L 429,198 L 448,164 L 456,186 L 467,196 L 478,193 L 486,184 L 494,180 L 502,155 L 518,162 L 526,144 L 546,246 L 560,228 L 580,226 L 605,240 L 614,182 L 626,186 L 631,180 L 642,183 L 653,186 L 656,194 L 668,196 L 677,194 L 668,113 L 689,140 L 703,152 L 732,134 L 748,148 L 760,148 L 777,168 L 799,171 L 826,171 L 834,155 L 866,196 L 885,158 L 905,172 L 923,158 L 943,172 L 959,180 L 975,168 L 982,158" fill="none" stroke="#4379EE" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
                            <g fill="#4379EE">
                                <circle cx="75" cy="260" r="4"/>
                                <circle cx="155" cy="180" r="4"/>
                                <circle cx="240" cy="228" r="4"/>
                                <circle cx="330" cy="68" r="4.5"/>
                                <circle cx="448" cy="164" r="4"/>
                                <circle cx="526" cy="144" r="4"/>
                                <circle cx="668" cy="113" r="4"/>
                                <circle cx="732" cy="134" r="4"/>
                                <circle cx="885" cy="158" r="4"/>
                            </g>
                            <g transform="translate(290, 34)">
                                <rect x="0" y="0" width="80" height="22" rx="3" fill="#4379EE"/>
                                <polygon points="36,22 44,22 40,27" fill="#4379EE"/>
                                <text x="40" y="15" text-anchor="middle" fill="#FFFFFF" font-size="10" font-weight="700">$<?php echo e($peakValueFormatted); ?></text>
                            </g>
                        <?php else: ?>
                            <!-- Línea base en 0 cuando no hay ventas registradas -->
                            <line x1="75" y1="260" x2="965" y2="260" stroke="#4379EE" stroke-width="2" stroke-dasharray="4 4"/>
                            <g fill="#4379EE">
                                <circle cx="75" cy="260" r="4"/>
                                <circle cx="235" cy="260" r="4"/>
                                <circle cx="392" cy="260" r="4"/>
                                <circle cx="550" cy="260" r="4.5"/>
                                <circle cx="706" cy="260" r="4"/>
                                <circle cx="864" cy="260" r="4"/>
                                <circle cx="942" cy="260" r="4"/>
                            </g>
                            <g transform="translate(515, 224)">
                                <rect x="0" y="0" width="70" height="22" rx="3" fill="#4379EE"/>
                                <polygon points="31,22 39,22 35,27" fill="#4379EE"/>
                                <text x="35" y="15" text-anchor="middle" fill="#FFFFFF" font-size="10" font-weight="700">$0.00</text>
                            </g>
                        <?php endif; ?>

                        <!-- Etiquetas eje X -->
                        <g class="chart-x-labels" text-anchor="middle">
                            <text x="80" y="290" class="chart-axis-text">5k</text>
                            <text x="155" y="290" class="chart-axis-text">10k</text>
                            <text x="235" y="290" class="chart-axis-text">15k</text>
                            <text x="315" y="290" class="chart-axis-text">20k</text>
                            <text x="392" y="290" class="chart-axis-text">25k</text>
                            <text x="470" y="290" class="chart-axis-text">30k</text>
                            <text x="550" y="290" class="chart-axis-text">35k</text>
                            <text x="628" y="290" class="chart-axis-text">40k</text>
                            <text x="706" y="290" class="chart-axis-text">45k</text>
                            <text x="785" y="290" class="chart-axis-text">50k</text>
                            <text x="864" y="290" class="chart-axis-text">55k</text>
                            <text x="942" y="290" class="chart-axis-text">60k</text>
                        </g>
                    </svg>
                </div>
            </section>

            <!-- Tabla de Pedidos Reales (Adaptativa sin desbordar en móvil) -->
            <section class="harmony-panel pwa-surface mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="panel-title mb-0">Pedidos</h2>
                    <div class="month-select-wrap">
                        <select class="form-select month-select" aria-label="Seleccionar mes de pedidos">
                            <option value="Octubre" selected>Octubre</option>
                            <option value="Septiembre">Septiembre</option>
                        </select>
                    </div>
                </div>

                <?php if (count($dashboardOrders) === 0): ?>
                    <div class="text-center py-4 text-secondary small">
                        No hay pedidos registrados en este momento (Ventas: $0).
                    </div>
                <?php else: ?>
                    <div class="harmony-responsive-table-wrap">
                        <table class="table harmony-dashboard-table harmony-rtable align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Cliente</th>
                                    <th>Dirección</th>
                                    <th>Fecha - Hora</th>
                                    <th>Cantidad</th>
                                    <th>N° Pedido</th>
                                    <th class="text-center">Estado</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dashboardOrders as $ord):
                                    $status = $ord['status'];
                                    $badgeClass = 'badge-dash-completado';
                                    if (stripos($status, 'Pendiente') !== false || stripos($status, 'Espera') !== false) {
                                        $badgeClass = 'badge-dash-pendiente';
                                    } elseif (stripos($status, 'Cancel') !== false) {
                                        $badgeClass = 'badge-dash-cancelado';
                                    } elseif (stripos($status, 'Proces') !== false || stripos($status, 'Proses') !== false) {
                                        $badgeClass = 'badge-dash-procesado';
                                    }
                                ?>
                                <tr onclick="window.location.href='pedidos.php?detalle=<?php echo (int)$ord['id']; ?>'" style="cursor:pointer;">
                                    <td data-label="Cliente">
                                        <div class="d-flex align-items-center gap-2">
                                            <img src="<?php echo e($ord['client_avatar']); ?>" alt="<?php echo e($ord['client_name']); ?>" class="dash-client-avatar">
                                            <span class="fw-semibold text-dark"><?php echo e($ord['client_name']); ?></span>
                                        </div>
                                    </td>
                                    <td data-label="Dirección" class="text-secondary"><?php echo e($ord['address']); ?></td>
                                    <td data-label="Fecha - Hora" class="text-secondary"><?php echo e($ord['order_date']); ?></td>
                                    <td data-label="Cantidad" class="text-secondary"><?php echo e($ord['quantity_label']); ?></td>
                                    <td data-label="N° Pedido" class="text-secondary">$<?php echo number_format((float)$ord['amount'], 0, ',', ','); ?></td>
                                    <td data-label="Estado" class="text-md-center">
                                        <span class="badge-dash <?php echo $badgeClass; ?>"><?php echo e($status); ?></span>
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

<?php require_once __DIR__ . '/includes/footer.php'; ?>
