<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin');
$id = (int)($_POST['id'] ?? 0);
if ($id && $id !== $currentUser['id']) {
    $u = dbOne("SELECT name FROM users WHERE id=?", [$id]);
    if ($u) {
        dbExec("DELETE FROM users WHERE id=?", [$id]);
        logActivity('DELETE','users',"Deleted user: {$u['name']} (ID $id)");
        flash('success',"User \"{$u['name']}\" deleted.");
    }
}
header('Location: ' . APP_URL . '/pages/users/index.php');
exit();
