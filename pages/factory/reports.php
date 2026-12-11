<?php
$pageTitle  = 'Factory Reports';
$activePage = 'factory_reports';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Filters ──────────────────────────────────────────────────
$dateFrom = $_GET['date_from'] ?? date('Y-01-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$ownerId  = (int)($_GET['owner_id'] ?? 0);
$activeTab = $_GET['tab'] ?? 'production';

// ── CSV Export ───────────────────────────────────────────────
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $expType = $_GET['type'] ?? 'production';
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="' . $expType . '_report_' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');

    if ($expType === 'production') {
        fputcsv($out, ['Month', 'Deliveries', 'Gross Weight (kg)', 'Net Weight (kg)', 'Verified']);
        $rows = dbAll(
            "SELECT DATE_FORMAT(delivery_date,'%Y-%m') AS month, COUNT(*) AS deliveries,
                    COALESCE(SUM(gross_weight_kg),0) AS gross, COALESCE(SUM(net_weight_kg),0) AS net,
                    SUM(is_verified) AS verified
             FROM leaf_deliveries WHERE factory_id=? AND delivery_date BETWEEN ? AND ?
             GROUP BY month ORDER BY month",
            [$factId, $dateFrom, $dateTo]
        );
        foreach ($rows as $r) fputcsv($out, [$r['month'], $r['deliveries'], $r['gross'], $r['net'], $r['verified']]);
    } elseif ($expType === 'payment') {
        fputcsv($out, ['Date', 'Owner', 'Amount (Rs.)', 'Method', 'Bill Month', 'Reference']);
        $rows = dbAll(
            "SELECT p.payment_date, u.name, p.amount, p.payment_method, mb.bill_month, mb.bill_year, p.reference_no
             FROM payments p JOIN tea_owners own ON own.id=p.owner_id JOIN users u ON u.id=own.user_id
             LEFT JOIN monthly_bills mb ON mb.id=p.bill_id
             WHERE p.factory_id=? AND p.payment_date BETWEEN ? AND ?
             ORDER BY p.payment_date DESC",
            [$factId, $dateFrom, $dateTo]
        );
        foreach ($rows as $r) fputcsv($out, [$r['payment_date'], $r['name'], $r['amount'], $r['payment_method'], ($r['bill_month'] ? $r['bill_month'].'/'.$r['bill_year'] : ''), $r['reference_no']]);
    } elseif ($expType === 'fertilizer') {
        fputcsv($out, ['Date', 'Owner', 'Fertilizer', 'Qty (kg)', 'Unit Price', 'Total Price', 'Deducted from Bill']);
        $rows = dbAll(
            "SELECT fd.distribution_date, u.name, ft.name AS fert, fd.quantity_kg, fd.unit_price, fd.total_price, fd.deduct_from_bill
             FROM fertilizer_distribution fd JOIN tea_owners own ON own.id=fd.owner_id JOIN users u ON u.id=own.user_id
             JOIN fertilizer_types ft ON ft.id=fd.fertilizer_id
             WHERE fd.factory_id=? AND fd.distribution_date BETWEEN ? AND ?
             ORDER BY fd.distribution_date DESC",
            [$factId, $dateFrom, $dateTo]
        );
        foreach ($rows as $r) fputcsv($out, [$r['distribution_date'], $r['name'], $r['fert'], $r['quantity_kg'], $r['unit_price'], $r['total_price'], $r['deduct_from_bill'] ? 'Yes' : 'No']);
    } elseif ($expType === 'owner') {
        fputcsv($out, ['Owner', 'Deliveries', 'Gross (kg)', 'Net (kg)', 'Bills', 'Net Payable (Rs.)', 'Paid (Rs.)', 'Outstanding (Rs.)']);
        $rows = dbAll(
            "SELECT u.name, COUNT(ld.id) AS deliveries,
                    COALESCE(SUM(ld.gross_weight_kg),0) AS gross, COALESCE(SUM(ld.net_weight_kg),0) AS net
             FROM factory_owner fo JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id
             LEFT JOIN leaf_deliveries ld ON ld.owner_id=fo.owner_id AND ld.factory_id=fo.factory_id AND ld.delivery_date BETWEEN ? AND ?
             WHERE fo.factory_id=? AND fo.status='active'
             GROUP BY fo.owner_id, u.name ORDER BY u.name",
            [$dateFrom, $dateTo, $factId]
        );
        foreach ($rows as $r) {
            $bills = dbOne("SELECT COUNT(*) AS cnt, COALESCE(SUM(net_payable),0) AS np, COALESCE(SUM(amount_paid),0) AS ap, COALESCE(SUM(outstanding_balance),0) AS ob FROM monthly_bills WHERE factory_id=? AND owner_id=(SELECT id FROM tea_owners WHERE user_id=(SELECT id FROM users WHERE name=?))", [$factId, $r['name']]);
            fputcsv($out, [$r['name'], $r['deliveries'], $r['gross'], $r['net'], $bills['cnt'] ?? 0, $bills['np'] ?? 0, $bills['ap'] ?? 0, $bills['ob'] ?? 0]);
        }
    }
    fclose($out);
    exit();
}

