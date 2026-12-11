<?php
$pageTitle  = 'Bill Details';
$activePage = 'my_bills';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Owner', 'Admin');

$ownerId   = $currentUser['owner_id'];
$factoryId = (int)($_GET['factory_id'] ?? 0);
$month     = (int)($_GET['month']      ?? 0);
$year      = (int)($_GET['year']       ?? date('Y'));

if (!$factoryId || !$month) {
    header('Location: ' . APP_URL . '/pages/owner/bills.php'); exit();
}

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factoryId]);
$monthNames = [1=>'January',2=>'February',3=>'March',4=>'April',5=>'May',6=>'June',
               7=>'July',8=>'August',9=>'September',10=>'October',11=>'November',12=>'December'];

// Deliveries for this month
$deliveries = dbAll(
    "SELECT * FROM leaf_deliveries
     WHERE factory_id=? AND owner_id=?
       AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?
     ORDER BY delivery_date ASC",
    [$factoryId, $ownerId, $month, $year]
);

// Rate
$rateRow = dbOne(
    "SELECT rate_per_kg FROM tea_rates WHERE factory_id=?
       AND effective_date <= LAST_DAY(CONCAT(?,'-',?,'-01'))
     ORDER BY effective_date DESC LIMIT 1",
    [$factoryId, $year, str_pad($month,2,'0',STR_PAD_LEFT)]
);
$rate = (float)($rateRow['rate_per_kg'] ?? 0);

// Totals
$grossKg   = array_sum(array_column($deliveries, 'gross_weight_kg'));
$sackKg    = array_sum(array_column($deliveries, 'sack_weight_kg'));
$otherKg   = array_sum(array_column($deliveries, 'other_deductions'));
$netKg     = array_sum(array_column($deliveries, 'net_weight_kg'));
$grossVal  = $netKg * $rate;

// Deductions
$fertDeduct = (float)(dbOne(
    "SELECT COALESCE(SUM(total_price),0) AS t FROM fertilizer_distribution
     WHERE factory_id=? AND owner_id=? AND MONTH(distribution_date)=? AND YEAR(distribution_date)=? AND deduct_from_bill=1",
    [$factoryId,$ownerId,$month,$year])['t'] ?? 0);

$creditDeduct = (float)(dbOne(
    "SELECT COALESCE(SUM(outstanding),0) AS t FROM owner_credit_items
     WHERE factory_id=? AND owner_id=? AND MONTH(transaction_date)=? AND YEAR(transaction_date)=? AND status!='paid'",
    [$factoryId,$ownerId,$month,$year])['t'] ?? 0);

$advDeduct = (float)(dbOne(
    "SELECT COALESCE(SUM(advance_amount),0) AS t FROM owner_cash_advances
     WHERE factory_id=? AND owner_id=? AND MONTH(advance_date)=? AND YEAR(advance_date)=? AND status!='fully_repaid'",
    [$factoryId,$ownerId,$month,$year])['t'] ?? 0);

$totalDeduct = $fertDeduct + $creditDeduct + $advDeduct;
$netPayable  = max(0, $grossVal - $totalDeduct);

$paid = (float)(dbOne(
    "SELECT COALESCE(SUM(amount),0) AS t FROM payments
     WHERE factory_id=? AND owner_id=? AND MONTH(payment_date)=? AND YEAR(payment_date)=?",
    [$factoryId,$ownerId,$month,$year])['t'] ?? 0);

$outstanding = max(0, $netPayable - $paid);
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/owner/bills.php">Monthly Bills</a></li>
    <li class="breadcrumb-item active"><?= $monthNames[$month] ?> <?= $year ?></li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-receipt text-success me-2"></i>
      <?= $monthNames[$month] ?> <?= $year ?> – <?= htmlspecialchars($factory['name'] ?? '') ?>
    </h4>
    <span class="badge bg-secondary">
      <i class="bi bi-calculator me-1"></i>Estimated Bill (from delivery records)
    </span>
  </div>
  <div class="d-flex gap-2">
    <button onclick="window.print()" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-printer me-1"></i>Print
    </button>
    <a href="<?= APP_URL ?>/pages/owner/bills.php" class="btn btn-sm btn-outline-secondary">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
  </div>
</div>

