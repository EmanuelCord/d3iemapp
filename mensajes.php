<?php
/**
 * Mensajes / Chat - D3IEM Soluciones PWA
 * Réplica fiel de:
 * - mockups/Mensajes.png
 * - mockups/Mensajes - mensaje abierto.png (Vista de conversación de chat abierta integrada en el panel derecho)
 * - mockups/Inicio Cliente - Mensajes.png (Vista Mensajes en modo Cliente)
 *
 * Lógica 100% real:
 * - Todos los contadores de carpetas son reales desde la base de datos.
 * - Si no hay mensajes, la bandeja aparece vacía.
 * - Al marcar como favorito (estrella), pasa a Favoritos y cambia de lugar si se desmarca en Favoritos.
 * - Al eliminar un mensaje, pasa a la Papelera (y si ya está en Papelera, se elimina definitivamente).
 * - Si alguien manda un mensaje entrante, se enciende la campanita del Topbar notificando.
 */
require_once __DIR__ . '/includes/auth.php';
$currentUser = require_auth();
$pdo = get_db();
$isAdminMsg = is_admin_user();
$msgIdentity = resolve_current_client_identity($pdo, $currentUser);

$folder = isset($_GET['folder']) ? sanitize_text($_GET['folder']) : 'Principal';
if (!in_array($folder, ['Principal', 'Favoritos', 'Enviados', 'Borrador', 'Importante', 'Papelera'], true)) {
    $folder = 'Principal';
}
$labelFilter = isset($_GET['label']) ? sanitize_text($_GET['label']) : '';
$q = isset($_GET['q']) ? sanitize_text($_GET['q']) : '';
$openMsgId = isset($_GET['msg_id']) ? sanitize_int($_GET['msg_id'], 0) : 0;
$orderCodeParam = isset($_GET['order_code']) ? sanitize_text($_GET['order_code']) : '';

// Función auxiliar para calcular contadores reales filtrados por rol/propietario
function get_real_message_counts(PDO $pdo, bool $isAdmin = false, array $identity = []): array {
    $conditions = [
        'Principal'  => "folder = 'Principal'",
        'Favoritos'  => "is_starred = 1 AND folder != 'Papelera'",
        'Enviados'   => "folder = 'Enviados'",
        'Borrador'   => "folder = 'Borrador'",
        'Importante' => "label = 'Importante' AND folder != 'Papelera'",
        'Papelera'   => "folder = 'Papelera'",
        'unread'     => "is_unread = 1 AND folder = 'Principal'",
    ];
    $ownerFilter = $isAdmin ? null : build_message_owner_filter($identity, 'cnt_');
    $counts = [];
    foreach ($conditions as $k => $whereSql) {
        if ($ownerFilter === null) {
            $counts[$k] = (int)$pdo->query("SELECT COUNT(*) FROM messages WHERE $whereSql")->fetchColumn();
        } else {
            $st = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE $whereSql AND " . $ownerFilter['sql']);
            $st->execute($ownerFilter['params']);
            $counts[$k] = (int)$st->fetchColumn();
            $st->closeCursor();
        }
    }
    return $counts;
}

/**
 * Resuelve el propietario (owner_user_id, owner_client_id, owner_email) a partir del nombre del destinatario
 */
function resolve_message_owner_by_recipient(PDO $pdo, string $recipientName): array {
    $clean = trim($recipientName);
    $owner = ['owner_user_id' => 0, 'owner_client_id' => 0, 'owner_email' => ''];
    if ($clean === '') {
        return $owner;
    }

    try {
        $stmtC = $pdo->prepare("SELECT id, email FROM clients WHERE LOWER(name) = LOWER(:n1) OR LOWER(email) = LOWER(:n2) ORDER BY id ASC LIMIT 1");
        $stmtC->execute([':n1' => $clean, ':n2' => $clean]);
        $cRow = $stmtC->fetch();
        $stmtC->closeCursor();
        if ($cRow) {
            $owner['owner_client_id'] = (int)$cRow['id'];
            $owner['owner_email']     = trim((string)($cRow['email'] ?? ''));
        }

        if ($owner['owner_email'] !== '') {
            $stmtU = $pdo->prepare("SELECT id FROM users WHERE LOWER(email) = LOWER(:em) ORDER BY id ASC LIMIT 1");
            $stmtU->execute([':em' => $owner['owner_email']]);
            $uid = (int)($stmtU->fetchColumn() ?: 0);
            $stmtU->closeCursor();
            if ($uid > 0) {
                $owner['owner_user_id'] = $uid;
            }
        } else {
            $stmtU = $pdo->prepare("SELECT id, email FROM users WHERE LOWER(username) = LOWER(:u1) OR LOWER(email) = LOWER(:u2) ORDER BY id ASC LIMIT 1");
            $stmtU->execute([':u1' => $clean, ':u2' => $clean]);
            $uRow = $stmtU->fetch();
            $stmtU->closeCursor();
            if ($uRow) {
                $owner['owner_user_id'] = (int)$uRow['id'];
                $owner['owner_email']   = trim((string)($uRow['email'] ?? ''));
            }
        }
    } catch (Throwable $e) {}

    return $owner;
}

/**
 * Decodifica el historial de burbujas de un mensaje (soporta JSON estructurado o texto plano)
 */
function parse_chat_bubbles(?string $rawBody, string $fallbackSubject, string $fallbackTime): array {
    $raw = trim((string)($rawBody ?? ''));
    if ($raw !== '' && $raw[0] === '[') {
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && count($decoded) > 0) {
            return $decoded;
        }
    }
    $text = $raw !== '' ? $raw : $fallbackSubject;
    return [
        [
            'role' => 'incoming',
            'text' => $text,
            'time' => strtolower($fallbackTime ?: '6.30 pm')
        ]
    ];
}

