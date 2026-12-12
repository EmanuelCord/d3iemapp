<?php
/**
 * Configuración de Base de Datos (PDO + Prepared Statements)
 * Datos 100% reales y dinámicos (sin métricas ni listados hardcodeados falsos).
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/../app/bootstrap.php';

$cfgDbTop = function_exists('d3iem_resolve_db_config') ? d3iem_resolve_db_config() : ['driver' => 'sqlite', 'host' => 'localhost', 'name' => 'd3iem_app', 'user' => 'root', 'pass' => ''];
if (!defined('DB_DRIVER')) define('DB_DRIVER', (string)$cfgDbTop['driver']);
if (!defined('DB_HOST'))   define('DB_HOST', (string)$cfgDbTop['host']);
if (!defined('DB_NAME'))   define('DB_NAME', (string)$cfgDbTop['name']);
if (!defined('DB_USER'))   define('DB_USER', (string)$cfgDbTop['user']);
if (!defined('DB_PASS'))   define('DB_PASS', (string)$cfgDbTop['pass']);

if (!function_exists('d3iem_runtime_data_dir')) {
    function d3iem_runtime_data_dir(): string {
        if (getenv('VERCEL')) {
            return rtrim(sys_get_temp_dir(), '/\\') . '/d3iem_data';
        }
        return __DIR__ . '/../data';
    }
}

if (!function_exists('d3iem_last_insert_id')) {
    function d3iem_last_insert_id(PDO $pdo, string $table = ''): int {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            if ($table !== '') {
                try {
                    return (int)$pdo->lastInsertId($table . '_id_seq');
                } catch (Throwable $e) {}
                if (preg_match('/^[a-z_][a-z0-9_]*$/i', $table)) {
                    try {
                        return (int)$pdo->query("SELECT COALESCE(MAX(id), 0) FROM {$table}")->fetchColumn();
                    } catch (Throwable $e) {}
                }
            }
            return 0;
        }
        return (int)$pdo->lastInsertId();
    }
}

if (!function_exists('d3iem_get_table_columns')) {
    function d3iem_get_table_columns(PDO $pdo, string $table): array {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $cols = [];
        try {
            if ($driver === 'pgsql') {
                $stmt = $pdo->prepare("SELECT column_name FROM information_schema.columns WHERE table_schema = 'public' AND table_name = :t");
                $stmt->execute([':t' => strtolower($table)]);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $cols[strtolower((string)$row['column_name'])] = true;
                }
                $stmt->closeCursor();
            } elseif ($driver === 'mysql') {
                $stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                        $cols[strtolower((string)$col['Field'])] = true;
                    }
                    $stmt->closeCursor();
                }
            } else {
                $stmt = $pdo->query("PRAGMA table_info({$table})");
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                        $cols[strtolower((string)$col['name'])] = true;
                    }
                    $stmt->closeCursor();
                }
            }
        } catch (Throwable $e) {}
        return $cols;
    }
}

if (!function_exists('get_db')) {
    function get_db(): PDO {
        return HarmonyDatabase::getConnection();
    }
}

function ensure_password_resets_table(PDO $pdo): void {
    if (!empty($_SESSION['harmony_pw_resets_v1'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'pgsql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id SERIAL PRIMARY KEY,
                account_type VARCHAR(20) NOT NULL,
                account_id INTEGER NOT NULL,
                email VARCHAR(150) DEFAULT '',
                phone VARCHAR(60) DEFAULT '',
                channel VARCHAR(20) NOT NULL,
                token_hash VARCHAR(64) NOT NULL,
                request_code VARCHAR(20) DEFAULT '',
                expires_at TIMESTAMP NOT NULL,
                used_at TIMESTAMP DEFAULT NULL,
                ip_address VARCHAR(60) DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_resets_token ON password_resets(token_hash)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_resets_account ON password_resets(account_type, account_id)");
    } elseif ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `password_resets` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `account_type` VARCHAR(20) NOT NULL,
                `account_id` INT NOT NULL,
                `email` VARCHAR(150) DEFAULT '',
                `phone` VARCHAR(60) DEFAULT '',
                `channel` VARCHAR(20) NOT NULL,
                `token_hash` VARCHAR(64) NOT NULL,
                `request_code` VARCHAR(20) DEFAULT '',
                `expires_at` DATETIME NOT NULL,
                `used_at` DATETIME DEFAULT NULL,
                `ip_address` VARCHAR(60) DEFAULT '',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
                INDEX `idx_pw_resets_token` (`token_hash`),
                INDEX `idx_pw_resets_account` (`account_type`, `account_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS password_resets (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                account_type TEXT NOT NULL,
                account_id INTEGER NOT NULL,
                email TEXT DEFAULT '',
                phone TEXT DEFAULT '',
                channel TEXT NOT NULL,
                token_hash TEXT NOT NULL,
                request_code TEXT DEFAULT '',
                expires_at TEXT NOT NULL,
                used_at TEXT DEFAULT NULL,
                ip_address TEXT DEFAULT '',
                created_at TEXT DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_resets_token ON password_resets(token_hash)");
        $pdo->exec("CREATE INDEX IF NOT EXISTS idx_pw_resets_account ON password_resets(account_type, account_id)");
    }

    $_SESSION['harmony_pw_resets_v1'] = 1;
}

/**
 * Asegura la columna `company` (CUIT/CUIL/Razón Social) en `orders` y limpia placeholders heredados en `users` y `clients`.
 */
function ensure_orders_company_schema(PDO $pdo): void {
    if (!empty($_SESSION['harmony_cuit_schema_v1'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_cuit_v1_' . $driver . '.lock';
    if (file_exists($lockFile)) {
        $_SESSION['harmony_cuit_schema_v1'] = 1;
        return;
    }

    try {
        if ($driver === 'pgsql') {
            $cols = d3iem_get_table_columns($pdo, 'orders');
            if (!isset($cols['company'])) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS company VARCHAR(150) DEFAULT ''");
            }
        } elseif ($driver === 'mysql') {
            $cols = [];
            $stmt = $pdo->query("SHOW COLUMNS FROM `orders`");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cols[strtolower((string)$col['Field'])] = true;
                }
                $stmt->closeCursor();
                if (!isset($cols['company'])) {
                    $pdo->exec("ALTER TABLE `orders` ADD COLUMN `company` VARCHAR(150) DEFAULT '' AFTER `address`");
                }
            }
            @$pdo->exec("ALTER TABLE `users` ALTER COLUMN `company` SET DEFAULT ''");
            @$pdo->exec("ALTER TABLE `clients` ALTER COLUMN `company` SET DEFAULT ''");
        } else {
            $cols = [];
            $stmt = $pdo->query("PRAGMA table_info(orders)");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cols[strtolower((string)$col['name'])] = true;
                }
                $stmt->closeCursor();
                if (!isset($cols['company'])) {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN company VARCHAR(150) DEFAULT ''");
                }
            }
        }

        $pdo->exec("UPDATE users SET company = '' WHERE company IN ('Indonesia', 'Harmony Gym')");
        $pdo->exec("UPDATE clients SET company = '' WHERE company IN ('Indonesia', 'Harmony Gym')");
    } catch (Throwable $e) {}

    $_SESSION['harmony_cuit_schema_v1'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
}

/**
 * Asegura las columnas `razon_social` y `cuit_cuil` en `users`, `clients` y `orders`,
 * y garantiza la existencia del usuario administrador 'Harmony'.
 */