<div id="printArea">
<!-- Bill Summary Card -->
<div class="card mb-3">
  <div class="card-header d-flex justify-content-between align-items-center"
       style="background:linear-gradient(135deg,#0f2419,#2d6a4f);color:#fff;">
    <div>
      <div class="fw-bold fs-5">🍃 Tea Leaf Payment Statement</div>
      <div class="opacity-75 small"><?= $monthNames[$month] ?> <?= $year ?></div>
    </div>
    <div class="text-end">
      <div class="fw-bold"><?= htmlspecialchars($factory['name'] ?? '') ?></div>
      <div class="opacity-75 small"><?= htmlspecialchars($factory['address'] ?? '') ?></div>
    </div>
  </div>
  <div class="card-body">
    <div class="row g-4">
      <!-- Weight Section -->
      <div class="col-12 col-md-5">
        <h6 class="fw-bold text-muted small text-uppercase mb-3">
          <i class="bi bi-basket me-1"></i>Weight Summary
        </h6>
        <table class="table table-sm mb-0">
          <tr>
            <td class="text-muted">Total Deliveries</td>
            <td class="text-end fw-semibold"><?= count($deliveries) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Gross Weight</td>
            <td class="text-end"><?= number_format($grossKg,2) ?> kg</td>
          </tr>
          <tr>
            <td class="text-muted">Sack Weight</td>
            <td class="text-end text-danger">- <?= number_format($sackKg,2) ?> kg</td>
          </tr>
          <tr>
            <td class="text-muted">Other Deductions</td>
            <td class="text-end text-danger">- <?= number_format($otherKg,2) ?> kg</td>
          </tr>
          <tr class="table-success fw-bold">
            <td>Net Accepted Weight</td>
            <td class="text-end"><?= number_format($netKg,2) ?> kg</td>
          </tr>
        </table>
      </div>
      <!-- Financial Section -->
      <div class="col-12 col-md-7">
        <h6 class="fw-bold text-muted small text-uppercase mb-3">
          <i class="bi bi-cash-stack me-1"></i>Financial Summary
        </h6>
        <table class="table table-sm mb-0">
          <tr>
            <td class="text-muted">Tea Leaf Rate</td>
            <td class="text-end">Rs. <?= number_format($rate,2) ?> / kg</td>
          </tr>
          <tr>
            <td class="text-muted">Gross Tea Value</td>
            <td class="text-end"><?= lkr($grossVal) ?></td>
          </tr>
          <?php if ($fertDeduct > 0): ?>
          <tr>
            <td class="text-muted"><i class="bi bi-dash-circle text-danger me-1"></i>Fertilizer</td>
            <td class="text-end text-danger">- <?= lkr($fertDeduct) ?></td>
          </tr>
          <?php endif; ?>
          <?php if ($creditDeduct > 0): ?>
          <tr>
            <td class="text-muted"><i class="bi bi-dash-circle text-danger me-1"></i>Credit Items</td>
            <td class="text-end text-danger">- <?= lkr($creditDeduct) ?></td>
          </tr>
          <?php endif; ?>
          <?php if ($advDeduct > 0): ?>
          <tr>
            <td class="text-muted"><i class="bi bi-dash-circle text-danger me-1"></i>Advance Adj.</td>
            <td class="text-end text-danger">- <?= lkr($advDeduct) ?></td>
          </tr>
          <?php endif; ?>
          <?php if ($totalDeduct > 0): ?>
          <tr class="table-warning">
            <td class="fw-semibold">Total Deductions</td>
            <td class="text-end fw-semibold text-danger">- <?= lkr($totalDeduct) ?></td>
          </tr>
          <?php endif; ?>
          <tr class="table-success fw-bold fs-6">
            <td>Net Payable</td>
            <td class="text-end text-success"><?= lkr($netPayable) ?></td>
          </tr>
          <tr>
            <td class="text-muted">Amount Paid</td>
            <td class="text-end text-primary">- <?= lkr($paid) ?></td>
          </tr>
          <tr class="<?= $outstanding > 0 ? 'table-danger' : 'table-success' ?> fw-bold">
            <td>Outstanding Balance</td>
            <td class="text-end <?= $outstanding > 0 ? 'text-danger' : 'text-success' ?>">
              <?= lkr($outstanding) ?>
            </td>
          </tr>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Delivery Records -->
<div class="card">
  <div class="card-header fw-bold">
    <i class="bi bi-truck text-success me-2"></i>Delivery Records
    <span class="badge bg-success ms-2"><?= count($deliveries) ?></span>
  </div>
  <?php if (empty($deliveries)): ?>
  <div class="card-body text-center text-muted py-4">No deliveries this month.</div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-sm table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>Date</th>
          <th class="text-end">Gross (kg)</th>
          <th class="text-end">Sack (kg)</th>
          <th class="text-end">Other (kg)</th>
          <th class="text-end text-success">Net (kg)</th>
          <th class="text-center">Verified</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($deliveries as $i => $d): ?>
        <tr>
          <td class="text-muted"><?= $i+1 ?></td>
          <td><?= date('d M Y', strtotime($d['delivery_date'])) ?></td>
          <td class="text-end"><?= number_format($d['gross_weight_kg'],2) ?></td>
          <td class="text-end text-danger"><?= number_format($d['sack_weight_kg'],2) ?></td>
          <td class="text-end text-danger"><?= number_format($d['other_deductions'],2) ?></td>
          <td class="text-end fw-bold text-success"><?= number_format($d['net_weight_kg'],2) ?></td>
          <td class="text-center">
            <?php if ($d['is_verified']): ?>
            <i class="bi bi-check-circle-fill text-success"></i>
            <?php else: ?>
            <i class="bi bi-clock text-warning" title="Pending verification"></i>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-light fw-semibold">
        <tr>
          <td colspan="2" class="text-end">Total:</td>
          <td class="text-end"><?= number_format($grossKg,2) ?></td>
          <td class="text-end text-danger"><?= number_format($sackKg,2) ?></td>
          <td class="text-end text-danger"><?= number_format($otherKg,2) ?></td>
          <td class="text-end text-success"><?= number_format($netKg,2) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>
</div><!-- end printArea -->

<style>
@media print {
  #sidebar,#topbar,nav.breadcrumb,.page-header .btn,
  .btn,.card-header .badge { display:none !important; }
  #printArea .card { box-shadow:none !important; border:1px solid #ddd !important; }
  body { background:white !important; }
}
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
