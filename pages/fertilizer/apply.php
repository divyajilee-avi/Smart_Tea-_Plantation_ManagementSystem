<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Owner','Manager','Field Worker');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id         = (int)$_POST['field_id'];
    $fertilizer_id    = (int)$_POST['fertilizer_id'];
    $application_date = $_POST['application_date'];
    $quantity_kg      = (float)$_POST['quantity_kg'];
    $method           = trim($_POST['method'] ?? '');
    $notes            = trim($_POST['notes'] ?? '');

    if ($field_id && $fertilizer_id && $application_date && $quantity_kg > 0) {
        dbExec(
            "INSERT INTO fertilizer_applications
                (field_id, fertilizer_id, application_date, quantity_kg, method, notes, applied_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$field_id, $fertilizer_id, $application_date, $quantity_kg,
             $method ?: null, $notes ?: null, $_SESSION['user_id']]
        );
        // Deduct from stock
        dbExec("UPDATE fertilizer_stock SET quantity_kg = quantity_kg - ? WHERE fertilizer_id = ?",
               [$quantity_kg, $fertilizer_id]);
        logActivity('CREATE','fertilizer',"Applied {$quantity_kg}kg fertilizer $fertilizer_id to field $field_id");
        flash('success', "Fertilizer application logged ({$quantity_kg} kg).");
    } else {
        flash('danger', 'Please fill all required fields.');
    }
}
header('Location: ' . APP_URL . '/pages/fertilizer/index.php');
exit();
