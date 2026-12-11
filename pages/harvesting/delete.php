<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager');
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    $r = dbOne("SELECT id FROM production_records WHERE id=?", [$id]);
    if ($r) {
        dbExec("DELETE FROM production_records WHERE id=?", [$id]);
        logActivity('DELETE','harvesting',"Deleted harvest record ID $id");
        flash('success','Harvest record deleted.');
    }
}
header('Location: ' . APP_URL . '/pages/harvesting/index.php');
exit();
