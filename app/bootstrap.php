<?php
/**
 * D3IEM Soluciones PWA - Núcleo de Inicialización y Seguridad (Bootstrap)
 * Centraliza la inicialización de sesiones OWASP, el firewall WAF y los encabezados de seguridad.
 */

if (!defined('HARMONY_SECURE_ACCESS')) {
    define('HARMONY_SECURE_ACCESS', true);
}

require_once __DIR__ . '/Config/database.php';

if (!class_exists('D3iemDbSessionHandler', false)) {
    /**
     * Manejador de sesiones PHP respaldado por base de datos (PostgreSQL / MySQL)
     * para entornos serverless (Vercel) donde /tmp es efímero entre instancias.
     */
    class D3iemDbSessionHandler implements SessionHandlerInterface {
        private PDO $pdo;
        private string $driver;
        private bool $tableEnsured = false;

        public function __construct(PDO $pdo) {
            $this->pdo = $pdo;
            $this->driver = (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        }

        private function ensureTable(): void {
            if ($this->tableEnsured) {
                return;
            }
            if ($this->driver === 'pgsql') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS sessions (
                        id VARCHAR(128) PRIMARY KEY,
                        data TEXT NOT NULL,
                        last_activity INTEGER NOT NULL
                    )
                ");
            } elseif ($this->driver === 'mysql') {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS `sessions` (
                        `id` VARCHAR(128) PRIMARY KEY,
                        `data` MEDIUMTEXT NOT NULL,
                        `last_activity` INT NOT NULL
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
                ");
            } else {
                $this->pdo->exec("
                    CREATE TABLE IF NOT EXISTS sessions (
                        id VARCHAR(128) PRIMARY KEY,
                        data TEXT NOT NULL,
                        last_activity INTEGER NOT NULL
                    )
                ");
            }
            $this->tableEnsured = true;
        }

        public function open($path, $name): bool {
            try {
                $this->ensureTable();
                return true;
            } catch (Throwable $e) {
                return false;
            }
        }

        public function close(): bool {
            return true;
        }

        #[\ReturnTypeWillChange]
        public function read($id) {
            try {
                $this->ensureTable();
                $stmt = $this->pdo->prepare("SELECT data FROM sessions WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => (string)$id]);
                $data = $stmt->fetchColumn();
                $stmt->closeCursor();
                return is_string($data) ? $data : '';
            } catch (Throwable $e) {
                return '';
            }
        }

        public function write($id, $data): bool {
            try {
                $this->ensureTable();
                $now = time();
                if ($this->driver === 'pgsql') {
                    $sql = "INSERT INTO sessions (id, data, last_activity) VALUES (:id, :data, :ts)
                            ON CONFLICT (id) DO UPDATE SET data = EXCLUDED.data, last_activity = EXCLUDED.last_activity";
                } elseif ($this->driver === 'mysql') {
                    $sql = "INSERT INTO `sessions` (`id`, `data`, `last_activity`) VALUES (:id, :data, :ts)
                            ON DUPLICATE KEY UPDATE `data` = VALUES(`data`), `last_activity` = VALUES(`last_activity`)";
                } else {
                    $sql = "INSERT OR REPLACE INTO sessions (id, data, last_activity) VALUES (:id, :data, :ts)";
                }
                $stmt = $this->pdo->prepare($sql);
                return $stmt->execute([
                    ':id'   => (string)$id,
                    ':data' => (string)$data,
                    ':ts'   => $now,
                ]);
            } catch (Throwable $e) {
                return false;
            }
        }

        public function destroy($id): bool {
            try {
                $this->ensureTable();
                $stmt = $this->pdo->prepare("DELETE FROM sessions WHERE id = :id");
                return $stmt->execute([':id' => (string)$id]);
            } catch (Throwable $e) {
                return false;
            }
        }

        #[\ReturnTypeWillChange]
        public function gc($max_lifetime) {
            try {
                $this->ensureTable();
                $expiredBefore = time() - max(60, (int)$max_lifetime);
                $stmt = $this->pdo->prepare("DELETE FROM sessions WHERE last_activity < :exp");
                $stmt->execute([':exp' => $expiredBefore]);
                return $stmt->rowCount();
            } catch (Throwable $e) {
                return false;
            }
        }
    }
}

// 1. Configuración Segura de Sesiones PHP (Debe ejecutarse antes de enviar encabezados)
function start_secure_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $isVercel = !empty(getenv('VERCEL')) || !empty($_ENV['VERCEL']) || !empty($_SERVER['VERCEL']);
        $forceDbSessions = ((string)(getenv('D3IEM_DB_SESSIONS') ?: '') === '1');
        if ($isVercel || $forceDbSessions) {
            try {
                $cfg = d3iem_resolve_db_config();
                if (in_array($cfg['driver'] ?? '', ['pgsql', 'mysql'], true) || $forceDbSessions) {
                    $sessPdo = HarmonyDatabase::getConnection();
                    $handler = new D3iemDbSessionHandler($sessPdo);
                    @session_set_save_handler($handler, true);
                }
            } catch (Throwable $e) {
                // Fallback seguro al manejador de archivos si la DB aún no está configurada
            }
        }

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
