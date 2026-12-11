<?php
$pageTitle  = 'Monthly Bills';
$activePage = 'my_bills';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Owner', 'Admin');

$ownerId   = $currentUser['owner_id'];
$factoryId = (int)($_GET['factory_id'] ?? 0);
$viewYear  = (int)($_GET['year'] ?? date('Y'));

$monthNames = [
    1=>'January',2=>'February',3=>'March',4=>'April',
    5=>'May',6=>'June',7=>'July',8=>'August',
    9=>'September',10=>'October',11=>'November',12=>'December'
];

// ── Owner's connected factories ───────────────────────────
$myFactories = dbAll(
    "SELECT fo.factory_id, f.name, f.factory_code
     FROM factory_owner fo
     JOIN factories f ON f.id = fo.factory_id
     WHERE fo.owner_id = ? AND fo.status = 'active'
     ORDER BY f.name",
    [$ownerId]
);

// ── Existing bills in DB ──────────────────────────────────
$billsFromDB = dbAll(
    "SELECT mb.*, f.name AS factory_name
     FROM monthly_bills mb
     JOIN factories f ON f.id = mb.factory_id
     WHERE mb.owner_id = ?" .
    ($factoryId ? " AND mb.factory_id = $factoryId" : "") .
    " AND mb.bill_year = $viewYear
     ORDER BY mb.bill_month DESC",
    [$ownerId]
);

// Index DB bills by factory+month for quick lookup
$dbBillIndex = [];
foreach ($billsFromDB as $b) {
    $dbBillIndex[$b['factory_id'] . '_' . $b['bill_month']] = $b;
}

// ── Build monthly summary from deliveries (all months this year) ──
$deliverySummary = dbAll(
    "SELECT
        ld.factory_id,
        f.name AS factory_name,
        MONTH(ld.delivery_date) AS bill_month,
        YEAR(ld.delivery_date)  AS bill_year,
        COUNT(*) AS delivery_count,
        SUM(ld.gross_weight_kg)  AS gross_kg,
        SUM(ld.sack_weight_kg)   AS sack_kg,
        SUM(ld.other_deductions) AS other_deduct_kg,
        SUM(ld.net_weight_kg)    AS net_kg
     FROM leaf_deliveries ld
     JOIN factories f ON f.id = ld.factory_id
     WHERE ld.owner_id = ?
       AND YEAR(ld.delivery_date) = ?
     " . ($factoryId ? " AND ld.factory_id = $factoryId" : "") . "
     GROUP BY ld.factory_id, MONTH(ld.delivery_date), YEAR(ld.delivery_date)
     ORDER BY bill_month DESC, f.name",
    [$ownerId, $viewYear]
);

// ── Build combined records list ───────────────────────────
// Merge DB bills + delivery summaries
$allRecords = [];

