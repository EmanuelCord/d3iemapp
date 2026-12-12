<?php
/**
 * Seguridad OWASP, Gestión de Sesiones (HttpOnly, Secure, SameSite), Roles (Admin / Cliente) y Sanitización XSS/CSRF
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/db.php';

/**
 * Indica si la sesión actual está en modo Vista Cliente (Catálogo, Pedidos Cliente, Mensajes Cliente)
 */
function is_client_mode(): bool {
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    if ($role === 'cliente') {
        return true;
    }
    return (($_SESSION['view_mode'] ?? 'admin') === 'cliente');
}

/**
 * Determina si hay algún usuario con sesión iniciada (Admin o Cliente)
 */
function is_user_logged_in(): bool {
    return (!empty($_SESSION['user_id']) || !empty($_SESSION['client_id']));
}

/**
 * Indica si el usuario actual es un cliente registrado
 */
function is_registered_client(): bool {
    if (!empty($_SESSION['client_id'])) {
        return true;
    }
    if (!empty($_SESSION['user_id']) && strtolower((string)($_SESSION['role'] ?? '')) === 'cliente') {
        return true;
    }
    return false;
}

/**
 * Indica si el usuario actual es administrador
 */
function is_admin_user(): bool {
    if (!empty($_SESSION['client_id'])) {
        return false;
    }
    $role = strtolower((string)($_SESSION['role'] ?? ''));
    if ($role === 'cliente') {
        return false;
    }
    return (!empty($_SESSION['user_id']) && in_array($role, ['admin', 'master admin'], true));
}

/**
 * Determina la URL de destino al cerrar sesión.
 * Si el usuario es cliente registrado o está en modo cliente, vuelve directamente al catálogo;
 * si es administrador en modo admin, vuelve a la pantalla de inicio de sesión.
 */
function get_logout_redirect_url(): string {
    if (is_registered_client() || is_client_mode()) {
        return 'catalogo.php';
    }
    return 'login.php';
}

/**
 * Obtiene los datos del usuario logueado actualmente sin redirigir (retorna null si es invitado)
 */
function get_logged_user(): ?array {
    if (!is_user_logged_in()) {
        return null;
    }

    $pdo = get_db();

    if (!empty($_SESSION['client_id'])) {
        $stmtCl = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
        $stmtCl->execute([':id' => (int)$_SESSION['client_id']]);
        $cl = $stmtCl->fetch();
        $stmtCl->closeCursor();
        if ($cl) {
            return [
                'id'               => (int)$cl['id'],
                'username'         => $cl['name'],
                'email'            => $cl['email'],
                'role'             => 'Cliente',
                'first_name'       => $cl['first_name'] ?: $cl['name'],
                'last_name'        => $cl['last_name'] ?: '',
                'gender'           => $cl['gender'] ?? 'Hombre',
                'birth_date'       => $cl['birth_date'] ?? '23 Desember 2003',
                'phone'            => $cl['phone'] ?? '',
                'company'          => $cl['company'] ?? '',
                'razon_social'     => $cl['razon_social'] ?? '',
                'cuit_cuil'        => $cl['cuit_cuil'] ?? '',
                'address'          => $cl['address'] ?? '',
                'avatar'           => $cl['avatar'] ?? 'assets/img/avatars/cameron.webp',
                'password_hash'    => $cl['password_hash'] ?? '',
                'is_client'        => true,
                'notify_all'       => 0,
                'notify_orders'    => 1,
                'notify_messages'  => 1,
                'notify_low_stock' => 0,
            ];
        }
    }

    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = :id LIMIT 1");
        $stmt->execute([':id' => (int)$_SESSION['user_id']]);
        $user = $stmt->fetch();
        $stmt->closeCursor();
        if ($user) {
            return $user;
        }
    }

    return null;
}

/**
 * Requiere sesión autenticada (Admin o Cliente) o redirige a login.php
 */
function require_auth(): array {
    $user = get_logged_user();
    if (!$user) {
        $currentPage = basename($_SERVER['PHP_SELF'] ?? 'index.php');
        $redirectParam = ($currentPage !== 'index.php' && $currentPage !== 'login.php' && $currentPage !== 'catalogo.php')
            ? '?redirect=' . urlencode($currentPage)
            : '';
        header('Location: login.php' . $redirectParam);
        exit;
    }

    return $user;
}

/**
 * Indica si la conexión actual utiliza HTTPS
 */
