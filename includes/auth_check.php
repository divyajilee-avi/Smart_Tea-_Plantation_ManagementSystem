<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . APP_URL . '/pages/auth/login.php');
    exit();
}

$currentUser = [
    'id'         => $_SESSION['user_id'],
    'name'       => $_SESSION['user_name'],
    'email'      => $_SESSION['user_email'],
    'role'       => $_SESSION['user_role'],
    'factory_id' => $_SESSION['factory_id'] ?? null,
    'owner_id'   => $_SESSION['owner_id']   ?? null,
];

function hasRole(...$roles): bool {
    global $currentUser;
    return in_array($currentUser['role'], $roles);
}

function isAdmin(): bool      { return hasRole('Admin'); }
function isOwner(): bool      { return hasRole('Owner'); }
function isFactoryAdmin(): bool { return hasRole('FactoryAdmin'); }
function isAgriculturalOfficer(): bool { return hasRole('AgriculturalOfficer'); }

/** Check if current factory admin belongs to given factory */
function ownsFactory(int $factoryId): bool {
    global $currentUser;
    if (isAdmin()) return true;
    return (int)($currentUser['factory_id'] ?? 0) === $factoryId;
}

/** Check if current owner is linked to given factory */
function linkedToFactory(int $factoryId): bool {
    global $currentUser;
    if (isAdmin()) return true;
    if (!isOwner()) return false;
    $link = dbOne(
        "SELECT id FROM factory_owner WHERE factory_id=? AND owner_id=? AND status='active'",
        [$factoryId, $currentUser['owner_id']]
    );
    return (bool)$link;
}
