<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Manager','Agronomist');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id      = (int)($_POST['field_id'] ?? 0);
    $recorded_date = $_POST['recorded_date'];
    $rainfall_mm   = $_POST['rainfall_mm'] !== '' ? (float)$_POST['rainfall_mm'] : null;
    $temp_min      = $_POST['temp_min']     !== '' ? (float)$_POST['temp_min']    : null;
    $temp_max      = $_POST['temp_max']     !== '' ? (float)$_POST['temp_max']    : null;
    $humidity      = $_POST['humidity']     !== '' ? (int)$_POST['humidity']      : null;
    $location      = trim($_POST['location'] ?? '');
    $notes         = trim($_POST['notes']    ?? '');
    if ($recorded_date) {
        dbExec(
            "INSERT INTO weather_records (field_id, recorded_date, rainfall_mm, temp_min, temp_max, humidity, location, notes, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW())",
            [$field_id ?: null, $recorded_date, $rainfall_mm, $temp_min, $temp_max, $humidity, $location ?: null, $notes ?: null]
        );
        logActivity('CREATE','weather',"Logged weather data for $recorded_date");
        flash('success','Weather data logged.');
    }
}
header('Location: ' . APP_URL . '/pages/weather/index.php');
exit();