function harmony_is_https(): bool {
    return (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);
}

/**
 * Determina si la petición proviene exclusivamente del entorno de desarrollo local
 */
function harmony_is_local_env(): bool {
    $addr = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
    $host = strtolower(preg_replace('/:\d+$/', '', trim((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''))));
    return in_array($addr, ['127.0.0.1', '::1'], true)
        && ($host === '' || in_array($host, ['localhost', '127.0.0.1', '::1'], true));
}

/**
 * Requiere rol de Administrador autenticado; bloquea clientes y peticiones no autorizadas
 */
function require_admin(): array {
    $user = require_auth();
    if (!is_admin_user()) {
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
        if ($isAjax) {
            http_response_code(403);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['ok' => false, 'message' => 'Acceso denegado.']);
            exit;
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            http_response_code(403);
            exit('Acceso denegado.');
        }
        header('Location: catalogo.php');
        exit;
    }
    return $user;
}

/**
 * Clave de propietario para aislar ítems del carrito por usuario/cliente o sesión de invitado
 */
function get_cart_owner_key(): string {
    if (!empty($_SESSION['user_id'])) {
        return 'u:' . (int)$_SESSION['user_id'];
    }
    if (!empty($_SESSION['client_id'])) {
        return 'c:' . (int)$_SESSION['client_id'];
    }
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    return 'g:' . hash('sha256', (string)session_id());
}

/**
 * Transfiere ítems del carrito de invitado hacia la cuenta tras iniciar sesión o registrarse
 */
function migrate_guest_cart_to_owner(PDO $pdo, string $oldKey, string $newKey): void {
    if ($oldKey === '' || $newKey === '' || $oldKey === $newKey) {
        return;
    }
    try {
        $stmtOld = $pdo->prepare("SELECT id, product_id, quantity, unit_price FROM cart_items WHERE session_key = :sk");
        $stmtOld->execute([':sk' => $oldKey]);
        $oldRows = $stmtOld->fetchAll();
        $stmtOld->closeCursor();
        if (empty($oldRows)) {
            return;
        }

        $stmtFind = $pdo->prepare("SELECT id, quantity FROM cart_items WHERE session_key = :sk AND product_id = :pid LIMIT 1");
        $stmtUpd  = $pdo->prepare("UPDATE cart_items SET quantity = :qty, unit_price = :uprice WHERE id = :id");
        $stmtDel  = $pdo->prepare("DELETE FROM cart_items WHERE id = :id");
        $stmtMove = $pdo->prepare("UPDATE cart_items SET session_key = :new_sk WHERE id = :id");

        foreach ($oldRows as $row) {
            $pid = (int)($row['product_id'] ?? 0);
            $stmtFind->execute([':sk' => $newKey, ':pid' => $pid]);
            $target = $stmtFind->fetch();
            $stmtFind->closeCursor();
            if ($target) {
                $mergedQty = max(1, (int)$target['quantity']) + max(1, (int)$row['quantity']);
                $stmtUpd->execute([
                    ':qty'    => $mergedQty,
                    ':uprice' => (float)$row['unit_price'],
                    ':id'     => (int)$target['id'],
                ]);
                $stmtDel->execute([':id' => (int)$row['id']]);
            } else {
                $stmtMove->execute([
                    ':new_sk' => $newKey,
                    ':id'     => (int)$row['id'],
                ]);
            }
        }
    } catch (Throwable $e) {}
}

/**
 * Valida que una ruta de imagen preexistente pertenezca a carpetas locales permitidas
 * o a una URL pública válida de Supabase Storage.
 */
function harmony_validate_local_image_path(string $path, string $default = ''): string {
    $clean = trim(str_replace('\\', '/', $path));
    if ($clean === '' || str_contains($clean, '..') || str_contains($clean, "\0")) {
        return $default;
    }
    if (preg_match('#^assets/img/(?:products|avatars)/[A-Za-z0-9._\- /]+\.(?:webp|png|jpg|jpeg|gif|svg)$#i', $clean)) {
        return $clean;
    }
    $supaUrl = rtrim((string)(function_exists('d3iem_env_value') ? d3iem_env_value('SUPABASE_URL') : (getenv('SUPABASE_URL') ?: '')), '/');
    if ($supaUrl !== '' && str_starts_with($clean, $supaUrl . '/storage/v1/object/public/')) {
        return $clean;
    }
    if (preg_match('#^https://[A-Za-z0-9.-]+\.supabase\.co/storage/v1/object/public/[A-Za-z0-9._\-/]+\.(?:webp|png|jpg|jpeg|gif|svg)$#i', $clean)) {
        return $clean;
    }
    return $default;
}

