<?php
/**
 * Servicio de Recuperación Segura de Cuentas (Email + WhatsApp) - D3IEM Soluciones PWA
 * Compatible con Hostinger (SMTP SSL / mail() nativo / WhatsApp Cloud API o Webhook cURL + Fallback seguro).
 */

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === basename(__FILE__)) {
    http_response_code(403);
    exit('Acceso denegado.');
}

/**
 * Lee una constante o variable de entorno de configuración para recuperación.
 */
function harmony_recovery_cfg(string $key, string $default = ''): string {
    if (defined($key)) {
        return (string)constant($key);
    }
    $env = getenv($key);
    if ($env !== false && $env !== '') {
        return (string)$env;
    }
    return $default;
}

if (!defined('HARMONY_SMTP_HOST'))        define('HARMONY_SMTP_HOST', harmony_recovery_cfg('HARMONY_SMTP_HOST', 'smtp.hostinger.com'));
if (!defined('HARMONY_SMTP_PORT'))        define('HARMONY_SMTP_PORT', (int)harmony_recovery_cfg('HARMONY_SMTP_PORT', '465'));
if (!defined('HARMONY_SMTP_USER'))        define('HARMONY_SMTP_USER', harmony_recovery_cfg('HARMONY_SMTP_USER', ''));
if (!defined('HARMONY_SMTP_PASS'))        define('HARMONY_SMTP_PASS', harmony_recovery_cfg('HARMONY_SMTP_PASS', ''));
if (!defined('HARMONY_SMTP_FROM'))        define('HARMONY_SMTP_FROM', harmony_recovery_cfg('HARMONY_SMTP_FROM', ''));
if (!defined('HARMONY_WA_PROVIDER'))      define('HARMONY_WA_PROVIDER', harmony_recovery_cfg('HARMONY_WA_PROVIDER', ''));
if (!defined('HARMONY_WA_PHONE_ID'))      define('HARMONY_WA_PHONE_ID', harmony_recovery_cfg('HARMONY_WA_PHONE_ID', ''));
if (!defined('HARMONY_WA_CLOUD_TOKEN'))   define('HARMONY_WA_CLOUD_TOKEN', harmony_recovery_cfg('HARMONY_WA_CLOUD_TOKEN', ''));
if (!defined('HARMONY_WA_WEBHOOK_URL'))   define('HARMONY_WA_WEBHOOK_URL', harmony_recovery_cfg('HARMONY_WA_WEBHOOK_URL', ''));
if (!defined('HARMONY_WA_API_KEY'))       define('HARMONY_WA_API_KEY', harmony_recovery_cfg('HARMONY_WA_API_KEY', ''));
if (!defined('HARMONY_SUPPORT_WHATSAPP')) define('HARMONY_SUPPORT_WHATSAPP', harmony_recovery_cfg('HARMONY_SUPPORT_WHATSAPP', '5493517878832'));

/**
 * Construye la URL base absoluta de la aplicación protegiendo contra Host Header Injection.
 */
