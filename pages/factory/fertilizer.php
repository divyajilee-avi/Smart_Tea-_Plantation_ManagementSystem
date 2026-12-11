<?php
$pageTitle  = 'Fertilizer Management';
$activePage = 'factory_fertilizer';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_stock') {
        $fertId   = (int)($_POST['fertilizer_id'] ?? 0);
        $qty      = (float)($_POST['quantity'] ?? 0);
        $op       = $_POST['operation'] ?? 'add';
        $reason   = trim($_POST['reason'] ?? '');

        if (!$fertId || $qty <= 0) { flash('danger', 'Fertilizer and quantity required.'); }
        else {
            try {
                $existing = dbOne("SELECT * FROM fertilizer_stock WHERE factory_id=? AND fertilizer_id=?", [$factId, $fertId]);
                if ($existing) {
                    $newQty = $op === 'add' ? $existing['quantity_kg'] + $qty : max(0, $existing['quantity_kg'] - $qty);
                    dbExec("UPDATE fertilizer_stock SET quantity_kg=? WHERE factory_id=? AND fertilizer_id=?",
                           [$newQty, $factId, $fertId]);
                } else {
                    $newQty = $op === 'add' ? $qty : 0;
                    dbExec("INSERT INTO fertilizer_stock (factory_id, fertilizer_id, quantity_kg, min_threshold_kg) VALUES (?, ?, ?, 100)",
                           [$factId, $fertId, $newQty]);
                }
                logAudit('UPDATE', 'fertilizer_stock', $fertId, "Stock $op: {$qty}kg fertilizer $fertId. Reason: $reason");
                flash('success', 'Stock updated successfully.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/fertilizer.php?factory_id=' . $factId . '#stock');
        exit();
    }

    if ($action === 'approve') {
        $reqId   = (int)($_POST['request_id'] ?? 0);
        $rNotes  = trim($_POST['review_notes'] ?? '');
        dbExec("UPDATE fertilizer_requests SET status='approved', reviewed_by=?, reviewed_at=NOW(), review_notes=? WHERE id=? AND factory_id=?",
               [$currentUser['id'], $rNotes, $reqId, $factId]);
        logAudit('UPDATE', 'fertilizer_requests', $reqId, "Approved fertilizer request #$reqId");
        flash('success', 'Request approved.');
        header('Location: ' . APP_URL . '/pages/factory/fertilizer.php?factory_id=' . $factId . '#requests');
        exit();
    }

    if ($action === 'reject') {
        $reqId  = (int)($_POST['request_id'] ?? 0);
        $rNotes = trim($_POST['review_notes'] ?? '');
        dbExec("UPDATE fertilizer_requests SET status='rejected', reviewed_by=?, reviewed_at=NOW(), review_notes=? WHERE id=? AND factory_id=?",
               [$currentUser['id'], $rNotes, $reqId, $factId]);
        logAudit('UPDATE', 'fertilizer_requests', $reqId, "Rejected fertilizer request #$reqId");
        flash('warning', 'Request rejected.');
        header('Location: ' . APP_URL . '/pages/factory/fertilizer.php?factory_id=' . $factId . '#requests');
        exit();
    }

    if ($action === 'distribute') {
        $reqId        = (int)($_POST['request_id'] ?? 0);
        $ownerId      = (int)($_POST['owner_id'] ?? 0);
        $fertId       = (int)($_POST['fertilizer_id'] ?? 0);
        $qty          = (float)($_POST['dist_qty'] ?? 0);
        $unitPrice    = (float)($_POST['unit_price'] ?? 0);
        $deductBill   = isset($_POST['deduct_from_bill']) ? 1 : 0;
        $distDate     = $_POST['dist_date'] ?? date('Y-m-d');
        $totalPrice   = $qty * $unitPrice;

        if (!$ownerId || !$fertId || $qty <= 0) { flash('danger', 'Owner, fertilizer and quantity required.'); }
        else {
            try {
                // Check stock
                $stock = dbOne("SELECT quantity_kg FROM fertilizer_stock WHERE factory_id=? AND fertilizer_id=?", [$factId, $fertId]);
                if (!$stock || $stock['quantity_kg'] < $qty) throw new Exception('Insufficient stock.');

                dbExec(
                    "INSERT INTO fertilizer_distribution (factory_id, owner_id, fertilizer_id, distribution_date, quantity_kg, unit_price, total_price, deduct_from_bill, distributed_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$factId, $ownerId, $fertId, $distDate, $qty, $unitPrice, $totalPrice, $deductBill, $currentUser['id']]
                );
                dbExec("UPDATE fertilizer_stock SET quantity_kg=quantity_kg-? WHERE factory_id=? AND fertilizer_id=?",
                       [$qty, $factId, $fertId]);
                if ($reqId) {
                    dbExec("UPDATE fertilizer_requests SET status='distributed' WHERE id=? AND factory_id=?", [$reqId, $factId]);
                }
                logAudit('CREATE', 'fertilizer_distribution', 0, "Distributed {$qty}kg fertilizer to owner $ownerId");
                flash('success', 'Fertilizer distributed: ' . number_format($qty, 2) . ' kg.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/fertilizer.php?factory_id=' . $factId . '#requests');
        exit();
    }
}

// ── Data ────────────────────────────────────────────────────
$stock = dbAll(
    "SELECT fs.*, ft.name AS fertilizer_name, ft.unit
     FROM fertilizer_stock fs
     JOIN fertilizer_types ft ON ft.id=fs.fertilizer_id
     WHERE fs.factory_id=?
     ORDER BY ft.name",
    [$factId]
);

$allFertTypes = dbAll("SELECT * FROM fertilizer_types ORDER BY name");

$requests = dbAll(
    "SELECT fr.*, ft.name AS fertilizer_name, u.name AS owner_name
     FROM fertilizer_requests fr
     JOIN fertilizer_types ft ON ft.id=fr.fertilizer_id
     JOIN tea_owners own ON own.id=fr.owner_id
     JOIN users u ON u.id=own.user_id
     WHERE fr.factory_id=?
     ORDER BY fr.request_date DESC",
    [$factId]
);

$distributions = dbAll(
    "SELECT fd.*, ft.name AS fertilizer_name, u.name AS owner_name
     FROM fertilizer_distribution fd
     JOIN fertilizer_types ft ON ft.id=fd.fertilizer_id
     JOIN tea_owners own ON own.id=fd.owner_id
     JOIN users u ON u.id=own.user_id
     WHERE fd.factory_id=?
     ORDER BY fd.distribution_date DESC",
    [$factId]
);

$ownersList = dbAll(
    "SELECT fo.owner_id, u.name, fo.owner_ref_number FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id
     WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name",
    [$factId]
);

$pendingReq = count(array_filter($requests, fn($r) => $r['status'] === 'pending'));
$lowStock   = count(array_filter($stock,    fn($s) => $s['quantity_kg'] < $s['min_threshold_kg']));
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-bag-fill me-2 text-success"></i>Fertilizer Management</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage fertilizer stock, requests and distributions.
    </p>
  </div>
  <div class="d-flex gap-2">
    <?php if ($pendingReq > 0): ?>
    <span class="badge bg-warning text-dark align-self-center"><?= $pendingReq ?> pending request<?= $pendingReq > 1 ? 's' : '' ?></span>
    <?php endif; ?>
    <?php if ($lowStock > 0): ?>
    <span class="badge bg-danger align-self-center"><i class="bi bi-exclamation-triangle me-1"></i><?= $lowStock ?> low stock</span>
    <?php endif; ?>
  </div>
</div>

<?php showFlash(); ?>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3" id="fertTabs">
  <li class="nav-item">
    <a class="nav-link active" data-bs-toggle="tab" href="#tabStock" id="stock">
      <i class="bi bi-boxes me-1"></i>Stock
      <?php if ($lowStock > 0): ?><span class="badge bg-danger ms-1"><?= $lowStock ?></span><?php endif; ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link" data-bs-toggle="tab" href="#tabRequests" id="requests">
      <i class="bi bi-clipboard-check me-1"></i>Requests
      <?php if ($pendingReq > 0): ?><span class="badge bg-warning text-dark ms-1"><?= $pendingReq ?></span><?php endif; ?>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link" data-bs-toggle="tab" href="#tabHistory">
      <i class="bi bi-clock-history me-1"></i>Distribution History
    </a>
  </li>
</ul>

<div class="tab-content">

  <!-- ═══ Stock Tab ═══ -->
  <div class="tab-pane fade show active" id="tabStock">
    <div class="d-flex justify-content-end mb-2">
      <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#updateStockModal">
        <i class="bi bi-arrow-left-right me-1"></i>Update Stock
      </button>
    </div>
    <div class="card">
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th>Fertilizer</th>
              <th>Unit</th>
              <th class="text-end">Quantity</th>
              <th class="text-end">Min Threshold</th>
              <th>Status</th>
              <th>Last Updated</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($stock)): ?>
            <tr><td colspan="6" class="text-center text-muted py-4">No stock records. Add fertilizer types and update stock.</td></tr>
            <?php endif; ?>
            <?php foreach ($stock as $s):
              $isLow = $s['quantity_kg'] < $s['min_threshold_kg'];
            ?>
            <tr class="<?= $isLow ? 'table-warning' : '' ?>">
              <td class="fw-semibold"><?= htmlspecialchars($s['fertilizer_name']) ?></td>
              <td class="text-muted"><?= htmlspecialchars($s['unit'] ?? 'kg') ?></td>
              <td class="text-end fw-bold <?= $isLow ? 'text-danger' : 'text-success' ?>">
                <?= number_format($s['quantity_kg'], 2) ?> kg
              </td>
              <td class="text-end text-muted"><?= number_format($s['min_threshold_kg'], 0) ?> kg</td>
              <td>
                <?php if ($isLow): ?>
                <span class="badge bg-danger"><i class="bi bi-exclamation-triangle me-1"></i>Low Stock</span>
                <?php else: ?>
                <span class="badge bg-success">Adequate</span>
                <?php endif; ?>
              </td>
              <td class="text-muted small"><?= $s['last_updated'] ? date('d M Y H:i', strtotime($s['last_updated'])) : '—' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ═══ Requests Tab ═══ -->
  <div class="tab-pane fade" id="tabRequests">
    <div class="card">
      <div class="card-header"><i class="bi bi-clipboard-check me-2"></i>Fertilizer Requests</div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th>Date</th>
              <th>Owner</th>
              <th>Fertilizer</th>
              <th class="text-end">Qty Req.</th>
              <th>Status</th>
              <th>Notes</th>
              <th class="text-end">Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($requests)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">No requests found.</td></tr>
            <?php endif; ?>
            <?php foreach ($requests as $r):
              $stc = ['pending'=>'warning text-dark','approved'=>'primary','rejected'=>'danger','distributed'=>'success'];
            ?>
            <tr>
              <td><?= date('d M Y', strtotime($r['request_date'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($r['owner_name']) ?></td>
              <td><?= htmlspecialchars($r['fertilizer_name']) ?></td>
              <td class="text-end"><?= number_format($r['quantity_requested_kg'] ?? $r['quantity_kg'] ?? 0, 2) ?> kg</td>
              <td><span class="badge bg-<?= $stc[$r['status']] ?? 'secondary' ?>"><?= ucfirst($r['status']) ?></span></td>
              <td class="text-muted small"><?= htmlspecialchars($r['review_notes'] ?? $r['notes'] ?? '') ?></td>
              <td class="text-end">
                <?php if ($r['status'] === 'pending'): ?>
                <div class="d-flex gap-1 justify-content-end">
                  <button class="btn btn-xs btn-outline-success"
                          onclick="openApproveModal(<?= $r['id'] ?>,'approve')">
                    <i class="bi bi-check2"></i> Approve
                  </button>
                  <button class="btn btn-xs btn-outline-danger"
                          onclick="openApproveModal(<?= $r['id'] ?>,'reject')">
                    <i class="bi bi-x"></i> Reject
                  </button>
                </div>
                <?php elseif ($r['status'] === 'approved'): ?>
                <button class="btn btn-xs btn-success"
                        onclick="openDistModal(<?= $r['id'] ?>, <?= $r['owner_id'] ?>, <?= $r['fertilizer_id'] ?>)">
                  <i class="bi bi-box-seam me-1"></i>Distribute
                </button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ═══ Distribution History Tab ═══ -->
  <div class="tab-pane fade" id="tabHistory">
    <div class="card">
      <div class="card-header"><i class="bi bi-clock-history me-2"></i>Distribution History</div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th>Date</th>
              <th>Owner</th>
              <th>Fertilizer</th>
              <th class="text-end">Qty (kg)</th>
              <th class="text-end">Unit Price</th>
              <th class="text-end">Total Price</th>
              <th>Deduct from Bill</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($distributions)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">No distributions yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($distributions as $d): ?>
            <tr>
              <td><?= date('d M Y', strtotime($d['distribution_date'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($d['owner_name']) ?></td>
              <td><?= htmlspecialchars($d['fertilizer_name']) ?></td>
              <td class="text-end"><?= number_format($d['quantity_kg'], 2) ?></td>
              <td class="text-end"><?= lkr($d['unit_price']) ?></td>
              <td class="text-end fw-bold text-success"><?= lkr($d['total_price']) ?></td>
              <td>
                <?php if ($d['deduct_from_bill']): ?>
                <span class="badge bg-warning text-dark"><i class="bi bi-dash-circle me-1"></i>Yes</span>
                <?php else: ?>
                <span class="badge bg-secondary">No</span>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- ═══ Update Stock Modal ═══ -->
<div class="modal fade" id="updateStockModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="update_stock">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-arrow-left-right me-2"></i>Update Fertilizer Stock</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Fertilizer Type <span class="text-danger">*</span></label>
            <select name="fertilizer_id" class="form-select" required>
              <option value="">Select Fertilizer</option>
              <?php foreach ($allFertTypes as $ft): ?>
              <option value="<?= $ft['id'] ?>"><?= htmlspecialchars($ft['name']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Operation</label>
              <select name="operation" class="form-select">
                <option value="add">Add to Stock</option>
                <option value="subtract">Subtract from Stock</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Quantity (kg) <span class="text-danger">*</span></label>
              <input type="number" name="quantity" class="form-control" min="0.01" step="0.01" required placeholder="0.00">
            </div>
          </div>
          <div class="mt-3">
            <label class="form-label">Reason</label>
            <input type="text" name="reason" class="form-control" placeholder="e.g. New stock received, Used for distribution">
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Update Stock</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Approve/Reject Modal ═══ -->
<div class="modal fade" id="approveModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" id="approveAction">
      <input type="hidden" name="request_id" id="approveReqId">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title" id="approveTitle">Review Request</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <label class="form-label">Review Notes</label>
          <textarea name="review_notes" class="form-control" rows="3" placeholder="Optional notes for the owner"></textarea>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" id="approveBtn" class="btn btn-success">Confirm</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Distribute Modal ═══ -->
<div class="modal fade" id="distributeModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="distribute">
      <input type="hidden" name="request_id" id="distReqId">
      <input type="hidden" name="owner_id" id="distOwnerId">
      <input type="hidden" name="fertilizer_id" id="distFertId">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-box-seam me-2"></i>Distribute Fertilizer</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Quantity (kg) <span class="text-danger">*</span></label>
              <input type="number" name="dist_qty" class="form-control" min="0.01" step="0.01" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Unit Price (Rs.)</label>
              <input type="number" name="unit_price" class="form-control" min="0" step="0.01" value="0">
            </div>
            <div class="col-md-6">
              <label class="form-label">Distribution Date</label>
              <input type="date" name="dist_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-6 d-flex align-items-end">
              <div class="form-check">
                <input type="checkbox" name="deduct_from_bill" id="deductBill" class="form-check-input">
                <label for="deductBill" class="form-check-label">Deduct from bill</label>
              </div>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Distribute</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openApproveModal(reqId, action) {
  document.getElementById('approveAction').value = action;
  document.getElementById('approveReqId').value  = reqId;
  document.getElementById('approveTitle').textContent = action === 'approve' ? 'Approve Request' : 'Reject Request';
  const btn = document.getElementById('approveBtn');
  btn.textContent = action === 'approve' ? 'Approve' : 'Reject';
  btn.className   = action === 'approve' ? 'btn btn-success' : 'btn btn-danger';
  new bootstrap.Modal(document.getElementById('approveModal')).show();
}
function openDistModal(reqId, ownerId, fertId) {
  document.getElementById('distReqId').value   = reqId;
  document.getElementById('distOwnerId').value = ownerId;
  document.getElementById('distFertId').value  = fertId;
  new bootstrap.Modal(document.getElementById('distributeModal')).show();
}

// Switch to correct tab if hash present
document.addEventListener('DOMContentLoaded', () => {
  const hash = window.location.hash;
  if (hash === '#requests') {
    new bootstrap.Tab(document.querySelector('[href="#tabRequests"]')).show();
  } else if (hash === '#history') {
    new bootstrap.Tab(document.querySelector('[href="#tabHistory"]')).show();
  }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
