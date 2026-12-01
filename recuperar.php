<?php
/**
 * Recuperación Segura de Cuenta (Email y WhatsApp) - D3IEM Soluciones PWA
 * - POST action=request_recovery: endpoint AJAX seguro (sin exponer tokens ni links al front).
 * - GET/POST ?token=...: validación criptográfica de un solo uso para restablecer contraseña.
 */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/recovery_service.php';

$pdo = get_db();
if (function_exists('ensure_password_resets_table')) {
    ensure_password_resets_table($pdo);
}

// =========================================================================
// RAMA 1: Endpoint AJAX para solicitar recuperación por Email o WhatsApp
// =========================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request_recovery') {
    header('Content-Type: application/json; charset=UTF-8');
    header('X-Robots-Tag: noindex, nofollow');

    $respondJson = static function (int $status, array $payload): void {
        http_response_code($status);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    };

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $respondJson(403, [
            'ok'      => false,
            'message' => 'Token de seguridad inválido. Recarga la página e inténtalo nuevamente.',
        ]);
    }

    if (!HarmonyRateLimiter::check('password_recovery', 5, 300)) {
        $respondJson(429, [
            'ok'      => false,
            'message' => 'Demasiados intentos recientes. Por seguridad, espera 5 minutos antes de volver a intentarlo.',
        ]);
    }
    HarmonyRateLimiter::recordAttempt('password_recovery', 300);

    $channel = trim((string)($_POST['channel'] ?? 'email'));
    if (!in_array($channel, ['email', 'whatsapp'], true)) {
        $respondJson(400, [
            'ok'      => false,
            'message' => 'Canal de recuperación no válido.',
        ]);
    }

    $identifier = trim((string)($_POST['identifier'] ?? ''));

    if ($channel === 'email') {
        $email = sanitize_email($identifier);
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $respondJson(422, [
                'ok'      => false,
                'message' => 'Ingresa un correo electrónico válido.',
            ]);
        }

        $account = find_account_for_recovery($pdo, 'email', $email);
        if ($account !== null) {
            $tokenData = create_password_reset_token($pdo, $account, 'email');
            send_recovery_email_hostinger($email, $account['name'], $tokenData['reset_link']);
        }

        $respondJson(200, [
            'ok'      => true,
            'channel' => 'email',
            'message' => 'Si el correo está registrado en nuestro sistema, recibirás un enlace especial para restablecer tu contraseña en los próximos minutos (revisa también Spam).',
        ]);
    }

    // Canal WhatsApp
    $digits = preg_replace('/[^0-9]/', '', $identifier);
    if (strlen($digits) < 7) {
        $respondJson(422, [
            'ok'      => false,
            'message' => 'Ingresa un número de teléfono WhatsApp válido (con código de país/área).',
        ]);
    }

    $publicCode = 'HR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $supportWa = preg_replace('/[^0-9]/', '', HARMONY_SUPPORT_WHATSAPP);
    $hasWaApiConfigured = (HARMONY_WA_PHONE_ID !== '' && HARMONY_WA_CLOUD_TOKEN !== '') || HARMONY_WA_WEBHOOK_URL !== '';

    $account = find_account_for_recovery($pdo, 'whatsapp', $digits);
    $waSentServerSide = false;
    $supportWaUrl = $supportWa !== ''
        ? ('https://wa.me/' . $supportWa . '?text=' . rawurlencode("Hola D3IEM, solicito validar mi recuperación de cuenta. Código de solicitud: {$publicCode}"))
        : '';

    if ($account !== null) {
        $tokenData = create_password_reset_token($pdo, $account, 'whatsapp');
        $publicCode = $tokenData['request_code'];
        $waRes = send_recovery_whatsapp_hostinger(
            $account['phone'] !== '' ? $account['phone'] : $digits,
            $account['name'],
            $tokenData['reset_link'],
            $publicCode,
            (string)($account['email'] ?? '')
        );
        $waSentServerSide = !empty($waRes['sent']);
        if (!empty($waRes['support_wa_url'])) {
            $supportWaUrl = (string)$waRes['support_wa_url'];
        }
    }

    if ($hasWaApiConfigured && ($waSentServerSide || $account === null)) {
        $respondJson(200, [
            'ok'      => true,
            'channel' => 'whatsapp',
            'message' => 'Si el número está registrado, enviamos un enlace especial de recuperación directamente a tu WhatsApp.',
        ]);
    }

    $respondJson(200, [
        'ok'             => true,
        'channel'        => 'whatsapp',
        'message'        => 'Si el número está registrado, hemos procesado tu enlace especial de recuperación vía WhatsApp (y enviado copia de respaldo a tu correo asociado).',
        'support_wa_url' => $supportWaUrl,
        'request_code'   => $publicCode,
    ]);
}

