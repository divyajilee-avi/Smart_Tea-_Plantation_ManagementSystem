<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager');
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    $a = dbOne("SELECT fertilizer_id, quantity_kg FROM fertilizer_applications WHERE id=?", [$id]);
    if ($a) {
        dbExec("DELETE FROM fertilizer_applications WHERE id=?", [$id]);
        // Restore stock
        dbExec("UPDATE fertilizer_stock SET quantity_kg = quantity_kg + ? WHERE fertilizer_id=?",
               [$a['quantity_kg'], $a['fertilizer_id']]);
        logActivity('DELETE','fertilizer',"Deleted fertilizer application ID $id");
        flash('success','Application record deleted and stock restored.');
    }
}
header('Location: ' . APP_URL . '/pages/fertilizer/index.php');
exit();