/**
 * Valida archivo de imagen subido verificando upload real, tamaño y MIME real (sin confiar en la extensión)
 */
function harmony_validate_uploaded_image(
    array $file,
    int $maxBytes = 5242880,
    array $allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']
): ?array {
    if (empty($file['tmp_name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $tmp = (string)$file['tmp_name'];
    if (!is_uploaded_file($tmp)) {
        return null;
    }
    $size = (int)($file['size'] ?? @filesize($tmp) ?: 0);
    if ($size <= 0 || $size > $maxBytes) {
        return null;
    }
    $info = @getimagesize($tmp);
    if ($info === false || empty($info['mime'])) {
        return null;
    }
    $mime = strtolower((string)$info['mime']);
    if (!isset($allowedMimes[$mime])) {
        return null;
    }
    return [
        'tmp_name' => $tmp,
        'ext'      => $allowedMimes[$mime],
        'mime'     => $mime,
    ];
}

/**
 * Sube un archivo de imagen a Supabase Storage si SUPABASE_URL y SUPABASE_SERVICE_ROLE_KEY
 * están definidos en variables de entorno; devuelve la URL pública o cadena vacía si no aplica.
 */
function d3iem_supabase_storage_upload(string $bytes, string $objectPath, string $mimeType = 'image/jpeg'): string {
    $envGet = static function (string $key, string $fallback = ''): string {
        if (function_exists('d3iem_env_value')) {
            return d3iem_env_value($key, $fallback);
        }
        $v = getenv($key);
        if ($v !== false && trim((string)$v) !== '') {
            return trim((string)$v);
        }
        return $fallback;
    };

    $supaUrl = rtrim($envGet('SUPABASE_URL'), '/');
    $supaKey = $envGet('SUPABASE_SERVICE_ROLE_KEY');
    if ($supaKey === '') {
        $supaKey = $envGet('SUPABASE_KEY');
    }
    if ($supaUrl === '' || $supaKey === '' || $bytes === '') {
        return '';
    }

    $bucket = trim($envGet('SUPABASE_STORAGE_BUCKET', 'd3iem-media'), '/');
    if ($bucket === '') {
        $bucket = 'd3iem-media';
    }

    $cleanObj = ltrim(str_replace('\\', '/', $objectPath), '/');
    $encodedObj = implode('/', array_map('rawurlencode', array_filter(explode('/', $cleanObj), static fn($p) => $p !== '')));
    $uploadUrl = $supaUrl . '/storage/v1/object/' . rawurlencode($bucket) . '/' . $encodedObj;
    $publicUrl = $supaUrl . '/storage/v1/object/public/' . rawurlencode($bucket) . '/' . $encodedObj;

    $statusCode = 0;
    if (function_exists('curl_init')) {
        $ch = curl_init($uploadUrl);
        if ($ch !== false) {
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $bytes,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 15,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $supaKey,
                    'apikey: ' . $supaKey,
                    'Content-Type: ' . $mimeType,
                    'x-upsert: true',
                ],
            ]);
            curl_exec($ch);
            $statusCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method'        => 'POST',
                'header'        => "Authorization: Bearer {$supaKey}\r\napikey: {$supaKey}\r\nContent-Type: {$mimeType}\r\nx-upsert: true\r\n",
                'content'       => $bytes,
                'timeout'       => 15,
                'ignore_errors' => true,
            ],
        ]);
        @file_get_contents($uploadUrl, false, $ctx);
        if (!empty($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m)) {
            $statusCode = (int)$m[1];
        }
    }

    if ($statusCode >= 200 && $statusCode < 300) {
        return $publicUrl;
    }
    return '';
}

/**
 * Guarda una imagen subida en Supabase Storage (si está configurado) o en disco local.
 * Devuelve la URL pública o ruta relativa lista para guardar en BD, o '' si falla.
 */
