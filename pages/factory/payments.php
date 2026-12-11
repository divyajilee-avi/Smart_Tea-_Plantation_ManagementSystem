<?php
$pageTitle  = 'Payments';
$activePage = 'factory_payments';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $ownerId = (int)($_POST['owner_id'] ?? 0);
        $billId  = (int)($_POST['bill_id']  ?? 0);
        $amount  = (float)($_POST['amount'] ?? 0);
        $method  = $_POST['payment_method'] ?? 'cash';
        $ref     = trim($_POST['reference'] ?? '');
        $pDate   = $_POST['payment_date'] ?? date('Y-m-d');
        $notes   = trim($_POST['notes'] ?? '');

        if (!$ownerId || $amount <= 0) {
            flash('danger', 'Owner and payment amount are required.');
        } else {
            try {
                $payId = dbExec(
                    "INSERT INTO payments (factory_id, owner_id, bill_id, amount, payment_date, payment_method, reference_no, notes, recorded_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$factId, $ownerId, $billId ?: null, $amount, $pDate, $method, $ref ?: null, $notes ?: null, $currentUser['id']]
                );

                if ($billId) {
                    $bill    = dbOne("SELECT * FROM monthly_bills WHERE id=? AND factory_id=?", [$billId, $factId]);
                    if ($bill) {
                        $newPaid  = (float)$bill['amount_paid'] + $amount;
                        $newOutst = max(0, (float)$bill['net_payable'] - $newPaid);
                        $newSt    = $newOutst <= 0 ? 'fully_paid' : ($newPaid > 0 ? 'partially_paid' : 'pending');
                        dbExec("UPDATE monthly_bills SET amount_paid=?, outstanding_balance=?, payment_status=? WHERE id=?",
                               [$newPaid, $newOutst, $newSt, $billId]);
                    }
                }

                logAudit('CREATE', 'payments', $payId, "Recorded payment " . lkr($amount) . " owner $ownerId");
                flash('success', 'Payment of ' . lkr($amount) . ' recorded successfully.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/payments.php?factory_id=' . $factId);
        exit();
    }
}

// ── Payments list ─────────────────────────────────────────────
$payments = dbAll(
    "SELECT p.*, u.name AS owner_name, mb.bill_month, mb.bill_year, ub.name AS recorded_by_name
     FROM payments p
     JOIN tea_owners own ON own.id=p.owner_id
     JOIN users u ON u.id=own.user_id
     LEFT JOIN monthly_bills mb ON mb.id=p.bill_id
     LEFT JOIN users ub ON ub.id=p.recorded_by
     WHERE p.factory_id=?
     ORDER BY p.payment_date DESC",
    [$factId]
);

// ── Bills list (for modal) ─────────────────────────────────────
$bills = dbAll(
    "SELECT mb.*, u.name AS owner_name FROM monthly_bills mb
     JOIN tea_owners own ON own.id=mb.owner_id
     JOIN users u ON u.id=own.user_id
     WHERE mb.factory_id=? AND mb.payment_status != 'fully_paid'
     ORDER BY mb.bill_year DESC, mb.bill_month DESC",
    [$factId]
);

// Stats
$monthPaid  = dbOne("SELECT COALESCE(SUM(amount),0) AS t FROM payments WHERE factory_id=? AND MONTH(payment_date)=MONTH(NOW()) AND YEAR(payment_date)=YEAR(NOW())", [$factId])['t'] ?? 0;
$monthCount = dbOne("SELECT COUNT(*) AS c FROM payments WHERE factory_id=? AND MONTH(payment_date)=MONTH(NOW()) AND YEAR(payment_date)=YEAR(NOW())", [$factId])['c'] ?? 0;
$pendingBills = dbOne("SELECT COUNT(*) AS c FROM monthly_bills WHERE factory_id=? AND payment_status IN ('pending','partially_paid')", [$factId])['c'] ?? 0;

// Owner list
$ownersList = dbAll(
    "SELECT fo.owner_id, u.name, fo.owner_ref_number FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id
     WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name",
    [$factId]
);

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-cash-stack me-2 text-success"></i>Payments</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage payment records for tea owners.
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
    <i class="bi bi-plus-lg me-1"></i>Record Payment
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Paid This Month',   lkr($monthPaid),  'bi-cash-coin',       'icon-bg-green',  'text-green-dark'],
    ['Payments (Month)',  $monthCount,      'bi-receipt',         'icon-bg-blue',   'text-primary'],
    ['Pending Bills',     $pendingBills,    'bi-hourglass-split', 'icon-bg-orange', 'text-warning'],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-4">
    <div class="card stat-card p-3">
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

