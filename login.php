<?php
/**
 * Login - D3IEM Soluciones PWA
 */
require_once __DIR__ . '/includes/auth.php';

$redirect = sanitize_text($_GET['redirect'] ?? $_POST['redirect'] ?? '');
$allowedRedirects = ['carrito.php', 'catalogo.php', 'seguimiento_pedidos.php', 'mensajes.php', 'index.php', 'punto_venta.php'];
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
$needAuthNotice = !empty($_GET['need_auth']);
$resetSuccess = (($_GET['reset'] ?? '') === 'success');
$savedUser = $_COOKIE['d3iem_remember_user'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!HarmonyRateLimiter::check('login', 8, 300)) {
        $error = 'Demasiados intentos fallidos. Por seguridad, espera 5 minutos antes de volver a intentar.';
    } else {
        $csrf = $_POST['csrf_token'] ?? '';
        if (!verify_csrf($csrf)) {
            $error = 'Token de seguridad inválido. Por favor, recarga la página.';
        } else {
            $usuario = sanitize_text($_POST['usuario'] ?? '');
            $password = (string)($_POST['password'] ?? '');
            $recordar = !empty($_POST['recordar']);

            if ($usuario === '' || $password === '') {
                $error = 'Por favor, ingresa tu usuario y contraseña.';
            } elseif (attempt_login($usuario, $password)) {
                HarmonyRateLimiter::clear('login');
                if ($recordar) {
                    setcookie('d3iem_remember_user', $usuario, [
                        'expires'  => time() + 86400 * 30,
                        'path'     => '/',
                        'secure'   => harmony_is_https(),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                } else {
                    setcookie('d3iem_remember_user', '', [
                        'expires'  => time() - 3600,
                        'path'     => '/',
                        'secure'   => harmony_is_https(),
                        'httponly' => true,
                        'samesite' => 'Lax'
                    ]);
                }

                if ($redirect !== '') {
                    header('Location: ' . $redirect);
                    exit;
                }
                header('Location: ' . (is_client_mode() ? 'catalogo.php' : 'index.php'));
                exit;
            } else {
                HarmonyRateLimiter::recordAttempt('login', 300);
                $error = 'Credenciales incorrectas. Verifica tu usuario y contraseña.';
            }
        }
    }
}

$pageTitle = 'Iniciar Sesión - D3IEM';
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
                <section class="auth-card pwa-surface">
                    <div class="text-center mb-4">
                        <h1 class="auth-title">Iniciar Sesión</h1>
                        <p class="auth-subtitle">Ingresa tus datos para continuar</p>
                    </div>

                    <?php if ($needAuthNotice): ?>
                        <div class="alert alert-warning py-2 px-3 small rounded-3 mb-3 border-0 bg-warning-subtle text-dark" role="alert">
                            <strong>Atención:</strong> Inicia sesión o regístrate para solicitar tu pedido y acceder al panel de cliente.
                        </div>
                    <?php endif; ?>

                    <?php if ($resetSuccess): ?>
                        <div class="alert alert-success py-2 px-3 small rounded-3 mb-3 border-0" role="alert">
                            Tu contraseña ha sido actualizada correctamente. Ya puedes iniciar sesión.
                        </div>
                    <?php endif; ?>

                    <?php if ($error !== ''): ?>
                        <div class="alert alert-danger py-2 px-3 small rounded-3 mb-3" role="alert">
                            <?php echo e($error); ?>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="login.php" novalidate>
                        <?php echo csrf_field(); ?>
                        <?php if ($redirect !== ''): ?>
                            <input type="hidden" name="redirect" value="<?php echo e($redirect); ?>">
                        <?php endif; ?>

                        <div class="mb-4">
                            <label for="usuario" class="form-label auth-label">Usuario:</label>
                            <input
                                type="text"
                                id="usuario"
                                name="usuario"
                                class="form-control auth-input"
                                placeholder="correo@mail.com"
                                value="<?php echo e($savedUser !== '' ? $savedUser : ''); ?>"
                                required
                                autocomplete="username"
                            >
                        </div>

                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label for="password" class="form-label auth-label mb-0">Contraseña:</label>
                                <a href="#recuperar" class="auth-forgot-link" data-bs-toggle="modal" data-bs-target="#forgotModal">Recuperar contraseña?</a>
                            </div>
                            <input
                                type="password"
                                id="password"
                                name="password"
                                class="form-control auth-input auth-password-dots"
                                placeholder="• • • • • •"
                                required
                                autocomplete="current-password"
                            >
                        </div>

                        <div class="mb-2 d-flex align-items-center">
                            <label class="harmony-checkbox-label">
                                <input type="checkbox" name="recordar" value="1" checked class="harmony-checkbox-input">
                                <span class="harmony-checkbox-box">
                                    <svg width="10" height="8" viewBox="0 0 10 8" fill="none"><path d="M1 4L3.8 7L9 1" stroke="#646465" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </span>
                                <span class="ms-2 text-secondary small">Recordar</span>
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

                        <div class="text-center mt-3">
                            <span class="auth-footer-text">No tienes cuenta?</span>
                            <a href="registro.php<?php echo $redirect !== '' ? '?redirect=' . urlencode($redirect) : ''; ?>" class="auth-footer-link ms-1">Crear cuenta</a>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</main>

<!-- Modal Recuperar Contraseña -->
<div class="modal fade" id="forgotModal" tabindex="-1" aria-labelledby="forgotModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 p-2 p-sm-3 shadow">
            <div class="modal-header border-0 pb-1">
                <div>
                    <h5 class="modal-title fw-bold mb-1" id="forgotModalTitle">Recuperar cuenta</h5>
                    <p class="small text-secondary mb-0">Recibe un enlace especial para restablecer tu contraseña.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body pt-2">
                <div class="btn-group w-100 mb-3" role="group" aria-label="Canal de recuperación">
                    <button type="button" class="btn btn-dark btn-sm fw-semibold py-2" data-recovery-channel="email">
                        Correo electrónico
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm fw-semibold py-2" data-recovery-channel="whatsapp">
                        WhatsApp
                    </button>
                </div>

                <form id="forgotRecoveryForm" novalidate>
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="action" value="request_recovery">
                    <input type="hidden" name="channel" id="recoveryChannelInput" value="email">

                    <div class="mb-2">
                        <label for="recoveryIdentifier" id="recoveryIdentifierLabel" class="form-label small fw-semibold text-dark">
                            Correo electrónico registrado
                        </label>
                        <input
                            type="email"
                            id="recoveryIdentifier"
                            name="identifier"
                            class="form-control rounded-3"
                            placeholder="ejemplo@correo.com"
                            autocomplete="email"
                            required
                        >
                        <div id="recoveryChannelHint" class="form-text small text-secondary mt-1">
                            Te enviaremos un enlace especial válido por 30 minutos a tu correo.
                        </div>
                    </div>

                    <div id="forgotFeedback" class="d-none alert py-2 px-3 small rounded-3 mt-3 mb-0" role="alert"></div>

                    <div id="forgotSupportWrap" class="d-none mt-3 p-3 rounded-3 bg-light border">
                        <div class="small text-secondary mb-2">
                            Código de seguimiento: <strong id="forgotRequestCode" class="text-dark"></strong>
                        </div>
                        <a id="forgotSupportLink" href="#" target="_blank" rel="noopener noreferrer" class="btn btn-success btn-sm w-100 rounded-3 fw-semibold">
                            Contactar Soporte por WhatsApp
                        </a>
                    </div>

                    <button type="submit" id="forgotSubmitBtn" class="btn btn-danger w-100 rounded-3 mt-3 py-2 fw-semibold">
                        Enviar enlace de recuperación
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var modalEl = document.getElementById('forgotModal');
    var formEl = document.getElementById('forgotRecoveryForm');
    if (!modalEl || !formEl) return;

    var channelInput = document.getElementById('recoveryChannelInput');
    var labelEl = document.getElementById('recoveryIdentifierLabel');
    var inputEl = document.getElementById('recoveryIdentifier');
    var hintEl = document.getElementById('recoveryChannelHint');
    var feedbackEl = document.getElementById('forgotFeedback');
    var supportWrapEl = document.getElementById('forgotSupportWrap');
    var supportCodeEl = document.getElementById('forgotRequestCode');
    var supportLinkEl = document.getElementById('forgotSupportLink');
    var submitBtn = document.getElementById('forgotSubmitBtn');
    var channelButtons = modalEl.querySelectorAll('[data-recovery-channel]');

    function resetMessages() {
        feedbackEl.className = 'd-none alert py-2 px-3 small rounded-3 mt-3 mb-0';
        feedbackEl.textContent = '';
        supportWrapEl.classList.add('d-none');
        supportCodeEl.textContent = '';
        supportLinkEl.setAttribute('href', '#');
    }

    function setChannel(ch) {
        channelInput.value = ch;
        channelButtons.forEach(function (btn) {
            var active = btn.getAttribute('data-recovery-channel') === ch;
            btn.className = active
                ? 'btn btn-dark btn-sm fw-semibold py-2'
                : 'btn btn-outline-secondary btn-sm fw-semibold py-2';
        });

        inputEl.value = '';
        if (ch === 'whatsapp') {
            labelEl.textContent = 'Número de teléfono (WhatsApp)';
            inputEl.type = 'tel';
            inputEl.placeholder = '+54 9 351 787 8832';
            inputEl.autocomplete = 'tel';
            hintEl.textContent = 'Ingresa tu WhatsApp registrado con código de país y área.';
        } else {
            labelEl.textContent = 'Correo electrónico registrado';
            inputEl.type = 'email';
            inputEl.placeholder = 'ejemplo@correo.com';
            inputEl.autocomplete = 'email';
            hintEl.textContent = 'Te enviaremos un enlace especial válido por 30 minutos a tu correo.';
        }
        resetMessages();
    }

    channelButtons.forEach(function (btn) {
        btn.addEventListener('click', function () {
            setChannel(btn.getAttribute('data-recovery-channel') || 'email');
        });
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        setChannel('email');
    });

    formEl.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        resetMessages();

        var val = (inputEl.value || '').trim();
        if (!val) {
            feedbackEl.className = 'alert alert-danger py-2 px-3 small rounded-3 mt-3 mb-0';
            feedbackEl.textContent = 'Por favor, completa este campo para continuar.';
            return;
        }

        var defaultBtnText = 'Enviar enlace de recuperación';
        submitBtn.disabled = true;
        submitBtn.textContent = 'Procesando...';

        try {
            var res = await fetch('recuperar.php', {
                method: 'POST',
                body: new FormData(formEl),
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            var data = await res.json();

            feedbackEl.className = data.ok
                ? 'alert alert-success py-2 px-3 small rounded-3 mt-3 mb-0'
                : 'alert alert-danger py-2 px-3 small rounded-3 mt-3 mb-0';
            feedbackEl.textContent = data.message || 'Solicitud procesada.';

            if (data.ok && data.channel === 'whatsapp' && typeof data.support_wa_url === 'string' && data.support_wa_url.indexOf('https://wa.me/') === 0) {
                supportCodeEl.textContent = data.request_code || '';
                supportLinkEl.setAttribute('href', data.support_wa_url);
                supportWrapEl.classList.remove('d-none');
            }
        } catch (err) {
            feedbackEl.className = 'alert alert-danger py-2 px-3 small rounded-3 mt-3 mb-0';
            feedbackEl.textContent = 'Error de conexión al procesar la solicitud. Inténtalo nuevamente.';
        } finally {
            submitBtn.disabled = false;
            submitBtn.textContent = defaultBtnText;
        }
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