// ── Report Data ──────────────────────────────────────────────
$ownersList = dbAll(
    "SELECT fo.owner_id, u.name, fo.owner_ref_number FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id
     WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name",
    [$factId]
);

$baseParams = [$factId, $dateFrom, $dateTo];
$ownerCond  = $ownerId ? ' AND ld.owner_id=?' : '';
if ($ownerId) $baseParams[] = $ownerId;

// 1. Production Report
$productionByMonth = dbAll(
    "SELECT DATE_FORMAT(delivery_date,'%Y-%m') AS month,
            DATE_FORMAT(delivery_date,'%b %Y') AS label,
            COUNT(*) AS deliveries,
            COALESCE(SUM(gross_weight_kg),0) AS gross,
            COALESCE(SUM(net_weight_kg),0) AS net,
            SUM(is_verified) AS verified
     FROM leaf_deliveries ld WHERE factory_id=? AND delivery_date BETWEEN ? AND ? $ownerCond
     GROUP BY month ORDER BY month",
    $baseParams
);

$productionByOwner = dbAll(
    "SELECT u.name AS owner_name, fo.owner_ref_number,
            COUNT(ld.id) AS deliveries,
            COALESCE(SUM(ld.gross_weight_kg),0) AS gross,
            COALESCE(SUM(ld.net_weight_kg),0) AS net
     FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id=fo.owner_id
     JOIN users u ON u.id=to2.user_id
     LEFT JOIN leaf_deliveries ld ON ld.owner_id=fo.owner_id AND ld.factory_id=fo.factory_id AND ld.delivery_date BETWEEN ? AND ?
     WHERE fo.factory_id=? AND fo.status='active'
     GROUP BY fo.owner_id, u.name, fo.owner_ref_number
     ORDER BY net DESC",
    [$dateFrom, $dateTo, $factId]
);

$prodTotals = [
    'deliveries' => array_sum(array_column($productionByMonth, 'deliveries')),
    'gross'      => array_sum(array_column($productionByMonth, 'gross')),
    'net'        => array_sum(array_column($productionByMonth, 'net')),
];

// 2. Payment Report
$paymentParams = [$factId, $dateFrom, $dateTo];
$payByMonth = dbAll(
    "SELECT DATE_FORMAT(payment_date,'%Y-%m') AS month,
            DATE_FORMAT(payment_date,'%b %Y') AS label,
            COUNT(*) AS count, COALESCE(SUM(amount),0) AS total
     FROM payments WHERE factory_id=? AND payment_date BETWEEN ? AND ?
     GROUP BY month ORDER BY month",
    $paymentParams
);

