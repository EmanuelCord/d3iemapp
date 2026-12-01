<?php
/**
 * Configuración - D3IEM Soluciones PWA
 * Réplica fiel de:
 * 1) mockups/Cofiguración Cuenta.png (Pestaña Cuenta: Información Personal + Detalles de contacto)
 * 2) mockups/Cofiguración Seguridad.png (Pestaña Seguridad: Contraseña Actual, Nueva, Confirmar y checklist rojo)
 * 3) mockups/Cofiguración Cuenta-1.png (Pestaña Notificaciones: Gestionar Notificaciones con switches)
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();
$pdo = get_db();

$activeTab = isset($_GET['tab']) ? sanitize_text($_GET['tab']) : 'cuenta';
if (!in_array($activeTab, ['cuenta', 'seguridad', 'notificaciones'], true)) {
    $activeTab = 'cuenta';
}

$alertMsg = '';
$alertType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $alertMsg = 'Token de seguridad inválido.';
        $alertType = 'danger';
    } else {
        $formType = sanitize_text($_POST['form_type'] ?? '');

        // 1. Guardar Información Personal y Contacto (Pestaña Cuenta)
        if ($formType === 'save_account') {
            $activeTab   = 'cuenta';
            $firstName   = sanitize_text($_POST['first_name'] ?? '');
            $lastName    = sanitize_text($_POST['last_name'] ?? '');
            $emailInput  = sanitize_text($_POST['email_display'] ?? '');
            $gender      = sanitize_text($_POST['gender'] ?? '') ?: 'Hombre';
            $birthDate   = sanitize_text($_POST['birth_date'] ?? '') ?: '23 Desember 2003';
            $razonSocial = sanitize_text($_POST['razon_social'] ?? '');
            $phone       = sanitize_text($_POST['phone'] ?? '');
            $cuitCuil    = sanitize_text($_POST['cuit_cuil'] ?? ($_POST['company'] ?? ''));
            $address     = sanitize_text($_POST['address'] ?? '');
            $avatarPath  = $currentUser['avatar'] ?? 'assets/img/avatars/cameron.webp';

            if (is_placeholder_company_value($razonSocial)) {
                $razonSocial = '';
            }
            if (is_placeholder_company_value($cuitCuil)) {
                $cuitCuil = '';
            }
            $company = $razonSocial !== '' ? $razonSocial : $cuitCuil;

            $validAvatar = harmony_validate_uploaded_image($_FILES['avatar_file'] ?? [], 5 * 1024 * 1024);
            if ($validAvatar !== null) {
                $avatarDir = __DIR__ . '/assets/img/avatars';
                if (!is_dir($avatarDir)) {
                    @mkdir($avatarDir, 0755, true);
                }
                $prefix = !empty($_SESSION['client_id']) ? 'client-' : 'user-';
                $newAv = 'assets/img/avatars/' . $prefix . (int)$currentUser['id'] . '-' . bin2hex(random_bytes(6)) . '.' . $validAvatar['ext'];
                if (move_uploaded_file($validAvatar['tmp_name'], __DIR__ . '/' . $newAv)) {
                    $avatarPath = $newAv;
                }
            }

            $oldEmail  = trim((string)($currentUser['email'] ?? ''));
            $nextEmail = $oldEmail;
            if ($emailInput !== '' && strcasecmp($emailInput, $oldEmail) !== 0 && filter_var($emailInput, FILTER_VALIDATE_EMAIL)) {
                $stmtDupU = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) AND id != :uid LIMIT 1");
                $stmtDupU->execute([':em' => $emailInput, ':uid' => (int)($_SESSION['user_id'] ?? 0)]);
                $dupU = $stmtDupU->fetchColumn();
                $stmtDupU->closeCursor();

                $stmtDupC = $pdo->prepare("SELECT id FROM clients WHERE LOWER(email) = LOWER(:em) AND id != :cid LIMIT 1");
                $stmtDupC->execute([':em' => $emailInput, ':cid' => (int)($_SESSION['client_id'] ?? 0)]);
                $dupC = $stmtDupC->fetchColumn();
                $stmtDupC->closeCursor();

                if (!$dupU && !$dupC) {
                    $nextEmail = $emailInput;
                }
            }

            $fullName = trim($firstName . ' ' . $lastName) ?: ($currentUser['username'] ?? 'Usuario');

            // Actualizar en clients (si la sesión activa es de un cliente)
            if (!empty($_SESSION['client_id'])) {
                $stmtUpdClient = $pdo->prepare("
                    UPDATE clients
                    SET name = :name, first_name = :fn, last_name = :ln, email = :em, gender = :g, birth_date = :bd,
                        phone = :ph, company = :co, razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                    WHERE id = :id
                ");
                $stmtUpdClient->execute([
                    ':name' => $fullName,
                    ':fn'   => $firstName,
                    ':ln'   => $lastName,
                    ':em'   => $nextEmail,
                    ':g'    => $gender,
                    ':bd'   => $birthDate,
                    ':ph'   => $phone,
                    ':co'   => $company,
                    ':rs'   => $razonSocial,
                    ':cc'   => $cuitCuil,
                    ':ad'   => $address,
                    ':av'   => $avatarPath,
                    ':id'   => (int)$_SESSION['client_id']
                ]);

                // Sincronizar también hacia users si comparte email (solo rol Cliente)
                if ($oldEmail !== '') {
                    $stmtSyncUs = $pdo->prepare("
                        UPDATE users
                        SET first_name = :fn, last_name = :ln, email = :em_new, gender = :g, birth_date = :bd,
                            phone = :ph, company = :co, razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                        WHERE LOWER(email) = LOWER(:em_old) AND LOWER(role) = 'cliente'
                    ");
                    $stmtSyncUs->execute([
                        ':fn'     => $firstName,
                        ':ln'     => $lastName,
                        ':em_new' => $nextEmail,
                        ':g'      => $gender,
                        ':bd'     => $birthDate,
                        ':ph'     => $phone,
                        ':co'     => $company,
                        ':rs'     => $razonSocial,
                        ':cc'     => $cuitCuil,
                        ':ad'     => $address,
                        ':av'     => $avatarPath,
                        ':em_old' => $oldEmail
                    ]);
                }
            }

            // Actualizar en users (si la sesión activa es de un usuario del panel o cliente registrado en users)
            if (!empty($_SESSION['user_id'])) {
                $stmtUpdUser = $pdo->prepare("
                    UPDATE users
                    SET first_name = :fn, last_name = :ln, email = :em_new, gender = :g, birth_date = :bd,
                        phone = :ph, company = :co, razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                    WHERE id = :id
                ");
                $stmtUpdUser->execute([
                    ':fn'     => $firstName,
                    ':ln'     => $lastName,
                    ':em_new' => $nextEmail,
                    ':g'      => $gender,
                    ':bd'     => $birthDate,
                    ':ph'     => $phone,
                    ':co'     => $company,
                    ':rs'     => $razonSocial,
                    ':cc'     => $cuitCuil,
                    ':ad'     => $address,
                    ':av'     => $avatarPath,
                    ':id'     => (int)$_SESSION['user_id']
                ]);

                // Si también existe en clients por email, mantenerlo sincronizado
                if ($oldEmail !== '') {
                    $stmtSyncCl = $pdo->prepare("
                        UPDATE clients
                        SET name = :name, first_name = :fn, last_name = :ln, email = :em_new, gender = :g, birth_date = :bd,
                            phone = :ph, company = :co, razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                        WHERE LOWER(email) = LOWER(:em_old)
                    ");
                    $stmtSyncCl->execute([
                        ':name'   => $fullName,
                        ':fn'     => $firstName,
                        ':ln'     => $lastName,
                        ':em_new' => $nextEmail,
                        ':g'      => $gender,
                        ':bd'     => $birthDate,
                        ':ph'     => $phone,
                        ':co'     => $company,
                        ':rs'     => $razonSocial,
                        ':cc'     => $cuitCuil,
                        ':ad'     => $address,
                        ':av'     => $avatarPath,
                        ':em_old' => $oldEmail
                    ]);
                }
            }

            $alertMsg = 'Información de cuenta actualizada correctamente.';
            $currentUser = get_logged_user() ?: require_auth();
        }

        // 2. Guardar Contraseña (Pestaña Seguridad)
        if ($formType === 'save_security') {
            $activeTab = 'seguridad';
            $currentPass = (string)($_POST['current_password'] ?? '');
            $newPass     = (string)($_POST['new_password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');

            if (strlen($newPass) < 8) {
                $alertMsg = 'La nueva contraseña debe tener al menos 8 caracteres.';
                $alertType = 'danger';
            } elseif ($newPass !== $confirmPass) {
                $alertMsg = 'La confirmación de contraseña no coincide.';
                $alertType = 'danger';
            } elseif (!password_verify($currentPass, (string)($currentUser['password_hash'] ?? ''))) {
                $alertMsg = 'La contraseña actual ingresada no es correcta.';
                $alertType = 'danger';
            } else {
                $newHash = password_hash($newPass, PASSWORD_DEFAULT);
                $secEmail = trim((string)($currentUser['email'] ?? ''));
                if (!empty($_SESSION['user_id'])) {
                    $stmtSec = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE id = :id");
                    $stmtSec->execute([':ph' => $newHash, ':id' => (int)$_SESSION['user_id']]);
                    if ($secEmail !== '') {
                        $stmtSyncSecCl = $pdo->prepare("UPDATE clients SET password_hash = :ph WHERE LOWER(email) = LOWER(:em)");
                        $stmtSyncSecCl->execute([':ph' => $newHash, ':em' => $secEmail]);
                    }
                }
                if (!empty($_SESSION['client_id'])) {
                    $stmtSecCl = $pdo->prepare("UPDATE clients SET password_hash = :ph WHERE id = :id");
                    $stmtSecCl->execute([':ph' => $newHash, ':id' => (int)$_SESSION['client_id']]);
                    if ($secEmail !== '') {
                        $stmtSyncSecUs = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE LOWER(email) = LOWER(:em) AND LOWER(role) = 'cliente'");
                        $stmtSyncSecUs->execute([':ph' => $newHash, ':em' => $secEmail]);
                    }
                }
                session_regenerate_id(true);
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                $alertMsg = 'Contraseña actualizada con éxito.';
                $currentUser = get_logged_user() ?: require_auth();
            }
        }

        // 3. Guardar Preferencias de Notificaciones (Pestaña Notificaciones, estrictamente acotado al usuario en sesión)
        if ($formType === 'save_notifications') {
            $activeTab      = 'notificaciones';
            $notifyAll      = !empty($_POST['notify_all']) ? 1 : 0;
            $notifyOrders   = !empty($_POST['notify_orders']) ? 1 : 0;
            $notifyMessages = !empty($_POST['notify_messages']) ? 1 : 0;
            $notifyLowStock = !empty($_POST['notify_low_stock']) ? 1 : 0;

            if (!empty($_SESSION['user_id'])) {
                $stmtNotif = $pdo->prepare("
                    UPDATE users
                    SET notify_all = :na, notify_orders = :no, notify_messages = :nm, notify_low_stock = :nl
                    WHERE id = :id
                ");
                $stmtNotif->execute([
                    ':na' => $notifyAll,
                    ':no' => $notifyOrders,
                    ':nm' => $notifyMessages,
                    ':nl' => $notifyLowStock,
                    ':id' => (int)$_SESSION['user_id']
                ]);
            } elseif (!empty($_SESSION['client_id']) && !empty($currentUser['email'])) {
                $stmtNotif = $pdo->prepare("
                    UPDATE users
                    SET notify_all = :na, notify_orders = :no, notify_messages = :nm, notify_low_stock = :nl
                    WHERE LOWER(email) = LOWER(:em) AND LOWER(role) = 'cliente'
                ");
                $stmtNotif->execute([
                    ':na' => $notifyAll,
                    ':no' => $notifyOrders,
                    ':nm' => $notifyMessages,
                    ':nl' => $notifyLowStock,
                    ':em' => trim((string)$currentUser['email'])
                ]);
            }

            if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
                header('Content-Type: application/json');
                echo json_encode(['ok' => true]);
                exit;
            }

            $alertMsg = 'Preferencias de notificaciones guardadas.';
            $currentUser = get_logged_user() ?: require_auth();
        }
    }
}

$pageTitle = 'Configuración - D3IEM';
$activePage = 'configuracion';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <h1 class="page-heading mb-3 pb-2 border-bottom">Configuración</h1>

            <!-- Barra de Pestañas Segmentadas (Cuenta | Seguridad | Notificaciones) -->
            <div class="settings-tabs-bar pwa-surface mb-4">
                <button type="button" class="settings-tab-btn <?php echo $activeTab === 'cuenta' ? 'active' : ''; ?>" onclick="switchSettingsTab('cuenta', this)">
                    Cuenta
                </button>
                <button type="button" class="settings-tab-btn <?php echo $activeTab === 'seguridad' ? 'active' : ''; ?>" onclick="switchSettingsTab('seguridad', this)">
                    Seguridad
                </button>
                <button type="button" class="settings-tab-btn <?php echo $activeTab === 'notificaciones' ? 'active' : ''; ?>" onclick="switchSettingsTab('notificaciones', this)">
                    Notificaciones
                </button>
            </div>

            <?php if ($alertMsg !== ''): ?>
                <div class="alert alert-<?php echo e($alertType); ?> py-2 px-3 small rounded-3 mb-3" role="alert">
                    <?php echo e($alertMsg); ?>
                </div>
            <?php endif; ?>

            <!-- PESTAÑA 1: CUENTA (Diseño unificado con Información Personal + Detalles de contacto) -->
            <div id="tabPane-cuenta" class="settings-tab-pane <?php echo $activeTab === 'cuenta' ? '' : 'd-none'; ?>">
                <form method="POST" action="configuracion.php?tab=cuenta" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="form_type" value="save_account">
                    <?php
                    $accountBilling = get_user_billing_info($currentUser);
                    $accountFormVals = [
                        'avatar'       => $currentUser['avatar'] ?: 'assets/img/avatars/cameron.webp',
                        'first_name'   => $currentUser['first_name'] ?? '',
                        'last_name'    => $currentUser['last_name'] ?? '',
                        'email'        => $currentUser['email'] ?? '',
                        'gender'       => $currentUser['gender'] ?? '',
                        'birth_date'   => $currentUser['birth_date'] ?? '',
                        'razon_social' => $accountBilling['razon_social'],
                        'phone'        => $currentUser['phone'] ?? '',
                        'cuit_cuil'    => $accountBilling['cuit_cuil'],
                        'address'      => $currentUser['address'] ?? '',
                    ];
                    ?>

                    <section class="settings-card pwa-surface">
                        <?php
                        render_account_profile_fields($accountFormVals, [
                            'email_name'        => 'email_display',
                            'avatar_preview_id' => 'settingsAvatarPreview',
                            'avatar_input_id'   => 'avatarFileInput',
                            'avatar_onchange'   => 'previewProfileAvatar(this)',
                            'require_identity'  => false,
                        ]);
                        ?>

                        <div class="d-flex align-items-center gap-4">
                            <button type="submit" class="btn-settings-confirm">Confirmar</button>
                            <a href="configuracion.php?tab=cuenta" class="btn-settings-cancel text-decoration-none">Cancelar</a>
                        </div>
                    </section>
                </form>
            </div>

            <!-- PESTAÑA 2: SEGURIDAD (Réplica fiel de mockups/Cofiguración Seguridad.png) -->
            <div id="tabPane-seguridad" class="settings-tab-pane <?php echo $activeTab === 'seguridad' ? '' : 'd-none'; ?>">
                <section class="settings-card pwa-surface">
                    <h2 class="settings-section-title mb-4">Contraseña</h2>

                    <form method="POST" action="configuracion.php?tab=seguridad">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="form_type" value="save_security">

                        <div class="row g-3 mb-4">
                            <div class="col-12 col-md-4">
                                <label class="settings-label">Actual</label>
                                <div class="settings-pass-wrap">
                                    <input type="password" name="current_password" id="secCurrentPass" class="settings-input pe-5" value="" placeholder="Ingresa tu contraseña actual" required autocomplete="current-password">
                                    <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('secCurrentPass', this)" aria-label="Mostrar u ocultar">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                    </button>
                                </div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="settings-label">Nueva</label>
                                <div class="settings-pass-wrap">
                                    <input type="password" name="new_password" id="secNewPass" class="settings-input pe-5" value="" placeholder="Mínimo 8 caracteres" minlength="8" required autocomplete="new-password">
                                    <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('secNewPass', this)" aria-label="Mostrar u ocultar">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                    </button>
                                </div>
                            </div>

                            <div class="col-12 col-md-4">
                                <label class="settings-label">Confirmar</label>
                                <div class="settings-pass-wrap">
                                    <input type="password" name="confirm_password" id="secConfirmPass" class="settings-input pe-5" value="" placeholder="Repite la nueva contraseña" minlength="8" required autocomplete="new-password">
                                    <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('secConfirmPass', this)" aria-label="Mostrar u ocultar">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Reglas de validación con ícono check rojo circular (Mockup Cofiguración Seguridad.png) -->
                        <ul class="security-rules-list list-unstyled mb-4">
                            <li class="d-flex align-items-center gap-2 mb-2">
                                <img src="icons/check-circle.svg" alt="Check" width="16" height="16">
                                <span>Minimo 8 caracteres.</span>
                            </li>
                            <li class="d-flex align-items-center gap-2 mb-2">
                                <img src="icons/check-circle.svg" alt="Check" width="16" height="16">
                                <span>Usar combinación mayusculas y minusculas.</span>
                            </li>
                            <li class="d-flex align-items-center gap-2">
                                <img src="icons/check-circle.svg" alt="Check" width="16" height="16">
                                <span>Usar caracteres especiales (e.g., !, @, #, $, %)</span>
                            </li>
                        </ul>

                        <div class="d-flex align-items-center gap-4">
                            <button type="submit" class="btn-settings-confirm">Confirmar</button>
                            <a href="configuracion.php?tab=seguridad" class="btn-settings-cancel">Cancelar</a>
                        </div>
                    </form>
                </section>
            </div>

            <!-- PESTAÑA 3: NOTIFICACIONES (Réplica fiel de mockups/Cofiguración Cuenta-1.png) -->
            <div id="tabPane-notificaciones" class="settings-tab-pane <?php echo $activeTab === 'notificaciones' ? '' : 'd-none'; ?>">
                <section class="settings-card pwa-surface">
                    <h2 class="settings-section-title mb-4">Gestionar Notificaciones</h2>

                    <form method="POST" action="configuracion.php?tab=notificaciones">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="form_type" value="save_notifications">

                        <div class="notif-rows-wrap mb-4">
                            <div class="notif-switch-row">
                                <span class="notif-label">Activar Notificaciones</span>
                                <label class="harmony-switch">
                                    <input type="checkbox" name="notify_all" value="1" <?php echo ((int)$currentUser['notify_all'] === 1) ? 'checked' : ''; ?>>
                                    <span class="harmony-slider"></span>
                                </label>
                            </div>

                            <div class="notif-switch-row">
                                <span class="notif-label">Mensajes</span>
                                <label class="harmony-switch">
                                    <input type="checkbox" name="notify_messages" value="1" <?php echo ((int)$currentUser['notify_messages'] === 1) ? 'checked' : ''; ?>>
                                    <span class="harmony-slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="d-flex align-items-center gap-4">
                            <button type="submit" class="btn-settings-confirm">Confirmar</button>
                            <a href="configuracion.php?tab=notificaciones" class="btn-settings-cancel">Cancelar</a>
                        </div>
                    </form>
                </section>
            </div>
        </main>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
