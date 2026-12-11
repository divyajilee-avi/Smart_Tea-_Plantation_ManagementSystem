<?php
$pageTitle  = 'View Bill';
$activePage = 'my_bills';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];
$billId  = (int)($_GET['id'] ?? 0);

if (!$billId) {
    flash('danger', 'Invalid bill ID.');
    header('Location: ' . APP_URL . '/pages/owner/bills.php');
    exit();
}

// Fetch bill – owners can only see their own bills
$whereCond = isAdmin() ? "mb.id = ?" : "mb.id = ? AND mb.owner_id = ?";
$billParams = isAdmin() ? [$billId] : [$billId, $ownerId];

$bill = dbOne(
    "SELECT mb.*, f.name AS factory_name, f.address AS factory_address,
            f.phone AS factory_phone, f.email AS factory_email,
            f.factory_code,
            u.name  AS owner_name, u.email AS owner_email,
            o.nic, o.phone AS owner_phone
     FROM monthly_bills mb
     JOIN factories f   ON f.id  = mb.factory_id
     JOIN tea_owners o  ON o.id  = mb.owner_id
     JOIN users u       ON u.id  = o.user_id
     WHERE $whereCond",
    $billParams
);

if (!$bill) {
    flash('danger', 'Bill not found or access denied.');
    header('Location: ' . APP_URL . '/pages/owner/bills.php');
    exit();
}

$monthNames = ['','January','February','March','April','May','June',
               'July','August','September','October','November','December'];

$statusBadge = [
    'pending'        => 'warning text-dark',
    'partially_paid' => 'info',
    'fully_paid'     => 'success',
];
$statusLabel = [
    'pending'        => 'Pending',
    'partially_paid' => 'Partially Paid',
    'fully_paid'     => 'Fully Paid',
];

$billMonthLabel = ($monthNames[(int)$bill['bill_month']] ?? $bill['bill_month']) . ' ' . $bill['bill_year'];
$st  = $bill['payment_status'] ?? 'pending';
$bc  = $statusBadge[$st] ?? 'secondary';
$btl = $statusLabel[$st] ?? ucfirst($st);
?>