$payByMethod = dbAll(
    "SELECT payment_method, COUNT(*) AS count, COALESCE(SUM(amount),0) AS total
     FROM payments WHERE factory_id=? AND payment_date BETWEEN ? AND ?
     GROUP BY payment_method",
    $paymentParams
);

$payTotalPaid     = array_sum(array_column($payByMonth, 'total'));
$pendingBillsSum  = dbOne("SELECT COALESCE(SUM(outstanding_balance),0) AS t FROM monthly_bills WHERE factory_id=? AND payment_status!='paid'", [$factId])['t'] ?? 0;

// 3. Fertilizer Report
$fertByType = dbAll(
    "SELECT ft.name AS fertilizer_name, COUNT(*) AS distributions,
            COALESCE(SUM(fd.quantity_kg),0) AS qty, COALESCE(SUM(fd.total_price),0) AS total
     FROM fertilizer_distribution fd
     JOIN fertilizer_types ft ON ft.id=fd.fertilizer_id
     WHERE fd.factory_id=? AND fd.distribution_date BETWEEN ? AND ?
     GROUP BY ft.id, ft.name ORDER BY qty DESC",
    [$factId, $dateFrom, $dateTo]
);

$fertByOwner = dbAll(
    "SELECT u.name AS owner_name, COUNT(*) AS distributions,
            COALESCE(SUM(fd.quantity_kg),0) AS qty, COALESCE(SUM(fd.total_price),0) AS total
     FROM fertilizer_distribution fd
     JOIN tea_owners own ON own.id=fd.owner_id JOIN users u ON u.id=own.user_id
     WHERE fd.factory_id=? AND fd.distribution_date BETWEEN ? AND ?
     GROUP BY fd.owner_id, u.name ORDER BY qty DESC",
    [$factId, $dateFrom, $dateTo]
);