// =========================================================================
// RAMA 2: Validación y uso del Link Especial (?token=...)
// =========================================================================
header('X-Robots-Tag: noindex, nofollow');

$token = trim((string)($_GET['token'] ?? $_POST['reset_token'] ?? ''));
$tokenRow = null;
$tokenError = '';
$formError = '';

if ($token === '' || !preg_match('/^[a-f0-9]{64}$/i', $token)) {
    $tokenError = 'El enlace de recuperación es inválido o está incompleto.';
} else {
    $tokenHash = hash('sha256', strtolower($token));
    $stmtTok = $pdo->prepare("SELECT * FROM password_resets WHERE token_hash = :th AND used_at IS NULL LIMIT 1");
    $stmtTok->execute([':th' => $tokenHash]);
    $candidate = $stmtTok->fetch();
    $stmtTok->closeCursor();

    if (!$candidate) {
        $tokenError = 'Este enlace de recuperación ya fue utilizado o no es válido.';
    } elseif (strtotime((string)$candidate['expires_at']) < time()) {
        $tokenError = 'Este enlace de recuperación ha expirado (validez máxima de 30 minutos). Solicita uno nuevo.';
    } else {
        $tokenRow = $candidate;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reset_password') {
    if (!HarmonyRateLimiter::check('password_reset_submit', 8, 300)) {
        $formError = 'Demasiados intentos. Espera 5 minutos antes de volver a intentar.';
    } elseif (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $formError = 'Token de seguridad inválido. Por favor, recarga la página.';
    } elseif ($tokenRow === null) {
        $formError = $tokenError !== '' ? $tokenError : 'Enlace de recuperación inválido.';
    } else {
        HarmonyRateLimiter::recordAttempt('password_reset_submit', 300);
        $newPassword = (string)($_POST['new_password'] ?? '');
        $confirmPassword = (string)($_POST['confirm_password'] ?? '');

        if (strlen($newPassword) < 6) {
            $formError = 'La nueva contraseña debe tener al menos 6 caracteres.';
        } elseif ($newPassword !== $confirmPassword) {
            $formError = 'La confirmación de contraseña no coincide.';
        } else {
            $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
            $acctType = (string)$tokenRow['account_type'];
            $acctId = (int)$tokenRow['account_id'];
            $now = date('Y-m-d H:i:s');

            try {
                $pdo->beginTransaction();

                if ($acctType === 'user') {
                    $stmtFetchU = $pdo->prepare("SELECT email FROM users WHERE id = :id LIMIT 1");
                    $stmtFetchU->execute([':id' => $acctId]);
                    $uRow = $stmtFetchU->fetch();
                    $stmtFetchU->closeCursor();

                    $stmtUpdU = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE id = :id");
                    $stmtUpdU->execute([':ph' => $newHash, ':id' => $acctId]);

                    $syncEmail = trim((string)($uRow['email'] ?? $tokenRow['email'] ?? ''));
                    if ($syncEmail !== '') {
                        $stmtSyncC = $pdo->prepare("UPDATE clients SET password_hash = :ph WHERE LOWER(email) = LOWER(:em)");
                        $stmtSyncC->execute([':ph' => $newHash, ':em' => $syncEmail]);
                    }
                } else {
                    $stmtFetchC = $pdo->prepare("SELECT email FROM clients WHERE id = :id LIMIT 1");
                    $stmtFetchC->execute([':id' => $acctId]);
                    $cRow = $stmtFetchC->fetch();
                    $stmtFetchC->closeCursor();

                    $stmtUpdC = $pdo->prepare("UPDATE clients SET password_hash = :ph WHERE id = :id");
                    $stmtUpdC->execute([':ph' => $newHash, ':id' => $acctId]);

                    $syncEmail = trim((string)($cRow['email'] ?? $tokenRow['email'] ?? ''));
                    if ($syncEmail !== '') {
                        $stmtSyncU = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE LOWER(email) = LOWER(:em) AND LOWER(role) = 'cliente'");
                        $stmtSyncU->execute([':ph' => $newHash, ':em' => $syncEmail]);
                    }
                }

                $stmtMark = $pdo->prepare("UPDATE password_resets SET used_at = :now WHERE id = :id");
                $stmtMark->execute([':now' => $now, ':id' => (int)$tokenRow['id']]);

                $pdo->commit();

                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                HarmonyRateLimiter::clear('login');
                HarmonyRateLimiter::clear('password_reset_submit');

                header('Location: login.php?reset=success');
                exit;
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $formError = 'No pudimos actualizar la contraseña en este momento. Intenta nuevamente.';
            }
        }
    }
}

$pageTitle = 'Recuperar Cuenta - D3IEM';
$isAuthPage = true;
require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-wrapper d3iem-auth-bg">
    <div class="auth-overlay"></div>

    <div class="auth-brand-corner">
        <div class="harmony-logo-brand auth-logo">
            <img src="logo/logo-blanco.svg" alt="D3IEM Soluciones" class="d3iem-auth-logo-img" width="268" height="93">
        </div>
    </div>

    <div class="container-fluid h-100">
        <div class="row h-100 align-items-center justify-content-center justify-content-lg-end pe-lg-5">
            <div class="col-11 col-sm-9 col-md-7 col-lg-5 col-xl-5 me-lg-4">
                <section class="auth-card pwa-surface">
                    <div class="text-center mb-4">
                        <h1 class="auth-title">Restablecer Contraseña</h1>
                        <p class="auth-subtitle">Ingresa tu nueva clave de acceso</p>
                    </div>

                    <?php if ($tokenRow === null): ?>
                        <div class="alert alert-danger py-3 px-3 small rounded-3 mb-4" role="alert">
                            <?php echo e($tokenError !== '' ? $tokenError : 'Enlace inválido o expirado.'); ?>
                        </div>
                        <div class="d-grid px-sm-3 mb-3">
                            <a href="login.php" class="btn-harmony-primary btn-guardar text-center text-decoration-none d-inline-flex align-items-center justify-content-center">
                                Volver a Iniciar Sesión
                            </a>
                        </div>
                    <?php else: ?>
                        <?php if ($formError !== ''): ?>
                            <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3" role="alert">
                                <?php echo e($formError); ?>
                            </div>
                        <?php endif; ?>

                        <form method="POST" action="recuperar.php" novalidate>
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="action" value="reset_password">
                            <input type="hidden" name="reset_token" value="<?php echo e($token); ?>">

                            <div class="mb-3">
                                <label for="new_password" class="form-label auth-label">Nueva contraseña:</label>
                                <input
                                    type="password"
                                    id="new_password"
                                    name="new_password"
                                    class="form-control auth-input auth-password-dots"
                                    placeholder="Mínimo 6 caracteres"
                                    minlength="6"
                                    required
                                    autocomplete="new-password"
                                >
                            </div>

                            <div class="mb-4">
                                <label for="confirm_password" class="form-label auth-label">Confirmar contraseña:</label>
                                <input
                                    type="password"
                                    id="confirm_password"
                                    name="confirm_password"
                                    class="form-control auth-input auth-password-dots"
                                    placeholder="Repite la contraseña"
                                    minlength="6"
                                    required
                                    autocomplete="new-password"
                                >
                            </div>

                            <div class="d-grid px-sm-3 mb-3">
                                <button type="submit" class="btn-harmony-primary btn-guardar">Guardar nueva contraseña</button>
                            </div>

                            <div class="text-center mt-3">
                                <a href="login.php" class="auth-footer-link">Volver a Iniciar Sesión</a>
                            </div>
                        </form>
                    <?php endif; ?>
                </section>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