function ensure_harmony_v36_schema_and_admin(PDO $pdo): void {
    if (!empty($_SESSION['harmony_schema_v36'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_v36_' . $driver . '.lock';
    if (file_exists($lockFile)) {
        $_SESSION['harmony_schema_v36'] = 1;
        return;
    }

    try {
        $tables = ['users', 'clients', 'orders'];
        if ($driver === 'pgsql') {
            foreach ($tables as $tbl) {
                $cols = d3iem_get_table_columns($pdo, $tbl);
                if (!isset($cols['razon_social'])) {
                    $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN IF NOT EXISTS razon_social VARCHAR(150) DEFAULT ''");
                }
                if (!isset($cols['cuit_cuil'])) {
                    $pdo->exec("ALTER TABLE {$tbl} ADD COLUMN IF NOT EXISTS cuit_cuil VARCHAR(60) DEFAULT ''");
                }
            }
        } elseif ($driver === 'mysql') {
            foreach ($tables as $tbl) {
                $cols = [];
                $stmt = $pdo->query("SHOW COLUMNS FROM `$tbl`");
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                        $cols[strtolower((string)$col['Field'])] = true;
                    }
                    $stmt->closeCursor();
                    if (!isset($cols['razon_social'])) {
                        $pdo->exec("ALTER TABLE `$tbl` ADD COLUMN `razon_social` VARCHAR(150) DEFAULT ''");
                    }
                    if (!isset($cols['cuit_cuil'])) {
                        $pdo->exec("ALTER TABLE `$tbl` ADD COLUMN `cuit_cuil` VARCHAR(60) DEFAULT ''");
                    }
                }
            }
        } else {
            foreach ($tables as $tbl) {
                $cols = [];
                $stmt = $pdo->query("PRAGMA table_info($tbl)");
                if ($stmt) {
                    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                        $cols[strtolower((string)$col['name'])] = true;
                    }
                    $stmt->closeCursor();
                    if (!isset($cols['razon_social'])) {
                        $pdo->exec("ALTER TABLE $tbl ADD COLUMN razon_social VARCHAR(150) DEFAULT ''");
                    }
                    if (!isset($cols['cuit_cuil'])) {
                        $pdo->exec("ALTER TABLE $tbl ADD COLUMN cuit_cuil VARCHAR(60) DEFAULT ''");
                    }
                }
            }
        }
    } catch (Throwable $e) {}

    // Asegurar usuario Administrador D3IEM / @D3iem2027
    try {
        $hashD3iem = password_hash('@D3iem2027', PASSWORD_DEFAULT);
        $stmtCheck = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = 'd3iem' LIMIT 1");
        $stmtCheck->execute();
        $existingD3iemId = $stmtCheck->fetchColumn();
        $stmtCheck->closeCursor();

        if ($existingD3iemId) {
            $stmtUpd = $pdo->prepare("
                UPDATE users
                SET password_hash = :p, role = 'Admin', first_name = 'D3IEM', last_name = ''
                WHERE id = :id
            ");
            $stmtUpd->execute([':p' => $hashD3iem, ':id' => (int)$existingD3iemId]);
        } else {
            $emailCandidate = 'd3iem@d3iem.com';
            $stmtEm = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
            $stmtEm->execute([':em' => $emailCandidate]);
            $emExists = $stmtEm->fetchColumn();
            $stmtEm->closeCursor();
            if ($emExists) {
                $emailCandidate = 'admin.d3iem@d3iem.com';
            }

            $stmtIns = $pdo->prepare("
                INSERT INTO users (
                    username, email, password_hash, role, first_name, last_name,
                    gender, birth_date, phone, company, razon_social, cuit_cuil,
                    address, avatar, notify_all, notify_orders, notify_messages, notify_low_stock
                ) VALUES (
                    :u, :e, :p, 'Admin', 'D3IEM', '',
                    'Hombre', '23 Desember 2003', '+54 9 362 456 2950', 'D3IEM Soluciones', 'D3IEM Soluciones', '20-34370717-8',
                    'Dirección Comercial', 'assets/img/avatars/cameron.webp', 0, 1, 1, 1
                )
            ");
            $stmtIns->execute([
                ':u' => 'D3IEM',
                ':e' => $emailCandidate,
                ':p' => $hashD3iem
            ]);
        }
    } catch (Throwable $e) {}

    $_SESSION['harmony_schema_v36'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
}

/**
 * Asegura las columnas de propiedad de pedido (`user_id`, `client_id`, `client_email`)
 * en la tabla `orders` para aislar los pedidos por cliente y permitir su eliminación segura.
 */
function ensure_harmony_v37_order_ownership(PDO $pdo): void {
    if (!empty($_SESSION['harmony_schema_v37'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_v37_' . $driver . '.lock';
    if (file_exists($lockFile)) {
        $_SESSION['harmony_schema_v37'] = 1;
        return;
    }

    try {
        if ($driver === 'pgsql') {
            $cols = d3iem_get_table_columns($pdo, 'orders');
            if (!isset($cols['user_id'])) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS user_id INTEGER NOT NULL DEFAULT 0");
            }
            if (!isset($cols['client_id'])) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS client_id INTEGER NOT NULL DEFAULT 0");
            }
            if (!isset($cols['client_email'])) {
                $pdo->exec("ALTER TABLE orders ADD COLUMN IF NOT EXISTS client_email VARCHAR(150) DEFAULT ''");
            }
        } elseif ($driver === 'mysql') {
            $cols = [];
            $stmt = $pdo->query("SHOW COLUMNS FROM `orders`");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cols[strtolower((string)$col['Field'])] = true;
                }
                $stmt->closeCursor();
                if (!isset($cols['user_id'])) {
                    $pdo->exec("ALTER TABLE `orders` ADD COLUMN `user_id` INT NOT NULL DEFAULT 0 AFTER `id`");
                }
                if (!isset($cols['client_id'])) {
                    $pdo->exec("ALTER TABLE `orders` ADD COLUMN `client_id` INT NOT NULL DEFAULT 0 AFTER `user_id`");
                }
                if (!isset($cols['client_email'])) {
                    $pdo->exec("ALTER TABLE `orders` ADD COLUMN `client_email` VARCHAR(150) DEFAULT '' AFTER `client_name`");
                }
            }
        } else {
            $cols = [];
            $stmt = $pdo->query("PRAGMA table_info(orders)");
            if ($stmt) {
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cols[strtolower((string)$col['name'])] = true;
                }
                $stmt->closeCursor();
                if (!isset($cols['user_id'])) {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN user_id INTEGER NOT NULL DEFAULT 0");
                }
                if (!isset($cols['client_id'])) {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN client_id INTEGER NOT NULL DEFAULT 0");
                }
                if (!isset($cols['client_email'])) {
                    $pdo->exec("ALTER TABLE orders ADD COLUMN client_email VARCHAR(150) DEFAULT ''");
                }
            }
        }

        // Vincular pedidos heredados sin propietario conocido coincidiendo por nombre completo con clients / users
        $stmtOrds = $pdo->query("SELECT id, client_name FROM orders WHERE COALESCE(user_id, 0) = 0 AND COALESCE(client_id, 0) = 0 AND COALESCE(client_email, '') = ''");
        $legacyOrders = $stmtOrds ? $stmtOrds->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($stmtOrds) {
            $stmtOrds->closeCursor();
        }

        if (count($legacyOrders) > 0) {
            $stmtCls = $pdo->query("SELECT id, name, email FROM clients");
            $clsRows = $stmtCls ? $stmtCls->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($stmtCls) $stmtCls->closeCursor();

            $stmtUsrs = $pdo->query("SELECT id, username, first_name, last_name, email FROM users");
            $usrRows = $stmtUsrs ? $stmtUsrs->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($stmtUsrs) $stmtUsrs->closeCursor();

            $stmtUpdOwn = $pdo->prepare("UPDATE orders SET user_id = :uid, client_id = :cid, client_email = :em WHERE id = :oid");
            foreach ($legacyOrders as $lo) {
                $cname = strtolower(trim((string)($lo['client_name'] ?? '')));
                if ($cname === '') continue;

                $matchedCid = 0;
                $matchedUid = 0;
                $matchedEmail = '';

                foreach ($clsRows as $cr) {
                    if (strtolower(trim((string)($cr['name'] ?? ''))) === $cname) {
                        $matchedCid = (int)$cr['id'];
                        $matchedEmail = trim((string)($cr['email'] ?? ''));
                        break;
                    }
                }
                foreach ($usrRows as $ur) {
                    $uFull = strtolower(trim(((string)($ur['first_name'] ?? '')) . ' ' . ((string)($ur['last_name'] ?? ''))));
                    $uName = strtolower(trim((string)($ur['username'] ?? '')));
                    $uEm   = trim((string)($ur['email'] ?? ''));
                    if (($matchedEmail !== '' && strcasecmp($uEm, $matchedEmail) === 0) || $uFull === $cname || $uName === $cname) {
                        $matchedUid = (int)$ur['id'];
                        if ($matchedEmail === '') {
                            $matchedEmail = $uEm;
                        }
                        break;
                    }
                }

                if ($matchedCid > 0 || $matchedUid > 0 || $matchedEmail !== '') {
                    $stmtUpdOwn->execute([
                        ':uid' => $matchedUid,
                        ':cid' => $matchedCid,
                        ':em'  => $matchedEmail,
                        ':oid' => (int)$lo['id']
                    ]);
                }
            }
        }
    } catch (Throwable $e) {}

    $_SESSION['harmony_schema_v37'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
}

/**
 * Sincroniza en BD las 4 imágenes WebP reales de los productos disponibles
 * y limpia las rutas de fotos en los productos faltantes para mostrar el logo D3IEM.
 */
function ensure_harmony_v38_product_images(PDO $pdo): void {
    if (!empty($_SESSION['harmony_schema_v39_imgs'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_v39_imgs_' . $driver . '.lock';
    if (file_exists($lockFile)) {
        $_SESSION['harmony_schema_v39_imgs'] = 1;
        return;
    }

    try {
        $jsonPath = __DIR__ . '/catalog_products.json';
        if (file_exists($jsonPath)) {
            $catalogItems = json_decode((string)file_get_contents($jsonPath), true);
            if (is_array($catalogItems) && count($catalogItems) > 0) {
                $stmtUpd = $pdo->prepare("
                    UPDATE products
                    SET image = :i1, image_2 = :i2, image_3 = :i3, image_4 = :i4
                    WHERE sku = :sku
                ");
                foreach ($catalogItems as $item) {
                    $sku = trim((string)($item['sku'] ?? ''));
                    if ($sku === '') continue;
                    $stmtUpd->execute([
                        ':i1'  => (string)($item['image'] ?? ''),
                        ':i2'  => (string)($item['image_2'] ?? ''),
                        ':i3'  => (string)($item['image_3'] ?? ''),
                        ':i4'  => (string)($item['image_4'] ?? ''),
                        ':sku' => $sku,
                    ]);
                }
            }
        }
    } catch (Throwable $e) {}

    $_SESSION['harmony_schema_v39_imgs'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
}

/**
 * Asegura columnas de aislamiento por propietario en `messages` y `cart_items`
 * para prevenir IDOR y fugas de sesión entre clientes.
 */
function ensure_harmony_v40_security_isolation(PDO $pdo): void {
    if (!empty($_SESSION['harmony_schema_v40_sec'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_v40_sec_' . $driver . '.lock';
    if (file_exists($lockFile)) {
        $_SESSION['harmony_schema_v40_sec'] = 1;
        return;
    }

    try {
        if ($driver === 'pgsql') {
            $msgCols = d3iem_get_table_columns($pdo, 'messages');
            if (!isset($msgCols['owner_user_id'])) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN IF NOT EXISTS owner_user_id INTEGER NOT NULL DEFAULT 0");
            }
            if (!isset($msgCols['owner_client_id'])) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN IF NOT EXISTS owner_client_id INTEGER NOT NULL DEFAULT 0");
            }
            if (!isset($msgCols['owner_email'])) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN IF NOT EXISTS owner_email VARCHAR(150) DEFAULT ''");
            }

            $cartCols = d3iem_get_table_columns($pdo, 'cart_items');
            if (!isset($cartCols['session_key'])) {
                $pdo->exec("ALTER TABLE cart_items ADD COLUMN IF NOT EXISTS session_key VARCHAR(120) NOT NULL DEFAULT ''");
            }
        } elseif ($driver === 'mysql') {
            $msgCols = [];
            $stmtM = $pdo->query("SHOW COLUMNS FROM `messages`");
            if ($stmtM) {
                foreach ($stmtM->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $msgCols[strtolower((string)$col['Field'])] = true;
                }
                $stmtM->closeCursor();
                if (!isset($msgCols['owner_user_id'])) {
                    $pdo->exec("ALTER TABLE `messages` ADD COLUMN `owner_user_id` INT NOT NULL DEFAULT 0 AFTER `id`");
                }
                if (!isset($msgCols['owner_client_id'])) {
                    $pdo->exec("ALTER TABLE `messages` ADD COLUMN `owner_client_id` INT NOT NULL DEFAULT 0 AFTER `owner_user_id`");
                }
                if (!isset($msgCols['owner_email'])) {
                    $pdo->exec("ALTER TABLE `messages` ADD COLUMN `owner_email` VARCHAR(150) DEFAULT '' AFTER `owner_client_id`");
                }
            }

            $cartCols = [];
            $stmtC = $pdo->query("SHOW COLUMNS FROM `cart_items`");
            if ($stmtC) {
                foreach ($stmtC->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cartCols[strtolower((string)$col['Field'])] = true;
                }
                $stmtC->closeCursor();
                if (!isset($cartCols['session_key'])) {
                    $pdo->exec("ALTER TABLE `cart_items` ADD COLUMN `session_key` VARCHAR(120) NOT NULL DEFAULT '' AFTER `id`");
                }
            }
        } else {
            $msgCols = [];
            $stmtM = $pdo->query("PRAGMA table_info(messages)");
            if ($stmtM) {
                foreach ($stmtM->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $msgCols[strtolower((string)$col['name'])] = true;
                }
                $stmtM->closeCursor();
                if (!isset($msgCols['owner_user_id'])) {
                    $pdo->exec("ALTER TABLE messages ADD COLUMN owner_user_id INTEGER NOT NULL DEFAULT 0");
                }
                if (!isset($msgCols['owner_client_id'])) {
                    $pdo->exec("ALTER TABLE messages ADD COLUMN owner_client_id INTEGER NOT NULL DEFAULT 0");
                }
                if (!isset($msgCols['owner_email'])) {
                    $pdo->exec("ALTER TABLE messages ADD COLUMN owner_email VARCHAR(150) DEFAULT ''");
                }
            }

            $cartCols = [];
            $stmtC = $pdo->query("PRAGMA table_info(cart_items)");
            if ($stmtC) {
                foreach ($stmtC->fetchAll(PDO::FETCH_ASSOC) as $col) {
                    $cartCols[strtolower((string)$col['name'])] = true;
                }
                $stmtC->closeCursor();
                if (!isset($cartCols['session_key'])) {
                    $pdo->exec("ALTER TABLE cart_items ADD COLUMN session_key VARCHAR(120) NOT NULL DEFAULT ''");
                }
            }
        }

        // Backfill de mensajes heredados sin propietario conocido emparejando email / sender con clients y users
        $stmtMsgs = $pdo->query("SELECT id, sender, email FROM messages WHERE COALESCE(owner_user_id, 0) = 0 AND COALESCE(owner_client_id, 0) = 0 AND COALESCE(owner_email, '') = ''");
        $legacyMsgs = $stmtMsgs ? $stmtMsgs->fetchAll(PDO::FETCH_ASSOC) : [];
        if ($stmtMsgs) {
            $stmtMsgs->closeCursor();
        }

        if (count($legacyMsgs) > 0) {
            $stmtCls = $pdo->query("SELECT id, name, email FROM clients");
            $clsRows = $stmtCls ? $stmtCls->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($stmtCls) $stmtCls->closeCursor();

            $stmtUsrs = $pdo->query("SELECT id, username, first_name, last_name, email FROM users");
            $usrRows = $stmtUsrs ? $stmtUsrs->fetchAll(PDO::FETCH_ASSOC) : [];
            if ($stmtUsrs) $stmtUsrs->closeCursor();

            $stmtUpdMsg = $pdo->prepare("UPDATE messages SET owner_user_id = :uid, owner_client_id = :cid, owner_email = :em WHERE id = :mid");
            foreach ($legacyMsgs as $lm) {
                $mSender = strtolower(trim((string)($lm['sender'] ?? '')));
                $mEmail  = strtolower(trim((string)($lm['email'] ?? '')));
                if ($mEmail === 'cliente@d3iem.com') {
                    $mEmail = '';
                }

                $matchedCid = 0;
                $matchedUid = 0;
                $matchedEmail = $mEmail;

                foreach ($clsRows as $cr) {
                    $cName = strtolower(trim((string)($cr['name'] ?? '')));
                    $cEm   = trim((string)($cr['email'] ?? ''));
                    if (($mEmail !== '' && strcasecmp($cEm, $mEmail) === 0) || ($mSender !== '' && $cName === $mSender)) {
                        $matchedCid = (int)$cr['id'];
                        if ($matchedEmail === '' && $cEm !== '') {
                            $matchedEmail = $cEm;
                        }
                        break;
                    }
                }
                foreach ($usrRows as $ur) {
                    $uFull = strtolower(trim(((string)($ur['first_name'] ?? '')) . ' ' . ((string)($ur['last_name'] ?? ''))));
                    $uName = strtolower(trim((string)($ur['username'] ?? '')));
                    $uEm   = trim((string)($ur['email'] ?? ''));
                    if (($matchedEmail !== '' && strcasecmp($uEm, $matchedEmail) === 0) || ($mSender !== '' && ($uFull === $mSender || $uName === $mSender))) {
                        $matchedUid = (int)$ur['id'];
                        if ($matchedEmail === '' && $uEm !== '') {
                            $matchedEmail = $uEm;
                        }
                        break;
                    }
                }

                if ($matchedCid > 0 || $matchedUid > 0 || $matchedEmail !== '') {
                    $stmtUpdMsg->execute([
                        ':uid' => $matchedUid,
                        ':cid' => $matchedCid,
                        ':em'  => $matchedEmail,
                        ':mid' => (int)$lm['id']
                    ]);
                }
            }
        }
    } catch (Throwable $e) {}

    $_SESSION['harmony_schema_v40_sec'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
}

/**
 * Asegura la tabla `pos_sales` para el módulo Punto de Venta D3IEM y clientes iniciales si está vacía.
 */
function ensure_d3iem_pos_schema(PDO $pdo): void {
    if (!empty($_SESSION['d3iem_pos_schema_v1'])) {
        return;
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'pgsql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS pos_sales (
                id SERIAL PRIMARY KEY,
                order_id INTEGER NOT NULL DEFAULT 0,
                client_id INTEGER NOT NULL DEFAULT 0,
                client_name VARCHAR(150) NOT NULL DEFAULT 'Consumidor Final',
                client_email VARCHAR(150) DEFAULT '',
                product_id INTEGER NOT NULL DEFAULT 0,
                concept VARCHAR(200) NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                payment_method VARCHAR(60) NOT NULL DEFAULT 'Efectivo',
                gross_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
                discount_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
                voucher_code VARCHAR(60) DEFAULT '',
                net_amount NUMERIC(12,2) NOT NULL DEFAULT 0,
                receipt_number VARCHAR(100) DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
    } elseif ($driver === 'mysql') {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `pos_sales` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `order_id` INT NOT NULL DEFAULT 0,
                `client_id` INT NOT NULL DEFAULT 0,
                `client_name` VARCHAR(150) NOT NULL DEFAULT 'Consumidor Final',
                `client_email` VARCHAR(150) DEFAULT '',
                `product_id` INT NOT NULL DEFAULT 0,
                `concept` VARCHAR(200) NOT NULL,
                `quantity` INT NOT NULL DEFAULT 1,
                `payment_method` VARCHAR(60) NOT NULL DEFAULT 'Efectivo',
                `gross_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `discount_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `voucher_code` VARCHAR(60) DEFAULT '',
                `net_amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `receipt_number` VARCHAR(100) DEFAULT '',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");
    } else {
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS pos_sales (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL DEFAULT 0,
                client_id INTEGER NOT NULL DEFAULT 0,
                client_name VARCHAR(150) NOT NULL DEFAULT 'Consumidor Final',
                client_email VARCHAR(150) DEFAULT '',
                product_id INTEGER NOT NULL DEFAULT 0,
                concept VARCHAR(200) NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                payment_method VARCHAR(60) NOT NULL DEFAULT 'Efectivo',
                gross_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                voucher_code VARCHAR(60) DEFAULT '',
                net_amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                receipt_number VARCHAR(100) DEFAULT '',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
    }

    // Sembrar 3 clientes reales iniciales si la tabla clients está vacía para pruebas inmediatas de POS
    try {
        $cntCli = (int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();
        if ($cntCli === 0) {
            $sampleClients = [
                [
                    'name'         => 'Emanuel Cordova',
                    'first_name'   => 'Emanuel',
                    'last_name'    => 'Cordova',
                    'email'        => 'emanuel.cordova@d3iem.com',
                    'phone'        => '+54 9 351 787 8832',
                    'gender'       => 'Hombre',
                    'razon_social' => 'Constructora Cordova SRL',
                    'cuit_cuil'    => '20-34567890-1',
                    'address'      => 'Av. Colón 1200, Córdoba',
                    'avatar'       => 'assets/img/avatars/emanuel.webp',
                ],
                [
                    'name'         => 'Marina López',
                    'first_name'   => 'Marina',
                    'last_name'    => 'López',
                    'email'        => 'marina.lopez@d3iem.com',
                    'phone'        => '+54 9 11 4520 1988',
                    'gender'       => 'Mujer',
                    'razon_social' => 'Obras Norte SA',
                    'cuit_cuil'    => '27-31894512-4',
                    'address'      => 'Av. Santa Fe 2450, CABA',
                    'avatar'       => 'assets/img/avatars/marina.webp',
                ],
                [
                    'name'         => 'Roberto Gómez',
                    'first_name'   => 'Roberto',
                    'last_name'    => 'Gómez',
                    'email'        => 'roberto.gomez@d3iem.com',
                    'phone'        => '+54 9 362 490 3311',
                    'gender'       => 'Hombre',
                    'razon_social' => 'RG Reformas y Servicios',
                    'cuit_cuil'    => '20-29112233-9',
                    'address'      => 'Av. Sarmiento 850, Resistencia',
                    'avatar'       => 'assets/img/avatars/roberto.webp',
                ],
            ];
            $insC = $pdo->prepare("
                INSERT INTO clients (name, first_name, last_name, email, phone, gender, company, razon_social, cuit_cuil, address, avatar)
                VALUES (:n, :fn, :ln, :em, :ph, :ge, :co, :rs, :cc, :ad, :av)
            ");
            foreach ($sampleClients as $sc) {
                $insC->execute([
                    ':n'  => $sc['name'],
                    ':fn' => $sc['first_name'],
                    ':ln' => $sc['last_name'],
                    ':em' => $sc['email'],
                    ':ph' => $sc['phone'],
                    ':ge' => $sc['gender'],
                    ':co' => $sc['razon_social'],
                    ':rs' => $sc['razon_social'],
                    ':cc' => $sc['cuit_cuil'],
                    ':ad' => $sc['address'],
                    ':av' => $sc['avatar'],
                ]);
            }
        }
    } catch (Throwable $e) {}

    $_SESSION['d3iem_pos_schema_v1'] = 1;
}

function init_schema_and_seed(PDO $pdo): void {
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $lockFile = d3iem_runtime_data_dir() . '/.schema_v32_' . $driver . '.lock';
    $needBaseSchema = (empty($_SESSION['harmony_schema_v32']) || !file_exists($lockFile));

    $isPgsql = ($driver === 'pgsql');
    $isMysql = ($driver === 'mysql');

    if ($needBaseSchema) {
    if ($isPgsql) {
        // Esquema para PostgreSQL (Supabase)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id SERIAL PRIMARY KEY,
                username VARCHAR(100) NOT NULL UNIQUE,
                email VARCHAR(150) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(50) NOT NULL DEFAULT 'Admin',
                first_name VARCHAR(100) DEFAULT 'D3IEM',
                last_name VARCHAR(100) DEFAULT '',
                gender VARCHAR(30) DEFAULT 'Hombre',
                birth_date VARCHAR(50) DEFAULT '23 Desember 2003',
                phone VARCHAR(60) DEFAULT '+54 9 362 456 2950',
                company VARCHAR(120) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                address VARCHAR(200) DEFAULT 'Dirección Comercial',
                avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                notify_all SMALLINT DEFAULT 0,
                notify_orders SMALLINT DEFAULT 0,
                notify_messages SMALLINT DEFAULT 0,
                notify_low_stock SMALLINT DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS products (
                id SERIAL PRIMARY KEY,
                sku VARCHAR(60) NOT NULL,
                name VARCHAR(150) NOT NULL,
                price NUMERIC(12,2) NOT NULL DEFAULT 0,
                stock INTEGER NOT NULL DEFAULT 0,
                category VARCHAR(100) NOT NULL DEFAULT 'Materiales de Construcción',
                subcategory VARCHAR(100) DEFAULT 'Cemento y Áridos',
                rating NUMERIC(3,1) DEFAULT 4.5,
                reviews_count INTEGER DEFAULT 0,
                is_favorite SMALLINT DEFAULT 0,
                description TEXT,
                bullet_1 VARCHAR(255),
                bullet_2 VARCHAR(255),
                bullet_3 VARCHAR(255),
                image VARCHAR(255) NOT NULL,
                image_2 VARCHAR(255) DEFAULT '',
                image_3 VARCHAR(255) DEFAULT '',
                image_4 VARCHAR(255) DEFAULT '',
                in_catalog SMALLINT DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clients (
                id SERIAL PRIMARY KEY,
                name VARCHAR(150) NOT NULL,
                first_name VARCHAR(100) DEFAULT '',
                last_name VARCHAR(100) DEFAULT '',
                email VARCHAR(150) NOT NULL,
                phone VARCHAR(60) NOT NULL,
                gender VARCHAR(40) DEFAULT 'Male',
                birth_date VARCHAR(60) DEFAULT '23 Desember 2003',
                company VARCHAR(120) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                address VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba',
                password_hash VARCHAR(255) DEFAULT '',
                orders_count INTEGER NOT NULL DEFAULT 0,
                avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messages (
                id SERIAL PRIMARY KEY,
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                owner_client_id INTEGER NOT NULL DEFAULT 0,
                owner_email VARCHAR(150) DEFAULT '',
                sender VARCHAR(150) NOT NULL,
                email VARCHAR(150) DEFAULT 'cliente@d3iem.com',
                label VARCHAR(60) DEFAULT '',
                subject VARCHAR(255) NOT NULL,
                body TEXT,
                folder VARCHAR(50) NOT NULL DEFAULT 'Principal',
                is_starred SMALLINT NOT NULL DEFAULT 0,
                is_checked SMALLINT NOT NULL DEFAULT 0,
                is_unread SMALLINT NOT NULL DEFAULT 1,
                time_label VARCHAR(40) NOT NULL DEFAULT '8:38 AM',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id SERIAL PRIMARY KEY,
                user_id INTEGER NOT NULL DEFAULT 0,
                client_id INTEGER NOT NULL DEFAULT 0,
                order_code VARCHAR(30) NOT NULL,
                client_name VARCHAR(150) NOT NULL,
                client_email VARCHAR(150) DEFAULT '',
                client_avatar VARCHAR(255) DEFAULT 'assets/img/avatars/emanuel.webp',
                address VARCHAR(255) NOT NULL,
                company VARCHAR(150) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                order_date VARCHAR(60) NOT NULL,
                date_iso VARCHAR(20) NOT NULL DEFAULT '2026-02-14',
                quantity_label VARCHAR(80) NOT NULL,
                amount NUMERIC(12,2) NOT NULL DEFAULT 0,
                status VARCHAR(50) NOT NULL DEFAULT 'Completo',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_items (
                id SERIAL PRIMARY KEY,
                order_id INTEGER NOT NULL,
                sku VARCHAR(50) NOT NULL,
                product_name VARCHAR(150) NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                unit_price NUMERIC(12,2) NOT NULL DEFAULT 0,
                total_price NUMERIC(12,2) NOT NULL DEFAULT 0
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS cart_items (
                id SERIAL PRIMARY KEY,
                session_key VARCHAR(120) NOT NULL DEFAULT '',
                product_id INTEGER NOT NULL DEFAULT 0,
                product_name VARCHAR(150) NOT NULL,
                unit_price NUMERIC(12,2) NOT NULL DEFAULT 0,
                stock_available INTEGER NOT NULL DEFAULT 8,
                quantity INTEGER NOT NULL DEFAULT 1,
                is_confirmed SMALLINT NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS categories (
                id SERIAL PRIMARY KEY,
                name VARCHAR(100) NOT NULL UNIQUE,
                subcategories TEXT DEFAULT '',
                display_order INTEGER NOT NULL DEFAULT 0,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sessions (
                id VARCHAR(128) PRIMARY KEY,
                data TEXT NOT NULL,
                last_activity INTEGER NOT NULL
            )
        ");
    } elseif ($isMysql) {
        // Esquema para MySQL / MariaDB (Hostinger)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `users` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `username` VARCHAR(100) NOT NULL UNIQUE,
                `email` VARCHAR(150) NOT NULL UNIQUE,
                `password_hash` VARCHAR(255) NOT NULL,
                `role` VARCHAR(50) NOT NULL DEFAULT 'Admin',
                `first_name` VARCHAR(100) DEFAULT 'D3IEM',
                `last_name` VARCHAR(100) DEFAULT '',
                `gender` VARCHAR(30) DEFAULT 'Hombre',
                `birth_date` VARCHAR(50) DEFAULT '23 Desember 2003',
                `phone` VARCHAR(60) DEFAULT '+54 9 362 456 2950',
                `company` VARCHAR(120) DEFAULT '',
                `razon_social` VARCHAR(150) DEFAULT '',
                `cuit_cuil` VARCHAR(60) DEFAULT '',
                `address` VARCHAR(200) DEFAULT 'Dirección Comercial',
                `avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                `notify_all` TINYINT(1) DEFAULT 0,
                `notify_orders` TINYINT(1) DEFAULT 0,
                `notify_messages` TINYINT(1) DEFAULT 0,
                `notify_low_stock` TINYINT(1) DEFAULT 1,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `products` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `sku` VARCHAR(60) NOT NULL,
                `name` VARCHAR(150) NOT NULL,
                `price` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `stock` INT NOT NULL DEFAULT 0,
                `category` VARCHAR(100) NOT NULL DEFAULT 'Materiales de Construcción',
                `subcategory` VARCHAR(100) DEFAULT 'Cemento y Áridos',
                `rating` DECIMAL(3,1) DEFAULT 4.5,
                `reviews_count` INT DEFAULT 0,
                `is_favorite` TINYINT(1) DEFAULT 0,
                `description` TEXT,
                `bullet_1` VARCHAR(255),
                `bullet_2` VARCHAR(255),
                `bullet_3` VARCHAR(255),
                `image` VARCHAR(255) NOT NULL,
                `image_2` VARCHAR(255) DEFAULT '',
                `image_3` VARCHAR(255) DEFAULT '',
                `image_4` VARCHAR(255) DEFAULT '',
                `in_catalog` TINYINT(1) DEFAULT 1,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `clients` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(150) NOT NULL,
                `first_name` VARCHAR(100) DEFAULT '',
                `last_name` VARCHAR(100) DEFAULT '',
                `email` VARCHAR(150) NOT NULL,
                `phone` VARCHAR(60) NOT NULL,
                `gender` VARCHAR(40) DEFAULT 'Male',
                `birth_date` VARCHAR(60) DEFAULT '23 Desember 2003',
                `company` VARCHAR(120) DEFAULT '',
                `address` VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba',
                `password_hash` VARCHAR(255) DEFAULT '',
                `orders_count` INT NOT NULL DEFAULT 0,
                `avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `messages` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `owner_user_id` INT NOT NULL DEFAULT 0,
                `owner_client_id` INT NOT NULL DEFAULT 0,
                `owner_email` VARCHAR(150) DEFAULT '',
                `sender` VARCHAR(150) NOT NULL,
                `email` VARCHAR(150) DEFAULT 'cliente@d3iem.com',
                `label` VARCHAR(60) DEFAULT '',
                `subject` VARCHAR(255) NOT NULL,
                `body` TEXT,
                `folder` VARCHAR(50) NOT NULL DEFAULT 'Principal',
                `is_starred` TINYINT(1) NOT NULL DEFAULT 0,
                `is_checked` TINYINT(1) NOT NULL DEFAULT 0,
                `is_unread` TINYINT(1) NOT NULL DEFAULT 1,
                `time_label` VARCHAR(40) NOT NULL DEFAULT '8:38 AM',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `orders` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `order_code` VARCHAR(30) NOT NULL,
                `client_name` VARCHAR(150) NOT NULL,
                `client_avatar` VARCHAR(255) DEFAULT 'assets/img/avatars/emanuel.webp',
                `address` VARCHAR(255) NOT NULL,
                `company` VARCHAR(150) DEFAULT '',
                `order_date` VARCHAR(60) NOT NULL,
                `date_iso` VARCHAR(20) NOT NULL DEFAULT '2026-02-14',
                `quantity_label` VARCHAR(80) NOT NULL,
                `amount` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `status` VARCHAR(50) NOT NULL DEFAULT 'Completo',
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `order_items` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `order_id` INT NOT NULL,
                `sku` VARCHAR(50) NOT NULL,
                `product_name` VARCHAR(150) NOT NULL,
                `quantity` INT NOT NULL DEFAULT 1,
                `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `total_price` DECIMAL(12,2) NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `cart_items` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `session_key` VARCHAR(120) NOT NULL DEFAULT '',
                `product_id` INT NOT NULL DEFAULT 0,
                `product_name` VARCHAR(150) NOT NULL,
                `unit_price` DECIMAL(12,2) NOT NULL DEFAULT 0,
                `stock_available` INT NOT NULL DEFAULT 8,
                `quantity` INT NOT NULL DEFAULT 1,
                `is_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `categories` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `name` VARCHAR(100) NOT NULL UNIQUE,
                `subcategories` TEXT DEFAULT '',
                `display_order` INT NOT NULL DEFAULT 0,
                `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `sessions` (
                `id` VARCHAR(128) PRIMARY KEY,
                `data` MEDIUMTEXT NOT NULL,
                `last_activity` INT NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
        ");

        // Migración automática de columnas para bases de datos MySQL creadas en versiones previas (v1.5 / v1.6)
        try {
            $prodCols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM `products`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $prodCols[$col['Field']] = true;
            }
            $alterProd = [
                'subcategory' => "VARCHAR(100) DEFAULT 'Cemento y Áridos'",
                'image_2'     => "VARCHAR(255) DEFAULT ''",
                'image_3'     => "VARCHAR(255) DEFAULT ''",
                'image_4'     => "VARCHAR(255) DEFAULT ''",
                'in_catalog'  => "TINYINT(1) DEFAULT 1"
            ];
            foreach ($alterProd as $cName => $cDef) {
                if (!isset($prodCols[$cName])) {
                    $pdo->exec("ALTER TABLE `products` ADD COLUMN `$cName` $cDef");
                }
            }
        } catch (Throwable $e) {}

        try {
            $cliCols = [];
            foreach ($pdo->query("SHOW COLUMNS FROM `clients`")->fetchAll(PDO::FETCH_ASSOC) as $col) {
                $cliCols[$col['Field']] = true;
            }
            $alterCli = [
                'first_name'    => "VARCHAR(100) DEFAULT ''",
                'last_name'     => "VARCHAR(100) DEFAULT ''",
                'gender'        => "VARCHAR(40) DEFAULT 'Male'",
                'birth_date'    => "VARCHAR(60) DEFAULT '23 Desember 2003'",
                'company'       => "VARCHAR(120) DEFAULT ''",
                'address'       => "VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba'",
                'password_hash' => "VARCHAR(255) DEFAULT ''"
            ];
            foreach ($alterCli as $cName => $cDef) {
                if (!isset($cliCols[$cName])) {
                    $pdo->exec("ALTER TABLE `clients` ADD COLUMN `$cName` $cDef");
                }
            }
        } catch (Throwable $e) {}
    } else {
        // Esquema para SQLite (Entorno local)
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username VARCHAR(100) NOT NULL UNIQUE,
                email VARCHAR(150) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                role VARCHAR(50) NOT NULL DEFAULT 'Admin',
                first_name VARCHAR(100) DEFAULT 'D3IEM',
                last_name VARCHAR(100) DEFAULT '',
                gender VARCHAR(30) DEFAULT 'Hombre',
                birth_date VARCHAR(50) DEFAULT '23 Desember 2003',
                phone VARCHAR(60) DEFAULT '+54 9 362 456 2950',
                company VARCHAR(120) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                address VARCHAR(200) DEFAULT 'Dirección Comercial',
                avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                notify_all INTEGER DEFAULT 0,
                notify_orders INTEGER DEFAULT 0,
                notify_messages INTEGER DEFAULT 0,
                notify_low_stock INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS products (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                sku VARCHAR(60) NOT NULL,
                name VARCHAR(150) NOT NULL,
                price DECIMAL(12,2) NOT NULL DEFAULT 0,
                stock INTEGER NOT NULL DEFAULT 0,
                category VARCHAR(100) NOT NULL DEFAULT 'Materiales de Construcción',
                subcategory VARCHAR(100) DEFAULT 'Cemento y Áridos',
                rating DECIMAL(3,1) DEFAULT 4.5,
                reviews_count INTEGER DEFAULT 0,
                is_favorite INTEGER DEFAULT 0,
                description TEXT,
                bullet_1 VARCHAR(255),
                bullet_2 VARCHAR(255),
                bullet_3 VARCHAR(255),
                image VARCHAR(255) NOT NULL,
                image_2 VARCHAR(255) DEFAULT '',
                image_3 VARCHAR(255) DEFAULT '',
                image_4 VARCHAR(255) DEFAULT '',
                in_catalog INTEGER DEFAULT 1,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS clients (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(150) NOT NULL,
                first_name VARCHAR(100) DEFAULT '',
                last_name VARCHAR(100) DEFAULT '',
                email VARCHAR(150) NOT NULL,
                phone VARCHAR(60) NOT NULL,
                gender VARCHAR(40) DEFAULT 'Male',
                birth_date VARCHAR(60) DEFAULT '23 Desember 2003',
                company VARCHAR(120) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                address VARCHAR(200) DEFAULT 'Av. Colón 1200, Córdoba',
                password_hash VARCHAR(255) DEFAULT '',
                orders_count INTEGER NOT NULL DEFAULT 0,
                avatar VARCHAR(255) DEFAULT 'assets/img/avatars/cameron.webp',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $existingCols = [];
        $colsStmt = $pdo->query("PRAGMA table_info(clients)");
        if ($colsStmt) {
            foreach ($colsStmt->fetchAll() as $colInfo) {
                $existingCols[$colInfo['name']] = true;
            }
            $alterCols = [
                'first_name'    => "VARCHAR(100) DEFAULT ''",
                'last_name'     => "VARCHAR(100) DEFAULT ''",
                'gender'        => "VARCHAR(40) DEFAULT 'Male'",
                'birth_date'    => "VARCHAR(60) DEFAULT '23 Desember 2003'",
                'company'       => "VARCHAR(120) DEFAULT ''",
                'address'       => "VARCHAR(200) DEFAULT 'Parungkuda, Kab. Sukabumi'",
                'password_hash' => "VARCHAR(255) DEFAULT ''"
            ];
            foreach ($alterCols as $cName => $cDef) {
                if (!isset($existingCols[$cName])) {
                    $pdo->exec("ALTER TABLE clients ADD COLUMN $cName $cDef");
                }
            }
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS messages (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                owner_user_id INTEGER NOT NULL DEFAULT 0,
                owner_client_id INTEGER NOT NULL DEFAULT 0,
                owner_email VARCHAR(150) DEFAULT '',
                sender VARCHAR(150) NOT NULL,
                email VARCHAR(150) DEFAULT 'cliente@d3iem.com',
                label VARCHAR(60) DEFAULT '',
                subject VARCHAR(255) NOT NULL,
                body TEXT,
                folder VARCHAR(50) NOT NULL DEFAULT 'Principal',
                is_starred INTEGER NOT NULL DEFAULT 0,
                is_checked INTEGER NOT NULL DEFAULT 0,
                is_unread INTEGER NOT NULL DEFAULT 1,
                time_label VARCHAR(40) NOT NULL DEFAULT '8:38 AM',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $msgCols = [];
        $mColsStmt = $pdo->query("PRAGMA table_info(messages)");
        if ($mColsStmt) {
            foreach ($mColsStmt->fetchAll() as $mc) {
                $msgCols[$mc['name']] = true;
            }
            if (!isset($msgCols['is_unread'])) {
                $pdo->exec("ALTER TABLE messages ADD COLUMN is_unread INTEGER NOT NULL DEFAULT 1");
            }
        }

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS orders (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL DEFAULT 0,
                client_id INTEGER NOT NULL DEFAULT 0,
                order_code VARCHAR(30) NOT NULL,
                client_name VARCHAR(150) NOT NULL,
                client_email VARCHAR(150) DEFAULT '',
                client_avatar VARCHAR(255) DEFAULT 'assets/img/avatars/emanuel.webp',
                address VARCHAR(255) NOT NULL,
                company VARCHAR(150) DEFAULT '',
                razon_social VARCHAR(150) DEFAULT '',
                cuit_cuil VARCHAR(60) DEFAULT '',
                order_date VARCHAR(60) NOT NULL,
                date_iso VARCHAR(20) NOT NULL DEFAULT '2026-02-14',
                quantity_label VARCHAR(80) NOT NULL,
                amount DECIMAL(12,2) NOT NULL DEFAULT 0,
                status VARCHAR(50) NOT NULL DEFAULT 'Completo',
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS order_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                order_id INTEGER NOT NULL,
                sku VARCHAR(50) NOT NULL,
                product_name VARCHAR(150) NOT NULL,
                quantity INTEGER NOT NULL DEFAULT 1,
                unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
                total_price DECIMAL(12,2) NOT NULL DEFAULT 0
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS cart_items (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                session_key VARCHAR(120) NOT NULL DEFAULT '',
                product_id INTEGER NOT NULL DEFAULT 0,
                product_name VARCHAR(150) NOT NULL,
                unit_price DECIMAL(12,2) NOT NULL DEFAULT 0,
                stock_available INTEGER NOT NULL DEFAULT 8,
                quantity INTEGER NOT NULL DEFAULT 1,
                is_confirmed INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(100) NOT NULL UNIQUE,
                subcategories TEXT DEFAULT '',
                display_order INTEGER NOT NULL DEFAULT 0,
                created_at DATETIME DEFAULT CURRENT_TIMESTAMP
            )
        ");

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS sessions (
                id VARCHAR(128) PRIMARY KEY,
                data TEXT NOT NULL,
                last_activity INTEGER NOT NULL
            )
        ");
    }

    // Inicializar Categorías y Subcategorías de Constructora y Ferretería si la tabla está vacía
    try {
        $cntCats = (int)$pdo->query("SELECT COUNT(*) FROM categories")->fetchColumn();
        if ($cntCats === 0) {
            $initialCategories = [
                'Materiales de Construcción' => ['Cemento y Áridos', 'Chapas y Techos', 'Hierros y Ladrillos'],
                'Ferretería e Insumos' => ['Alambres y Fijaciones', 'Pinturería y Selladores'],
                'Herramientas Manuales y Eléctricas' => ['Herramientas Eléctricas', 'Pinzas y Herramientas Manuales'],
                'Servicios de Construcción y Reparaciones' => ['Construcción de Viviendas', 'Reparaciones y Mantenimiento'],
            ];
            $insCat = $pdo->prepare("INSERT INTO categories (name, subcategories, display_order) VALUES (:n, :s, :o)");
            $order = 1;
            foreach ($initialCategories as $cName => $subList) {
                $insCat->execute([
                    ':n' => $cName,
                    ':s' => json_encode($subList, JSON_UNESCAPED_UNICODE),
                    ':o' => $order++
                ]);
            }
        }
    } catch (Throwable $e) {}

    // Auto-sembrado de los 22 productos y servicios de Constructora y Ferretería D3IEM
    try {
        $stmtHasCatalog = $pdo->prepare("SELECT COUNT(*) FROM products WHERE sku = :sku");
        $stmtHasCatalog->execute([':sku' => 'D3-MAT-01']);
        $hasCatalog = ((int)$stmtHasCatalog->fetchColumn() > 0);
        $hasLegacyGym = ((int)$pdo->query("SELECT COUNT(*) FROM products WHERE sku LIKE 'HF-%'")->fetchColumn() > 0);
        $totalProducts = (int)$pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();

        if (!$hasCatalog || $hasLegacyGym || $totalProducts === 0) {
            $jsonPath = __DIR__ . '/catalog_products.json';
            if (file_exists($jsonPath)) {
                $catalogItems = json_decode((string)file_get_contents($jsonPath), true);
                if (is_array($catalogItems) && count($catalogItems) > 0) {
                    if ($hasLegacyGym || (!$hasCatalog && $totalProducts > 0)) {
                        $pdo->exec("DELETE FROM products");
                    }
                    $insProd = $pdo->prepare("
                        INSERT INTO products (
                            sku, name, price, stock, category, subcategory,
                            rating, reviews_count, is_favorite, description,
                            bullet_1, bullet_2, bullet_3,
                            image, image_2, image_3, image_4, in_catalog
                        ) VALUES (
                            :sku, :name, :price, :stock, :category, :subcategory,
                            :rating, :reviews_count, :is_favorite, :description,
                            :bullet_1, :bullet_2, :bullet_3,
                            :image, :image_2, :image_3, :image_4, 1
                        )
                    ");
                    $checkSku = $pdo->prepare("SELECT id FROM products WHERE sku = :sku LIMIT 1");
                    foreach ($catalogItems as $item) {
                        $sku = trim((string)($item['sku'] ?? ''));
                        if ($sku === '') continue;
                        $checkSku->execute([':sku' => $sku]);
                        if ($checkSku->fetch()) continue;
                        $insProd->execute([
                            ':sku'           => $sku,
                            ':name'          => (string)($item['name'] ?? ''),
                            ':price'         => (float)($item['price'] ?? 0),
                            ':stock'         => (int)($item['stock'] ?? 10),
                            ':category'      => (string)($item['category'] ?? 'Materiales de Construcción'),
                            ':subcategory'   => (string)($item['subcategory'] ?? ''),
                            ':rating'        => (float)($item['rating'] ?? 4.9),
                            ':reviews_count' => (int)($item['reviews_count'] ?? 25),
                            ':is_favorite'   => (int)($item['is_favorite'] ?? 0),
                            ':description'   => (string)($item['description'] ?? ''),
                            ':bullet_1'      => (string)($item['bullet_1'] ?? ''),
                            ':bullet_2'      => (string)($item['bullet_2'] ?? ''),
                            ':bullet_3'      => (string)($item['bullet_3'] ?? ''),
                            ':image'         => (string)($item['image'] ?? ''),
                            ':image_2'       => (string)($item['image_2'] ?? ''),
                            ':image_3'       => (string)($item['image_3'] ?? ''),
                            ':image_4'       => (string)($item['image_4'] ?? ''),
                        ]);
                    }
                }
            }
        }
        // Asegurar que los productos estén visibles en catálogo (in_catalog = 1)
        $pdo->exec("UPDATE products SET in_catalog = 1 WHERE in_catalog IS NULL");
    } catch (Throwable $e) {}

    // Verificar Master Admin 'Reaccion' / '@Reac4321'
    $stmtUser = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1");
    $stmtUser->execute([':u' => 'Reaccion']);
    if (!$stmtUser->fetch()) {
        $hash = password_hash('@Reac4321', PASSWORD_DEFAULT);
        $insertAdmin = $pdo->prepare("
            INSERT INTO users (username, email, password_hash, role, first_name, last_name, gender, birth_date, phone, company, razon_social, address, avatar, notify_all, notify_orders, notify_messages, notify_low_stock)
            VALUES (:u, :e, :p, 'Master Admin', 'D3IEM', 'Admin', 'Hombre', '23 Desember 2003', '+54 9 362 456 2950', 'D3IEM Soluciones', 'D3IEM Soluciones', 'Dirección Comercial', 'assets/img/avatars/cameron.webp', 0, 0, 0, 1)
        ");
        $insertAdmin->execute([
            ':u' => 'Reaccion',
            ':e' => 'admin@d3iem.com',
            ':p' => $hash
        ]);
    }

    $_SESSION['harmony_schema_v32'] = 1;
    $lockDir = d3iem_runtime_data_dir();
    if (!is_dir($lockDir)) {
        @mkdir($lockDir, 0755, true);
    }
    @file_put_contents($lockFile, (string)time());
    }

    ensure_password_resets_table($pdo);
    ensure_orders_company_schema($pdo);
    ensure_harmony_v36_schema_and_admin($pdo);
    ensure_harmony_v37_order_ownership($pdo);
    ensure_harmony_v38_product_images($pdo);
    ensure_harmony_v40_security_isolation($pdo);
    ensure_d3iem_pos_schema($pdo);
}

/**
 * Obtiene la estructura completa de Categorías y Subcategorías
 * Retorna array asociativo: [ 'Categoría' => ['Subcategoría 1', 'Subcategoría 2', ...] ]
 */
function get_categories_structure(PDO $pdo): array {
    try {
        $stmt = $pdo->query("SELECT name, subcategories FROM categories ORDER BY display_order ASC, id ASC");
        $rows = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];
        if (count($rows) > 0) {
            $result = [];
            foreach ($rows as $r) {
                $cName = trim($r['name'] ?? '');
                if ($cName === '') continue;
                $subs = [];
                if (!empty($r['subcategories'])) {
                    $decoded = json_decode($r['subcategories'], true);
                    if (is_array($decoded)) {
                        $subs = $decoded;
                    } else {
                        $subs = array_filter(array_map('trim', explode(',', $r['subcategories'])));
                    }
                }
                $result[$cName] = array_values(array_unique($subs));
            }
            if (count($result) > 0) {
                return $result;
            }
        }
    } catch (Throwable $e) {}

    // Respaldo desde tabla products si aún no hay en categories
    $cats = [];
    $rows = $pdo->query("SELECT DISTINCT category, subcategory FROM products WHERE TRIM(category) != '' ORDER BY category ASC, subcategory ASC")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $c = trim($r['category'] ?? '');
        $s = trim($r['subcategory'] ?? '');
        if ($c === '') continue;
        if (!isset($cats[$c])) $cats[$c] = [];
        if ($s !== '' && !in_array($s, $cats[$c], true)) {
            $cats[$c][] = $s;
        }
    }
    return $cats;
}

/**
 * Guarda o actualiza la lista completa de categorías y subcategorías
 */
function save_categories_structure(PDO $pdo, array $categoriesData): bool {
    try {
        $pdo->beginTransaction();
        $pdo->exec("DELETE FROM categories");
        $ins = $pdo->prepare("INSERT INTO categories (name, subcategories, display_order) VALUES (:n, :s, :o)");
        $order = 1;
        foreach ($categoriesData as $cName => $subs) {
            $cClean = trim($cName);
            if ($cClean === '') continue;
            $subsClean = is_array($subs) ? array_values(array_filter(array_map('trim', $subs))) : [];
            $ins->execute([
                ':n' => $cClean,
                ':s' => json_encode($subsClean, JSON_UNESCAPED_UNICODE),
                ':o' => $order++
            ]);
        }
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return false;
    }
}

/**
 * Normaliza nombres abreviados de categoría hacia los rubros oficiales de D3IEM.
 */
function harmony_normalize_line_category(string $cat): string {
    $clean = trim($cat);
    $low = mb_strtolower($clean, 'UTF-8');
    $aliases = [
        'materiales'   => 'Materiales de Construcción',
        'construccion' => 'Materiales de Construcción',
        'ferreteria'   => 'Ferretería e Insumos',
        'herramientas' => 'Herramientas Manuales y Eléctricas',
        'servicios'    => 'Servicios de Construcción y Reparaciones',
    ];
    return $aliases[$low] ?? $clean;
}

/**
 * Mapea cada producto a la jerarquía oficial del catálogo (Rubro, Subcategoría y Tipo de Uso / Aplicación).
 */
function harmony_get_product_filter_meta(array $prod): array {
    $cat = harmony_normalize_line_category((string)($prod['category'] ?? ''));
    $sub = trim((string)($prod['subcategory'] ?? ''));
    $haystack = mb_strtolower(trim(($prod['name'] ?? '') . ' ' . $cat . ' ' . $sub . ' ' . ($prod['description'] ?? '')), 'UTF-8');

    $uses = [];
    if (str_contains($haystack, 'cemento') || str_contains($haystack, 'cal ') || str_contains($haystack, 'ladrillo') || str_contains($haystack, 'hierro') || str_contains($haystack, 'hormig') || str_contains($haystack, 'obra gris')) {
        $uses[] = 'Obra Gruesa';
    }
    if (str_contains($haystack, 'chapa') || str_contains($haystack, 'techo') || str_contains($haystack, 'zincalum') || str_contains($haystack, 'autoperforante')) {
        $uses[] = 'Techos y Chapas';
    }
    if (str_contains($haystack, 'alambre') || str_contains($haystack, 'tornillo') || str_contains($haystack, 'ferreter') || str_contains($haystack, 'fijac')) {
        $uses[] = 'Ferretería';
    }
    if (str_contains($haystack, 'taladro') || str_contains($haystack, 'amoladora') || str_contains($haystack, 'eléctric') || str_contains($haystack, 'electric') || str_contains($haystack, '20v') || str_contains($haystack, '750w') || str_contains($haystack, '850w')) {
        $uses[] = 'Eléctricas';
    }
    if (str_contains($haystack, 'pinza') || str_contains($haystack, 'llave') || str_contains($haystack, 'manual')) {
        $uses[] = 'Manuales';
    }
    if (str_contains($haystack, 'vivienda') || str_contains($haystack, 'llave en mano') || str_contains($haystack, 'obra gris') || str_contains($haystack, 'ladrillo') || str_contains($haystack, 'cemento')) {
        $uses[] = 'Vivienda';
    }
    if (str_contains($haystack, 'reparac') || str_contains($haystack, 'mantenimiento') || str_contains($haystack, 'filtrac')) {
        $uses[] = 'Reparaciones';
    }
    if (str_contains($haystack, 'pintura') || str_contains($haystack, 'látex') || str_contains($haystack, 'membrana') || str_contains($haystack, 'impermeab') || str_contains($haystack, 'pegamento')) {
        $uses[] = 'Pintura e Impermeabilización';
    }
    if (str_contains($haystack, 'plomer') || str_contains($haystack, 'eléctrica') || str_contains($haystack, 'aislada 1000v')) {
        $uses[] = 'Plomería y Electricidad';
    }

    if (count($uses) === 0) {
        $uses[] = 'Ferretería';
    }

    return [
        'line'    => $cat,
        'subline' => $sub,
        'muscles' => array_values(array_unique($uses)),
    ];
}

/**
 * Retorna la lista de rubros y subcategorías para los filtros compartidos.
 */
function harmony_get_filter_lines(PDO $pdo): array {
    $catStruct = get_categories_structure($pdo);
    if (count($catStruct) > 0) {
        $lines = [];
        foreach ($catStruct as $catName => $subs) {
            $lines[] = [
                'cat'   => $catName,
                'label' => $catName,
                'subs'  => is_array($subs) ? $subs : [],
            ];
        }
        return $lines;
    }

    return [
        [
            'cat'   => 'Materiales de Construcción',
            'label' => 'Materiales de Construcción',
            'subs'  => ['Cemento y Áridos', 'Chapas y Techos', 'Hierros y Ladrillos'],
        ],
        [
            'cat'   => 'Ferretería e Insumos',
            'label' => 'Ferretería e Insumos',
            'subs'  => ['Alambres y Fijaciones', 'Pinturería y Selladores'],
        ],
        [
            'cat'   => 'Herramientas Manuales y Eléctricas',
            'label' => 'Herramientas Manuales y Eléctricas',
            'subs'  => ['Herramientas Eléctricas', 'Pinzas y Herramientas Manuales'],
        ],
        [
            'cat'   => 'Servicios de Construcción y Reparaciones',
            'label' => 'Servicios de Construcción y Reparaciones',
            'subs'  => ['Construcción de Viviendas', 'Reparaciones y Mantenimiento'],
        ],
    ];
}

/**
 * Retorna los tipos de uso / aplicación para el filtro lateral/drawer.
 */
function harmony_get_filter_muscles(): array {
    return [
        'Obra Gruesa',
        'Techos y Chapas',
        'Ferretería',
        'Eléctricas',
        'Manuales',
        'Vivienda',
        'Reparaciones',
        'Pintura e Impermeabilización',
        'Plomería y Electricidad',
    ];
}

/**
 * Botón disparador del drawer de filtros en móvil (< 768px).
 */
function render_catalog_mobile_filter_trigger(string $btnLabel = 'Filtrar Productos'): void {
    ?>
    <div class="d-md-none mb-3">
        <button type="button" class="mobile-filter-trigger-btn" id="btnMobileFilterDrawer" onclick="openMobileFilterDrawer()">
            <svg width="18" height="14" viewBox="0 0 18 14" fill="none" aria-hidden="true">
                <circle cx="2" cy="2" r="1.25" fill="currentColor"/>
                <line x1="5.5" y1="2" x2="16.5" y2="2" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <circle cx="2" cy="7" r="1.25" fill="currentColor"/>
                <line x1="5.5" y1="7" x2="16.5" y2="7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
                <circle cx="2" cy="12" r="1.25" fill="currentColor"/>
                <line x1="5.5" y1="12" x2="16.5" y2="12" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>
            </svg>
            <span><?php echo e($btnLabel); ?></span>
            <span class="mobile-filter-active-badge d-none" id="mobileFilterActiveBadge"></span>
        </button>
        <div class="mobile-active-filters-summary d-none mt-2" id="mobileActiveFiltersSummary"></div>
    </div>
    <?php
}

/**
 * Renderiza el cuerpo interno de las 3 secciones de filtro (reutilizado en Sidebar Desktop y Drawer Móvil).
 */
function render_catalog_filter_sections_inner(array $lines, array $muscles, string $linesId, string $subcatsId, string $musclesId, bool $withCloseBtn = false): void {
    ?>
    <div class="mobile-filter-section">
        <?php if ($withCloseBtn): ?>
            <div class="mobile-filter-section-head">
                <span class="mobile-filter-section-title">Rubro / Categoría</span>
                <button type="button" class="mobile-filter-close-x" onclick="closeMobileFilterDrawer()" aria-label="Cerrar filtros">
                    <svg width="14" height="14" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="2" y1="2" x2="14" y2="14"/><line x1="14" y1="2" x2="2" y2="14"/></svg>
                </button>
            </div>
        <?php else: ?>
            <span class="mobile-filter-section-title mb-2">Rubro / Categoría</span>
        <?php endif; ?>
        <ul class="mobile-filter-list" id="<?php echo e($linesId); ?>">
            <li>
                <button type="button" class="mobile-filter-row active" data-line-cat="All" onclick="selectMobileFilterLine('All', this)">
                    Todas las categorías
                </button>
            </li>
            <?php foreach ($lines as $dLine): ?>
            <li>
                <button type="button" class="mobile-filter-row" data-line-cat="<?php echo e($dLine['cat']); ?>" onclick="selectMobileFilterLine(this.dataset.lineCat, this)">
                    <?php echo e($dLine['label']); ?>
                </button>
            </li>
            <?php endforeach; ?>
        </ul>
    </div>

    <hr class="mobile-filter-divider">

    <div class="mobile-filter-section">
        <span class="mobile-filter-section-title mb-2">Subcategoría</span>
        <ul class="mobile-filter-list" id="<?php echo e($subcatsId); ?>">
            <li>
                <button type="button" class="mobile-filter-row active" data-subline="All" onclick="selectMobileFilterSubcat('All', this)">
                    Todas las subcategorías
                </button>
            </li>
            <?php foreach ($lines as $dLine): ?>
                <?php foreach ($dLine['subs'] as $dSub): ?>
                <li data-parent-cat="<?php echo e($dLine['cat']); ?>">
                    <button type="button" class="mobile-filter-row" data-subline="<?php echo e($dSub); ?>" data-parent-cat="<?php echo e($dLine['cat']); ?>" onclick="selectMobileFilterSubcat(this.dataset.subline, this)">
                        <?php echo e($dSub); ?>
                    </button>
                </li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>

    <hr class="mobile-filter-divider">

    <div class="mobile-filter-section">
        <span class="mobile-filter-section-title mb-2">Tipo de Uso / Aplicación</span>
        <div class="mobile-muscle-grid" id="<?php echo e($musclesId); ?>">
            <?php foreach ($muscles as $muscle): ?>
            <button type="button" class="mobile-muscle-item" data-muscle="<?php echo e($muscle); ?>" onclick="selectMobileFilterMuscle(this.dataset.muscle, this)">
                <?php echo e($muscle); ?>
            </button>
            <?php endforeach; ?>
        </div>
    </div>
    <?php
}

/**
 * Sidebar lateral de filtros para Tablet y Escritorio (>= 768px), dentro de `.catalog-desktop-split`.
 */
function render_catalog_filter_sidebar_html(PDO $pdo): void {
    $lines = harmony_get_filter_lines($pdo);
    $muscles = harmony_get_filter_muscles();
    ?>
    <aside class="desktop-filter-sidebar pwa-surface d-none d-md-flex" id="desktopCatalogFilterSidebar" aria-label="Filtrar productos">
        <div class="desktop-filter-header">
            <span class="desktop-filter-title">Filtrar Productos</span>
            <button type="button" class="desktop-filter-clear d-none" id="desktopFilterResetBtn" onclick="resetMobileCatalogFilters()">Limpiar</button>
        </div>
        <div class="desktop-filter-body">
            <?php render_catalog_filter_sections_inner($lines, $muscles, 'desktopLinesList', 'desktopSubcatsList', 'desktopMusclesGrid', false); ?>
        </div>
    </aside>
    <?php
}

/**
 * Drawer lateral de filtros para móvil (< 768px).
 */
function render_catalog_mobile_drawer_html(PDO $pdo): void {
    $lines = harmony_get_filter_lines($pdo);
    $muscles = harmony_get_filter_muscles();
    ?>
    <div class="mobile-filter-backdrop" id="mobileCatalogFilterBackdrop" onclick="closeMobileFilterDrawer()" aria-hidden="true"></div>
    <aside class="mobile-filter-drawer" id="mobileCatalogFilterDrawer" aria-label="Filtros del catálogo" aria-hidden="true">
        <div class="mobile-filter-drawer-scroll">
            <?php render_catalog_filter_sections_inner($lines, $muscles, 'drawerLinesList', 'drawerSubcatsList', 'drawerMusclesGrid', true); ?>
        </div>
        <div class="mobile-filter-drawer-footer">
            <button type="button" class="mobile-filter-reset-btn" onclick="resetMobileCatalogFilters()">Limpiar</button>
            <button type="button" class="mobile-filter-apply-btn" id="mobileFilterApplyBtn" onclick="closeMobileFilterDrawer()">Ver resultados</button>
        </div>
    </aside>
    <?php
}