// Add delivery-based summaries
foreach ($deliverySummary as $ds) {
    $key = $ds['factory_id'] . '_' . $ds['bill_month'];
    $dbBill = $dbBillIndex[$key] ?? null;

    // Get current rate for this factory
    $rateRow = dbOne(
        "SELECT rate_per_kg FROM tea_rates
         WHERE factory_id = ?
           AND effective_date <= LAST_DAY(CONCAT(?, '-', ?, '-01'))
         ORDER BY effective_date DESC LIMIT 1",
        [$ds['factory_id'], $ds['bill_year'], str_pad($ds['bill_month'],2,'0',STR_PAD_LEFT)]
    );
    $rate = (float)($rateRow['rate_per_kg'] ?? 0);

    // Fertilizer deductions
    $fertDeduct = (float)(dbOne(
        "SELECT COALESCE(SUM(total_price),0) AS t
         FROM fertilizer_distribution
         WHERE factory_id=? AND owner_id=?
           AND MONTH(distribution_date)=? AND YEAR(distribution_date)=?
           AND deduct_from_bill=1",
        [$ds['factory_id'], $ownerId, $ds['bill_month'], $ds['bill_year']]
    )['t'] ?? 0);

    // Credit deductions (outstanding items)
    $creditDeduct = (float)(dbOne(
        "SELECT COALESCE(SUM(outstanding),0) AS t
         FROM owner_credit_items
         WHERE factory_id=? AND owner_id=?
           AND MONTH(transaction_date)=? AND YEAR(transaction_date)=?
           AND status != 'paid'",
        [$ds['factory_id'], $ownerId, $ds['bill_month'], $ds['bill_year']]
    )['t'] ?? 0);

    // Cash advance adjustments
    $advDeduct = (float)(dbOne(
        "SELECT COALESCE(SUM(advance_amount),0) AS t
         FROM owner_cash_advances
         WHERE factory_id=? AND owner_id=?
           AND MONTH(advance_date)=? AND YEAR(advance_date)=?
           AND status != 'fully_repaid'",
        [$ds['factory_id'], $ownerId, $ds['bill_month'], $ds['bill_year']]
    )['t'] ?? 0);

    $netKg       = (float)$ds['net_kg'];
    $grossValue  = $netKg * $rate;
    $totalDeduct = $fertDeduct + $creditDeduct + $advDeduct;
    $netPayable  = max(0, $grossValue - $totalDeduct);

    // Payments made
    $paid = (float)(dbOne(
        "SELECT COALESCE(SUM(amount),0) AS t FROM payments
         WHERE factory_id=? AND owner_id=?
           AND MONTH(payment_date)=? AND YEAR(payment_date)=?",
        [$ds['factory_id'], $ownerId, $ds['bill_month'], $ds['bill_year']]
    )['t'] ?? 0);

    $outstanding = max(0, $netPayable - $paid);
    $status = $netPayable <= 0 ? 'fully_paid'
            : ($paid <= 0 ? 'pending'
            : ($outstanding <= 0 ? 'fully_paid' : 'partially_paid'));

    // Use DB bill if exists, otherwise use calculated
    if ($dbBill) {
        $allRecords[] = array_merge($ds, [
            'source'           => 'official',
            'bill_id'          => $dbBill['id'],
            'rate_per_kg'      => $dbBill['rate_per_kg'],
            'gross_tea_value'  => $dbBill['gross_tea_value'],
            'fertilizer_deduction' => $dbBill['fertilizer_deduction'],
            'credit_deduction' => $dbBill['credit_deduction'],
            'advance_adjustment'=> $dbBill['advance_adjustment'],
            'total_deductions' => $dbBill['total_deductions'],
            'net_payable'      => $dbBill['net_payable'],
            'amount_paid'      => $dbBill['amount_paid'],
            'outstanding_balance' => $dbBill['outstanding_balance'],
            'payment_status'   => $dbBill['payment_status'],
            'is_finalized'     => $dbBill['is_finalized'],
        ]);
    } else {
        $allRecords[] = [
            'source'           => 'calculated',
            'bill_id'          => null,
            'factory_id'       => $ds['factory_id'],
            'factory_name'     => $ds['factory_name'],
            'bill_month'       => $ds['bill_month'],
            'bill_year'        => $ds['bill_year'],
            'delivery_count'   => $ds['delivery_count'],
            'gross_kg'         => $ds['gross_kg'],
            'sack_kg'          => $ds['sack_kg'],
            'other_deduct_kg'  => $ds['other_deduct_kg'],
            'net_weight_kg'    => $netKg,
            'rate_per_kg'      => $rate,
            'gross_tea_value'  => $grossValue,
            'fertilizer_deduction' => $fertDeduct,
            'credit_deduction' => $creditDeduct,
            'advance_adjustment'=> $advDeduct,
            'total_deductions' => $totalDeduct,
            'net_payable'      => $netPayable,
            'amount_paid'      => $paid,
            'outstanding_balance' => $outstanding,
            'payment_status'   => $status,
            'is_finalized'     => 0,
        ];
    }
}

