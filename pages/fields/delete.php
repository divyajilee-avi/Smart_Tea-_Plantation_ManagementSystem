<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin');
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    $f = dbOne("SELECT name FROM fields WHERE id = ?", [$id]);
    if ($f) {
        dbExec("DELETE FROM fields WHERE id = ?", [$id]);
        logActivity('DELETE', 'fields', "Deleted field: {$f['name']} (ID $id)");
        flash('success', "Field \"{$f['name']}\" deleted.");
    }
}
header('Location: ' . APP_URL . '/pages/fields/index.php');
exit();
