<?php
$pageTitle  = 'Fertilizer Requests';
$activePage = 'owner_fertilizer';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];

// ── Handle POST: New request ───────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'request') {
    $factoryId    = (int)($_POST['factory_id']    ?? 0);
    $fertilizerId = (int)($_POST['fertilizer_id'] ?? 0);
    $quantity     = (float)($_POST['quantity']     ?? 0);
    $notes        = trim($_POST['notes']           ?? '');

    $errors = [];
    if (!$factoryId)    $errors[] = 'Please select a factory.';
    if (!$fertilizerId) $errors[] = 'Please select a fertilizer type.';
    if ($quantity <= 0) $errors[] = 'Quantity must be greater than 0.';

    if (empty($errors)) {
        $newId = dbExec(
            "INSERT INTO fertilizer_requests
               (owner_id, factory_id, fertilizer_id, quantity_kg, notes, status, request_date, created_at)
             VALUES (?, ?, ?, ?, ?, 'pending', CURDATE(), NOW())",
            [$ownerId, $factoryId, $fertilizerId, $quantity, $notes ?: null]
        );
        logAudit('CREATE', 'fertilizer_requests', $newId, "Fertilizer request: qty $quantity kg");
        flash('success', 'Fertilizer request submitted successfully.');
        header('Location: ' . APP_URL . '/pages/owner/fertilizer.php');
        exit();
    } else {
        flash('danger', implode('<br>', $errors));
    }
}

// ── Fetch data ─────────────────────────────────────────────────────────────────
$requests = dbAll(
    "SELECT fr.*, f.name AS factory_name, ft.name AS fertilizer_name, ft.unit
     FROM fertilizer_requests fr
     JOIN factories f         ON f.id  = fr.factory_id
     JOIN fertilizer_types ft ON ft.id = fr.fertilizer_id
     WHERE fr.owner_id = ?
     ORDER BY fr.request_date DESC",
    [$ownerId]
);

$distributions = dbAll(
    "SELECT fd.*, f.name AS factory_name, ft.name AS fertilizer_name, ft.unit
     FROM fertilizer_distribution fd
     JOIN factories f         ON f.id  = fd.factory_id
     JOIN fertilizer_types ft ON ft.id = fd.fertilizer_id
     WHERE fd.owner_id = ?
     ORDER BY fd.distribution_date DESC",
    [$ownerId]
);

// Owner's factories for form
$myFactories = dbAll(
    "SELECT fo.factory_id, f.name
     FROM factory_owner fo
     JOIN factories f ON f.id = fo.factory_id
     WHERE fo.owner_id = ? AND fo.status = 'active'
     ORDER BY f.name",
    [$ownerId]
);

// Fertilizer types
$fertTypes = dbAll("SELECT * FROM fertilizer_types ORDER BY name");

// Stats
$totalRequests  = count($requests);
$byStatus       = array_count_values(array_column($requests, 'status'));
$approvedCount  = $byStatus['approved']    ?? 0;
$pendingCount   = $byStatus['pending']     ?? 0;
$distributedCount = count($distributions);

$statusBadge = [
    'pending'     => 'warning text-dark',
    'approved'    => 'info',
    'rejected'    => 'danger',
    'distributed' => 'success',
];
$statusLabel = [
    'pending'     => 'Pending',
    'approved'    => 'Approved',
    'rejected'    => 'Rejected',
    'distributed' => 'Distributed',
];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-leaf text-success me-2"></i>Fertilizer Requests</h4>
    <p class="text-muted mb-0">Request fertilizer from your factories</p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#newRequestModal">
    <i class="bi bi-plus-circle me-1"></i>New Request
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Requests',   $totalRequests,    'bi-clipboard-list',  'icon-bg-blue',   'text-primary'],
    ['Approved',         $approvedCount,    'bi-check-circle',    'icon-bg-teal',   ''],
    ['Pending',          $pendingCount,     'bi-hourglass-split', 'icon-bg-orange', 'text-warning'],
    ['Distributed',      $distributedCount, 'bi-bag-check',       'icon-bg-green',  'text-success'],
  ] as [$label, $val, $icon, $bg, $tc]): ?>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 shadow-sm">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
        <div>
          <div class="stat-value <?= $tc ?>"><?= $val ?></div>
          <div class="stat-label"><?= $label ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Section 1: Requests -->
