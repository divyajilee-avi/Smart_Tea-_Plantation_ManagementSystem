<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin');

$id = (int)($_POST['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/plantation/index.php'); exit(); }

$p = dbOne("SELECT name FROM plantations WHERE id = ?", [$id]);
if ($p) {
    dbExec("DELETE FROM plantations WHERE id = ?", [$id]);
    logActivity('DELETE', 'plantation', "Deleted plantation: {$p['name']} (ID $id)");
    flash('success', "Plantation \"{$p['name']}\" deleted.");
}

header('Location: ' . APP_URL . '/pages/plantation/index.php');
exit();
