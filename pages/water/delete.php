<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager');
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    dbExec("DELETE FROM water_usage WHERE id=?", [$id]);
    logActivity('DELETE','water',"Deleted water usage record ID $id");
    flash('success','Water record deleted.');
}
header('Location: ' . APP_URL . '/pages/water/index.php');
exit();
