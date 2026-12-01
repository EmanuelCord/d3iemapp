<?php
/**
 * D3IEM Soluciones PWA - Núcleo de Inicialización y Seguridad (Bootstrap)
 * Centraliza la inicialización de sesiones OWASP, el firewall WAF y los encabezados de seguridad.
 */

if (!defined('HARMONY_SECURE_ACCESS')) {
    define('HARMONY_SECURE_ACCESS', true);
}

// 1. Configuración Segura de Sesiones PHP (Debe ejecutarse antes de enviar encabezados)
function start_secure_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https') ||
            (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443)
        );

        if (!headers_sent()) {
            ini_set('session.use_only_cookies', '1');
            ini_set('session.cookie_httponly', '1');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_secure', $isHttps ? '1' : '0');

            session_set_cookie_params([
                'lifetime' => 86400 * 7,
                'path'     => '/',
                'domain'   => '',
                'secure'   => $isHttps,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);

            session_name('D3IEM_SESSID');
        }
        @session_start();
    }

    // Conmutador de vista exclusivo para administradores autenticados
    if (isset($_GET['switch_view'])) {
        $sessRole = strtolower((string)($_SESSION['role'] ?? ''));
        $isSessAdmin = !empty($_SESSION['user_id'])
            && empty($_SESSION['client_id'])
            && in_array($sessRole, ['admin', 'master admin'], true);
        if ($isSessAdmin) {
            $reqView = strtolower(trim((string)$_GET['switch_view']));
            if ($reqView === 'cliente') {
                $_SESSION['view_mode'] = 'cliente';
            } elseif ($reqView === 'admin') {
                $_SESSION['view_mode'] = 'admin';
            }
        }
    }
}

start_secure_session();

// 2. Envío preventivo de Encabezados de Seguridad y Anti-Caché (Defense-in-Depth + Hostinger LiteSpeed)
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('X-XSS-Protection: 1; mode=block');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: geolocation=(), camera=(), microphone=()');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    header('Expires: 0');
    header('X-LiteSpeed-Cache-Control: no-cache');
}

// 3. Carga de módulos de seguridad
require_once __DIR__ . '/Security/Firewall.php';
require_once __DIR__ . '/Security/RateLimiter.php';
require_once __DIR__ . '/Security/Sanitizer.php';
require_once __DIR__ . '/Config/database.php';

// Inicializar token CSRF seguro en sesión
HarmonySanitizer::getCsrfToken();

// 4. Inspección activa contra ataques automatizados y bots
HarmonyFirewall::inspect();

// 5. Helpers globales limpios
function e(?string $value): string {
    return HarmonySanitizer::escape($value);
}

function sanitize_text(?string $input): string {
    return HarmonySanitizer::cleanText($input);
}

function sanitize_email(?string $email): string {
    return HarmonySanitizer::cleanEmail($email);
}

function sanitize_int($val, int $default = 0): int {
    return HarmonySanitizer::cleanInt($val, $default);
}

function sanitize_float($val, float $default = 0.0): float {
    return HarmonySanitizer::cleanFloat($val, $default);
}

function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . e(HarmonySanitizer::getCsrfToken()) . '">';
}

function get_csrf_token(): string {
    return HarmonySanitizer::getCsrfToken();
}

function verify_csrf(?string $token): bool {
    return HarmonySanitizer::verifyCsrf($token);
}

if (!function_exists('get_db')) {
    function get_db(): PDO {
        return HarmonyDatabase::getConnection();
    }
}
