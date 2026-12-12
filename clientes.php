<?php
/**
 * Clientes - D3IEM Soluciones PWA
 * Incluye las 3 pantallas completas:
 * 1) Listado de Clientes reales (mockups/Clientes.png)
 * 2) Pantalla "Crear Cliente" (?action=create) con Información Personal + Detalles de contacto + Contraseña
 * 3) Pantalla "Editar - Cliente" (?action=edit&id=X) con barra de 2 pestañas (Cuenta | Seguridad), Información Personal y Detalles de contacto
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_admin();
$pdo = get_db();

/**
 * Procesa subida de avatar de cliente verificando upload real, tamaño y tipo MIME.
 */
function handle_client_avatar_upload(string $prefix, string $fallback): string {
    $valid = harmony_validate_uploaded_image($_FILES['avatar_file'] ?? [], 5 * 1024 * 1024);
    if ($valid === null) {
        return $fallback;
    }
    $newAv = 'assets/img/avatars/' . $prefix . bin2hex(random_bytes(6)) . '.' . $valid['ext'];
    $savedUrl = d3iem_save_uploaded_image($valid['tmp_name'], false, $newAv, (string)($valid['mime'] ?? 'image/jpeg'));
    if ($savedUrl !== '') {
        return $savedUrl;
    }
    return $fallback;
}

/**
 * Sincroniza datos de un cliente hacia la tabla users (role = 'Cliente')
 * para que su configuración y credenciales funcionen al iniciar sesión.
 */
