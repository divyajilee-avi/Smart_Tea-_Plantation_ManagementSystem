<?php
$pageTitle  = 'Payment History';
$activePage = 'my_payments';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];

$payments = dbAll(
    "SELECT p.*, f.name AS factory_name
     FROM payments p
     JOIN factories f ON f.id = p.factory_id
     WHERE p.owner_id = ?
     ORDER BY p.payment_date DESC",
    [$ownerId]
);

// Stats
$totalPayments  = count($payments);
$totalAmount    = array_sum(array_column($payments, 'amount'));
$thisMonthAmt   = 0.0;
foreach ($payments as $p) {
    if (date('Y-m', strtotime($p['payment_date'])) === date('Y-m')) {
        $thisMonthAmt += (float)$p['amount'];
    }
}
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-cash-coin text-success me-2"></i>Payment History</h4>
    <p class="text-muted mb-0">All payments received from factories</p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Payments',      $totalPayments,       'bi-receipt',     'icon-bg-blue',   'text-primary'],
    ['Total Amount',        lkr($totalAmount),    'bi-cash-coin',   'icon-bg-green',  'text-success'],
    ['This Month',          lkr($thisMonthAmt),   'bi-calendar-check','icon-bg-teal', ''],
  ] as [$label, $val, $icon, $bg, $tc]): ?>
  <div class="col-12 col-md-4">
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

<!-- Payments Table -->
<div class="card shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table text-success me-2"></i>Payment Records</span>
    <span class="badge bg-success"><?= $totalPayments ?> record(s)</span>
  </div>

  <?php if (empty($payments)): ?>
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
    No payment records found.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Factory</th>
          <th class="text-end">Amount</th>
          <th>Method</th>
          <th>Reference</th>
          <th>Notes</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($payments as $p):
          $methodIcons = [
              'cash'          => 'bi-cash',
              'bank_transfer' => 'bi-bank',
              'cheque'        => 'bi-file-earmark-text',
              'online'        => 'bi-globe',
          ];
          $methodIcon = $methodIcons[strtolower($p['payment_method'] ?? '')] ?? 'bi-credit-card';
        ?>
        <tr>
          <td><?= date('d M Y', strtotime($p['payment_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($p['factory_name']) ?></td>
          <td class="text-end fw-bold text-success"><?= lkr($p['amount']) ?></td>
          <td>
            <span class="badge bg-secondary bg-opacity-75">
              <i class="bi <?= $methodIcon ?> me-1"></i>
              <?= htmlspecialchars(ucfirst(str_replace('_', ' ', $p['payment_method'] ?? ''))) ?>
            </span>
          </td>
          <td class="text-muted small"><?= htmlspecialchars($p['reference_number'] ?? '—') ?></td>
          <td class="text-muted small"><?= htmlspecialchars($p['notes'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="2">Total</td>
          <td class="text-end text-success"><?= lkr($totalAmount) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
