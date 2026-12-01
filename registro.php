<?php
/**
 * Registro - D3IEM Soluciones PWA
 * Registra a un nuevo Cliente y lo autentica inmediatamente para ver su panel de cliente completo.
 */
require_once __DIR__ . '/includes/auth.php';

$redirect = sanitize_text($_GET['redirect'] ?? $_POST['redirect'] ?? '');
$allowedRedirects = ['carrito.php', 'catalogo.php', 'seguimiento_pedidos.php', 'mensajes.php', 'index.php'];
if (!in_array($redirect, $allowedRedirects, true)) {
    $redirect = '';
}

if (!empty($_SESSION['user_id']) || !empty($_SESSION['client_id'])) {
    if ($redirect !== '') {
        header('Location: ' . $redirect);
        exit;
    }
    header('Location: ' . (is_client_mode() ? 'catalogo.php' : 'index.php'));
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $error = 'Token de seguridad inválido.';
    } else {
        $email    = sanitize_email($_POST['email'] ?? '');
        $username = sanitize_text($_POST['username'] ?? '');
        $password = (string)($_POST['password'] ?? '');
        $terms    = !empty($_POST['terminos']);

        if (!HarmonyRateLimiter::check('register', 6, 300)) {
            $error = 'Demasiados intentos de registro desde esta conexión. Por seguridad, espera 5 minutos.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            HarmonyRateLimiter::recordAttempt('register', 300);
            $error = 'Por favor, ingresa un correo electrónico válido.';
        } elseif ($username === '' || strlen($username) < 3) {
            HarmonyRateLimiter::recordAttempt('register', 300);
            $error = 'El nombre de usuario debe tener al menos 3 caracteres.';
        } elseif (strlen($password) < 6) {
            HarmonyRateLimiter::recordAttempt('register', 300);
            $error = 'La contraseña debe tener al menos 6 caracteres.';
        } elseif (!$terms) {
            HarmonyRateLimiter::recordAttempt('register', 300);
            $error = 'Debes aceptar los términos y condiciones.';
        } else {
            $pdo = get_db();
            $check = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(:u) OR LOWER(email) = LOWER(:e) LIMIT 1");
            $check->execute([':u' => $username, ':e' => $email]);
            $existsUser = $check->fetch();

            $checkClient = $pdo->prepare("SELECT id FROM clients WHERE LOWER(email) = LOWER(:e) OR LOWER(name) = LOWER(:u) LIMIT 1");
            $checkClient->execute([':e' => $email, ':u' => $username]);
            $existsClient = $checkClient->fetch();

            if ($existsUser || $existsClient) {
                HarmonyRateLimiter::recordAttempt('register', 300);
                $error = 'El usuario o correo electrónico ya está registrado.';
            } else {
                HarmonyRateLimiter::clear('register');
                $hash = password_hash($password, PASSWORD_DEFAULT);

                // Insertar en users como Cliente
                $ins = $pdo->prepare("
                    INSERT INTO users (username, email, password_hash, role, first_name, last_name, avatar)
                    VALUES (:u, :e, :p, 'Cliente', :fn, '', 'assets/img/avatars/cameron.webp')
                ");
                $ins->execute([
                    ':u'  => $username,
                    ':e'  => $email,
                    ':p'  => $hash,
                    ':fn' => $username
                ]);

                // Insertar en clients para que figure en la gestión de clientes
                $insClient = $pdo->prepare("
                    INSERT INTO clients (name, first_name, email, password_hash, phone, address, avatar)
                    VALUES (:n, :fn, :e, :p, '', '', 'assets/img/avatars/cameron.webp')
                ");
                $insClient->execute([
                    ':n'  => $username,
                    ':fn' => $username,
                    ':e'  => $email,
                    ':p'  => $hash
                ]);

                attempt_login($username, $password);

                if ($redirect !== '') {
                    header('Location: ' . $redirect);
                    exit;
                }
                header('Location: catalogo.php');
                exit;
            }
        }
    }
}

$pageTitle = 'Crear Cuenta - D3IEM';
$isAuthPage = true;
require_once __DIR__ . '/includes/header.php';
?>

<main class="auth-wrapper d3iem-auth-bg">
    <div class="auth-overlay"></div>

    <!-- Logo Superior Izquierdo D3IEM (logo-blanco.svg) -->
    <div class="auth-brand-corner">
        <div class="harmony-logo-brand auth-logo">
            <img src="logo/logo-blanco.svg" alt="D3IEM Soluciones" class="d3iem-auth-logo-img" width="268" height="93">
        </div>
    </div>

    <div class="container-fluid h-100">
        <div class="row h-100 align-items-center justify-content-center justify-content-lg-end pe-lg-5">
            <div class="col-11 col-sm-9 col-md-7 col-lg-5 col-xl-5 me-lg-4">
                <section class="auth-card auth-card-register pwa-surface">
                    <div class="text-center mb-4">
                        <h1 class="auth-title">Crear cuenta</h1>
                        <p class="auth-subtitle">Crear cuenta para continuar</p>
                    </div>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3" role="alert">
                            <?php echo e($error); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="registro.php" novalidate>
                        <?php echo csrf_field(); ?>
                        <?php if ($redirect !== ''): ?>
                            <input type="hidden" name="redirect" value="<?php echo e($redirect); ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label for="email" class="form-label auth-label">E-mail:</label>
                            <input
                                type="email"
                                id="email"
                                name="email"
                                class="form-control auth-input"
                                placeholder="correo@mail.com"
                                value="<?php echo e($_POST['email'] ?? ''); ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="username" class="form-label auth-label">Usuario:</label>
                            <input
                                type="text"
                                id="username"
                                name="username"
                                class="form-control auth-input"
                                placeholder="Username"
                                value="<?php echo e($_POST['username'] ?? ''); ?>"
                                required
                            >
                        </div>

                        <div class="mb-3">
                            <label for="password" class="form-label auth-label">Contraseña</label>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control auth-input auth-password-dots"
                                placeholder="• • • • • •"
                                required
                            >
                        </div>

                        <div class="mb-2 d-flex align-items-center">
                            <label class="harmony-checkbox-label">
                                <input type="checkbox" name="terminos" value="1" checked class="harmony-checkbox-input">
                                <span class="harmony-checkbox-box">
                                    <svg width="10" height="8" viewBox="0 0 10 8" fill="none"><path d="M1 4L3.8 7L9 1" stroke="#646465" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="ms-2 text-secondary small">Aceptar términos y condiciones.</span>
                            </label>
                        </div>

                        <div class="mb-4 d-flex align-items-center">
                            <a href="catalogo.php" class="auth-back-catalog-link">
                                <span class="auth-back-catalog-icon" aria-hidden="true">
                                    <svg width="8" height="12" viewBox="0 0 8 12" fill="none"><path d="M6.5 1.25L1.75 6L6.5 10.75" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="ms-2 small">Volver al catálogo</span>
                            </a>
                        </div>

                        <div class="d-grid px-sm-3 mb-3">
                            <button type="submit" class="btn-harmony-primary btn-guardar">Confirmar</button>
                        </div>

                        <div class="text-center mt-2">
                            <span class="auth-footer-text">Ya tienes cuenta?</span>
                            <a href="login.php<?php echo $redirect !== '' ? '?redirect=' . urlencode($redirect) : ''; ?>" class="auth-footer-link ms-1">Ingresar</a>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