function sync_client_user_record(PDO $pdo, array $data, ?string $oldEmail = null, bool $createIfMissing = false): void {
    $email = trim((string)($data['email'] ?? ''));
    if ($email === '') {
        return;
    }

    try {
        $lookupOld = trim((string)$oldEmail);
        $stmtFind = $pdo->prepare("
            SELECT id, role FROM users
            WHERE LOWER(email) = LOWER(:em1)
               OR (:em2 != '' AND LOWER(email) = LOWER(:em2b))
               OR LOWER(username) = LOWER(:em3)
            LIMIT 1
        ");
        $stmtFind->execute([
            ':em1'  => $email,
            ':em2'  => $lookupOld,
            ':em2b' => $lookupOld,
            ':em3'  => $email
        ]);
        $foundUser = $stmtFind->fetch();
        $stmtFind->closeCursor();

        if ($foundUser) {
            if (strtolower((string)($foundUser['role'] ?? '')) !== 'cliente') {
                return;
            }
            $stmtUpd = $pdo->prepare("
                UPDATE users
                SET email = :em, first_name = :fn, last_name = :ln, gender = :g,
                    birth_date = :bd, phone = :ph, company = :co,
                    razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                WHERE id = :id
            ");
            $stmtUpd->execute([
                ':em' => $email,
                ':fn' => (string)$data['first_name'],
                ':ln' => (string)$data['last_name'],
                ':g'  => (string)$data['gender'],
                ':bd' => (string)$data['birth_date'],
                ':ph' => (string)$data['phone'],
                ':co' => (string)$data['company'],
                ':rs' => (string)$data['razon_social'],
                ':cc' => (string)$data['cuit_cuil'],
                ':ad' => (string)$data['address'],
                ':av' => (string)$data['avatar'],
                ':id' => (int)$foundUser['id']
            ]);
            return;
        }

        if (!$createIfMissing) {
            return;
        }

        $username = $email;
        $stmtUChk = $pdo->prepare("SELECT id FROM users WHERE LOWER(username) = LOWER(:u) LIMIT 1");
        $stmtUChk->execute([':u' => $username]);
        $uExists = $stmtUChk->fetchColumn();
        $stmtUChk->closeCursor();
        if ($uExists) {
            $username = $email . '_' . substr((string)time(), -4);
        }

        $passHash = !empty($data['password_hash'])
            ? (string)$data['password_hash']
            : password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

        $stmtIns = $pdo->prepare("
            INSERT INTO users (
                username, email, password_hash, role, first_name, last_name,
                gender, birth_date, phone, company, razon_social, cuit_cuil,
                address, avatar
            ) VALUES (
                :u, :em, :phash, 'Cliente', :fn, :ln,
                :g, :bd, :ph, :co, :rs, :cc, :ad, :av
            )
        ");
        $stmtIns->execute([
            ':u'     => $username,
            ':em'    => $email,
            ':phash' => $passHash,
            ':fn'    => (string)$data['first_name'],
            ':ln'    => (string)$data['last_name'],
            ':g'     => (string)$data['gender'],
            ':bd'    => (string)$data['birth_date'],
            ':ph'    => (string)$data['phone'],
            ':co'    => (string)$data['company'],
            ':rs'    => (string)$data['razon_social'],
            ':cc'    => (string)$data['cuit_cuil'],
            ':ad'    => (string)$data['address'],
            ':av'    => (string)$data['avatar'],
        ]);
    } catch (Throwable $e) {}
}

$action = isset($_GET['action']) ? sanitize_text($_GET['action']) : 'list';
$editId = isset($_GET['id']) ? sanitize_int($_GET['id'], 0) : 0;
$activeClientTab = isset($_GET['tab']) ? sanitize_text($_GET['tab']) : 'cuenta';
if (!in_array($activeClientTab, ['cuenta', 'seguridad'], true)) {
    $activeClientTab = 'cuenta';
}
$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';

$alertMsg = '';
$alertType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!verify_csrf($csrf)) {
        $alertMsg = 'Token de seguridad inválido.';
        $alertType = 'danger';
    } else {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        // 1. Crear nuevo cliente desde la pantalla "Crear Cliente"
        if ($postAction === 'create_client') {
            $firstName   = sanitize_text($_POST['first_name'] ?? '');
            $lastName    = sanitize_text($_POST['last_name'] ?? '');
            $email       = sanitize_text($_POST['email'] ?? '');
            $gender      = sanitize_text($_POST['gender'] ?? '') ?: 'Hombre';
            $birthDate   = sanitize_text($_POST['birth_date'] ?? '') ?: '23 Desember 2003';
            $razonSocial = sanitize_text($_POST['razon_social'] ?? '');
            $phone       = sanitize_text($_POST['phone'] ?? '');
            $cuitCuil    = sanitize_text($_POST['cuit_cuil'] ?? ($_POST['company'] ?? ''));
            $address     = sanitize_text($_POST['address'] ?? '');
            $newPass     = (string)($_POST['new_password'] ?? '');
            $confPass    = (string)($_POST['confirm_password'] ?? '');

            if (is_placeholder_company_value($razonSocial)) {
                $razonSocial = '';
            }
            if (is_placeholder_company_value($cuitCuil)) {
                $cuitCuil = '';
            }
            $company = $razonSocial !== '' ? $razonSocial : $cuitCuil;

            $avatarPath = handle_client_avatar_upload('client-', 'assets/img/avatars/cameron.webp');
            $fullName   = trim($firstName . ' ' . $lastName) ?: ($email !== '' ? $email : 'Cliente');
            $finalEmail = $email !== '' ? $email : ('cliente_' . time() . '@d3iem.local');

            if (($newPass !== '' || $confPass !== '') && (strlen($newPass) < 8 || $newPass !== $confPass)) {
                $alertMsg = 'La contraseña debe tener al menos 8 caracteres y coincidir en ambos campos.';
                $alertType = 'danger';
                $action = 'create';
            } else {
                $passHash = ($newPass !== '') ? password_hash($newPass, PASSWORD_DEFAULT) : password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);
                $stmtIns = $pdo->prepare("
                    INSERT INTO clients (
                        name, first_name, last_name, email, phone, gender, birth_date,
                        company, razon_social, cuit_cuil, address, password_hash, orders_count, avatar
                    ) VALUES (
                        :n, :fn, :ln, :e, :p, :g, :bd,
                        :co, :rs, :cc, :ad, :ph, 0, :av
                    )
                ");
                $stmtIns->execute([
                    ':n'  => $fullName,
                    ':fn' => $firstName,
                    ':ln' => $lastName,
                    ':e'  => $finalEmail,
                    ':p'  => $phone,
                    ':g'  => $gender,
                    ':bd' => $birthDate,
                    ':co' => $company,
                    ':rs' => $razonSocial,
                    ':cc' => $cuitCuil,
                    ':ad' => $address,
                    ':ph' => $passHash,
                    ':av' => $avatarPath
                ]);

                sync_client_user_record($pdo, [
                    'email'         => $finalEmail,
                    'first_name'    => $firstName,
                    'last_name'     => $lastName,
                    'gender'        => $gender,
                    'birth_date'    => $birthDate,
                    'phone'         => $phone,
                    'company'       => $company,
                    'razon_social'  => $razonSocial,
                    'cuit_cuil'     => $cuitCuil,
                    'address'       => $address,
                    'avatar'        => $avatarPath,
                    'password_hash' => $passHash,
                ], null, true);

                header('Location: clientes.php?created=1');
                exit;
            }
        }

        // 2. Actualizar cliente desde la pantalla "Editar - Cliente" (Pestaña Cuenta)
        if ($postAction === 'update_client_account') {
            $cid         = sanitize_int($_POST['id'] ?? 0);
            $firstName   = sanitize_text($_POST['first_name'] ?? '');
            $lastName    = sanitize_text($_POST['last_name'] ?? '');
            $email       = sanitize_text($_POST['email'] ?? '');
            $gender      = sanitize_text($_POST['gender'] ?? '') ?: 'Hombre';
            $birthDate   = sanitize_text($_POST['birth_date'] ?? '') ?: '23 Desember 2003';
            $razonSocial = sanitize_text($_POST['razon_social'] ?? '');
            $phone       = sanitize_text($_POST['phone'] ?? '');
            $cuitCuil    = sanitize_text($_POST['cuit_cuil'] ?? ($_POST['company'] ?? ''));
            $address     = sanitize_text($_POST['address'] ?? '');
            $avatarPath  = harmony_validate_local_image_path(
                sanitize_text($_POST['existing_avatar'] ?? ''),
                'assets/img/avatars/cameron.webp'
            );

            if (is_placeholder_company_value($razonSocial)) {
                $razonSocial = '';
            }
            if (is_placeholder_company_value($cuitCuil)) {
                $cuitCuil = '';
            }
            $company = $razonSocial !== '' ? $razonSocial : $cuitCuil;

            if ($cid > 0) {
                $stmtOld = $pdo->prepare("SELECT email, password_hash FROM clients WHERE id = :id LIMIT 1");
                $stmtOld->execute([':id' => $cid]);
                $oldClient = $stmtOld->fetch();
                $stmtOld->closeCursor();

                $avatarPath = handle_client_avatar_upload('client-' . $cid . '-', $avatarPath);
                $fullName   = trim($firstName . ' ' . $lastName) ?: ($email !== '' ? $email : 'Cliente');

                $stmtUpd = $pdo->prepare("
                    UPDATE clients
                    SET name = :n, first_name = :fn, last_name = :ln, email = :e,
                        gender = :g, birth_date = :bd, phone = :p,
                        company = :co, razon_social = :rs, cuit_cuil = :cc, address = :ad, avatar = :av
                    WHERE id = :id
                ");
                $stmtUpd->execute([
                    ':n'  => $fullName,
                    ':fn' => $firstName,
                    ':ln' => $lastName,
                    ':e'  => $email,
                    ':g'  => $gender,
                    ':bd' => $birthDate,
                    ':p'  => $phone,
                    ':co' => $company,
                    ':rs' => $razonSocial,
                    ':cc' => $cuitCuil,
                    ':ad' => $address,
                    ':av' => $avatarPath,
                    ':id' => $cid
                ]);

                sync_client_user_record($pdo, [
                    'email'         => $email,
                    'first_name'    => $firstName,
                    'last_name'     => $lastName,
                    'gender'        => $gender,
                    'birth_date'    => $birthDate,
                    'phone'         => $phone,
                    'company'       => $company,
                    'razon_social'  => $razonSocial,
                    'cuit_cuil'     => $cuitCuil,
                    'address'       => $address,
                    'avatar'        => $avatarPath,
                    'password_hash' => $oldClient['password_hash'] ?? '',
                ], $oldClient['email'] ?? '', true);

                header('Location: clientes.php?updated=1');
                exit;
            }
        }

        // 3. Actualizar contraseña del cliente desde "Editar - Cliente" (Pestaña Seguridad)
        if ($postAction === 'update_client_security') {
            $cid      = sanitize_int($_POST['id'] ?? 0);
            $newPass  = (string)($_POST['new_password'] ?? '');
            $confPass = (string)($_POST['confirm_password'] ?? '');
            if ($cid > 0 && strlen($newPass) >= 8 && $newPass === $confPass) {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $stmtSec = $pdo->prepare("UPDATE clients SET password_hash = :ph WHERE id = :id");
                $stmtSec->execute([':ph' => $hash, ':id' => $cid]);

                $stmtCEm = $pdo->prepare("SELECT email FROM clients WHERE id = :id LIMIT 1");
                $stmtCEm->execute([':id' => $cid]);
                $cEmail = trim((string)($stmtCEm->fetchColumn() ?: ''));
                $stmtCEm->closeCursor();
                if ($cEmail !== '') {
                    $stmtSyncSec = $pdo->prepare("UPDATE users SET password_hash = :ph WHERE LOWER(email) = LOWER(:em) AND LOWER(role) = 'cliente'");
                    $stmtSyncSec->execute([':ph' => $hash, ':em' => $cEmail]);
                }

                $alertMsg = 'Contraseña del cliente actualizada.';
                $action = 'edit';
                $editId = $cid;
                $activeClientTab = 'seguridad';
            } else {
                $alertMsg = 'Verifica que las contraseñas coincidan y tengan al menos 8 caracteres.';
                $alertType = 'danger';
                $action = 'edit';
                $editId = $cid;
                $activeClientTab = 'seguridad';
            }
        }

        // 4. Eliminar cliente
        if ($postAction === 'delete_client') {
            $cid = sanitize_int($_POST['id'] ?? 0);
            if ($cid > 0) {
                $stmtDel = $pdo->prepare("DELETE FROM clients WHERE id = :id");
                $stmtDel->execute([':id' => $cid]);
            }
            header('Location: clientes.php');
            exit;
        }
    }
}

$editingClient = null;
if ($action === 'edit' && $editId > 0) {
    $stmtEd = $pdo->prepare("SELECT * FROM clients WHERE id = :id LIMIT 1");
    $stmtEd->execute([':id' => $editId]);
    $editingClient = $stmtEd->fetch();
    $stmtEd->closeCursor();
    if ($editingClient) {
        // Si first_name / last_name estaban vacíos del seed inicial, separarlos de name
        if (empty($editingClient['first_name']) && !empty($editingClient['name'])) {
            $parts = explode(' ', $editingClient['name'], 2);
            $editingClient['first_name'] = $parts[0] ?? '';
            $editingClient['last_name']  = $parts[1] ?? '';
        }
        $billing = get_user_billing_info($editingClient);
        $editingClient['razon_social'] = $billing['razon_social'];
        $editingClient['cuit_cuil']    = $billing['cuit_cuil'];
    } else {
        $action = 'list';
    }
}

if ($q !== '') {
    $stmtCli = $pdo->prepare("SELECT * FROM clients WHERE LOWER(COALESCE(name, '')) LIKE LOWER(:q) OR LOWER(COALESCE(email, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(phone, '')) LIKE LOWER(:q3) ORDER BY id ASC");
    $stmtCli->execute([':q' => "%$q%", ':q2' => "%$q%", ':q3' => "%$q%"]);
} else {
    $stmtCli = $pdo->query("SELECT * FROM clients ORDER BY id ASC");
}
$clients = $stmtCli->fetchAll();

// En los mockups de Crear Cliente y Editar - Cliente, el ítem resaltado en la barra lateral es Configuración o Clientes; mantenemos 'clientes' o si está en create/edit mostramos la vista limpia
$pageTitle = ($action === 'create') ? 'Crear Cliente - D3IEM' : (($action === 'edit') ? 'Editar - Cliente - D3IEM' : 'Clientes - D3IEM');
$activePage = 'clientes';
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <?php if ($action === 'create'): ?>
                <!-- PANTALLA 2: CREAR CLIENTE (Réplica exacta de la imagen subida "Crear Cliente") -->
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <h1 class="page-heading mb-0">Crear Cliente</h1>
                </div>

                <?php if ($alertMsg !== ''): ?>
                    <div class="alert alert-<?php echo e($alertType); ?> py-2 px-3 small rounded-3 mb-3"><?php echo e($alertMsg); ?></div>
                <?php endif; ?>

                <form method="POST" action="clientes.php?action=create" enctype="multipart/form-data">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="post_action" value="create_client">

                    <section class="settings-card pwa-surface mt-3">
                        <?php
                        render_account_profile_fields([
                            'avatar'       => 'assets/img/avatars/cameron.webp',
                            'first_name'   => $_POST['first_name'] ?? '',
                            'last_name'    => $_POST['last_name'] ?? '',
                            'email'        => $_POST['email'] ?? '',
                            'gender'       => $_POST['gender'] ?? '',
                            'birth_date'   => $_POST['birth_date'] ?? '',
                            'razon_social' => $_POST['razon_social'] ?? '',
                            'phone'        => $_POST['phone'] ?? '',
                            'cuit_cuil'    => $_POST['cuit_cuil'] ?? '',
                            'address'      => $_POST['address'] ?? '',
                        ], [
                            'email_name'        => 'email',
                            'avatar_preview_id' => 'createClientAvatarPreview',
                            'avatar_input_id'   => 'createClientAvatarInput',
                            'avatar_onchange'   => "previewImgTarget(this, 'createClientAvatarPreview')",
                            'require_identity'  => true,
                        ]);
                        ?>

                        <!-- Bloque 3: Contraseña -->
                        <h2 class="settings-section-title mb-3 mt-2">Contraseña</h2>

                        <div class="row g-3 mb-4">
                            <div class="col-12 col-md-6">
                                <label class="settings-label">Nueva</label>
                                <div class="settings-pass-wrap">
                                    <input type="password" name="new_password" id="createClientNewPass" class="settings-input pe-5" value="" placeholder="Mínimo 8 caracteres" minlength="8" autocomplete="new-password">
                                    <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('createClientNewPass', this)" aria-label="Mostrar u ocultar">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                    </button>
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <label class="settings-label">Confirmar</label>
                                <div class="settings-pass-wrap">
                                    <input type="password" name="confirm_password" id="createClientConfPass" class="settings-input pe-5" value="" placeholder="Repetir contraseña" minlength="8" autocomplete="new-password">
                                    <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('createClientConfPass', this)" aria-label="Mostrar u ocultar">
                                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    </button>
                                </div>
                            </div>
                        </div>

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
                            <a href="clientes.php" class="btn-settings-cancel text-decoration-none">Cancelar</a>
                        </div>
                    </section>
                </form>

            <?php elseif ($action === 'edit' && $editingClient): ?>
                <!-- PANTALLA 3: EDITAR - CLIENTE (Réplica exacta de la imagen subida "Editar - Cliente") -->
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <h1 class="page-heading mb-0">Editar - Cliente</h1>
                </div>

                <!-- Barra de 2 Pestañas Segmentadas (Cuenta | Seguridad) -->
                <div class="settings-tabs-bar settings-tabs-two pwa-surface mb-4">
                    <button type="button" class="settings-tab-btn <?php echo $activeClientTab === 'cuenta' ? 'active' : ''; ?>" onclick="switchClientEditTab('cuenta', this)">
                        Cuenta
                    </button>
                    <button type="button" class="settings-tab-btn <?php echo $activeClientTab === 'seguridad' ? 'active' : ''; ?>" onclick="switchClientEditTab('seguridad', this)">
                        Seguridad
                    </button>
                </div>

                <?php if ($alertMsg !== ''): ?>
                    <div class="alert alert-<?php echo e($alertType); ?> py-2 px-3 small rounded-3 mb-3"><?php echo e($alertMsg); ?></div>
                <?php endif; ?>

                <!-- Pestaña Cuenta de Editar - Cliente -->
                <div id="clientTabPane-cuenta" class="client-edit-pane <?php echo $activeClientTab === 'cuenta' ? '' : 'd-none'; ?>">
                    <form method="POST" action="clientes.php?action=edit&id=<?php echo (int)$editingClient['id']; ?>" enctype="multipart/form-data">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="post_action" value="update_client_account">
                        <input type="hidden" name="id" value="<?php echo (int)$editingClient['id']; ?>">
                        <input type="hidden" name="existing_avatar" value="<?php echo e($editingClient['avatar'] ?: 'assets/img/avatars/cameron.webp'); ?>">

                        <section class="settings-card pwa-surface">
                            <?php
                            render_account_profile_fields($editingClient, [
                                'email_name'        => 'email',
                                'avatar_preview_id' => 'editClientAvatarPreview',
                                'avatar_input_id'   => 'editClientAvatarInput',
                                'avatar_onchange'   => "previewImgTarget(this, 'editClientAvatarPreview')",
                                'require_identity'  => true,
                            ]);
                            ?>

                            <div class="d-flex align-items-center gap-4">
                                <button type="submit" class="btn-settings-confirm">Confirmar</button>
                                <a href="clientes.php" class="btn-settings-cancel text-decoration-none">Cancelar</a>
                            </div>
                        </section>
                    </form>
                </div>

                <!-- Pestaña Seguridad de Editar - Cliente -->
                <div id="clientTabPane-seguridad" class="client-edit-pane <?php echo $activeClientTab === 'seguridad' ? '' : 'd-none'; ?>">
                    <section class="settings-card pwa-surface">
                        <h2 class="settings-section-title mb-4">Contraseña</h2>

                        <form method="POST" action="clientes.php?action=edit&id=<?php echo (int)$editingClient['id']; ?>&tab=seguridad">
                            <?php echo csrf_field(); ?>
                            <input type="hidden" name="post_action" value="update_client_security">
                            <input type="hidden" name="id" value="<?php echo (int)$editingClient['id']; ?>">

                            <div class="row g-3 mb-4">
                                <div class="col-12 col-md-4">
                                    <label class="settings-label">Actual</label>
                                    <div class="settings-pass-wrap">
                                        <input type="password" name="current_password" id="cliCurrentPass" class="settings-input pe-5" value="" placeholder="••••••••" autocomplete="current-password">
                                        <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('cliCurrentPass', this)">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="settings-label">Nueva</label>
                                    <div class="settings-pass-wrap">
                                        <input type="password" name="new_password" id="cliNewPass" class="settings-input pe-5" value="" placeholder="Mínimo 8 caracteres" minlength="8" required autocomplete="new-password">
                                        <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('cliNewPass', this)">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                                        </button>
                                    </div>
                                </div>

                                <div class="col-12 col-md-4">
                                    <label class="settings-label">Confirmar</label>
                                    <div class="settings-pass-wrap">
                                        <input type="password" name="confirm_password" id="cliConfirmPass" class="settings-input pe-5" value="" placeholder="Repetir contraseña" minlength="8" required autocomplete="new-password">
                                        <button type="button" class="btn-eye-toggle" onclick="togglePassVisibility('cliConfirmPass', this)">
                                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#646465" stroke-width="1.8"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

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
                                <a href="clientes.php" class="btn-settings-cancel">Cancelar</a>
                            </div>
                        </form>
                    </section>
                </div>

            <?php else: ?>
                <!-- PANTALLA 1: LISTADO DE CLIENTES REALES -->
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <h1 class="page-heading mb-0">Clientes</h1>
                    <a href="clientes.php?action=create" class="btn-harmony-red">Cargar Cliente</a>
                </div>

                <section class="harmony-table-card pwa-surface mt-3">
                    <?php if (count($clients) === 0): ?>
                        <div class="text-center py-5 px-3">
                            <p class="text-secondary mb-3">No hay clientes registrados actualmente.</p>
                            <a href="clientes.php?action=create" class="btn-harmony-red px-4 py-2">+ Cargar Primer Cliente</a>
                        </div>
                    <?php else: ?>
                        <div class="harmony-responsive-table-wrap">
                            <table class="table harmony-list-table harmony-rtable align-middle mb-0">
                                <thead>
                                    <tr>
                                        <th class="ps-md-4" style="width: 110px;">Clientes</th>
                                        <th>Nombre</th>
                                        <th>E-mail</th>
                                        <th>Teléfono</th>
                                        <th>Ordenes Realizadas</th>
                                        <th class="text-md-end pe-md-4">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($clients as $c):
                                        $waPhone = preg_replace('/[^0-9]/', '', $c['phone']);
                                    ?>
                                    <tr>
                                        <td data-label="Cliente" class="ps-md-4 py-3">
                                            <img src="<?php echo e($c['avatar']); ?>" alt="<?php echo e($c['name']); ?>" class="client-table-avatar">
                                        </td>
                                        <td data-label="Nombre" class="fw-semibold text-dark"><?php echo e($c['name']); ?></td>
                                        <td data-label="E-mail" class="text-dark"><?php echo e($c['email']); ?></td>
                                        <td data-label="Teléfono" class="text-dark"><?php echo e($c['phone']); ?></td>
                                        <td data-label="Órdenes" class="text-dark ps-md-4"><?php echo (int)$c['orders_count']; ?></td>
                                        <td data-label="Acción" class="text-md-end pe-md-4">
                                            <div class="action-pill-group d-inline-flex">
                                                <a href="https://wa.me/<?php echo e($waPhone); ?>" target="_blank" rel="noopener" class="action-group-btn" title="WhatsApp">
                                                    <img src="icons/Vector.svg" alt="WhatsApp" width="15" height="15">
                                                </a>
                                                <a href="clientes.php?action=edit&id=<?php echo (int)$c['id']; ?>" class="action-group-btn" title="Editar Cliente">
                                                    <img src="icons/pencil-write.svg" alt="Editar" width="15" height="15">
                                                </a>
                                                <form method="POST" action="clientes.php" class="d-inline" onsubmit="return confirm('¿Eliminar este cliente?');">
                                                    <?php echo csrf_field(); ?>
                                                    <input type="hidden" name="post_action" value="delete_client">
                                                    <input type="hidden" name="id" value="<?php echo (int)$c['id']; ?>">
                                                    <button type="submit" class="action-group-btn action-btn-delete" title="Eliminar">
                                                        <img src="icons/bin.svg" alt="Eliminar" width="15" height="15">
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="d-none d-lg-block" style="min-height: 220px;"></div>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
