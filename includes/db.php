<?php
/**
 * STPFMS – Database Helper
 */

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER, DB_PASS,
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function dbAll(string $sql, array $params = []): array {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function dbOne(string $sql, array $params = []): array|false {
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetch();
}

function dbExec(string $sql, array $params = []): int {
    $st = db()->prepare($sql);
    $st->execute($params);
    $id = db()->lastInsertId();
    return $id ?: $st->rowCount();
}

function logAudit(string $action, string $module, ?int $recordId, string $desc): void {
    try {
        dbExec(
            "INSERT INTO audit_logs (user_id, action, module, record_id, description, ip_address, created_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW())",
            [$_SESSION['user_id'] ?? null, $action, $module, $recordId, $desc, $_SERVER['REMOTE_ADDR'] ?? 'unknown']
        );
    } catch (Exception $e) { /* silent */ }
}

/** Send notification to a user */
function notify(int $userId, string $type, string $title, string $message, string $link = ''): void {
    try {
        dbExec(
            "INSERT INTO notifications (user_id, type, title, message, link, created_at)
             VALUES (?, ?, ?, ?, ?, NOW())",
            [$userId, $type, $title, $message, $link ?: null]
        );
    } catch (Exception $e) { /* silent */ }
}

/** Get current factory context for FactoryAdmin */
function currentFactoryId(): int {
    return (int)($_SESSION['factory_id'] ?? 0);
}

function requireRole(string ...$roles): void {
    global $currentUser;
    if (!in_array($currentUser['role'] ?? '', $roles)) {
        http_response_code(403);
        include __DIR__ . '/403.php';
        exit();
    }
}

function flash(string $type, string $msg): void {
    $_SESSION['flash'] = ['type' => $type, 'msg' => $msg];
}

function getFlash(): ?array {
    if (isset($_SESSION['flash'])) {
        $f = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $f;
    }
    return null;
}

function showFlash(): void {
    $f = getFlash();
    if (!$f) return;
    $icons = ['success'=>'bi-check-circle','danger'=>'bi-x-circle','warning'=>'bi-exclamation-triangle','info'=>'bi-info-circle'];
    $icon  = $icons[$f['type']] ?? 'bi-info-circle';
    echo '<div class="alert alert-'.$f['type'].' alert-dismissible fade show d-flex align-items-center gap-2" role="alert">
            <i class="bi '.$icon.'"></i>
            <span>'.htmlspecialchars($f['msg']).'</span>
            <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
          </div>';
}

/** Format currency in LKR */
function lkr(float $amount): string {
    return 'Rs. ' . number_format($amount, 2);
}
