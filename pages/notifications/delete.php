<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    dbExec("DELETE FROM notifications WHERE id=? AND user_id=?", [$id, $currentUser['id']]);
}
header('Location: ' . APP_URL . '/pages/notifications/index.php');
exit();
