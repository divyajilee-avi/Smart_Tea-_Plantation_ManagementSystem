<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = trim($_POST['name']     ?? '');
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']       ?? '';
    $role_id  = (int)($_POST['role_id'] ?? 0);

    if ($name && $email && strlen($password) >= 8 && $role_id) {
        $exists = dbOne("SELECT id FROM users WHERE email = ?", [$email]);
        if ($exists) {
            flash('danger', "Email $email is already registered.");
        } else {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            dbExec(
                "INSERT INTO users (name, email, password, role_id, is_active, created_at)
                 VALUES (?, ?, ?, ?, 1, NOW())",
                [$name, $email, $hash, $role_id]
            );
            logActivity('CREATE','users',"Added user: $name ($email)");
            flash('success', "User \"$name\" created successfully.");
        }
    } else {
        flash('danger', 'Please fill all required fields (password min 8 chars).');
    }
}
header('Location: ' . APP_URL . '/pages/users/index.php');
exit();
