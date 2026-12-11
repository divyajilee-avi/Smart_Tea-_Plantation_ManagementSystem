<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin');
$id     = (int)($_POST['id']     ?? 0);
$active = (int)($_POST['active'] ?? 0);
if ($id && $id !== $currentUser['id']) {
    dbExec("UPDATE users SET is_active=?, updated_at=NOW() WHERE id=?", [$active, $id]);
    $u = dbOne("SELECT name FROM users WHERE id=?", [$id]);
    logActivity('UPDATE','users',($active ? 'Activated' : 'Deactivated')." user: {$u['name']} (ID $id)");
    flash('success', "User " . ($active ? 'activated' : 'deactivated') . ".");
}
header('Location: ' . APP_URL . '/pages/users/index.php');
exit();
