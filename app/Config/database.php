<?php
/**
 * D3IEM Soluciones PWA - Configuración Segura de Base de Datos
 * Conexión PDO con prepared statements obligatorios, emulación deshabilitada y UTF-8mb4.
 */

defined('HARMONY_SECURE_ACCESS') or die('Acceso directo no permitido.');

class HarmonyDatabase {
    private static ?PDO $instance = null;

    public static function getConnection(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $localEnvFile = __DIR__ . '/../../data/.env.php';
        if (is_file($localEnvFile)) {
            $envCfg = @include $localEnvFile;
            if (is_array($envCfg)) {
                foreach ($envCfg as $ek => $ev) {
                    if (is_string($ek) && $ek !== '' && is_scalar($ev) && getenv($ek) === false) {
                        @putenv($ek . '=' . (string)$ev);
                    }
                }
            }
        }

        $reqHost = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        $isVercelEnv = (bool)getenv('VERCEL');
        $defaultDriver = ($isVercelEnv || $reqHost === '' || preg_match('/(\.alwaysdata\.net|\.freedev\.app|\.vercel\.app|^localhost$|^127\.0\.0\.1$)/i', $reqHost))
            ? 'sqlite'
            : 'mysql';

        $driver = getenv('D3IEM_DB_DRIVER') ?: (getenv('HARMONY_DB_DRIVER') ?: $defaultDriver);
        $host   = getenv('D3IEM_DB_HOST')   ?: (getenv('HARMONY_DB_HOST')   ?: 'localhost');
        $name   = getenv('D3IEM_DB_NAME')   ?: (getenv('HARMONY_DB_NAME')   ?: 'd3iem_app');
        $user   = getenv('D3IEM_DB_USER')   ?: (getenv('HARMONY_DB_USER')   ?: 'root');
        $pass   = getenv('D3IEM_DB_PASS')   ?: (getenv('HARMONY_DB_PASS')   ?: '');

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false, // Previene SQL Injection a nivel de driver
            PDO::ATTR_PERSISTENT         => true,  // Pool de conexión persistente para máxima velocidad en Hostinger
        ];
        if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
            $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
        }

        try {
            if ($driver === 'mysql') {
                $dsn = "mysql:host={$host};dbname={$name};charset=utf8mb4";
                self::$instance = new PDO($dsn, $user, $pass, $options);
            } else {
                throw new RuntimeException('Driver MySQL no seleccionado');
            }
        } catch (Throwable $e) {
            // Respaldo resiliente a SQLite local / Vercel /tmp
            $isVercel = (bool)getenv('VERCEL');
            $repoDataDir = __DIR__ . '/../../data';
            $dataDir = $isVercel ? (rtrim(sys_get_temp_dir(), '/\\') . '/d3iem_data') : $repoDataDir;
            if (!is_dir($dataDir)) {
                @mkdir($dataDir, 0750, true);
            }
            if (!$isVercel && !file_exists($dataDir . '/.htaccess')) {
                @file_put_contents($dataDir . '/.htaccess', "Require all denied\nDeny from all\n");
            }

            $dbPath = $dataDir . '/d3iem.sqlite';
            if ($isVercel && !file_exists($dbPath) && file_exists($repoDataDir . '/d3iem.sqlite')) {
                @copy($repoDataDir . '/d3iem.sqlite', $dbPath);
            }
            self::$instance = new PDO('sqlite:' . $dbPath, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false
            ]);
            self::$instance->exec('PRAGMA foreign_keys = ON;');
        }

        if (!function_exists('init_schema_and_seed')) {
            $dbInc = __DIR__ . '/../../includes/db.php';
            if (file_exists($dbInc)) {
                require_once $dbInc;
            }
        }
        if (function_exists('init_schema_and_seed')) {
            init_schema_and_seed(self::$instance);
        }

        return self::$instance;
    }
}