<!-- Print Styles -->
<style>
@media print {
  #sidebar, .navbar, .btn-print-bar { display: none !important; }
  #page-content-wrapper { margin: 0 !important; }
  main { padding: 0 !important; }
  .card { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
  .no-print { display: none !important; }
}
.bill-header { background: linear-gradient(135deg, #1b4332, #2d6a4f); }
</style>

<!-- Print & Back Bar -->
<div class="d-flex justify-content-between align-items-center mb-4 no-print">
  <a href="<?= APP_URL ?>/pages/owner/bills.php" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back to Bills
  </a>
  <button class="btn btn-success btn-sm btn-print-bar" onclick="window.print()">
    <i class="bi bi-printer me-1"></i>Print Bill
  </button>
</div>

<?php showFlash(); ?>

<!-- Bill Card -->
<div class="card shadow-sm border-0 overflow-hidden" style="max-width:860px;margin:0 auto;">

  <!-- Bill Header -->
  <div class="bill-header text-white py-4 px-4">
    <div class="row align-items-center">
      <div class="col-12 col-md-7">
        <div class="d-flex align-items-center gap-3 mb-2">
          <span class="fs-1">🍃</span>
          <div>
            <h5 class="fw-bold mb-0"><?= htmlspecialchars($bill['factory_name']) ?></h5>
            <?php if ($bill['factory_address']): ?>
            <div class="opacity-75 small"><?= htmlspecialchars($bill['factory_address']) ?></div>
            <?php endif; ?>
            <?php if ($bill['factory_phone']): ?>
            <div class="opacity-75 small"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($bill['factory_phone']) ?></div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-5 text-md-end">
        <div class="fw-bold fs-5">Monthly Payment Bill</div>
        <div class="opacity-75"><?= $billMonthLabel ?></div>
        <?php if ($bill['factory_code']): ?>
        <div class="opacity-75 small">Factory Code: <?= htmlspecialchars($bill['factory_code']) ?></div>
        <?php endif; ?>
        <div class="mt-2">
          <span class="badge bg-<?= $bc ?> fs-6"><?= $btl ?></span>
        </div>
      </div>
    </div>
  </div>

  <div class="card-body p-4">

    <!-- Owner Info -->
    <div class="row g-3 mb-4">
      <div class="col-12 col-md-6">
        <div class="p-3 rounded border">
          <div class="text-muted small fw-semibold mb-2 text-uppercase" style="font-size:11px;">Owner / Supplier</div>
          <div class="fw-bold"><?= htmlspecialchars($bill['owner_name']) ?></div>
          <?php if ($bill['owner_email']): ?>
          <div class="text-muted small"><?= htmlspecialchars($bill['owner_email']) ?></div>
          <?php endif; ?>
          <?php if ($bill['owner_phone']): ?>
          <div class="text-muted small"><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($bill['owner_phone']) ?></div>
          <?php endif; ?>
          <?php if ($bill['nic']): ?>
          <div class="text-muted small">NIC: <?= htmlspecialchars($bill['nic']) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <div class="col-12 col-md-6">
        <div class="p-3 rounded border">
          <div class="text-muted small fw-semibold mb-2 text-uppercase" style="font-size:11px;">Bill Reference</div>
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Bill ID</span>
            <span class="fw-semibold">#<?= str_pad($bill['id'], 6, '0', STR_PAD_LEFT) ?></span>
          </div>
          <div class="d-flex justify-content-between small mb-1">
            <span class="text-muted">Bill Period</span>
            <span class="fw-semibold"><?= $billMonthLabel ?></span>
          </div>
          <?php if ($bill['created_at']): ?>
          <div class="d-flex justify-content-between small">
            <span class="text-muted">Generated On</span>
            <span class="fw-semibold"><?= date('d M Y', strtotime($bill['created_at'])) ?></span>
          </div>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <!-- Weight Section -->
    <div class="card border-success border-opacity-25 mb-4">
      <div class="card-header bg-success bg-opacity-10 fw-semibold text-success">
        <i class="bi bi-basket-fill me-2"></i>Weight Details
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-6 col-md-3 text-center">
            <div class="border rounded py-3">
              <div class="fs-5 fw-bold"><?= number_format($bill['gross_weight_kg'] ?? 0, 2) ?> kg</div>
              <div class="text-muted small">Gross Weight</div>
            </div>
          </div>
          <div class="col-6 col-md-3 text-center">
            <div class="border rounded py-3">
              <div class="fs-5 fw-bold text-danger">-<?= number_format($bill['sack_weight_kg'] ?? 0, 2) ?> kg</div>
              <div class="text-muted small">Sack Weight</div>
            </div>
          </div>
          <div class="col-6 col-md-3 text-center">
            <div class="border rounded py-3">
              <div class="fs-5 fw-bold text-danger">-<?= number_format($bill['other_weight_deductions'] ?? 0, 2) ?> kg</div>
              <div class="text-muted small">Other Deductions</div>
            </div>
          </div>
          <div class="col-6 col-md-3 text-center">
            <div class="border rounded py-3" style="background:#f0fdf4;">
              <div class="fs-5 fw-bold text-success"><?= number_format($bill['net_weight_kg'] ?? 0, 2) ?> kg</div>
              <div class="text-muted small">Net Weight</div>
            </div>
          </div>
        </div>
        <div class="alert alert-light border mt-3 mb-0 small text-center py-2">
          <i class="bi bi-info-circle me-1"></i>
          Net Weight = Gross Weight &minus; Sack Weight &minus; Other Deductions
        </div>
      </div>
    </div>

    <!-- Financial Section -->
    <div class="card border-primary border-opacity-25 mb-4">
      <div class="card-header bg-primary bg-opacity-10 fw-semibold text-primary">
        <i class="bi bi-calculator me-2"></i>Financial Breakdown
      </div>
      <div class="card-body p-0">
        <table class="table table-sm mb-0">
          <tbody>
            <tr>
              <td class="text-muted ps-3">Rate per kg</td>
              <td class="text-end fw-semibold pe-3"><?= lkr($bill['rate_per_kg'] ?? 0) ?></td>
            </tr>
            <tr class="table-light">
              <td class="ps-3 fw-semibold">Gross Value
                <small class="text-muted fw-normal">(<?= number_format($bill['net_weight_kg'] ?? 0, 2) ?> kg × Rs. <?= number_format($bill['rate_per_kg'] ?? 0, 2) ?>)</small>
              </td>
              <td class="text-end fw-bold pe-3"><?= lkr($bill['gross_value'] ?? 0) ?></td>
            </tr>
            <?php if (($bill['fertilizer_deduction'] ?? 0) > 0): ?>
            <tr>
              <td class="text-muted ps-3">Fertilizer Deduction</td>
              <td class="text-end text-danger pe-3">- <?= lkr($bill['fertilizer_deduction']) ?></td>
            </tr>
            <?php endif; ?>
            <?php if (($bill['advance_deduction'] ?? 0) > 0): ?>
            <tr>
              <td class="text-muted ps-3">Advance Deduction</td>
              <td class="text-end text-danger pe-3">- <?= lkr($bill['advance_deduction']) ?></td>
            </tr>
            <?php endif; ?>
            <?php if (($bill['other_deduction_amount'] ?? 0) > 0): ?>
            <tr>
              <td class="text-muted ps-3">Other Deductions</td>
              <td class="text-end text-danger pe-3">- <?= lkr($bill['other_deduction_amount']) ?></td>
            </tr>
            <?php endif; ?>
            <tr>
              <td class="text-muted ps-3">Total Deductions</td>
              <td class="text-end text-danger pe-3">- <?= lkr($bill['total_deductions'] ?? 0) ?></td>
            </tr>
            <tr class="table-success fw-bold">
              <td class="ps-3 fs-6 text-success">Net Payable</td>
              <td class="text-end fs-6 text-success pe-3"><?= lkr($bill['net_payable'] ?? 0) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Payment Section -->
    <div class="card border-warning border-opacity-50 mb-4">
      <div class="card-header bg-warning bg-opacity-10 fw-semibold">
        <i class="bi bi-cash-coin me-2 text-warning"></i>Payment Status
      </div>
      <div class="card-body">
        <div class="row g-3">
          <div class="col-6 col-md-4 text-center">
            <div class="border rounded py-3">
              <div class="fs-5 fw-bold text-success"><?= lkr($bill['net_payable'] ?? 0) ?></div>
              <div class="text-muted small">Net Payable</div>
            </div>
          </div>
          <div class="col-6 col-md-4 text-center">
            <div class="border rounded py-3">
              <div class="fs-5 fw-bold text-primary"><?= lkr($bill['amount_paid'] ?? 0) ?></div>
              <div class="text-muted small">Amount Paid</div>
            </div>
          </div>
          <div class="col-6 col-md-4 text-center">
            <div class="border rounded py-3" style="<?= ($bill['outstanding_balance'] ?? 0) > 0 ? 'background:#fff5f5;' : 'background:#f0fdf4;' ?>">
              <div class="fs-5 fw-bold <?= ($bill['outstanding_balance'] ?? 0) > 0 ? 'text-danger' : 'text-success' ?>">
                <?= lkr($bill['outstanding_balance'] ?? 0) ?>
              </div>
              <div class="text-muted small">Outstanding Balance</div>
            </div>
          </div>
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 p-3 rounded"
             style="background:#f8f9fa;">
          <div class="fw-semibold">Payment Status</div>
          <span class="badge bg-<?= $bc ?> fs-6"><?= $btl ?></span>
        </div>

        <?php if ($bill['payment_notes'] ?? ''): ?>
        <div class="mt-3 p-3 border rounded bg-light small">
          <i class="bi bi-chat-left-text me-1 text-muted"></i>
          <strong>Notes:</strong> <?= htmlspecialchars($bill['payment_notes']) ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Action Buttons -->
    <div class="d-flex gap-2 flex-wrap no-print">
      <button class="btn btn-success" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Print Bill
      </button>
      <a href="<?= APP_URL ?>/pages/owner/bills.php" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left me-1"></i>Back to Bills
      </a>
      <a href="<?= APP_URL ?>/pages/owner/payments.php" class="btn btn-outline-primary">
        <i class="bi bi-cash-coin me-1"></i>View Payments
      </a>
    </div>

  </div><!-- /card-body -->
</div><!-- /card -->

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