// Si viene desde "Enviar Mensaje" en Seguimiento de Pedido (order_code=P-30001), verificar existencia y propiedad antes de abrir/crear hilo
if ($orderCodeParam !== '' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $cleanOrdCode = preg_replace('/^P-/i', '', trim($orderCodeParam));
    $stmtChkOrd = $pdo->prepare("SELECT * FROM orders WHERE UPPER(order_code) = UPPER(:oc1) OR UPPER(order_code) = UPPER(:oc2) ORDER BY id DESC LIMIT 1");
    $stmtChkOrd->execute([':oc1' => $orderCodeParam, ':oc2' => $cleanOrdCode]);
    $linkedOrder = $stmtChkOrd->fetch();
    $stmtChkOrd->closeCursor();

    if (!$linkedOrder || (!$isAdminMsg && !can_user_access_order($pdo, $currentUser, $linkedOrder))) {
        header('Location: mensajes.php');
        exit;
    }

    $subjSearch = 'Consulta sobre Pedido ' . $orderCodeParam;
    if ($isAdminMsg) {
        $stmtFindOrdMsg = $pdo->prepare("SELECT id FROM messages WHERE LOWER(COALESCE(subject, '')) LIKE LOWER(:sub) AND folder != 'Papelera' ORDER BY id DESC LIMIT 1");
        $stmtFindOrdMsg->execute([':sub' => '%' . $orderCodeParam . '%']);
    } else {
        $ordMsgFilter = build_message_owner_filter($msgIdentity, 'ordm_');
        $stmtFindOrdMsg = $pdo->prepare("SELECT id FROM messages WHERE LOWER(COALESCE(subject, '')) LIKE LOWER(:sub) AND folder != 'Papelera' AND " . $ordMsgFilter['sql'] . " ORDER BY id DESC LIMIT 1");
        $stmtFindOrdMsg->execute([':sub' => '%' . $orderCodeParam . '%'] + $ordMsgFilter['params']);
    }
    $foundId = (int)$stmtFindOrdMsg->fetchColumn();
    $stmtFindOrdMsg->closeCursor();

    if ($foundId > 0) {
        $openMsgId = $foundId;
    } else {
        $threadOwnerUid   = (int)($linkedOrder['user_id'] ?? 0) ?: ($isAdminMsg ? 0 : (int)$msgIdentity['user_id']);
        $threadOwnerCid   = (int)($linkedOrder['client_id'] ?? 0) ?: ($isAdminMsg ? 0 : (int)$msgIdentity['client_id']);
        $threadOwnerEmail = trim((string)($linkedOrder['client_email'] ?? '')) ?: ($isAdminMsg ? '' : $msgIdentity['email']);
        $senderName       = trim((string)($linkedOrder['client_name'] ?? '')) ?: $msgIdentity['full_name'];

        $nowTime = strtolower(date('g.i a'));
        $initialBubbles = json_encode([
            [
                'role' => 'incoming',
                'text' => 'Hola equipo de D3IEM, quería consultar el estado y seguimiento de mi pedido ' . $orderCodeParam . '.',
                'time' => $nowTime
            ]
        ], JSON_UNESCAPED_UNICODE);

        $stmtCreateThread = $pdo->prepare("
            INSERT INTO messages (owner_user_id, owner_client_id, owner_email, sender, email, label, subject, body, folder, is_starred, is_checked, is_unread, time_label)
            VALUES (:ouid, :ocid, :oem, :s, :em, 'Cliente', :sub, :b, 'Principal', 0, 0, 1, :t)
        ");
        $stmtCreateThread->execute([
            ':ouid' => $threadOwnerUid,
            ':ocid' => $threadOwnerCid,
            ':oem'  => $threadOwnerEmail,
            ':s'    => $senderName,
            ':em'   => $threadOwnerEmail,
            ':sub'  => $subjSearch,
            ':b'    => $initialBubbles,
            ':t'    => date('g:i A')
        ]);
        $openMsgId = d3iem_last_insert_id($pdo, 'messages');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    $isAjaxMsg = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);
    if (verify_csrf($csrf)) {
        $postAction = sanitize_text($_POST['post_action'] ?? '');

        // 1. Redactar mensaje (Admin puede elegir cliente; Cliente solo escribe al soporte bajo su propia identidad)
        if ($postAction === 'compose_msg') {
            if ($isAdminMsg) {
                $sender   = sanitize_text($_POST['sender'] ?? '');
                $label    = sanitize_text($_POST['label'] ?? 'Cliente');
                $ownerMeta = resolve_message_owner_by_recipient($pdo, $sender);
                $ownerUid   = $ownerMeta['owner_user_id'];
                $ownerCid   = $ownerMeta['owner_client_id'];
                $ownerEmail = $ownerMeta['owner_email'];
                $initUnread = 0;
            } else {
                $sender     = $msgIdentity['full_name'];
                $label      = 'Cliente';
                $ownerUid   = (int)$msgIdentity['user_id'];
                $ownerCid   = (int)$msgIdentity['client_id'];
                $ownerEmail = $msgIdentity['email'];
                $initUnread = 1;
            }
            $subject  = sanitize_text($_POST['subject'] ?? '');
            $bodyText = sanitize_text($_POST['body'] ?? '');

            if ($sender !== '' && $subject !== '') {
                $nowTime = strtolower(date('g.i a'));
                $bubblesJson = json_encode([
                    [
                        'role' => $isAdminMsg ? 'outgoing' : 'incoming',
                        'text' => $bodyText !== '' ? $bodyText : $subject,
                        'time' => $nowTime
                    ]
                ], JSON_UNESCAPED_UNICODE);

                $stmtIns = $pdo->prepare("
                    INSERT INTO messages (owner_user_id, owner_client_id, owner_email, sender, email, label, subject, body, folder, is_starred, is_checked, is_unread, time_label)
                    VALUES (:ouid, :ocid, :oem, :s, :em, :l, :sub, :b, 'Principal', 0, 0, :unr, :t)
                ");
                $stmtIns->execute([
                    ':ouid' => $ownerUid,
                    ':ocid' => $ownerCid,
                    ':oem'  => $ownerEmail,
                    ':s'    => $sender,
                    ':em'   => $ownerEmail,
                    ':l'    => $label ?: 'Cliente',
                    ':sub'  => $subject,
                    ':b'    => $bubblesJson,
                    ':unr'  => $initUnread,
                    ':t'    => date('g:i A')
                ]);
            }
            header('Location: mensajes.php?folder=Principal');
            exit;
        }

        // 2. Responder en el Chat de Mensaje Abierto (con verificación de propiedad)
        if ($postAction === 'reply_chat') {
            $mid   = sanitize_int($_POST['msg_id'] ?? 0);
            $reply = sanitize_text($_POST['reply_text'] ?? '');
            $bubbleRole = sanitize_text($_POST['bubble_role'] ?? 'outgoing');
            if (!in_array($bubbleRole, ['incoming', 'outgoing'], true)) {
                $bubbleRole = 'outgoing';
            }

            if ($mid > 0 && $reply !== '') {
                $stmtCur = $pdo->prepare("SELECT * FROM messages WHERE id = :id LIMIT 1");
                $stmtCur->execute([':id' => $mid]);
                $curMsg = $stmtCur->fetch();
                $stmtCur->closeCursor();

                if ($curMsg && !can_user_access_message($pdo, $currentUser, $curMsg)) {
                    if ($isAjaxMsg) {
                        http_response_code(403);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['ok' => false, 'message' => 'Acceso denegado.']);
                        exit;
                    }
                    header('Location: mensajes.php?folder=' . urlencode($folder));
                    exit;
                }

                if ($curMsg) {
                    $bubbles = parse_chat_bubbles($curMsg['body'], $curMsg['subject'], $curMsg['time_label']);
                    $nowTime = strtolower(date('g.i a'));
                    $bubbles[] = [
                        'role' => $bubbleRole,
                        'text' => $reply,
                        'time' => $nowTime
                    ];
                    $newBodyJson = json_encode($bubbles, JSON_UNESCAPED_UNICODE);

                    // Si el mensaje añadido es entrante, encender campanita (is_unread = 1); si es respuesta saliente, marcar leído
                    $newUnread = ($bubbleRole === 'incoming') ? 1 : 0;
                    $stmtUp = $pdo->prepare("UPDATE messages SET body = :b, is_unread = :unr, time_label = :t WHERE id = :id");
                    $stmtUp->execute([
                        ':b'   => $newBodyJson,
                        ':unr' => $newUnread,
                        ':t'   => date('g:i A'),
                        ':id'  => $mid
                    ]);

                    // También registrar en Enviados si es respuesta saliente y el hilo original está en otra carpeta
                    if ($bubbleRole === 'outgoing' && $curMsg['folder'] !== 'Enviados') {
                        $sentSubj = 'Re: ' . $curMsg['subject'];
                        $stmtSentChk = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE folder = 'Enviados' AND subject = :sub");
                        $stmtSentChk->execute([':sub' => $sentSubj]);
                        $sentCount = (int)$stmtSentChk->fetchColumn();
                        $stmtSentChk->closeCursor();
                        if ($sentCount === 0) {
                            $stmtSent = $pdo->prepare("
                                INSERT INTO messages (owner_user_id, owner_client_id, owner_email, sender, email, label, subject, body, folder, is_starred, is_checked, is_unread, time_label)
                                VALUES (:ouid, :ocid, :oem, :s, :em, :l, :sub, :b, 'Enviados', 0, 0, 0, :t)
                            ");
                            $stmtSent->execute([
                                ':ouid' => (int)($curMsg['owner_user_id'] ?? 0),
                                ':ocid' => (int)($curMsg['owner_client_id'] ?? 0),
                                ':oem'  => (string)($curMsg['owner_email'] ?? ''),
                                ':s'    => $curMsg['sender'],
                                ':em'   => (string)($curMsg['email'] ?? ''),
                                ':l'    => $curMsg['label'],
                                ':sub'  => $sentSubj,
                                ':b'    => $newBodyJson,
                                ':t'    => date('g:i A')
                            ]);
                        }
                    }

                    if ($isAjaxMsg) {
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode([
                            'ok'      => true,
                            'bubbles' => $bubbles,
                            'counts'  => get_real_message_counts($pdo, $isAdminMsg, $msgIdentity)
                        ]);
                        exit;
                    }
                }
            }
            header('Location: mensajes.php?folder=' . urlencode($folder) . '&msg_id=' . $mid);
            exit;
        }

        // 3. Alternar Favorito (Estrella) -> Cambia de lugar hacia/desde Favoritos
        if ($postAction === 'toggle_star') {
            $mid = sanitize_int($_POST['msg_id'] ?? 0);
            $newStarred = 0;
            if ($mid > 0) {
                $stmtChk = $pdo->prepare("SELECT * FROM messages WHERE id = :id LIMIT 1");
                $stmtChk->execute([':id' => $mid]);
                $targetMsg = $stmtChk->fetch();
                $stmtChk->closeCursor();

                if ($targetMsg && !can_user_access_message($pdo, $currentUser, $targetMsg)) {
                    if ($isAjaxMsg) {
                        http_response_code(403);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['ok' => false, 'message' => 'Acceso denegado.']);
                        exit;
                    }
                    header('Location: mensajes.php?folder=' . urlencode($folder));
                    exit;
                }

                if ($targetMsg) {
                    $stmtSt = $pdo->prepare("UPDATE messages SET is_starred = CASE WHEN is_starred = 1 THEN 0 ELSE 1 END WHERE id = :id");
                    $stmtSt->execute([':id' => $mid]);
                    $stmtCheck = $pdo->prepare("SELECT is_starred FROM messages WHERE id = :id");
                    $stmtCheck->execute([':id' => $mid]);
                    $newStarred = (int)$stmtCheck->fetchColumn();
                    $stmtCheck->closeCursor();
                }
            }
            if ($isAjaxMsg) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok'         => true,
                    'is_starred' => $newStarred,
                    'counts'     => get_real_message_counts($pdo, $isAdminMsg, $msgIdentity)
                ]);
                exit;
            }
            header('Location: mensajes.php?folder=' . urlencode($folder));
            exit;
        }

        // 4. Marcar mensaje(s) como leído(s) -> Estricto por propietario en modo Cliente
        if ($postAction === 'mark_read') {
            $mid = sanitize_int($_POST['msg_id'] ?? 0);
            if ($mid > 0) {
                $stmtChk = $pdo->prepare("SELECT * FROM messages WHERE id = :id LIMIT 1");
                $stmtChk->execute([':id' => $mid]);
                $targetMsg = $stmtChk->fetch();
                $stmtChk->closeCursor();

                if ($targetMsg && !can_user_access_message($pdo, $currentUser, $targetMsg)) {
                    if ($isAjaxMsg) {
                        http_response_code(403);
                        header('Content-Type: application/json; charset=utf-8');
                        echo json_encode(['ok' => false, 'message' => 'Acceso denegado.']);
                        exit;
                    }
                    header('Location: mensajes.php?folder=' . urlencode($folder));
                    exit;
                }
                if ($targetMsg) {
                    $stmtRd = $pdo->prepare("UPDATE messages SET is_unread = 0 WHERE id = :id");
                    $stmtRd->execute([':id' => $mid]);
                }
            } else {
                if ($isAdminMsg) {
                    $pdo->exec("UPDATE messages SET is_unread = 0");
                } else {
                    $rdFilter = build_message_owner_filter($msgIdentity, 'rd_');
                    $stmtRdAll = $pdo->prepare("UPDATE messages SET is_unread = 0 WHERE " . $rdFilter['sql']);
                    $stmtRdAll->execute($rdFilter['params']);
                }
            }
            if ($isAjaxMsg) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'ok'     => true,
                    'counts' => get_real_message_counts($pdo, $isAdminMsg, $msgIdentity)
                ]);
                exit;
            }
            header('Location: mensajes.php?folder=' . urlencode($folder));
            exit;
        }

        // 5. Marcar seleccionados como Importante
        if ($postAction === 'mark_important') {
            $ids = $_POST['selected_ids'] ?? [];
            if (is_array($ids) && count($ids) > 0) {
                if ($isAdminMsg) {
                    $stmtImp = $pdo->prepare("UPDATE messages SET label = 'Importante' WHERE id = :id");
                    $impParamsBase = [];
                } else {
                    $impFilter = build_message_owner_filter($msgIdentity, 'imp_');
                    $stmtImp = $pdo->prepare("UPDATE messages SET label = 'Importante' WHERE id = :id AND " . $impFilter['sql']);
                    $impParamsBase = $impFilter['params'];
                }
                foreach ($ids as $rawId) {
                    $cleanId = sanitize_int($rawId);
                    if ($cleanId > 0) {
                        $stmtImp->execute($impParamsBase + [':id' => $cleanId]);
                    }
                }
            }
            if ($isAjaxMsg) {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => true, 'counts' => get_real_message_counts($pdo, $isAdminMsg, $msgIdentity)]);
                exit;
            }
            header('Location: mensajes.php?folder=' . urlencode($folder));
            exit;
        }

        // 6. Eliminar seleccionados -> Si no están en Papelera, pasan a Papelera; si ya están en Papelera, se eliminan definitivamente
        if ($postAction === 'delete_selected') {
            $ids = $_POST['selected_ids'] ?? [];
            $currentFolder = sanitize_text($_POST['current_folder'] ?? $folder);
            if (is_array($ids) && count($ids) > 0) {
                if ($currentFolder === 'Papelera') {
                    if ($isAdminMsg) {
                        $stmtDel = $pdo->prepare("DELETE FROM messages WHERE id = :id");
                        $delParamsBase = [];
                    } else {
                        $delFilter = build_message_owner_filter($msgIdentity, 'del_');
                        $stmtDel = $pdo->prepare("DELETE FROM messages WHERE id = :id AND " . $delFilter['sql']);
                        $delParamsBase = $delFilter['params'];
                    }
                    foreach ($ids as $rawId) {
                        $cleanId = sanitize_int($rawId);
                        if ($cleanId > 0) {
                            $stmtDel->execute($delParamsBase + [':id' => $cleanId]);
                        }
                    }
                } else {
                    if ($isAdminMsg) {
                        $stmtTrash = $pdo->prepare("UPDATE messages SET folder = 'Papelera', is_checked = 0, is_unread = 0 WHERE id = :id");
                        $trParamsBase = [];
                    } else {
                        $trFilter = build_message_owner_filter($msgIdentity, 'tr_');
                        $stmtTrash = $pdo->prepare("UPDATE messages SET folder = 'Papelera', is_checked = 0, is_unread = 0 WHERE id = :id AND " . $trFilter['sql']);
                        $trParamsBase = $trFilter['params'];
                    }
                    foreach ($ids as $rawId) {
                        $cleanId = sanitize_int($rawId);
                        if ($cleanId > 0) {
                            $stmtTrash->execute($trParamsBase + [':id' => $cleanId]);
                        }
                    }
                }
            }
            header('Location: mensajes.php?folder=' . urlencode($currentFolder));
            exit;
        }
    }
}

