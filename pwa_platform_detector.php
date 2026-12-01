<?php
/**
 * Engine PWA Híbrido Reutilizable (PHP)
 * Detección serverside de plataforma (iOS 26 Liquid Glass / Android Material Design 3)
 * Cero parpadeo (zero-FOUC) para servidores LiteSpeed / Hostinger
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

if (!function_exists('get_pwa_platform')) {
    function get_pwa_platform(): string {
        $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
            || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
            || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

        // Permite forzar plataforma en pruebas (?platform=ios o ?platform=android)
        if (!empty($_GET['platform'])) {
            $forced = strtolower(trim((string) $_GET['platform']));
            if ($forced === 'ios' || $forced === 'platform-ios') {
                setcookie('harmony_platform', 'platform-ios', [
                    'expires'  => time() + 86400 * 30,
                    'path'     => '/',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
                return 'platform-ios';
            }
            if ($forced === 'android' || $forced === 'platform-android') {
                setcookie('harmony_platform', 'platform-android', [
                    'expires'  => time() + 86400 * 30,
                    'path'     => '/',
                    'secure'   => $isHttps,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]);
                return 'platform-android';
            }
        }

        if (!empty($_COOKIE['harmony_platform'])) {
            $cookiePlat = $_COOKIE['harmony_platform'];
            if ($cookiePlat === 'platform-ios' || $cookiePlat === 'platform-android') {
                return $cookiePlat;
            }
        }

        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';

        // Detección estricta de iOS (iPhone, iPad, iPod)
        if (preg_match('/iPhone|iPad|iPod|Macintosh.*Mobile/i', $ua)) {
            return 'platform-ios';
        }

        // Por defecto, si es Android o Escritorio, aplicamos Material Design 3
        return 'platform-android';
    }
}

$pwa_platform = get_pwa_platform();
