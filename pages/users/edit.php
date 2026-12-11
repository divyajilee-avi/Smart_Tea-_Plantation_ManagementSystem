<?php
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id      = (int)$_POST['id'];
    $name    = trim($_POST['name']    ?? '');
    $email   = trim($_POST['email']   ?? '');
    $role_id = (int)$_POST['role_id'];
    $password= $_POST['password'] ?? '';

    if ($id && $name && $email && $role_id) {
        if (!empty($password) && strlen($password) >= 8) {
            $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
            dbExec("UPDATE users SET name=?,email=?,role_id=?,password=?,updated_at=NOW() WHERE id=?",
                   [$name,$email,$role_id,$hash,$id]);
        } else {
            dbExec("UPDATE users SET name=?,email=?,role_id=?,updated_at=NOW() WHERE id=?",
                   [$name,$email,$role_id,$id]);
        }
        logActivity('UPDATE','users',"Updated user: $name (ID $id)");
        flash('success',"User \"$name\" updated.");
    } else {
        flash('danger','Required fields missing.');
    }
}
header('Location: ' . APP_URL . '/pages/users/index.php');
exit();