function d3iem_save_uploaded_image(string $sourcePathOrBytes, bool $isRawBytes, string $relPath, string $mimeType = 'image/jpeg'): string {
    $cleanRel = ltrim(str_replace('\\', '/', $relPath), '/');
    $bytes = $isRawBytes ? $sourcePathOrBytes : @file_get_contents($sourcePathOrBytes);
    if (!is_string($bytes) || $bytes === '') {
        return '';
    }

    $objectPath = preg_replace('#^assets/img/#', '', $cleanRel);
    $supaPublicUrl = d3iem_supabase_storage_upload($bytes, (string)$objectPath, $mimeType);
    if ($supaPublicUrl !== '') {
        return $supaPublicUrl;
    }

    $destAbs = dirname(__DIR__) . '/' . $cleanRel;
    $destDir = dirname($destAbs);
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0755, true);
    }
    if (!$isRawBytes && is_uploaded_file($sourcePathOrBytes)) {
        if (@move_uploaded_file($sourcePathOrBytes, $destAbs)) {
            return $cleanRel;
        }
    }
    if (@file_put_contents($destAbs, $bytes) !== false) {
        return $cleanRel;
    }
    return '';
}

/**
 * Intenta autenticar usuario Admin ('Reaccion' / email) o Cliente registrado en tabla clients
 */