// 4. Owner Summary Report
$ownerSummary = dbAll(
    "SELECT u.name AS owner_name, fo.owner_ref_number,
            COUNT(DISTINCT ld.id) AS deliveries,
            COALESCE(SUM(ld.net_weight_kg),0) AS net_kg,
            COALESCE(mb_sum.net_payable,0) AS net_payable,
            COALESCE(mb_sum.amount_paid,0) AS amount_paid,
            COALESCE(mb_sum.outstanding,0) AS outstanding
     FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id=fo.owner_id
     JOIN users u ON u.id=to2.user_id
     LEFT JOIN leaf_deliveries ld ON ld.owner_id=fo.owner_id AND ld.factory_id=fo.factory_id AND ld.delivery_date BETWEEN ? AND ?
     LEFT JOIN (
         SELECT owner_id, SUM(net_payable) AS net_payable, SUM(amount_paid) AS amount_paid, SUM(outstanding_balance) AS outstanding
         FROM monthly_bills WHERE factory_id=?
         GROUP BY owner_id
     ) mb_sum ON mb_sum.owner_id=fo.owner_id
     WHERE fo.factory_id=? AND fo.status='active'
     GROUP BY fo.owner_id, u.name, fo.owner_ref_number
     ORDER BY net_kg DESC",
    [$dateFrom, $dateTo, $factId, $factId]
);
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-graph-up me-2 text-success"></i>Factory Reports</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Comprehensive production, payment and agricultural reports.
    </p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Filter Bar -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="row g-2 align-items-end">
      <input type="hidden" name="factory_id" value="<?= $factId ?>">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
      <div class="col-auto">
        <label class="form-label small mb-1">From</label>
        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars($dateFrom) ?>">
      </div>
      <div class="col-auto">
        <label class="form-label small mb-1">To</label>
        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars($dateTo) ?>">
      </div>
      <div class="col-auto">
        <label class="form-label small mb-1">Owner</label>
        <select name="owner_id" class="form-select form-select-sm" style="min-width:150px;">
          <option value="">All Owners</option>
          <?php foreach ($ownersList as $ow): ?>
          <option value="<?= $ow['owner_id'] ?>" <?= $ownerId==$ow['owner_id']?'selected':'' ?>>
            <?= htmlspecialchars($ow['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="?factory_id=<?= $factId ?>&tab=<?= $activeTab ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
      <div class="col-auto ms-auto">
        <div class="dropdown">
          <button class="btn btn-sm btn-outline-success dropdown-toggle" type="button" data-bs-toggle="dropdown">
            <i class="bi bi-download me-1"></i>Export CSV
          </button>
          <ul class="dropdown-menu">
            <li><a class="dropdown-item" href="?factory_id=<?= $factId ?>&export=csv&type=production&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>&owner_id=<?= $ownerId ?>">
              <i class="bi bi-basket me-2"></i>Production Report
            </a></li>
            <li><a class="dropdown-item" href="?factory_id=<?= $factId ?>&export=csv&type=payment&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>">
              <i class="bi bi-cash me-2"></i>Payment Report
            </a></li>
            <li><a class="dropdown-item" href="?factory_id=<?= $factId ?>&export=csv&type=fertilizer&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>">
              <i class="bi bi-bag me-2"></i>Fertilizer Report
            </a></li>
            <li><a class="dropdown-item" href="?factory_id=<?= $factId ?>&export=csv&type=owner&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>">
              <i class="bi bi-people me-2"></i>Owner Report
            </a></li>
          </ul>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Report Tabs -->
<ul class="nav nav-tabs mb-3" id="reportTabs">
  <li class="nav-item">
    <a class="nav-link <?= $activeTab==='production'?'active':'' ?>" data-bs-toggle="tab" href="#tabProduction">
      <i class="bi bi-basket me-1"></i>Production
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab==='payment'?'active':'' ?>" data-bs-toggle="tab" href="#tabPayment">
      <i class="bi bi-cash me-1"></i>Payments
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab==='fertilizer'?'active':'' ?>" data-bs-toggle="tab" href="#tabFertilizer">
      <i class="bi bi-bag me-1"></i>Fertilizer
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab==='owner'?'active':'' ?>" data-bs-toggle="tab" href="#tabOwner">
      <i class="bi bi-people me-1"></i>Owner Summary
    </a>
  </li>
</ul>

<div class="tab-content">

  <!-- ═══ Production Report ═══ -->
  <div class="tab-pane fade <?= $activeTab==='production'?'show active':'' ?>" id="tabProduction">
    <!-- Summary Stats -->
    <div class="row g-3 mb-3">
      <?php foreach ([
        ['Total Deliveries', $prodTotals['deliveries'], 'bi-truck',      'icon-bg-blue',  'text-primary'],
        ['Gross Weight',  number_format($prodTotals['gross'],1).' kg', 'bi-basket', 'icon-bg-green','text-green-dark'],
        ['Net Weight',    number_format($prodTotals['net'],1).' kg',   'bi-graph-up','icon-bg-teal',''],
      ] as [$label,$val,$icon,$bg,$tc]): ?>
      <div class="col-4">
        <div class="card stat-card p-3">
          <div class="d-flex align-items-center gap-3">
            <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
            <div><div class="stat-value <?= $tc ?>"><?= $val ?></div><div class="stat-label"><?= $label ?></div></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <!-- Chart -->
    <?php if (!empty($productionByMonth)): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-bar-chart-line me-2"></i>Monthly Net Weight (kg)</div>
      <div class="card-body">
        <div class="chart-container">
          <canvas id="productionChart"></canvas>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <!-- Monthly Table -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-calendar3 me-2"></i>Monthly Breakdown</div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Month</th><th class="text-end">Deliveries</th><th class="text-end">Gross (kg)</th><th class="text-end">Net (kg)</th><th class="text-end">Verified</th></tr>
          </thead>
          <tbody>
            <?php if (empty($productionByMonth)): ?>
            <tr><td colspan="5" class="text-center text-muted py-3">No data for selected period.</td></tr>
            <?php endif; ?>
            <?php foreach ($productionByMonth as $row): ?>
            <tr>
              <td class="fw-semibold"><?= htmlspecialchars($row['label']) ?></td>
              <td class="text-end"><?= $row['deliveries'] ?></td>
              <td class="text-end"><?= number_format($row['gross'], 2) ?></td>
              <td class="text-end fw-bold text-success"><?= number_format($row['net'], 2) ?></td>
              <td class="text-end"><span class="badge bg-success bg-opacity-75"><?= $row['verified'] ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <?php if (!empty($productionByMonth)): ?>
          <tfoot class="table-light fw-bold">
            <tr>
              <td>Total</td>
              <td class="text-end"><?= $prodTotals['deliveries'] ?></td>
              <td class="text-end"><?= number_format($prodTotals['gross'], 2) ?></td>
              <td class="text-end text-success"><?= number_format($prodTotals['net'], 2) ?></td>
              <td></td>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>

    <!-- Per-Owner Table -->
    <div class="card">
      <div class="card-header"><i class="bi bi-people me-2"></i>Per-Owner Summary</div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Owner</th><th>Ref No</th><th class="text-end">Deliveries</th><th class="text-end">Gross (kg)</th><th class="text-end">Net (kg)</th></tr>
          </thead>
          <tbody>
            <?php foreach ($productionByOwner as $row): ?>
            <tr>
              <td class="fw-semibold"><?= htmlspecialchars($row['owner_name']) ?></td>
              <td class="text-muted small"><?= htmlspecialchars($row['owner_ref_number'] ?? '—') ?></td>
              <td class="text-end"><?= $row['deliveries'] ?></td>
              <td class="text-end"><?= number_format($row['gross'], 2) ?></td>
              <td class="text-end fw-bold <?= $row['net'] > 0 ? 'text-success' : 'text-muted' ?>">
                <?= number_format($row['net'], 2) ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ═══ Payment Report ═══ -->
  <div class="tab-pane fade <?= $activeTab==='payment'?'show active':'' ?>" id="tabPayment">
    <div class="row g-3 mb-3">
      <?php foreach ([
        ['Total Paid',   lkr($payTotalPaid),    'bi-cash-coin',      'icon-bg-green',  'text-green-dark'],
        ['Transactions', array_sum(array_column($payByMonth,'count')), 'bi-receipt','icon-bg-blue','text-primary'],
        ['Pending Bills',lkr($pendingBillsSum),  'bi-hourglass-split','icon-bg-orange', 'text-warning'],
      ] as [$label,$val,$icon,$bg,$tc]): ?>
      <div class="col-4">
        <div class="card stat-card p-3">
          <div class="d-flex align-items-center gap-3">
            <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
            <div><div class="stat-value <?= $tc ?>"><?= $val ?></div><div class="stat-label"><?= $label ?></div></div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

    <?php if (!empty($payByMonth)): ?>
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-bar-chart me-2"></i>Monthly Payment Totals</div>
      <div class="card-body">
        <div class="chart-container"><canvas id="paymentChart"></canvas></div>
      </div>
    </div>
    <?php endif; ?>

    <div class="row g-3">
      <div class="col-12 col-md-7">
        <div class="card">
          <div class="card-header"><i class="bi bi-calendar3 me-2"></i>Monthly Payments</div>
          <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
              <thead class="table-light">
                <tr><th>Month</th><th class="text-end">Transactions</th><th class="text-end">Total Paid</th></tr>
              </thead>
              <tbody>
                <?php foreach ($payByMonth as $r): ?>
                <tr>
                  <td><?= htmlspecialchars($r['label']) ?></td>
                  <td class="text-end"><?= $r['count'] ?></td>
                  <td class="text-end fw-bold text-success"><?= lkr($r['total']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($payByMonth)): ?><tr><td colspan="3" class="text-center text-muted py-3">No payments.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-5">
        <div class="card">
          <div class="card-header"><i class="bi bi-pie-chart me-2"></i>By Payment Method</div>
          <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
              <thead class="table-light">
                <tr><th>Method</th><th class="text-end">Count</th><th class="text-end">Total</th></tr>
              </thead>
              <tbody>
                <?php foreach ($payByMethod as $r): ?>
                <tr>
                  <td><?= ucfirst(str_replace('_',' ',$r['payment_method'])) ?></td>
                  <td class="text-end"><?= $r['count'] ?></td>
                  <td class="text-end text-success fw-bold"><?= lkr($r['total']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($payByMethod)): ?><tr><td colspan="3" class="text-center text-muted py-3">No data.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ═══ Fertilizer Report ═══ -->
  <div class="tab-pane fade <?= $activeTab==='fertilizer'?'show active':'' ?>" id="tabFertilizer">
    <div class="row g-3">
      <div class="col-12 col-md-6">
        <div class="card">
          <div class="card-header"><i class="bi bi-bag-fill me-2"></i>By Fertilizer Type</div>
          <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
              <thead class="table-light">
                <tr><th>Fertilizer</th><th class="text-end">Distributions</th><th class="text-end">Qty (kg)</th><th class="text-end">Value</th></tr>
              </thead>
              <tbody>
                <?php foreach ($fertByType as $r): ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($r['fertilizer_name']) ?></td>
                  <td class="text-end"><?= $r['distributions'] ?></td>
                  <td class="text-end"><?= number_format($r['qty'], 2) ?></td>
                  <td class="text-end text-success"><?= lkr($r['total']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($fertByType)): ?><tr><td colspan="4" class="text-center text-muted py-3">No distributions.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <div class="col-12 col-md-6">
        <div class="card">
          <div class="card-header"><i class="bi bi-people me-2"></i>By Owner</div>
          <div class="table-responsive">
            <table class="table table-hover table-sm mb-0">
              <thead class="table-light">
                <tr><th>Owner</th><th class="text-end">Distributions</th><th class="text-end">Qty (kg)</th><th class="text-end">Value</th></tr>
              </thead>
              <tbody>
                <?php foreach ($fertByOwner as $r): ?>
                <tr>
                  <td class="fw-semibold"><?= htmlspecialchars($r['owner_name']) ?></td>
                  <td class="text-end"><?= $r['distributions'] ?></td>
                  <td class="text-end"><?= number_format($r['qty'], 2) ?></td>
                  <td class="text-end text-success"><?= lkr($r['total']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($fertByOwner)): ?><tr><td colspan="4" class="text-center text-muted py-3">No distributions.</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- ═══ Owner Summary Report ═══ -->
  <div class="tab-pane fade <?= $activeTab==='owner'?'show active':'' ?>" id="tabOwner">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-people me-2"></i>Owner Performance Summary</span>
        <span class="text-muted small"><?= date('d M', strtotime($dateFrom)) ?> – <?= date('d M Y', strtotime($dateTo)) ?></span>
      </div>
      <div class="table-responsive">
        <table class="table table-hover mb-0">
          <thead class="table-light">
            <tr>
              <th>Owner</th>
              <th>Ref No</th>
              <th class="text-end">Deliveries</th>
              <th class="text-end">Net Wt (kg)</th>
              <th class="text-end">Net Payable</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Outstanding</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($ownerSummary as $row): ?>
            <tr>
              <td class="fw-semibold"><?= htmlspecialchars($row['owner_name']) ?></td>
              <td class="text-muted small"><?= htmlspecialchars($row['owner_ref_number'] ?? '—') ?></td>
              <td class="text-end"><?= $row['deliveries'] ?></td>
              <td class="text-end fw-bold <?= $row['net_kg'] > 0 ? 'text-success' : 'text-muted' ?>">
                <?= number_format($row['net_kg'], 2) ?>
              </td>
              <td class="text-end"><?= lkr($row['net_payable']) ?></td>
              <td class="text-end text-primary"><?= lkr($row['amount_paid']) ?></td>
              <td class="text-end <?= $row['outstanding'] > 0 ? 'text-danger' : 'text-success' ?>">
                <?= lkr($row['outstanding']) ?>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($ownerSummary)): ?>
            <tr><td colspan="7" class="text-center text-muted py-4">No owner data found.</td></tr>
            <?php endif; ?>
          </tbody>
          <?php if (!empty($ownerSummary)): ?>
          <tfoot class="table-light fw-bold">
            <tr>
              <td colspan="3">Totals</td>
              <td class="text-end text-success"><?= number_format(array_sum(array_column($ownerSummary,'net_kg')), 2) ?> kg</td>
              <td class="text-end"><?= lkr(array_sum(array_column($ownerSummary,'net_payable'))) ?></td>
              <td class="text-end text-primary"><?= lkr(array_sum(array_column($ownerSummary,'amount_paid'))) ?></td>
              <td class="text-end text-danger"><?= lkr(array_sum(array_column($ownerSummary,'outstanding'))) ?></td>
            </tr>
          </tfoot>
          <?php endif; ?>
        </table>
      </div>
    </div>
  </div>

</div><!-- /tab-content -->

<script>
// ── Production Chart ──────────────────────────────────────────
<?php if (!empty($productionByMonth)): ?>
(function() {
  const labels = <?= json_encode(array_column($productionByMonth, 'label')) ?>;
  const gross  = <?= json_encode(array_map(fn($r) => round($r['gross'],2), $productionByMonth)) ?>;
  const net    = <?= json_encode(array_map(fn($r) => round($r['net'],2),   $productionByMonth)) ?>;

  new Chart(document.getElementById('productionChart'), {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [
        { label: 'Gross Weight (kg)', data: gross, backgroundColor: 'rgba(45,106,79,0.3)', borderColor: '#2d6a4f', borderWidth: 2 },
        { label: 'Net Weight (kg)',   data: net,   backgroundColor: 'rgba(45,106,79,0.8)', borderColor: '#1b4332', borderWidth: 2 },
      ]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { position: 'top' } },
      scales: { y: { beginAtZero: true, ticks: { callback: v => v.toLocaleString() + ' kg' } } }
    }
  });
})();
<?php endif; ?>