<!-- Payments Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table me-2"></i>Payment Records</span>
    <input type="search" id="paySearch" class="form-control form-control-sm w-auto" placeholder="Search…">
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0" id="payTable">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Owner</th>
          <th class="text-end">Amount</th>
          <th>Bill Month</th>
          <th>Method</th>
          <th>Reference</th>
          <th>Recorded By</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($payments)): ?>
        <tr><td colspan="7" class="text-center text-muted py-4">No payments recorded yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($payments as $p): ?>
        <tr>
          <td><?= date('d M Y', strtotime($p['payment_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($p['owner_name']) ?></td>
          <td class="text-end fw-bold text-success"><?= lkr($p['amount']) ?></td>
          <td>
            <?php if ($p['bill_month'] && $p['bill_year']): ?>
            <?= $months[$p['bill_month']-1] ?> <?= $p['bill_year'] ?>
            <?php else: ?>
            <span class="text-muted">—</span>
            <?php endif; ?>
          </td>
          <td>
            <?php $mc=['cash'=>'success','bank_transfer'=>'primary','cheque'=>'info']; ?>
            <span class="badge bg-<?= $mc[$p['payment_method']] ?? 'secondary' ?>">
              <?= ucfirst(str_replace('_',' ',$p['payment_method'])) ?>
            </span>
          </td>
          <td class="text-muted small"><?= htmlspecialchars($p['reference_no'] ?? '—') ?></td>
          <td class="text-muted small"><?= htmlspecialchars($p['recorded_by_name'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ Add Payment Modal ═══ -->
<div class="modal fade" id="addPaymentModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-cash me-2"></i>Record Payment</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Owner <span class="text-danger">*</span></label>
              <select name="owner_id" id="payOwnerSel" class="form-select" required onchange="loadOwnerBills(this.value)">
                <option value="">Select Owner</option>
                <?php foreach ($ownersList as $ow): ?>
                <option value="<?= $ow['owner_id'] ?>"><?= htmlspecialchars($ow['name']) ?> (<?= htmlspecialchars($ow['owner_ref_number'] ?? '') ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Bill (Optional)</label>
              <select name="bill_id" id="payBillSel" class="form-select">
                <option value="">Select Bill (optional)</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Amount (Rs.) <span class="text-danger">*</span></label>
              <input type="number" name="amount" class="form-control" min="0.01" step="0.01" required placeholder="0.00">
            </div>
            <div class="col-md-6">
              <label class="form-label">Payment Date</label>
              <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Method</label>
              <select name="payment_method" class="form-select">
                <option value="cash">Cash</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="cheque">Cheque</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Reference</label>
              <input type="text" name="reference" class="form-control" placeholder="Cheque/Transfer reference">
            </div>
            <div class="col-12">
              <label class="form-label">Notes</label>
              <input type="text" name="notes" class="form-control" placeholder="Optional notes">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Record Payment</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
document.getElementById('paySearch').addEventListener('input', function () {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#payTable tbody tr').forEach(r => {
    r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
});

// Load unpaid bills for selected owner via hidden JSON endpoint
function loadOwnerBills(ownerId) {
  const sel = document.getElementById('payBillSel');
  sel.innerHTML = '<option value="">Select Bill (optional)</option>';
  if (!ownerId) return;

  // Encode bills as PHP JSON in page, pick them client-side
  const allBills = <?= json_encode(array_map(fn($b) => [
    'id'       => $b['id'],
    'owner_id' => $b['owner_id'],
    'label'    => ($months[$b['bill_month']-1] ?? '') . ' ' . $b['bill_year'] . ' — Outstanding: Rs.' . number_format($b['outstanding_balance'],2),
    'amount'   => $b['outstanding_balance'],
  ], array_filter($bills, fn($b) => $b['payment_status'] !== 'paid'))) ?>;

  allBills.forEach(b => {
    if (String(b.owner_id) === String(ownerId)) {
      const opt = document.createElement('option');
      opt.value = b.id;
      opt.textContent = b.label;
      sel.appendChild(opt);
    }
  });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