function attempt_login(string $identifier, string $password): bool {
    $pdo = get_db();
    $cleanId = trim($identifier);
    $preLoginGuestCartKey = (!is_user_logged_in() && session_id() !== '')
        ? ('g:' . hash('sha256', (string)session_id()))
        : '';

    // 1. Buscar en tabla users (Master Admin / usuarios)
    $stmt = $pdo->prepare("
        SELECT * FROM users 
        WHERE LOWER(username) = LOWER(:id1) OR LOWER(email) = LOWER(:id2)
        LIMIT 1
    ");
    $stmt->execute([
        ':id1' => $cleanId,
        ':id2' => $cleanId
    ]);
    $user = $stmt->fetch();
    $stmt->closeCursor();

    if ($user && password_verify($password, (string)$user['password_hash'])) {
        session_regenerate_id(true);
        unset($_SESSION['client_id']);
        $_SESSION['user_id']    = (int)$user['id'];
        $_SESSION['username']   = $user['username'];
        $_SESSION['role']       = $user['role'];
        $_SESSION['view_mode']  = (strtolower($user['role']) === 'cliente') ? 'cliente' : 'admin';
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        if ($preLoginGuestCartKey !== '') {
            migrate_guest_cart_to_owner($pdo, $preLoginGuestCartKey, get_cart_owner_key());
        }
        return true;
    }

    // 2. Buscar en tabla clients (Clientes creados en Crear Cliente; requiere password_hash válido)
    $stmtCl = $pdo->prepare("
        SELECT * FROM clients
        WHERE LOWER(email) = LOWER(:id1) OR LOWER(name) = LOWER(:id2) OR LOWER(first_name) = LOWER(:id3)
        LIMIT 1
    ");
    $stmtCl->execute([
        ':id1' => $cleanId,
        ':id2' => $cleanId,
        ':id3' => $cleanId
    ]);
    $client = $stmtCl->fetch();
    $stmtCl->closeCursor();

    if ($client) {
        $storedHash = (string)($client['password_hash'] ?? '');
        if ($storedHash !== '' && password_verify($password, $storedHash)) {
            session_regenerate_id(true);
            unset($_SESSION['user_id']);
            $_SESSION['client_id']  = (int)$client['id'];
            $_SESSION['username']   = $client['name'];
            $_SESSION['role']       = 'Cliente';
            $_SESSION['view_mode']  = 'cliente';
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            if ($preLoginGuestCartKey !== '') {
                migrate_guest_cart_to_owner($pdo, $preLoginGuestCartKey, get_cart_owner_key());
            }
            return true;
        }
    }

    return false;
}

/**
 * Genera variantes fonéticas y acentuadas de un término de búsqueda
 * para que coincida en la base de datos tanto con tildes como sin tildes,
 * en mayúsculas, minúsculas o mixto.
 */
function get_search_variants(string $term): array {
    $term = trim($term);
    if ($term === '') return [];

    $variants = [$term];
    $unaccented = strtr($term, [
        'á'=>'a', 'é'=>'e', 'í'=>'i', 'ó'=>'o', 'ú'=>'u', 'ü'=>'u', 'ñ'=>'n',
        'Á'=>'a', 'É'=>'e', 'Í'=>'i', 'Ó'=>'o', 'Ú'=>'u', 'Ü'=>'u', 'Ñ'=>'n'
    ]);
    if ($unaccented !== $term) {
        $variants[] = $unaccented;
    }

    $accentRules = [
        'olimpico'   => 'olímpico',
        'olimpica'   => 'olímpica',
        'extension'  => 'extensión',
        'hiper'      => 'híper',
        'maquina'    => 'máquina',
        'maquinas'   => 'máquinas',
        'categoria'  => 'categoría',
        'categorias' => 'categorías',
        'posicion'   => 'posición',
        'posiciones' => 'posiciones',
        'biceps'     => 'bíceps',
        'triceps'    => 'tríceps',
        'gluteo'     => 'glúteo',
        'gluteos'    => 'glúteos',
        'linea'      => 'línea',
        'lineas'     => 'líneas',
        'nordico'    => 'nórdico',
        'nordicos'   => 'nórdicos',
        'bulgara'    => 'búlgara',
        'bulgaras'   => 'búlgaras',
    ];
    $lower = mb_strtolower($unaccented, 'UTF-8');
    if (isset($accentRules[$lower])) {
        $variants[] = $accentRules[$lower];
    }

    return array_values(array_unique($variants));
}

/**
 * Indica si un valor heredado de company es solo un placeholder de ejemplo
 */
function is_placeholder_company_value(?string $val): bool {
    return in_array(strtolower(trim((string)$val)), ['indonesia', 'harmony gym'], true);
}

/**
 * Busca una columna permitida en user y la sincroniza desde clients/users por email si estuviera vacía.
 */
function fetch_synced_billing_field(?array $user, string $column): string {
    $allowed = ['razon_social', 'cuit_cuil', 'company'];
    if ($user === null) {
        $user = get_logged_user();
    }
    if (!is_array($user) || !in_array($column, $allowed, true)) {
        return '';
    }

    $val = trim((string)($user[$column] ?? ''));
    if (is_placeholder_company_value($val)) {
        $val = '';
    }
    if ($val !== '') {
        return $val;
    }

    $email = trim((string)($user['email'] ?? ''));
    if ($email === '') {
        return '';
    }

    $pdo = get_db();
    foreach (['clients', 'users'] as $table) {
        try {
            $stmt = $pdo->prepare("SELECT $column FROM $table WHERE LOWER(email) = LOWER(:em) ORDER BY id ASC LIMIT 1");
            $stmt->execute([':em' => $email]);
            $found = trim((string)($stmt->fetchColumn() ?: ''));
            $stmt->closeCursor();
            if ($found !== '' && !is_placeholder_company_value($found)) {
                return $found;
            }
        } catch (Throwable $e) {}
    }

    return '';
}

/**
 * Obtiene la Razón Social real del usuario o cliente autenticado
 */
function get_user_razon_social(?array $user = null): string {
    return fetch_synced_billing_field($user, 'razon_social');
}

/**
 * Obtiene el CUIT/CUIL real del usuario o cliente autenticado
 */
function get_user_cuit_cuil(?array $user = null): string {
    return fetch_synced_billing_field($user, 'cuit_cuil');
}

/**
 * Retorna Razón Social y CUIT/CUIL reales del usuario o cliente autenticado
 */
function get_user_billing_info(?array $user = null): array {
    if ($user === null) {
        $user = get_logged_user();
    }
    return [
        'razon_social' => get_user_razon_social($user),
        'cuit_cuil'    => get_user_cuit_cuil($user),
    ];
}

/**
 * Obtiene el CUIT/CUIL/Razón Social combinado del usuario o cliente autenticado
 */
function get_user_cuit_razon_social(?array $user = null): string {
    if ($user === null) {
        $user = get_logged_user();
    }
    $razon = get_user_razon_social($user);
    if ($razon !== '') {
        return $razon;
    }
    $cuit = get_user_cuit_cuil($user);
    if ($cuit !== '') {
        return $cuit;
    }
    return fetch_synced_billing_field($user, 'company');
}

/**
 * Guarda y sincroniza Razón Social, CUIT/CUIL y company en clients y users para el usuario autenticado
 */
function save_user_billing_info(PDO $pdo, array $user, string $razonSocial, string $cuitCuil): void {
    $cleanRazon = trim($razonSocial);
    $cleanCuit  = trim($cuitCuil);
    if (is_placeholder_company_value($cleanRazon)) {
        $cleanRazon = '';
    }
    if (is_placeholder_company_value($cleanCuit)) {
        $cleanCuit = '';
    }

    $fields = [];
    $params = [];
    if ($cleanRazon !== '') {
        $fields[] = 'razon_social = :rs';
        $params[':rs'] = $cleanRazon;
    }
    if ($cleanCuit !== '') {
        $fields[] = 'cuit_cuil = :cc';
        $params[':cc'] = $cleanCuit;
    }
    $companyVal = $cleanRazon !== '' ? $cleanRazon : $cleanCuit;
    if ($companyVal !== '') {
        $fields[] = 'company = :co';
        $params[':co'] = $companyVal;
    }

    if (empty($fields)) {
        return;
    }

    $setSql = implode(', ', $fields);

    if (!empty($_SESSION['client_id'])) {
        $stmtC = $pdo->prepare("UPDATE clients SET $setSql WHERE id = :id");
        $stmtC->execute($params + [':id' => (int)$_SESSION['client_id']]);
    }
    if (!empty($_SESSION['user_id'])) {
        $stmtU = $pdo->prepare("UPDATE users SET $setSql WHERE id = :id");
        $stmtU->execute($params + [':id' => (int)$_SESSION['user_id']]);
    }

    $email = trim((string)($user['email'] ?? ''));
    if ($email !== '') {
        $stmtSyncC = $pdo->prepare("UPDATE clients SET $setSql WHERE LOWER(email) = LOWER(:em)");
        $stmtSyncC->execute($params + [':em' => $email]);

        $userRoleCond = is_admin_user() ? '' : " AND LOWER(role) = 'cliente'";
        $stmtSyncU = $pdo->prepare("UPDATE users SET $setSql WHERE LOWER(email) = LOWER(:em)$userRoleCond");
        $stmtSyncU->execute($params + [':em' => $email]);
    }
}

/**
 * Guarda y sincroniza el CUIT/CUIL/Razón Social (compatibilidad con llamadas previas)
 */
function save_user_cuit_razon_social(PDO $pdo, array $user, string $cuitRazon, ?string $razonSocial = null, ?string $cuitCuil = null): void {
    if ($razonSocial !== null || $cuitCuil !== null) {
        save_user_billing_info($pdo, $user, (string)$razonSocial, (string)$cuitCuil);
        return;
    }
    save_user_billing_info($pdo, $user, $cuitRazon, '');
}

/**
 * Renderiza el bloque unificado de Información Personal + Detalles de contacto
 * usado en Configuración (Cuenta), Crear Cliente y Editar Cliente.
 */
function render_account_profile_fields(array $vals, array $opts = []): void {
    $avatar       = !empty($vals['avatar']) ? (string)$vals['avatar'] : 'assets/img/avatars/cameron.webp';
    $firstName    = (string)($vals['first_name'] ?? '');
    $lastName     = (string)($vals['last_name'] ?? '');
    $email        = (string)($vals['email'] ?? '');
    $gender       = (string)($vals['gender'] ?? '');
    $birthDate    = (string)($vals['birth_date'] ?? '');
    $razonSocial  = (string)($vals['razon_social'] ?? '');
    $phone        = (string)($vals['phone'] ?? '');
    $cuitCuil     = (string)($vals['cuit_cuil'] ?? '');
    $address      = (string)($vals['address'] ?? '');

    if (is_placeholder_company_value($razonSocial)) {
        $razonSocial = '';
    }
    if (is_placeholder_company_value($cuitCuil)) {
        $cuitCuil = '';
    }

    $emailField   = (string)($opts['email_name'] ?? 'email');
    $previewId    = (string)($opts['avatar_preview_id'] ?? 'profileAvatarPreview');
    $inputId      = (string)($opts['avatar_input_id'] ?? 'profileAvatarInput');
    $onchangeFn   = (string)($opts['avatar_onchange'] ?? 'previewImgTarget(this, \'' . $previewId . '\')');
    $reqAttr      = !empty($opts['require_identity']) ? 'required' : '';
    ?>
    <h2 class="settings-section-title mb-3">Información Personal</h2>

    <div class="d-flex align-items-center gap-3 mb-4">
        <img src="<?php echo e($avatar); ?>" alt="Avatar" id="<?php echo e($previewId); ?>" class="settings-profile-avatar">
        <label class="btn-change-image" for="<?php echo e($inputId); ?>">
            <input type="file" id="<?php echo e($inputId); ?>" name="avatar_file" accept=".jpg,.jpeg,.png,.webp" class="d-none" onchange="<?php echo e($onchangeFn); ?>">
            <span>Cambiar Imagen</span>
            <img src="icons/pencil-write.svg" alt="" width="14" height="14" class="ms-2">
        </label>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-md-4">
            <label class="settings-label">Nombre</label>
            <input type="text" name="first_name" class="settings-input" value="<?php echo e($firstName); ?>" placeholder="Nombre" <?php echo $reqAttr; ?>>
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">Apellido</label>
            <input type="text" name="last_name" class="settings-input" value="<?php echo e($lastName); ?>" placeholder="Apellido">
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">Email</label>
            <input type="text" name="<?php echo e($emailField); ?>" class="settings-input" value="<?php echo e($email); ?>" placeholder="Usuario" <?php echo $reqAttr; ?>>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <label class="settings-label">Genero</label>
            <input type="text" name="gender" class="settings-input" value="<?php echo e($gender); ?>" placeholder="Hombre">
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">Fecha de nacimiento</label>
            <input type="text" name="birth_date" class="settings-input" value="<?php echo e($birthDate); ?>" placeholder="23 Desember 2003">
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">Razón Social</label>
            <input type="text" name="razon_social" class="settings-input" value="<?php echo e($razonSocial); ?>" placeholder="Nombre de razón social">
        </div>
    </div>

    <h2 class="settings-section-title text-center mb-3 mt-2">Detalles de contacto</h2>

    <div class="row g-3 mb-4">
        <div class="col-12 col-md-4">
            <label class="settings-label">Telefono</label>
            <input type="text" name="phone" class="settings-input settings-input-readonly" value="<?php echo e($phone); ?>" placeholder="+54 9 362 456 2950">
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">CUIT/CUIL</label>
            <input type="text" name="cuit_cuil" class="settings-input settings-input-readonly" value="<?php echo e($cuitCuil); ?>" placeholder="20-34370717-8">
        </div>
        <div class="col-12 col-md-4">
            <label class="settings-label">Dirección</label>
            <input type="text" name="address" class="settings-input settings-input-readonly" value="<?php echo e($address); ?>" placeholder="Dirección Comercial">
        </div>
    </div>
    <?php
}

/**
 * Resuelve la identidad completa (user_id, client_id, email, full_name)
 * del usuario o cliente actualmente autenticado.
 */
function resolve_current_client_identity(PDO $pdo, array $currentUser): array {
    $userId   = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
    $clientId = !empty($_SESSION['client_id']) ? (int)$_SESSION['client_id'] : 0;
    $email    = trim((string)($currentUser['email'] ?? ''));

    $fullName = trim(((string)($currentUser['first_name'] ?? '')) . ' ' . ((string)($currentUser['last_name'] ?? '')));
    if ($fullName === '') {
        $fullName = trim((string)($currentUser['username'] ?? ''));
    }
    if ($fullName === '') {
        $fullName = $email !== '' ? $email : 'Cliente';
    }

    if ($clientId === 0 && $email !== '') {
        try {
            $stmtC = $pdo->prepare("SELECT id FROM clients WHERE LOWER(email) = LOWER(:em) ORDER BY id ASC LIMIT 1");
            $stmtC->execute([':em' => $email]);
            $foundCid = (int)($stmtC->fetchColumn() ?: 0);
            $stmtC->closeCursor();
            if ($foundCid > 0) {
                $clientId = $foundCid;
            }
        } catch (Throwable $e) {}
    }

    if ($userId === 0 && $email !== '') {
        try {
            $stmtU = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) ORDER BY id ASC LIMIT 1");
            $stmtU->execute([':em' => $email]);
            $foundUid = (int)($stmtU->fetchColumn() ?: 0);
            $stmtU->closeCursor();
            if ($foundUid > 0) {
                $userId = $foundUid;
            }
        } catch (Throwable $e) {}
    }

    return [
        'user_id'   => $userId,
        'client_id' => $clientId,
        'email'     => $email,
        'full_name' => $fullName,
    ];
}

/**
 * Verifica si el usuario autenticado es propietario del pedido indicado.
 */
function can_user_access_order(PDO $pdo, array $currentUser, array $order): bool {
    $identity   = resolve_current_client_identity($pdo, $currentUser);
    $ordUserId  = (int)($order['user_id'] ?? 0);
    $ordClientId = (int)($order['client_id'] ?? 0);
    $ordEmail   = strtolower(trim((string)($order['client_email'] ?? '')));

    if ($ordClientId > 0 && $identity['client_id'] > 0 && $ordClientId === $identity['client_id']) {
        return true;
    }
    if ($ordUserId > 0 && $identity['user_id'] > 0 && $ordUserId === $identity['user_id']) {
        return true;
    }
    if ($ordEmail !== '' && $identity['email'] !== '' && $ordEmail === strtolower($identity['email'])) {
        return true;
    }
    if ($ordUserId === 0 && $ordClientId === 0 && $ordEmail === '') {
        $ordName = strtolower(trim((string)($order['client_name'] ?? '')));
        $ownName = strtolower($identity['full_name']);
        if ($ordName !== '' && $ownName !== '' && $ordName === $ownName) {
            return true;
        }
    }

    return false;
}

/**
 * Construye cláusula SQL y parámetros únicos para aislar mensajes por propietario
 */
function build_message_owner_filter(array $identity, string $prefix = 'msg_'): array {
    $uid  = (int)($identity['user_id'] ?? 0);
    $cid  = (int)($identity['client_id'] ?? 0);
    $em   = trim((string)($identity['email'] ?? ''));
    $name = trim((string)($identity['full_name'] ?? ''));

    $pUid1   = ':' . $prefix . 'uid1';
    $pCid1   = ':' . $prefix . 'cid1';
    $pEmChk1 = ':' . $prefix . 'em_chk1';
    $pEm1    = ':' . $prefix . 'em1';
    $pEmChk2 = ':' . $prefix . 'em_chk2';
    $pEm2    = ':' . $prefix . 'em2';
    $pNmChk  = ':' . $prefix . 'nm_chk';
    $pNm     = ':' . $prefix . 'nm';

    $sql = "(
        (owner_user_id > 0 AND owner_user_id = $pUid1)
        OR (owner_client_id > 0 AND owner_client_id = $pCid1)
        OR ($pEmChk1 != '' AND LOWER(owner_email) = LOWER($pEm1))
        OR (
            COALESCE(owner_user_id, 0) = 0
            AND COALESCE(owner_client_id, 0) = 0
            AND TRIM(COALESCE(owner_email, '')) = ''
            AND (
                ($pEmChk2 != '' AND LOWER(COALESCE(email, '')) = LOWER($pEm2))
                OR ($pNmChk != '' AND LOWER(COALESCE(sender, '')) = LOWER($pNm))
            )
        )
    )";

    return [
        'sql'    => $sql,
        'params' => [
            $pUid1   => $uid,
            $pCid1   => $cid,
            $pEmChk1 => $em,
            $pEm1    => $em,
            $pEmChk2 => $em,
            $pEm2    => $em,
            $pNmChk  => $name,
            $pNm     => $name,
        ],
    ];
}