// If no deliveries but DB bills exist — add remaining DB bills
foreach ($billsFromDB as $b) {
    $key = $b['factory_id'] . '_' . $b['bill_month'];
    $found = false;
    foreach ($allRecords as $r) {
        if ($r['factory_id'] == $b['factory_id'] && $r['bill_month'] == $b['bill_month']) {
            $found = true; break;
        }
    }
    if (!$found) {
        $allRecords[] = array_merge($b, ['source'=>'official','bill_id'=>$b['id']]);
    }
}

// Sort by month desc
usort($allRecords, fn($a,$b) => $b['bill_month'] - $a['bill_month']);

// Stats
$totalPayable    = array_sum(array_column($allRecords, 'net_payable'));
$totalPaid       = array_sum(array_column($allRecords, 'amount_paid'));
$totalOutstanding= array_sum(array_column($allRecords, 'outstanding_balance'));
$pendingCount    = count(array_filter($allRecords, fn($r) => in_array($r['payment_status'],['pending','partially_paid'])));
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-receipt text-success me-2"></i>Monthly Bills</h4>
    <p class="text-muted mb-0">Tea leaf payment bills from all connected factories</p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-receipt"></i></div>
        <div>
          <div class="stat-value text-primary"><?= count($allRecords) ?></div>
          <div class="stat-label">Total Bills</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-cash-coin"></i></div>
        <div>
          <div class="stat-value text-success" style="font-size:1.1rem;"><?= lkr($totalPaid) ?></div>
          <div class="stat-label">Total Paid</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-hourglass-split"></i></div>
        <div>
          <div class="stat-value text-warning"><?= $pendingCount ?></div>
          <div class="stat-label">Pending Bills</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-red"><i class="bi bi-exclamation-circle"></i></div>
        <div>
          <div class="stat-value text-danger" style="font-size:1.1rem;"><?= lkr($totalOutstanding) ?></div>
          <div class="stat-label">Outstanding</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
      <div>
        <label class="form-label small fw-semibold mb-1">Year</label>
        <select name="year" class="form-select form-select-sm" style="width:110px;">
          <?php for ($y = date('Y'); $y >= date('Y')-3; $y--): ?>
          <option value="<?= $y ?>" <?= $viewYear==$y?'selected':'' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div>
        <label class="form-label small fw-semibold mb-1">Factory</label>
        <select name="factory_id" class="form-select form-select-sm">
          <option value="">All Factories</option>
          <?php foreach ($myFactories as $mf): ?>
          <option value="<?= $mf['factory_id'] ?>" <?= $factoryId==$mf['factory_id']?'selected':'' ?>>
            <?= htmlspecialchars($mf['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-flex gap-1 align-self-end">
        <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= APP_URL ?>/pages/owner/bills.php" class="btn btn-outline-secondary btn-sm">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Bills Table -->
<?php if (empty($allRecords)): ?>
<div class="card">
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-receipt fs-2 d-block mb-2 opacity-25"></i>
    No delivery records found for <?= $viewYear ?>.
    <?php if ($factoryId): ?>
    <br><a href="<?= APP_URL ?>/pages/owner/bills.php?year=<?= $viewYear ?>">Show all factories</a>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>

<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span class="fw-bold"><i class="bi bi-table text-success me-2"></i>Bill Records – <?= $viewYear ?></span>
    <span class="badge bg-success"><?= count($allRecords) ?> record(s)</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Month</th>
          <th>Factory</th>
          <th class="text-end">Deliveries</th>
          <th class="text-end">Net Wt (kg)</th>
          <th class="text-end">Rate</th>
          <th class="text-end">Gross Value</th>
          <th class="text-end">Deductions</th>
          <th class="text-end text-success">Net Payable</th>
          <th class="text-end text-primary">Paid</th>
          <th class="text-end text-danger">Outstanding</th>
          <th class="text-center">Status</th>
          <th class="text-center">Type</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($allRecords as $b):
          $stBadge = ['pending'=>'warning text-dark','partially_paid'=>'info','fully_paid'=>'success'];
          $stLabel = ['pending'=>'Pending','partially_paid'=>'Partial','fully_paid'=>'Paid'];
          $st = $b['payment_status'] ?? 'pending';
          $outstanding = (float)($b['outstanding_balance'] ?? 0);
        ?>
        <tr>
          <td class="fw-semibold">
            <?= $monthNames[(int)$b['bill_month']] ?? $b['bill_month'] ?>
            <span class="text-muted small"><?= $b['bill_year'] ?></span>
          </td>
          <td><?= htmlspecialchars($b['factory_name']) ?></td>
          <td class="text-end text-muted small"><?= $b['delivery_count'] ?? '—' ?></td>
          <td class="text-end fw-semibold"><?= number_format($b['net_weight_kg'] ?? 0, 2) ?></td>
          <td class="text-end small">
            <?= $b['rate_per_kg'] > 0 ? 'Rs.'.number_format($b['rate_per_kg'],2) : '<span class="text-muted">—</span>' ?>
          </td>
          <td class="text-end"><?= lkr($b['gross_tea_value'] ?? 0) ?></td>
          <td class="text-end text-danger small">
            <?= ($b['total_deductions'] ?? 0) > 0 ? '-'.lkr($b['total_deductions']) : '<span class="text-muted">—</span>' ?>
          </td>
          <td class="text-end fw-bold text-success"><?= lkr($b['net_payable'] ?? 0) ?></td>
          <td class="text-end text-primary"><?= lkr($b['amount_paid'] ?? 0) ?></td>
          <td class="text-end fw-bold <?= $outstanding > 0 ? 'text-danger' : 'text-success' ?>">
            <?= lkr($outstanding) ?>
          </td>
          <td class="text-center">
            <span class="badge bg-<?= $stBadge[$st] ?? 'secondary' ?>">
              <?= $stLabel[$st] ?? ucfirst($st) ?>
            </span>
          </td>
          <td class="text-center">
            <?php if (($b['source'] ?? '') === 'official'): ?>
            <span class="badge bg-success bg-opacity-75" title="Finalized by factory">
              <i class="bi bi-check-circle me-1"></i>Official
            </span>
            <?php else: ?>
            <span class="badge bg-secondary bg-opacity-50 text-dark" title="Calculated from deliveries">
              <i class="bi bi-calculator me-1"></i>Estimated
            </span>
            <?php endif; ?>
          </td>
          <td class="text-center">
            <?php if (!empty($b['bill_id'])): ?>
            <a href="<?= APP_URL ?>/pages/owner/view_bill.php?id=<?= $b['bill_id'] ?>"
               class="btn btn-xs btn-outline-success">
              <i class="bi bi-eye me-1"></i>View
            </a>
            <?php else: ?>
            <a href="<?= APP_URL ?>/pages/owner/bill_detail.php?factory_id=<?= $b['factory_id'] ?>&month=<?= $b['bill_month'] ?>&year=<?= $b['bill_year'] ?>"
               class="btn btn-xs btn-outline-secondary">
              <i class="bi bi-eye me-1"></i>Details
            </a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-light fw-semibold">
        <tr>
          <td colspan="7" class="text-end px-3">Year Total:</td>
          <td class="text-end text-success"><?= lkr($totalPayable) ?></td>
          <td class="text-end text-primary"><?= lkr($totalPaid) ?></td>
          <td class="text-end text-danger"><?= lkr($totalOutstanding) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</div>

<!-- Info Note -->
<div class="mt-3 d-flex gap-3 small text-muted flex-wrap">
  <span>
    <span class="badge bg-success bg-opacity-75 me-1"><i class="bi bi-check-circle"></i> Official</span>
    Bill generated and finalized by factory
  </span>
  <span>
    <span class="badge bg-secondary bg-opacity-50 text-dark me-1"><i class="bi bi-calculator"></i> Estimated</span>
    Calculated from your delivery records (pending official bill)
  </span>
</div>
<?php endif; ?>

<style>.btn-xs{padding:3px 8px;font-size:12px;}</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