$counts = get_real_message_counts($pdo, $isAdminMsg, $msgIdentity);

// Solo Administradores ven la lista de clientes registrados en "Redactar"
$registeredClients = [];
if ($isAdminMsg) {
    $registeredClientsStmt = $pdo->query("SELECT id, name, email FROM clients ORDER BY name ASC");
    $registeredClients = $registeredClientsStmt ? $registeredClientsStmt->fetchAll() : [];
}

// Consultar mensajes según la carpeta o filtro actual (aislados por propietario si no es Admin)
$sql = "SELECT * FROM messages WHERE 1=1";
$params = [];

if (!$isAdminMsg) {
    $listOwnerFilter = build_message_owner_filter($msgIdentity, 'lst_');
    $sql .= " AND " . $listOwnerFilter['sql'];
    $params += $listOwnerFilter['params'];
}

if ($labelFilter !== '') {
    $sql .= " AND LOWER(label) = LOWER(:lbl) AND folder != 'Papelera'";
    $params[':lbl'] = $labelFilter;
} else {
    if ($folder === 'Favoritos') {
        $sql .= " AND is_starred = 1 AND folder != 'Papelera'";
    } elseif ($folder === 'Importante') {
        $sql .= " AND label = 'Importante' AND folder != 'Papelera'";
    } else {
        $sql .= " AND folder = :fld";
        $params[':fld'] = $folder;
    }
}