// ── Payment Chart ─────────────────────────────────────────────
<?php if (!empty($payByMonth)): ?>
(function() {
  const labels = <?= json_encode(array_column($payByMonth, 'label')) ?>;
  const totals = <?= json_encode(array_map(fn($r) => round($r['total'],2), $payByMonth)) ?>;

  new Chart(document.getElementById('paymentChart'), {
    type: 'bar',
    data: {
      labels: labels,
      datasets: [{ label: 'Total Paid (Rs.)', data: totals, backgroundColor: 'rgba(37,99,235,0.7)', borderColor: '#1d4ed8', borderWidth: 2 }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { position: 'top' } },
      scales: { y: { beginAtZero: true, ticks: { callback: v => 'Rs. ' + v.toLocaleString() } } }
    }
  });
})();
<?php endif; ?>

// Keep tab state on filter submit
document.querySelectorAll('#reportTabs .nav-link').forEach(tab => {
  tab.addEventListener('shown.bs.tab', e => {
    const href = e.target.getAttribute('href').replace('#tab','').toLowerCase();
    document.querySelector('[name="tab"]').value = href;
  });
});

// Activate correct tab from URL
document.addEventListener('DOMContentLoaded', () => {
  const tab = '<?= $activeTab ?>';
  const el  = document.querySelector(`#reportTabs [href="#tab${tab.charAt(0).toUpperCase()+tab.slice(1)}"]`);
  if (el) new bootstrap.Tab(el).show();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