<div class="card shadow-sm mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-clipboard-list text-success me-2"></i>My Fertilizer Requests</span>
    <span class="badge bg-success"><?= $totalRequests ?> request(s)</span>
  </div>

  <?php if (empty($requests)): ?>
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-clipboard fs-2 d-block mb-2 opacity-50"></i>
    No fertilizer requests yet.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Request Date</th>
          <th>Factory</th>
          <th>Fertilizer</th>
          <th class="text-end">Qty Requested</th>
          <th class="text-center">Status</th>
          <th>Review Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($requests as $r):
          $st  = $r['status'] ?? 'pending';
          $bc  = $statusBadge[$st] ?? 'secondary';
          $btl = $statusLabel[$st] ?? ucfirst($st);
        ?>
        <tr>
          <td><?= date('d M Y', strtotime($r['request_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($r['factory_name']) ?></td>
          <td><?= htmlspecialchars($r['fertilizer_name']) ?></td>
          <td class="text-end">
            <?= number_format($r['quantity_kg'], 2) ?>
            <small class="text-muted"><?= htmlspecialchars($r['unit'] ?? 'kg') ?></small>
          </td>
          <td class="text-center">
            <span class="badge bg-<?= $bc ?>"><?= $btl ?></span>
          </td>
          <td class="text-muted small">
            <?= htmlspecialchars($r['review_notes'] ?? '—') ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Section 2: Distribution History -->
<div class="card shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-bag-check text-success me-2"></i>Distribution History</span>
    <span class="badge bg-success"><?= count($distributions) ?> record(s)</span>
  </div>

  <?php if (empty($distributions)): ?>
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-bag fs-2 d-block mb-2 opacity-50"></i>
    No distributions received yet.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Factory</th>
          <th>Fertilizer</th>
          <th class="text-end">Qty</th>
          <th class="text-end">Unit Price</th>
          <th class="text-end">Total</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($distributions as $d): ?>
        <tr>
          <td><?= date('d M Y', strtotime($d['distribution_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($d['factory_name']) ?></td>
          <td><?= htmlspecialchars($d['fertilizer_name']) ?></td>
          <td class="text-end">
            <?= number_format($d['quantity_kg'], 2) ?>
            <small class="text-muted"><?= htmlspecialchars($d['unit'] ?? 'kg') ?></small>
          </td>
          <td class="text-end"><?= lkr($d['unit_price'] ?? 0) ?></td>
          <td class="text-end fw-bold text-success"><?= lkr($d['total_price'] ?? 0) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="5">Total Value</td>
          <td class="text-end">
            <?= lkr(array_sum(array_column($distributions, 'total_price'))) ?>
          </td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ══════════════════════════════════════
     MODAL: New Fertilizer Request
════════════════════════════════════════ -->
<div class="modal fade" id="newRequestModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <form method="POST">
        <input type="hidden" name="action" value="request">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);">
          <h5 class="modal-title text-white">
            <i class="bi bi-plus-circle me-2"></i>New Fertilizer Request
          </h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <?php if (empty($myFactories)): ?>
          <div class="alert alert-warning mb-0">
            <i class="bi bi-exclamation-triangle me-2"></i>
            Not connected to any active factory.
          </div>
          <?php elseif (empty($fertTypes)): ?>
          <div class="alert alert-warning mb-0">
            <i class="bi bi-exclamation-triangle me-2"></i>
            No fertilizer types configured.
          </div>
          <?php else: ?>
          <div class="mb-3">
            <label class="form-label fw-semibold">Factory <span class="text-danger">*</span></label>
            <select name="factory_id" class="form-select" required>
              <option value="">— Select Factory —</option>
              <?php foreach ($myFactories as $mf): ?>
              <option value="<?= $mf['factory_id'] ?>"><?= htmlspecialchars($mf['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Fertilizer Type <span class="text-danger">*</span></label>
            <select name="fertilizer_id" class="form-select" required>
              <option value="">— Select Fertilizer —</option>
              <?php foreach ($fertTypes as $ft): ?>
              <option value="<?= $ft['id'] ?>">
                <?= htmlspecialchars($ft['name']) ?>
                <?= $ft['unit'] ? '(' . htmlspecialchars($ft['unit']) . ')' : '' ?>
              </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Quantity Requested <span class="text-danger">*</span></label>
            <input type="number" name="quantity" class="form-control" min="0.01"
                   step="0.01" placeholder="e.g. 25.00" required>
          </div>
          <div class="mb-3">
            <label class="form-label fw-semibold">Notes (optional)</label>
            <textarea name="notes" class="form-control" rows="3"
                      placeholder="Any special instructions or notes..."></textarea>
          </div>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <?php if (!empty($myFactories) && !empty($fertTypes)): ?>
          <button type="submit" class="btn btn-success">
            <i class="bi bi-send me-1"></i>Submit Request
          </button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