function get_harmony_base_url(): string {
    $configuredUrl = rtrim(trim(harmony_recovery_cfg('HARMONY_APP_URL', '')), '/');
    if ($configuredUrl !== '' && preg_match('#^https?://[A-Za-z0-9.\-:]+(?:/.*)?$#i', $configuredUrl)) {
        return $configuredUrl;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
        || ((int)($_SERVER['SERVER_PORT'] ?? 0) === 443);

    $scheme = $isHttps ? 'https' : 'http';
    $serverName = strtolower(trim((string)($_SERVER['SERVER_NAME'] ?? 'localhost')));
    $serverHostOnly = preg_replace('/:\d+$/', '', $serverName);

    $allowedHosts = ['localhost', '127.0.0.1', '[::1]', 'harmony.freedev.app'];
    if ($serverHostOnly !== '' && preg_match('/^[a-z0-9.\-]+$/', $serverHostOnly)) {
        $allowedHosts[] = $serverHostOnly;
        if (strpos($serverHostOnly, 'www.') === 0) {
            $allowedHosts[] = substr($serverHostOnly, 4);
        } else {
            $allowedHosts[] = 'www.' . $serverHostOnly;
        }
    }
    $extraAllowed = harmony_recovery_cfg('HARMONY_ALLOWED_HOSTS', '');
    if ($extraAllowed !== '') {
        foreach (explode(',', $extraAllowed) as $ah) {
            $ahClean = strtolower(trim($ah));
            if ($ahClean !== '') {
                $allowedHosts[] = $ahClean;
            }
        }
    }

    $rawHost = trim((string)($_SERVER['HTTP_HOST'] ?? $serverName));
    $candidateHostOnly = strtolower((string)preg_replace('/:\d+$/', '', $rawHost));
    $isTrustedPlatformHost = (bool)preg_match('/^[a-z0-9\-]+\.(?:alwaysdata\.net|freedev\.app|hostingersite\.com)$/i', $candidateHostOnly);
    if (preg_match('/^[A-Za-z0-9.\-]+(?::\d{1,5})?$/', $rawHost) && (in_array($candidateHostOnly, $allowedHosts, true) || $isTrustedPlatformHost)) {
        $host = $rawHost;
    } else {
        $host = preg_match('/^[A-Za-z0-9.\-:]+$/', $serverName) ? $serverName : 'localhost';
    }

    $scriptDir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/')));
    $basePath = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\') ? '' : rtrim($scriptDir, '/');

    return $scheme . '://' . $host . $basePath;
}

/**
 * Compara un número ingresado contra un teléfono almacenado normalizando dígitos y prefijos locales.
 */
function harmony_phones_match(string $inputDigits, string $storedPhone): bool {
    $storedDigits = preg_replace('/[^0-9]/', '', $storedPhone);
    if ($inputDigits === '' || $storedDigits === '' || strlen($inputDigits) < 7 || strlen($storedDigits) < 7) {
        return false;
    }
    if ($inputDigits === $storedDigits) {
        return true;
    }
    $tailLen = min(10, strlen($inputDigits), strlen($storedDigits));
    if ($tailLen >= 8 && substr($inputDigits, -$tailLen) === substr($storedDigits, -$tailLen)) {
        return true;
    }
    return false;
}

/**
 * Busca una cuenta elegible para recuperación en `users` o `clients` según email o teléfono WhatsApp.
 */
function find_account_for_recovery(PDO $pdo, string $channel, string $identifier): ?array {
    $identifier = trim($identifier);
    if ($identifier === '') {
        return null;
    }

    if ($channel === 'email') {
        $stmtU = $pdo->prepare("SELECT id, username, email, first_name, last_name, phone FROM users WHERE LOWER(email) = LOWER(:em) LIMIT 1");
        $stmtU->execute([':em' => $identifier]);
        $userRow = $stmtU->fetch();
        $stmtU->closeCursor();

        $stmtC = $pdo->prepare("SELECT id, name, first_name, last_name, email, phone FROM clients WHERE LOWER(email) = LOWER(:em) LIMIT 1");
        $stmtC->execute([':em' => $identifier]);
        $clientRow = $stmtC->fetch();
        $stmtC->closeCursor();

        if ($userRow) {
            $name = trim((string)($userRow['first_name'] ?? '') . ' ' . (string)($userRow['last_name'] ?? ''));
            if ($name === '') {
                $name = (string)($userRow['username'] ?? 'Usuario');
            }
            $phone = (string)($userRow['phone'] ?? '');
            if ($clientRow && !empty($clientRow['phone']) && $phone === '+62 847 1723 1123') {
                $phone = (string)$clientRow['phone'];
            }
            return [
                'account_type' => 'user',
                'account_id'   => (int)$userRow['id'],
                'name'         => $name,
                'email'        => (string)$userRow['email'],
                'phone'        => $phone,
            ];
        }

        if ($clientRow) {
            $name = trim((string)($clientRow['name'] ?? ''));
            if ($name === '') {
                $name = trim((string)($clientRow['first_name'] ?? '') . ' ' . (string)($clientRow['last_name'] ?? ''));
            }
            return [
                'account_type' => 'client',
                'account_id'   => (int)$clientRow['id'],
                'name'         => $name !== '' ? $name : 'Cliente',
                'email'        => (string)($clientRow['email'] ?? ''),
                'phone'        => (string)($clientRow['phone'] ?? ''),
            ];
        }

        return null;
    }

    if ($channel === 'whatsapp') {
        $inputDigits = preg_replace('/[^0-9]/', '', $identifier);
        if (strlen($inputDigits) < 7) {
            return null;
        }

        // 1. Revisar tabla `clients` primero para teléfonos explícitos de clientes
        $clients = $pdo->query("SELECT id, name, first_name, last_name, email, phone FROM clients ORDER BY id ASC")->fetchAll();
        foreach ($clients as $c) {
            if (harmony_phones_match($inputDigits, (string)($c['phone'] ?? ''))) {
                $name = trim((string)($c['name'] ?? ''));
                if ($name === '') {
                    $name = trim((string)($c['first_name'] ?? '') . ' ' . (string)($c['last_name'] ?? ''));
                }
                return [
                    'account_type' => 'client',
                    'account_id'   => (int)$c['id'],
                    'name'         => $name !== '' ? $name : 'Cliente',
                    'email'        => (string)($c['email'] ?? ''),
                    'phone'        => (string)$c['phone'],
                ];
            }
        }

        // 2. Revisar `users` (ignorando placeholder por defecto en cuentas de rol Cliente sin teléfono real)
        $users = $pdo->query("SELECT id, username, email, role, first_name, last_name, phone FROM users ORDER BY CASE WHEN LOWER(role) = 'admin' THEN 0 ELSE 1 END, id ASC")->fetchAll();
        foreach ($users as $u) {
            $storedPhone = trim((string)($u['phone'] ?? ''));
            $isClientDefaultPlaceholder = (strtolower((string)($u['role'] ?? '')) === 'cliente' && $storedPhone === '+62 847 1723 1123');
            if ($isClientDefaultPlaceholder) {
                continue;
            }
            if (harmony_phones_match($inputDigits, $storedPhone)) {
                $name = trim((string)($u['first_name'] ?? '') . ' ' . (string)($u['last_name'] ?? ''));
                return [
                    'account_type' => 'user',
                    'account_id'   => (int)$u['id'],
                    'name'         => $name !== '' ? $name : (string)($u['username'] ?? 'Usuario'),
                    'email'        => (string)($u['email'] ?? ''),
                    'phone'        => $storedPhone,
                ];
            }
        }
    }

    return null;
}

/**
 * Crea un token único criptográfico (expiración 30 min) guardando solo su hash SHA-256 en BD.
 */
function create_password_reset_token(PDO $pdo, array $account, string $channel): array {
    if (function_exists('ensure_password_resets_table')) {
        ensure_password_resets_table($pdo);
    }

    $now = date('Y-m-d H:i:s');
    $expiresAt = date('Y-m-d H:i:s', time() + 1800);

    // Invalidar tokens activos previos de esta misma cuenta
    $stmtInv = $pdo->prepare("
        UPDATE password_resets
        SET used_at = :now
        WHERE account_type = :atype AND account_id = :aid AND used_at IS NULL
    ");
    $stmtInv->execute([
        ':now'   => $now,
        ':atype' => $account['account_type'],
        ':aid'   => (int)$account['account_id'],
    ]);

    $rawToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $rawToken);
    $requestCode = 'HR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));

    $stmtIns = $pdo->prepare("
        INSERT INTO password_resets
            (account_type, account_id, email, phone, channel, token_hash, request_code, expires_at, ip_address, created_at)
        VALUES
            (:atype, :aid, :email, :phone, :channel, :thash, :rcode, :exp, :ip, :created)
    ");
    $stmtIns->execute([
        ':atype'   => $account['account_type'],
        ':aid'     => (int)$account['account_id'],
        ':email'   => substr((string)($account['email'] ?? ''), 0, 150),
        ':phone'   => substr((string)($account['phone'] ?? ''), 0, 60),
        ':channel' => $channel,
        ':thash'   => $tokenHash,
        ':rcode'   => $requestCode,
        ':exp'     => $expiresAt,
        ':ip'      => substr($ip, 0, 60),
        ':created' => $now,
    ]);

    $resetLink = get_harmony_base_url() . '/recuperar.php?token=' . urlencode($rawToken);

    return [
        'raw_token'    => $rawToken,
        'request_code' => $requestCode,
        'reset_link'   => $resetLink,
        'expires_at'   => $expiresAt,
    ];
}

/**
 * Construye el cuerpo HTML del correo de recuperación con diseño D3IEM.
 */
function build_recovery_email_html(string $recipientName, string $resetLink): string {
    $safeName = htmlspecialchars($recipientName !== '' ? $recipientName : 'Usuario', ENT_QUOTES, 'UTF-8');
    $safeLink = htmlspecialchars($resetLink, ENT_QUOTES, 'UTF-8');

    return '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#111827;">'
        . '<div style="max-width:540px;margin:0 auto;background:#ffffff;border-radius:16px;overflow:hidden;border:1px solid #e5e7eb;">'
        . '<div style="background:#565656;padding:22px 28px;text-align:center;">'
        . '<span style="color:#ffffff;font-weight:900;font-size:22px;letter-spacing:1.2px;">D3IEM</span> '
        . '<span style="color:#9B9B9B;font-weight:700;font-size:14px;letter-spacing:2px;">SOLUCIONES</span>'
        . '</div>'
        . '<div style="padding:28px;">'
        . '<h2 style="margin:0 0 12px;font-size:20px;color:#111827;">Recuperación de cuenta</h2>'
        . '<p style="margin:0 0 14px;font-size:14px;line-height:1.6;color:#374151;">Hola <strong>' . $safeName . '</strong>,</p>'
        . '<p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#374151;">Recibimos una solicitud para restablecer la contraseña de tu cuenta. Haz clic en el siguiente botón para crear una nueva contraseña:</p>'
        . '<div style="text-align:center;margin:24px 0;">'
        . '<a href="' . $safeLink . '" style="display:inline-block;background:#B7131E;color:#ffffff;text-decoration:none;font-weight:700;font-size:14px;padding:12px 26px;border-radius:10px;">Restablecer Contraseña</a>'
        . '</div>'
        . '<p style="margin:0 0 10px;font-size:12px;line-height:1.5;color:#6b7280;">Este enlace especial es de un solo uso y expira en <strong>30 minutos</strong>.</p>'
        . '<p style="margin:0 0 10px;font-size:12px;line-height:1.5;color:#6b7280;word-break:break-all;">Si el botón no funciona, copia y pega esta URL en tu navegador:<br>' . $safeLink . '</p>'
        . '<hr style="border:none;border-top:1px solid #e5e7eb;margin:20px 0;">'
        . '<p style="margin:0;font-size:11px;color:#9ca3af;">Si no solicitaste este cambio, puedes ignorar este mensaje de forma segura.</p>'
        . '</div></div></body></html>';
}

/**
 * Lee respuesta SMTP multi-línea y verifica código esperado.
 */
function harmony_smtp_expect($fp, array $expectedCodes): bool {
    $lastLine = '';
    while (!feof($fp)) {
        $line = fgets($fp, 512);
        if ($line === false) {
            return false;
        }
        $lastLine = $line;
        if (strlen($line) >= 4 && $line[3] === ' ') {
            break;
        }
    }
    $code = (int)substr($lastLine, 0, 3);
    return in_array($code, $expectedCodes, true);
}

/**
 * Envía email vía socket SMTP SSL/TLS nativo (compatible Hostinger smtp.hostinger.com:465 o 587).
 */
function harmony_smtp_send_native(
    string $host,
    int $port,
    string $user,
    string $pass,
    string $fromEmail,
    string $toEmail,
    string $subject,
    string $htmlBody
): bool {
    $host = preg_replace('/[^A-Za-z0-9.\-]/', '', $host);
    $fromClean = str_replace(["\r", "\n"], '', $fromEmail);
    $toClean = str_replace(["\r", "\n"], '', $toEmail);
    if ($host === '' || $fromClean === '' || $toClean === '') {
        return false;
    }

    $transport = ($port === 465) ? "ssl://{$host}:{$port}" : "tcp://{$host}:{$port}";
    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer'      => true,
            'verify_peer_name' => true,
            'allow_self_signed'=> false,
        ]
    ]);

    $fp = @stream_socket_client($transport, $errno, $errstr, 10, STREAM_CLIENT_CONNECT, $ctx);
    if (!$fp) {
        return false;
    }

    stream_set_timeout($fp, 10);
    $localDomain = preg_replace('/[^A-Za-z0-9.\-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'localhost')) ?: 'localhost';

    $sendCmd = static function ($sock, string $cmd, array $codes): bool {
        fwrite($sock, $cmd . "\r\n");
        return harmony_smtp_expect($sock, $codes);
    };

    try {
        if (!harmony_smtp_expect($fp, [220])) {
            fclose($fp);
            return false;
        }
        if (!$sendCmd($fp, "EHLO {$localDomain}", [250])) {
            fclose($fp);
            return false;
        }
        if ($port === 587) {
            if (!$sendCmd($fp, 'STARTTLS', [220])) {
                fclose($fp);
                return false;
            }
            if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                fclose($fp);
                return false;
            }
            if (!$sendCmd($fp, "EHLO {$localDomain}", [250])) {
                fclose($fp);
                return false;
            }
        }
        if (!$sendCmd($fp, 'AUTH LOGIN', [334])
            || !$sendCmd($fp, base64_encode($user), [334])
            || !$sendCmd($fp, base64_encode($pass), [235])
            || !$sendCmd($fp, "MAIL FROM:<{$fromClean}>", [250])
            || !$sendCmd($fp, "RCPT TO:<{$toClean}>", [250, 251])
            || !$sendCmd($fp, 'DATA', [354])
        ) {
            fclose($fp);
            return false;
        }

        $encSubject = '=?UTF-8?B?' . base64_encode(str_replace(["\r", "\n"], '', $subject)) . '?=';
        $headers = [
            "Date: " . date('r'),
            "From: D3IEM <{$fromClean}>",
            "Reply-To: {$fromClean}",
            "To: <{$toClean}>",
            "Subject: {$encSubject}",
            "MIME-Version: 1.0",
            "Content-Type: text/html; charset=UTF-8",
            "Content-Transfer-Encoding: base64",
        ];
        $b64Body = chunk_split(base64_encode($htmlBody));
        $message = implode("\r\n", $headers) . "\r\n\r\n" . $b64Body;
        $message = preg_replace('/^\./m', '..', $message);

        fwrite($fp, $message . "\r\n.\r\n");
        $ok = harmony_smtp_expect($fp, [250]);
        @fwrite($fp, "QUIT\r\n");
        fclose($fp);
        return $ok;
    } catch (Throwable $e) {
        @fclose($fp);
        return false;
    }
}