/**
 * Verifica si el usuario autenticado es administrador o propietario del mensaje indicado
 */
function can_user_access_message(PDO $pdo, array $currentUser, array $msg): bool {
    if (is_admin_user()) {
        return true;
    }
    $identity = resolve_current_client_identity($pdo, $currentUser);
    $oUid = (int)($msg['owner_user_id'] ?? 0);
    $oCid = (int)($msg['owner_client_id'] ?? 0);
    $oEm  = strtolower(trim((string)($msg['owner_email'] ?? '')));

    if ($oCid > 0 && $identity['client_id'] > 0 && $oCid === $identity['client_id']) {
        return true;
    }
    if ($oUid > 0 && $identity['user_id'] > 0 && $oUid === $identity['user_id']) {
        return true;
    }
    if ($oEm !== '' && $identity['email'] !== '' && $oEm === strtolower($identity['email'])) {
        return true;
    }
    if ($oUid === 0 && $oCid === 0 && $oEm === '') {
        $mEm = strtolower(trim((string)($msg['email'] ?? '')));
        if ($mEm !== '' && $mEm !== 'cliente@d3iem.com' && $identity['email'] !== '' && $mEm === strtolower($identity['email'])) {
            return true;
        }
        $mSender = strtolower(trim((string)($msg['sender'] ?? '')));
        $ownName = strtolower($identity['full_name']);
        if ($mSender !== '' && $ownName !== '' && $mSender === $ownName) {
            return true;
        }
    }
    return false;
}