if ($q !== '') {
    $sql .= " AND (LOWER(COALESCE(sender, '')) LIKE LOWER(:q) OR LOWER(COALESCE(subject, '')) LIKE LOWER(:q2) OR LOWER(COALESCE(body, '')) LIKE LOWER(:q3))";
    $params[':q']  = "%$q%";
    $params[':q2'] = "%$q%";
    $params[':q3'] = "%$q%";
}

$sql .= " ORDER BY id DESC";
$stmtMsgs = $pdo->prepare($sql);
$stmtMsgs->execute($params);
$messages = $stmtMsgs->fetchAll();
$stmtMsgs->closeCursor();

// Si se solicitó abrir un mensaje específico por URL (?msg_id=X), validar propiedad antes de mostrar o marcar leído
$initialOpenMessage = null;
if ($openMsgId > 0) {
    $stmtOpen = $pdo->prepare("SELECT * FROM messages WHERE id = :id LIMIT 1");
    $stmtOpen->execute([':id' => $openMsgId]);
    $foundMsg = $stmtOpen->fetch();
    $stmtOpen->closeCursor();
    if ($foundMsg && can_user_access_message($pdo, $currentUser, $foundMsg)) {
        $pdo->prepare("UPDATE messages SET is_unread = 0 WHERE id = :id")->execute([':id' => $openMsgId]);
        $counts = get_real_message_counts($pdo, $isAdminMsg, $msgIdentity);
        $initialOpenMessage = [
            'id'         => (int)$foundMsg['id'],
            'sender'     => $foundMsg['sender'],
            'label'      => $foundMsg['label'] ?: 'Cliente',
            'subject'    => $foundMsg['subject'],
            'time'       => $foundMsg['time_label'],
            'folder'     => $foundMsg['folder'],
            'is_starred' => (int)$foundMsg['is_starred'],
            'bubbles'    => parse_chat_bubbles($foundMsg['body'], $foundMsg['subject'], $foundMsg['time_label']),
        ];
    }
}

