<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin','Owner','Manager','Field Worker','Agronomist');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id            = (int)$_POST['field_id'];
    $disease_category_id = (int)($_POST['disease_category_id'] ?? 0);
    $severity            = $_POST['severity']    ?? 'medium';
    $description         = trim($_POST['description'] ?? '');
    $detected_at         = $_POST['detected_at'] ?? date('Y-m-d');

    $image_path = null;
    if (!empty($_FILES['photo']['name'])) {
        $uploadDir = __DIR__ . '/../../assets/uploads/disease/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $ext      = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $allowed  = ['jpg','jpeg','png','gif','webp'];
        if (in_array($ext, $allowed) && $_FILES['photo']['size'] <= 5 * 1024 * 1024) {
            $filename   = 'disease_' . time() . '_' . rand(1000,9999) . '.' . $ext;
            move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $filename);
            $image_path = 'disease/' . $filename;
        }
    }

    if ($field_id && $description) {
        dbExec(
            "INSERT INTO disease_detections
                (field_id, disease_category_id, severity, description, image_path,
                 detected_at, status, reported_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'open', ?, NOW())",
            [$field_id, $disease_category_id ?: null, $severity, $description,
             $image_path, $detected_at, $currentUser['id']]
        );
        // Send notification to managers and agronomists
        $managers = dbAll("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name IN ('Admin','Manager','Agronomist') AND u.is_active=1");
        $fieldInfo = dbOne("SELECT f.name AS fn, p.name AS pn FROM fields f JOIN plantations p ON p.id=f.plantation_id WHERE f.id=?", [$field_id]);
        foreach ($managers as $m) {
            if ($m['id'] == $currentUser['id']) continue;
            dbExec(
                "INSERT INTO notifications (user_id, type, title, message, created_at)
                 VALUES (?, 'disease', ?, ?, NOW())",
                [$m['id'],
                 "Disease Alert – {$fieldInfo['fn']}",
                 ucfirst($severity)." severity report: $description in {$fieldInfo['pn']} – {$fieldInfo['fn']}"]
            );
        }
        logActivity('CREATE','disease',"Reported disease: $description (field $field_id)");
        flash('success','Disease report submitted. Managers have been notified.');
    } else {
        flash('danger','Please fill all required fields.');
    }
}
header('Location: ' . APP_URL . '/pages/disease/index.php');
exit();
