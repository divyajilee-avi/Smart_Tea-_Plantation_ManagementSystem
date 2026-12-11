<?php
/**
 * STPFMS – Get Complaint Responses (JSON)
 * Called via fetch() from complaints.php modal
 */
require_once __DIR__ . '/../../includes/config.php';
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth_check.php';

header('Content-Type: application/json');

$complaintId = (int)($_GET['complaint_id'] ?? 0);
$ownerId     = $currentUser['owner_id'] ?? null;

if (!$complaintId) {
    echo json_encode([]);
    exit();
}

// Verify this complaint belongs to this owner (or admin)
if (!hasRole('Admin', 'FactoryAdmin')) {
    $check = dbOne(
        "SELECT id FROM owner_complaints WHERE id=? AND owner_id=?",
        [$complaintId, $ownerId]
    );
    if (!$check) {
        echo json_encode([]);
        exit();
    }
}

$responses = dbAll(
    "SELECT cr.id, cr.response AS response_text, cr.new_status,
            cr.created_at, u.name AS responded_by_name
     FROM complaint_responses cr
     JOIN users u ON u.id = cr.responded_by
     WHERE cr.complaint_id = ?
     ORDER BY cr.created_at ASC",
    [$complaintId]
);

// Format dates
foreach ($responses as &$r) {
    $r['created_at'] = date('d M Y H:i', strtotime($r['created_at']));
}

echo json_encode($responses);
