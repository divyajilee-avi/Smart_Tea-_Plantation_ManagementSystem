<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Owner','Manager','Field Worker');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id              = (int)$_POST['field_id'];
    $date                  = $_POST['date'];
    $volume_litres         = (int)$_POST['volume_litres'];
    $irrigation_method     = trim($_POST['irrigation_method'] ?? '');
    $soil_moisture_before  = $_POST['soil_moisture_before'] !== '' ? (int)$_POST['soil_moisture_before'] : null;
    $soil_moisture_after   = $_POST['soil_moisture_after']  !== '' ? (int)$_POST['soil_moisture_after']  : null;
    $notes                 = trim($_POST['notes'] ?? '');

    if ($field_id && $date && $volume_litres > 0) {
        dbExec(
            "INSERT INTO water_usage (field_id, date, volume_litres, irrigation_method,
              soil_moisture_before, soil_moisture_after, notes, recorded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$field_id, $date, $volume_litres, $irrigation_method ?: null,
             $soil_moisture_before, $soil_moisture_after, $notes ?: null, $_SESSION['user_id']]
        );
        logActivity('CREATE','water',"Logged {$volume_litres}L water for field $field_id");
        flash('success', "Water usage of {$volume_litres} L logged.");
    } else {
        flash('danger','Please fill all required fields.');
    }
}
header('Location: ' . APP_URL . '/pages/water/index.php');
exit();
