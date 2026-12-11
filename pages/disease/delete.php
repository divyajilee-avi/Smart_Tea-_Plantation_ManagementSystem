<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager');
$id = (int)($_POST['id'] ?? 0);
if ($id) {
    dbExec("DELETE FROM disease_detections WHERE id=?", [$id]);
    logActivity('DELETE','disease',"Deleted disease report ID $id");
    flash('success','Disease report deleted.');
}
header('Location: ' . APP_URL . '/pages/disease/index.php');
exit();
