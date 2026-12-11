<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager','Agronomist');
$id    = (int)($_POST['id'] ?? 0);
$status= $_POST['status'] ?? 'open';
$notes = trim($_POST['response_notes'] ?? '');
if ($id) {
    dbExec("UPDATE disease_detections SET status=?, response_notes=?, updated_at=NOW() WHERE id=?", [$status, $notes ?: null, $id]);
    logActivity('UPDATE','disease',"Updated disease report $id status to $status");
    flash('success','Status updated.');
}
header('Location: ' . APP_URL . '/pages/disease/index.php');
exit();