/**
 * Envía el correo especial de recuperación usando SMTP en Hostinger (si configurado) o mail() nativo del servidor.
 */
function send_recovery_email_hostinger(string $toEmail, string $recipientName, string $resetLink): bool {
    $toEmail = trim(str_replace(["\r", "\n"], '', $toEmail));
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $rawHost = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
    $rawHost = preg_replace('/^www\./i', '', $rawHost);
    $validDomain = (preg_match('/^[A-Za-z0-9\-]+\.[A-Za-z0-9.\-]+$/', $rawHost) && !filter_var($rawHost, FILTER_VALIDATE_IP))
        ? $rawHost
        : 'harmonyfitness.com.ar';

    $smtpUser = harmony_recovery_cfg('HARMONY_SMTP_USER', '');
    $smtpPass = harmony_recovery_cfg('HARMONY_SMTP_PASS', '');
    $fromEmail = harmony_recovery_cfg('HARMONY_SMTP_FROM', '');
    if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = filter_var($smtpUser, FILTER_VALIDATE_EMAIL) ? $smtpUser : ('no-reply@' . $validDomain);
    }

    $subject = 'Recuperar acceso - D3IEM';
    $htmlBody = build_recovery_email_html($recipientName, $resetLink);

    if ($smtpUser !== '' && $smtpPass !== '') {
        $smtpOk = harmony_smtp_send_native(
            harmony_recovery_cfg('HARMONY_SMTP_HOST', 'smtp.hostinger.com'),
            (int)harmony_recovery_cfg('HARMONY_SMTP_PORT', '465'),
            $smtpUser,
            $smtpPass,
            $fromEmail,
            $toEmail,
            $subject,
            $htmlBody
        );
        if ($smtpOk) {
            return true;
        }
    }

    // Fallback a mail() nativo en Hostinger con remitente del dominio alojado
    $sendmailPath = trim((string)ini_get('sendmail_path'));
    if ($sendmailPath === '') {
        if (PHP_OS_FAMILY === 'Windows') {
            return false;
        }
        $iniSmtp = trim((string)ini_get('SMTP')) ?: '127.0.0.1';
        $iniPort = (int)ini_get('smtp_port') ?: 25;
        $probe = @fsockopen($iniSmtp, $iniPort, $errno, $errstr, 0.5);
        if (!$probe) {
            return false;
        }
        @fclose($probe);
    }

    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = implode("\r\n", [
        "From: D3IEM <{$fromEmail}>",
        "Reply-To: {$fromEmail}",
        "MIME-Version: 1.0",
        "Content-Type: text/html; charset=UTF-8",
        "Content-Transfer-Encoding: base64",
        "X-Mailer: PHP/" . phpversion(),
    ]);
    $b64Body = chunk_split(base64_encode($htmlBody));

    return (bool)@mail($toEmail, $encSubject, $b64Body, $headers);
}

