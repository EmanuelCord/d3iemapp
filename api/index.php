<?php
/**
 * Vercel PHP Front-Controller Router
 * Enruta las peticiones hacia los archivos PHP raíz de D3IEM Soluciones.
 */

$rootDir = dirname(__DIR__);
chdir($rootDir);

$allowedRoutes = [
    'catalogo.php',
    'productos.php',
    'categorias.php',
    'carrito.php',
    'pedidos.php',
    'seguimiento_pedidos.php',
    'stock.php',
    'clientes.php',
    'configuracion.php',
    'mensajes.php',
    'punto_venta.php',
    'index.php',
    'login.php',
    'registro.php',
    'recuperar.php',
    'logout.php',
];

$route = isset($_GET['__route']) ? basename((string)$_GET['__route']) : 'catalogo.php';
unset($_GET['__route']);

if (!in_array($route, $allowedRoutes, true) || !is_file($rootDir . '/' . $route)) {
    $route = 'catalogo.php';
}

$_SERVER['PHP_SELF'] = '/' . $route;
$_SERVER['SCRIPT_NAME'] = '/' . $route;
$_SERVER['SCRIPT_FILENAME'] = $rootDir . '/' . $route;

require $rootDir . '/' . $route;
