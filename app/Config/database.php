<?php
/**
 * D3IEM Soluciones PWA - Configuración Segura de Base de Datos
 * Soporta PostgreSQL (Supabase), MySQL/MariaDB (Hostinger) y SQLite (Local / Demo Vercel).
 */

defined('HARMONY_SECURE_ACCESS') or die('Acceso directo no permitido.');

if (!function_exists('d3iem_load_local_env')) {
    function d3iem_load_local_env(): void {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;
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
    }
}

if (!function_exists('d3iem_resolve_db_config')) {
    function d3iem_resolve_db_config(): array {
        d3iem_load_local_env();

        // 1. Priorizar URL de conexión completa (Supabase / Vercel Postgres)
        $dbUrl = '';
        foreach (['SUPABASE_DB_URL', 'DATABASE_URL', 'POSTGRES_URL', 'POSTGRES_PRISMA_URL'] as $envKey) {
            $candidate = trim((string)(getenv($envKey) ?: ''));
            if ($candidate !== '') {
                $dbUrl = $candidate;
                break;
            }
        }

        if ($dbUrl !== '') {
            $parts = @parse_url($dbUrl);
            if (is_array($parts) && !empty($parts['host'])) {
                $scheme = strtolower((string)($parts['scheme'] ?? ''));
                $driver = in_array($scheme, ['postgres', 'postgresql', 'pgsql'], true) ? 'pgsql' : ($scheme === 'mysql' ? 'mysql' : 'pgsql');
                $queryParams = [];
                if (!empty($parts['query'])) {
                    parse_str((string)$parts['query'], $queryParams);
                }
                return [
                    'driver'   => $driver,
                    'host'     => (string)$parts['host'],
                    'port'     => (int)($parts['port'] ?? ($driver === 'pgsql' ? 5432 : 3306)),
                    'name'     => ltrim((string)($parts['path'] ?? '/postgres'), '/') ?: 'postgres',
                    'user'     => isset($parts['user']) ? rawurldecode((string)$parts['user']) : 'postgres',
                    'pass'     => isset($parts['pass']) ? rawurldecode((string)$parts['pass']) : '',
                    'sslmode'  => (string)($queryParams['sslmode'] ?? (getenv('D3IEM_DB_SSLMODE') ?: 'require')),
                    'explicit' => true,
                ];
            }
        }

        // 2. Variables individuales o autodetección de entorno
        $reqHost = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '')));
        $isVercelEnv = (bool)getenv('VERCEL');
        $envHost = trim((string)(getenv('D3IEM_DB_HOST') ?: (getenv('HARMONY_DB_HOST') ?: '')));
        $envDriver = strtolower(trim((string)(getenv('D3IEM_DB_DRIVER') ?: (getenv('HARMONY_DB_DRIVER') ?: ''))));

        if ($envDriver === '' && $envHost !== '' && (str_contains($envHost, 'supabase') || str_contains($envHost, 'pooler'))) {
            $envDriver = 'pgsql';
        }

        $defaultDriver = ($isVercelEnv || $reqHost === '' || preg_match('/(\.alwaysdata\.net|\.freedev\.app|\.vercel\.app|^localhost$|^127\.0\.0\.1$)/i', $reqHost))
            ? 'sqlite'
            : 'mysql';

        $driver = $envDriver !== '' ? $envDriver : $defaultDriver;
        if ($driver === 'postgres' || $driver === 'postgresql') {
            $driver = 'pgsql';
        }

        $defaultPort = ($driver === 'pgsql') ? 5432 : 3306;
        $portRaw = getenv('D3IEM_DB_PORT') ?: (getenv('HARMONY_DB_PORT') ?: '');
        $port = ($portRaw !== '' && is_numeric($portRaw)) ? (int)$portRaw : $defaultPort;

        $explicit = ($envDriver !== '' && $driver !== 'sqlite') || ($envHost !== '' && $envHost !== 'localhost');

        return [
            'driver'   => $driver,
            'host'     => $envHost !== '' ? $envHost : 'localhost',
            'port'     => $port,
            'name'     => getenv('D3IEM_DB_NAME') ?: (getenv('HARMONY_DB_NAME') ?: ($driver === 'pgsql' ? 'postgres' : 'd3iem_app')),
            'user'     => getenv('D3IEM_DB_USER') ?: (getenv('HARMONY_DB_USER') ?: ($driver === 'pgsql' ? 'postgres' : 'root')),
            'pass'     => getenv('D3IEM_DB_PASS') ?: (getenv('HARMONY_DB_PASS') ?: ''),
            'sslmode'  => getenv('D3IEM_DB_SSLMODE') ?: 'require',
            'explicit' => $explicit,
        ];
    }
}

class HarmonyDatabase {
    private static ?PDO $instance = null;

    public static function getConnection(): PDO {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $cfg = d3iem_resolve_db_config();
        $driver = $cfg['driver'];

        try {
            if ($driver === 'pgsql') {
                $dsn = sprintf(
                    'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
                    $cfg['host'],
                    $cfg['port'],
                    $cfg['name'],
                    $cfg['sslmode']
                );
                // EMULATE_PREPARES = true asegura compatibilidad total con Supabase Transaction Pooler (puerto 6543) y Session Pooler (5432)
                $pgOptions = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => true,
                    PDO::ATTR_PERSISTENT         => false,
                ];
                self::$instance = new PDO($dsn, $cfg['user'], $cfg['pass'], $pgOptions);
                self::$instance->exec("SET NAMES 'UTF8'");
            } elseif ($driver === 'mysql') {
                $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], $cfg['port'], $cfg['name']);
                $myOptions = [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_PERSISTENT         => !getenv('VERCEL'),
                ];
                if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                    $myOptions[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci";
                }
                self::$instance = new PDO($dsn, $cfg['user'], $cfg['pass'], $myOptions);
            } else {
                throw new RuntimeException('Usar SQLite local');
            }
        } catch (Throwable $e) {
            if ($driver === 'pgsql' && !empty($cfg['explicit'])) {
                throw new RuntimeException('No se pudo conectar a Supabase PostgreSQL (' . $cfg['host'] . ':' . $cfg['port'] . '). Verifica DATABASE_URL / D3IEM_DB_* y el Pooler IPv4 en Supabase.', 0, $e);
            }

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
                PDO::ATTR_EMULATE_PREPARES   => false,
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
