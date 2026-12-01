<?php
/**
 * D3IEM Soluciones PWA - Sanitización de Entradas y Protección CSRF
 * Previene XSS almacenado/reflejado, inyección de caracteres de control y CSRF.
 */

defined('HARMONY_SECURE_ACCESS') or die('Acceso directo no permitido.');

class HarmonySanitizer {
    /**
     * Escapa caracteres especiales para HTML de forma segura
     */
    public static function escape(?string $value): string {
        return htmlspecialchars((string)($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Sanitiza cadenas de texto eliminando etiquetas y caracteres nulos
     */
    public static function cleanText(?string $input): string {
        $clean = trim((string)($input ?? ''));
        // Eliminar bytes nulos
        $clean = str_replace(chr(0), '', $clean);
        return strip_tags($clean);
    }

    /**
     * Sanitiza y valida correo electrónico
     */
    public static function cleanEmail(?string $email): string {
        $clean = filter_var(trim((string)($email ?? '')), FILTER_SANITIZE_EMAIL);
        return (string)$clean;
    }

    /**
     * Sanitiza enteros
     */
    public static function cleanInt($val, int $default = 0): int {
        $filtered = filter_var($val, FILTER_VALIDATE_INT);
        return ($filtered !== false) ? (int)$filtered : $default;
    }

    /**
     * Sanitiza flotantes/decimales
     */
    public static function cleanFloat($val, float $default = 0.0): float {
        $raw = trim(str_replace(['$', ' '], '', (string)$val));
        if ($raw === '') {
            return $default;
        }
        if (preg_match('/^\d{1,3}(\.\d{3})+(\,\d+)?$/', $raw)) {
            $raw = str_replace('.', '', $raw);
            $raw = str_replace(',', '.', $raw);
        } else {
            $raw = str_replace(',', '.', $raw);
        }
        $filtered = filter_var($raw, FILTER_VALIDATE_FLOAT);
        return ($filtered !== false) ? (float)$filtered : $default;
    }

    /**
     * Genera el token CSRF criptográficamente seguro
     */
    public static function getCsrfToken(): string {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }

    /**
     * Valida el token CSRF utilizando hash_equals para prevenir ataques de tiempo
     */
    public static function verifyCsrf(?string $token): bool {
        if (empty($_SESSION['csrf_token']) || empty($token)) {
            return false;
        }
        return hash_equals($_SESSION['csrf_token'], (string)$token);
    }
}