$pageTitle = 'Mensajes - D3IEM';
$activePage = 'mensajes';
$isClientMode = function_exists('is_client_mode') ? is_client_mode() : false;
require_once __DIR__ . '/includes/header.php';
?>

<div class="harmony-layout">
    <?php require_once __DIR__ . '/includes/sidebar.php'; ?>

    <div class="harmony-main">
        <?php require_once __DIR__ . '/includes/topbar.php'; ?>

        <main class="harmony-content container-fluid">
            <h1 class="page-heading mb-4">Mensajes</h1>

            <div class="row g-4 align-items-stretch">
                <!-- Columna Izquierda: Panel de Carpetas con Contadores Reales y Etiquetas -->
                <div class="col-12 col-lg-4 col-xl-3">
                    <aside class="messages-sidebar-card pwa-surface h-100">
                        <button type="button" class="btn-compose-red w-100 mb-4" data-bs-toggle="modal" data-bs-target="#composeModal">
                            + Redactar
                        </button>

                        <h2 class="msg-section-title mb-2">Mis Mensajes</h2>

                        <nav class="msg-folders-nav mb-4" id="msgFoldersNav" data-current-folder="<?php echo e($folder); ?>">
                            <a href="mensajes.php?folder=Principal" class="msg-folder-item <?php echo ($folder === 'Principal' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/email-action-unread.svg" alt="" width="16" height="16">
                                    <span>Principal</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Principal"><?php echo (int)$counts['Principal']; ?></span>
                            </a>

                            <a href="mensajes.php?folder=Favoritos" class="msg-folder-item <?php echo ($folder === 'Favoritos' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/rating-star.svg" alt="" width="16" height="16">
                                    <span>Favoritos</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Favoritos"><?php echo (int)$counts['Favoritos']; ?></span>
                            </a>

                            <a href="mensajes.php?folder=Enviados" class="msg-folder-item <?php echo ($folder === 'Enviados' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/send-email-1.svg" alt="" width="16" height="16">
                                    <span>Enviados</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Enviados"><?php echo (int)$counts['Enviados']; ?></span>
                            </a>

                            <a href="mensajes.php?folder=Borrador" class="msg-folder-item <?php echo ($folder === 'Borrador' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/pencil.svg" alt="" width="16" height="16">
                                    <span>Borrador</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Borrador"><?php echo (int)$counts['Borrador']; ?></span>
                            </a>

                            <a href="mensajes.php?folder=Importante" class="msg-folder-item <?php echo ($folder === 'Importante' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/messages-bubble-settings.svg" alt="" width="16" height="16">
                                    <span>Importante</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Importante"><?php echo (int)$counts['Importante']; ?></span>
                            </a>

                            <a href="mensajes.php?folder=Papelera" class="msg-folder-item <?php echo ($folder === 'Papelera' && $labelFilter === '') ? 'active' : ''; ?>">
                                <div class="d-flex align-items-center gap-3">
                                    <img src="icons/bin(1).svg" alt="" width="16" height="16">
                                    <span>Papelera</span>
                                </div>
                                <span class="msg-folder-count" id="countFolder-Papelera"><?php echo (int)$counts['Papelera']; ?></span>
                            </a>
                        </nav>

                        <h2 class="msg-section-title mb-3">Etiqueta</h2>

                        <div class="msg-labels-list mb-3">
                            <a href="mensajes.php?label=Nuevo+Cliente" class="msg-label-filter-item <?php echo $labelFilter === 'Nuevo Cliente' ? 'fw-bold text-danger' : ''; ?>">
                                <span class="label-square sq-teal"></span>
                                <span>Nuevo Cliente</span>
                            </a>
                            <a href="mensajes.php?label=Cliente" class="msg-label-filter-item <?php echo $labelFilter === 'Cliente' ? 'fw-bold text-danger' : ''; ?>">
                                <span class="label-square sq-blue"></span>
                                <span>Cliente</span>
                            </a>
                            <a href="mensajes.php?label=Interno" class="msg-label-filter-item <?php echo $labelFilter === 'Interno' ? 'fw-bold text-danger' : ''; ?>">
                                <span class="label-square sq-orange"></span>
                                <span>Interno</span>
                            </a>
                            <a href="mensajes.php?label=Importante" class="msg-label-filter-item <?php echo $labelFilter === 'Importante' ? 'fw-bold text-danger' : ''; ?>">
                                <span class="label-square sq-purple"></span>
                                <span>Importantes</span>
                            </a>
                        </div>

                        <button type="button" class="btn-create-label" data-bs-toggle="modal" data-bs-target="#composeModal">
                            <span class="me-2">+</span> Crear Etiqueta
                        </button>
                    </aside>
                </div>

                <!-- Columna Derecha: Bandeja de Mensajes y Vista Integrada de Mensaje Abierto -->
                <div class="col-12 col-lg-8 col-xl-9">
                    <section class="messages-inbox-card pwa-surface h-100 d-flex flex-column">
                        <!-- VISTA 1: LISTA DE BANDEJA DE ENTRADA -->
                        <div id="inboxListView" class="<?php echo $initialOpenMessage ? 'd-none' : ''; ?> d-flex flex-column flex-grow-1">
                            <form id="inboxBulkForm" method="POST" action="mensajes.php?folder=<?php echo urlencode($folder); ?>" class="d-flex flex-column flex-grow-1">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="post_action" id="inboxBulkAction" value="delete_selected">
                                <input type="hidden" name="current_folder" value="<?php echo e($folder); ?>">

                                <!-- Barra de búsqueda interna y acciones superiores -->
                                <div class="inbox-toolbar">
                                    <div class="inbox-search-pill">
                                        <img src="icons/Navigation/Navigation/search.svg" alt="Buscar" width="15" height="15">
                                        <input type="search" id="inboxSearchInput" placeholder="Buscar" value="<?php echo e($q); ?>" onkeyup="filterInboxRows(this.value)">
                                    </div>

                                    <div class="inbox-action-group">
                                        <button type="button" class="inbox-tool-btn" title="Marcar leídos" onclick="markAllMessagesRead()">
                                            <img src="icons/Shape-1.svg" alt="Leídos" width="15" height="15">
                                        </button>
                                        <button type="button" class="inbox-tool-btn" title="Marcar seleccionados como Importante" onclick="submitBulkMessages('mark_important')">
                                            <img src="icons/Shape-2.svg" alt="Importante" width="15" height="15">
                                        </button>
                                        <button type="submit" class="inbox-tool-btn" title="<?php echo $folder === 'Papelera' ? 'Eliminar definitivamente' : 'Mover seleccionados a Papelera'; ?>">
                                            <img src="icons/Shape.svg" alt="Eliminar" width="13" height="15">
                                        </button>
                                    </div>
                                </div>

                                <!-- Lista de filas de mensajes reales -->
                                <div class="inbox-rows-list flex-grow-1" id="inboxRowsContainer">
                                    <?php if (count($messages) === 0): ?>
                                        <div class="text-center py-5 px-3" id="emptyInboxPlaceholder">
                                            <p class="text-secondary mb-2">La bandeja <strong><?php echo e($labelFilter !== '' ? $labelFilter : $folder); ?></strong> está vacía.</p>
                                            <button type="button" class="btn btn-sm btn-outline-danger rounded-3 px-3 mt-1" data-bs-toggle="modal" data-bs-target="#composeModal">
                                                + Redactar
                                            </button>
                                        </div>
                                    <?php else: ?>
                                        <?php foreach ($messages as $idx => $m):
                                            $isChecked = ((int)$m['is_checked'] === 1);
                                            $isStarred = ((int)$m['is_starred'] === 1);
                                            $isUnread  = ((int)($m['is_unread'] ?? 0) === 1);
                                            $lbl = $m['label'];
                                            $badgeClass = 'msg-badge-blue';
                                            if ($lbl === 'Nuevo Cliente') {
                                                $badgeClass = 'msg-badge-teal';
                                            } elseif ($lbl === 'Cliente') {
                                                $badgeClass = 'msg-badge-blue';
                                            } elseif ($lbl === 'Interno') {
                                                $badgeClass = 'msg-badge-orange';
                                            } elseif ($lbl === 'Importante') {
                                                $badgeClass = 'msg-badge-purple';
                                            }

                                            $bubblesArr = parse_chat_bubbles($m['body'], $m['subject'], $m['time_label']);
                                            $mJson = htmlspecialchars(json_encode([
                                                'id'         => (int)$m['id'],
                                                'sender'     => $m['sender'],
                                                'label'      => $lbl ?: 'Cliente',
                                                'subject'    => $m['subject'],
                                                'time'       => $m['time_label'],
                                                'folder'     => $m['folder'],
                                                'is_starred' => $isStarred ? 1 : 0,
                                                'bubbles'    => $bubblesArr
                                            ]), ENT_QUOTES, 'UTF-8');
                                        ?>
                                        <div
                                            class="inbox-row <?php echo $isChecked ? 'row-highlighted' : ''; ?> <?php echo $isUnread ? 'row-unread' : ''; ?>"
                                            id="msgRow-<?php echo (int)$m['id']; ?>"
                                            data-search="<?php echo e(strtolower($m['sender'] . ' ' . $m['subject'] . ' ' . $lbl)); ?>"
                                        >
                                            <div class="inbox-row-left">
                                                <input
                                                    type="checkbox"
                                                    name="selected_ids[]"
                                                    value="<?php echo (int)$m['id']; ?>"
                                                    class="inbox-checkbox"
                                                    <?php echo $isChecked ? 'checked' : ''; ?>
                                                    onclick="event.stopPropagation();"
                                                    onchange="this.closest('.inbox-row').classList.toggle('row-highlighted', this.checked)"
                                                >
                                                <button
                                                    type="button"
                                                    class="inbox-star-btn <?php echo $isStarred ? 'starred' : ''; ?>"
                                                    onclick="event.stopPropagation(); toggleMessageStar(<?php echo (int)$m['id']; ?>, this, '<?php echo e($folder); ?>')"
                                                    aria-label="Destacar"
                                                >
                                                    <?php if ($isStarred): ?>
                                                        <svg width="17" height="16" viewBox="0 0 17 16" fill="#FFD56D" stroke="#FFD56D" stroke-width="1.2"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>
                                                    <?php else: ?>
                                                        <svg width="17" height="16" viewBox="0 0 17 16" fill="none" stroke="#B5B5B5" stroke-width="1.3"><path d="M8.5 1L10.7 5.5L15.6 6.2L12 9.7L12.9 14.6L8.5 12.3L4.1 14.6L5 9.7L1.4 6.2L6.3 5.5L8.5 1Z"/></svg>
                                                    <?php endif; ?>
                                                </button>
                                                <span class="inbox-sender" onclick='openChatConversation(<?php echo $mJson; ?>)' role="button">
                                                    <?php echo e($m['sender']); ?>
                                                    <?php if ($isUnread): ?>
                                                        <span class="unread-dot-indicator ms-1" title="Sin leer"></span>
                                                    <?php endif; ?>
                                                </span>
                                            </div>

                                            <div class="inbox-row-center" onclick='openChatConversation(<?php echo $mJson; ?>)' role="button">
                                                <?php if ($lbl !== ''): ?>
                                                    <span class="msg-label-badge <?php echo $badgeClass; ?>"><?php echo e($lbl); ?></span>
                                                <?php endif; ?>
                                                <span class="inbox-subject"><?php echo e($m['subject']); ?></span>
                                            </div>

                                            <div class="inbox-row-right d-flex align-items-center gap-2">
                                                <span class="inbox-time"><?php echo e($m['time_label']); ?></span>
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-link text-secondary p-0 ms-1"
                                                    title="<?php echo $folder === 'Papelera' ? 'Eliminar definitivamente' : 'Mover a Papelera'; ?>"
                                                    onclick="event.stopPropagation(); deleteSingleMessage(<?php echo (int)$m['id']; ?>)"
                                                >
                                                    <img src="icons/bin(1).svg" alt="Borrar" width="14" height="14">
                                                </button>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </form>
                        </div>

                        <!-- VISTA 2: MENSAJE ABIERTO / CONVERSACIÓN DE CHAT (mockups/Mensajes - mensaje abierto.png) -->
                        <div id="openMessageView" class="<?php echo $initialOpenMessage ? '' : 'd-none'; ?> d-flex flex-column flex-grow-1 h-100">
                            <!-- Cabecera de Mensaje Abierto -->
                            <div class="open-chat-header">
                                <div class="d-flex align-items-center gap-3 flex-wrap">
                                    <button type="button" class="btn-chat-back" onclick="closeOpenChatView()" aria-label="Volver a la bandeja">
                                        <svg width="8" height="12" viewBox="0 0 8 12" fill="none"><path d="M6.5 1L1.5 6L6.5 11" stroke="#646465" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                    </button>
                                    <span class="open-chat-sender" id="openChatSender">
                                        <?php echo e($initialOpenMessage['sender'] ?? 'Emanuel Cordova'); ?>
                                    </span>
                                    <span class="msg-label-badge msg-badge-blue" id="openChatBadge">
                                        <?php echo e($initialOpenMessage['label'] ?? 'Cliente'); ?>
                                    </span>
                                </div>

                                <div class="inbox-action-group">
                                    <button type="button" class="inbox-tool-btn" title="Marcar como leído" onclick="markAllMessagesRead()">
                                        <img src="icons/Shape-1.svg" alt="Leído" width="15" height="15">
                                    </button>
                                    <button type="button" class="inbox-tool-btn" id="openChatStarBtn" title="Destacar en Favoritos" onclick="toggleOpenChatStar()">
                                        <img src="icons/Shape-2.svg" alt="Favorito" width="15" height="15">
                                    </button>
                                    <button type="button" class="inbox-tool-btn" title="Mover a Papelera" onclick="deleteOpenChatMessage()">
                                        <img src="icons/Shape.svg" alt="Eliminar" width="13" height="15">
                                    </button>
                                </div>
                            </div>

                            <!-- Cuerpo de Burbujas del Chat (mockups/Mensajes - admin mensaje abierto.png & Inicio Cliente - Mensajes abierto.png) -->
                            <div
                                class="open-chat-body flex-grow-1 <?php echo $isClientMode ? 'chat-mode-client' : 'chat-mode-admin'; ?>"
                                id="openChatBubbles"
                                data-client-mode="<?php echo $isClientMode ? '1' : '0'; ?>"
                            >
                                <?php if ($initialOpenMessage && !empty($initialOpenMessage['bubbles'])): ?>
                                    <?php foreach ($initialOpenMessage['bubbles'] as $b):
                                        $isOut = (($b['role'] ?? '') === 'outgoing');
                                    ?>
                                        <?php if (!$isOut): ?>
                                            <div class="chat-bubble-row incoming">
                                                <?php if ($isClientMode): ?>
                                                    <div class="chat-avatar-circle">
                                                        <span class="brand-d3iem-mini">D3</span>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="chat-avatar-circle admin-client-avatar"></div>
                                                <?php endif; ?>
                                                <div class="chat-bubble incoming-bubble">
                                                    <div class="chat-bubble-text"><?php echo nl2br(e($b['text'] ?? '')); ?></div>
                                                    <div class="chat-bubble-meta">
                                                        <span><?php echo e($b['time'] ?? '6.30 pm'); ?></span>
                                                        <span class="chat-dots-icon">⋮</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="chat-bubble-row outgoing">
                                                <div class="chat-bubble outgoing-bubble">
                                                    <div class="chat-bubble-text"><?php echo nl2br(e($b['text'] ?? '')); ?></div>
                                                    <div class="chat-bubble-meta">
                                                        <span><?php echo e($b['time'] ?? '6.34 pm'); ?></span>
                                                        <span class="chat-dots-icon">⋮</span>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>

                            <!-- Barra Inferior: Escribir Mensaje + Botón Rojo Enviar -->
                            <form id="openChatReplyForm" class="open-chat-footer" onsubmit="return sendChatReply(event)">
                                <input type="hidden" id="chatActiveMsgId" value="<?php echo (int)($initialOpenMessage['id'] ?? 0); ?>">
                                <input
                                    type="text"
                                    id="chatReplyInput"
                                    class="open-chat-input"
                                    placeholder="Escribir Mensaje"
                                    autocomplete="off"
                                    required
                                >
                                <button type="submit" class="btn-open-chat-send">
                                    <span>Enviar</span>
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="22" y1="2" x2="11" y2="13"/>
                                        <polygon points="22 2 15 22 11 13 2 9 22 2"/>
                                    </svg>
                                </button>
                            </form>
                        </div>
                    </section>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Modal Redactar Mensaje a Cliente Registrado -->
