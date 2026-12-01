<?php
/**
 * D3IEM Soluciones PWA - Anti-Brute Force & Rate Limiter
 * Protege formularios críticos contra ataques de fuerza bruta automatizados y credential stuffing.
 */

defined('HARMONY_SECURE_ACCESS') or die('Acceso directo no permitido.');

class HarmonyRateLimiter {
    private static string $storageDir = __DIR__ . '/../../data/ratelimit';

    private static function getStorageDir(): string {
        if (getenv('VERCEL')) {
            return rtrim(sys_get_temp_dir(), '/\\') . '/d3iem_ratelimit';
        }
        return self::$storageDir;
    }

    /**
     * Verifica si una IP ha excedido el límite de intentos para una acción dada.
     * 
     * @param string $action Nombre de la acción (ej. 'login', 'register')
     * @param int $maxAttempts Intentos máximos permitidos dentro de la ventana de tiempo
     * @param int $windowSeconds Ventana de tiempo en segundos (ej. 300 = 5 minutos)
     * @return bool True si está dentro del límite permitido, False si debe bloquearse
     */
    public static function check(string $action, int $maxAttempts = 8, int $windowSeconds = 300): bool {
        self::ensureDirectory();

        $ip = preg_replace('/[^a-zA-Z0-9_\-\.\:]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $key = md5($action . '_' . $ip);
        $file = self::getStorageDir() . '/' . $key . '.json';

        $now = time();
        $data = ['attempts' => 0, 'first_attempt' => $now];

        if (file_exists($file)) {
            $content = @file_get_contents($file);
            $parsed = json_decode((string)$content, true);
            if (is_array($parsed) && isset($parsed['first_attempt'])) {
                if ($now - $parsed['first_attempt'] < $windowSeconds) {
                    $data = $parsed;
                }
            }
        }

        if ($data['attempts'] >= $maxAttempts) {
            return false;
        }

        return true;
    }

    /**
     * Registra un intento (ej. login fallido)
     */
    public static function recordAttempt(string $action, int $windowSeconds = 300): void {
        self::ensureDirectory();

        $ip = preg_replace('/[^a-zA-Z0-9_\-\.\:]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $key = md5($action . '_' . $ip);
        $file = self::getStorageDir() . '/' . $key . '.json';

        $now = time();
        $data = ['attempts' => 1, 'first_attempt' => $now];

        if (file_exists($file)) {
            $content = @file_get_contents($file);
            $parsed = json_decode((string)$content, true);
            if (is_array($parsed) && isset($parsed['first_attempt'])) {
                if ($now - $parsed['first_attempt'] < $windowSeconds) {
                    $data['attempts'] = (int)$parsed['attempts'] + 1;
                    $data['first_attempt'] = (int)$parsed['first_attempt'];
                }
            }
        }

        @file_put_contents($file, json_encode($data), LOCK_EX);
    }

    /**
     * Limpia los intentos cuando una acción es exitosa (ej. login correcto)
     */
    public static function clear(string $action): void {
        $ip = preg_replace('/[^a-zA-Z0-9_\-\.\:]/', '', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
        $key = md5($action . '_' . $ip);
        $file = self::getStorageDir() . '/' . $key . '.json';
        if (file_exists($file)) {
            @unlink($file);
        }
    }

    private static function ensureDirectory(): void {
        $dir = self::getStorageDir();
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
            if (!getenv('VERCEL')) {
                @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
            }
        }
    }
}