/**
 * Envía el enlace de recuperación vía API de WhatsApp desde el servidor (Meta Cloud API o Webhook cURL),
 * o aplica fallback seguro (respaldo por email + enlace wa.me hacia soporte con código de referencia, SIN token).
 */
function send_recovery_whatsapp_hostinger(
    string $toPhone,
    string $recipientName,
    string $resetLink,
    string $requestCode,
    string $backupEmail = ''
): array {
    $digits = preg_replace('/[^0-9]/', '', $toPhone);
    $safeName = trim($recipientName) !== '' ? trim($recipientName) : 'Usuario';
    $waMessage = "Hola {$safeName}, solicitaste recuperar tu cuenta en D3IEM.\n\n"
        . "Usa este enlace especial (válido por 30 minutos y de un solo uso):\n{$resetLink}\n\n"
        . "Código de solicitud: {$requestCode}\n"
        . "Si no fuiste tú, ignora este mensaje.";

    $provider = strtolower(harmony_recovery_cfg('HARMONY_WA_PROVIDER', ''));
    $phoneId = harmony_recovery_cfg('HARMONY_WA_PHONE_ID', '');
    $cloudToken = harmony_recovery_cfg('HARMONY_WA_CLOUD_TOKEN', '');
    $webhookUrl = harmony_recovery_cfg('HARMONY_WA_WEBHOOK_URL', '');
    $apiKey = harmony_recovery_cfg('HARMONY_WA_API_KEY', '');

    if ($digits !== '' && function_exists('curl_init')) {
        // 1. Meta WhatsApp Cloud API
        if (($provider === 'meta' || $provider === '') && $phoneId !== '' && $cloudToken !== '') {
            $endpoint = 'https://graph.facebook.com/v19.0/' . rawurlencode($phoneId) . '/messages';
            $payload = json_encode([
                'messaging_product' => 'whatsapp',
                'recipient_type'    => 'individual',
                'to'                => $digits,
                'type'              => 'text',
                'text'              => [
                    'preview_url' => true,
                    'body'        => $waMessage,
                ],
            ]);
            $ch = curl_init($endpoint);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $cloudToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS     => $payload,
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode >= 200 && $httpCode < 300) {
                return [
                    'sent'              => true,
                    'mode'              => 'api',
                    'backup_email_sent' => false,
                    'support_wa_url'    => '',
                ];
            }
        }

        // 2. Webhook / Gateway externo (Evolution API, UltraMsg, n8n, Make, etc.)
        if (($provider === 'webhook' || $provider === '') && $webhookUrl !== '' && filter_var($webhookUrl, FILTER_VALIDATE_URL)) {
            $payload = json_encode([
                'phone'        => $digits,
                'name'         => $safeName,
                'message'      => $waMessage,
                'reset_link'   => $resetLink,
                'request_code' => $requestCode,
            ]);
            $headers = ['Content-Type: application/json'];
            if ($apiKey !== '') {
                $headers[] = 'Authorization: Bearer ' . $apiKey;
                $headers[] = 'X-API-Key: ' . $apiKey;
            }
            $ch = curl_init($webhookUrl);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 10,
                CURLOPT_HTTPHEADER     => $headers,
                CURLOPT_POSTFIELDS     => $payload,
            ]);
            curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($httpCode >= 200 && $httpCode < 300) {
                return [
                    'sent'              => true,
                    'mode'              => 'webhook',
                    'backup_email_sent' => false,
                    'support_wa_url'    => '',
                ];
            }
        }
    }

    // 3. Fallback seguro (no exponer jamás el token/link de reseteo en el navegador)
    $backupSent = false;
    if ($backupEmail !== '' && filter_var($backupEmail, FILTER_VALIDATE_EMAIL)) {
        $backupSent = send_recovery_email_hostinger($backupEmail, $safeName, $resetLink);
    }

    $supportWa = preg_replace('/[^0-9]/', '', harmony_recovery_cfg('HARMONY_SUPPORT_WHATSAPP', '5493517878832'));
    $supportText = "Hola D3IEM, solicito validar mi recuperación de cuenta. Código de solicitud: {$requestCode}";
    $supportWaUrl = $supportWa !== ''
        ? ('https://wa.me/' . $supportWa . '?text=' . rawurlencode($supportText))
        : '';

    return [
        'sent'              => false,
        'mode'              => 'fallback',
        'backup_email_sent' => $backupSent,
        'support_wa_url'    => $supportWaUrl,
    ];
}