<div class="modal fade" id="composeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 p-3 pwa-surface">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Redactar</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <form method="POST" action="mensajes.php">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="post_action" value="compose_msg">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Destinatario</label>
                        <?php if (!$isAdminMsg): ?>
                            <input type="text" class="form-control rounded-3" value="Soporte D3IEM" readonly>
                            <input type="hidden" name="sender" value="<?php echo e($msgIdentity['full_name']); ?>">
                        <?php elseif (count($registeredClients) > 0): ?>
                            <select name="sender" class="form-select rounded-3" required>
                                <option value="" disabled selected>Selecciona un cliente registrado...</option>
                                <?php foreach ($registeredClients as $rc): ?>
                                    <option value="<?php echo e($rc['name']); ?>">
                                        <?php echo e($rc['name']); ?><?php echo !empty($rc['email']) ? ' — ' . e($rc['email']) : ''; ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="text" name="sender" class="form-control rounded-3" placeholder="Ingresa nombre de cliente registrado" required>
                            <div class="form-text small mt-1">
                                <a href="clientes.php?action=create" class="text-danger fw-bold">+ Registrar un nuevo cliente en Clientes</a>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($isAdminMsg): ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Etiqueta</label>
                        <select name="label" class="form-select rounded-3">
                            <option value="Cliente" selected>Cliente</option>
                            <option value="Nuevo Cliente">Nuevo Cliente</option>
                            <option value="Interno">Interno</option>
                            <option value="Importante">Importante</option>
                            <option value="">Sin etiqueta</option>
                        </select>
                    </div>
                    <?php else: ?>
                        <input type="hidden" name="label" value="Cliente">
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Asunto</label>
                        <input type="text" name="subject" class="form-control rounded-3" placeholder="Escribe el asunto del mensaje" required>
                    </div>
                    <div class="mb-1">
                        <label class="form-label small fw-semibold">Mensaje</label>
                        <textarea name="body" rows="4" class="form-control rounded-3" placeholder="Escribe el contenido del chat..." required></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-light rounded-3" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-harmony-red px-4">Confirmar</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
