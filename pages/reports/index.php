<?php
$pageTitle  = 'Reports';
$activePage = 'reports';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'FactoryAdmin', 'Owner');

$role    = $currentUser['role'];
$userId  = $currentUser['id'];
$ownerId = $currentUser['owner_id']   ?? null;
$factId  = $currentUser['factory_id'] ?? null;

// ── Filters ───────────────────────────────────────────────
$reportType = $_GET['type']      ?? 'delivery';
$dateFrom   = $_GET['date_from'] ?? date('Y-m-01');
$dateTo     = $_GET['date_to']   ?? date('Y-m-d');
$selFactory = (int)($_GET['factory_id'] ?? ($factId ?? 0));
$selOwner   = (int)($_GET['owner_id']   ?? ($ownerId ?? 0));
$export     = $_GET['export']    ?? '';

// ── Available factories / owners for filters ─────────────
if ($role === 'Admin') {
    $factories = dbAll("SELECT id, name FROM factories WHERE is_active=1 ORDER BY name");
    $owners    = dbAll("SELECT o.id, u.name FROM tea_owners o JOIN users u ON u.id=o.user_id ORDER BY u.name");
} elseif ($role === 'FactoryAdmin') {
    $factories = dbAll("SELECT id, name FROM factories WHERE id=?", [$factId]);
    $selFactory = $factId;
    $owners    = dbAll("SELECT o.id, u.name FROM factory_owner fo JOIN tea_owners o ON o.id=fo.owner_id JOIN users u ON u.id=o.user_id WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name", [$factId]);
} else {
    // Owner
    $factories = dbAll("SELECT f.id, f.name FROM factory_owner fo JOIN factories f ON f.id=fo.factory_id WHERE fo.owner_id=? AND fo.status='active' ORDER BY f.name", [$ownerId]);
    $owners    = [];
    $selOwner  = $ownerId;
}

// ── Build query params base ───────────────────────────────
$reportData    = [];
$reportTitle   = '';
$reportHeaders = [];
$summary       = [];

// ── REPORT TYPES ─────────────────────────────────────────

// 1. Tea Leaf Delivery Report
if ($reportType === 'delivery') {
    $reportTitle   = '🍃 Tea Leaf Delivery Report';
    $reportHeaders = ['Date','Factory','Owner','Ref No','Gross (kg)','Sack (kg)','Other Deduct','Net (kg)','Verified'];

    $where  = 'ld.delivery_date BETWEEN ? AND ?';
    $params = [$dateFrom, $dateTo];
    if ($selFactory) { $where .= ' AND ld.factory_id=?'; $params[] = $selFactory; }
    if ($selOwner)   { $where .= ' AND ld.owner_id=?';   $params[] = $selOwner;   }
    if ($role === 'Owner') { $where .= ' AND ld.owner_id=?'; $params[] = $ownerId; }

    $reportData = dbAll(
        "SELECT ld.delivery_date, f.name AS factory, u.name AS owner,
                fo.owner_ref_number, ld.gross_weight_kg, ld.sack_weight_kg,
                ld.other_deductions, ld.net_weight_kg,
                IF(ld.is_verified,'Yes','No') AS verified
         FROM leaf_deliveries ld
         JOIN factories f    ON f.id  = ld.factory_id
         JOIN tea_owners o   ON o.id  = ld.owner_id
         JOIN users u        ON u.id  = o.user_id
         LEFT JOIN factory_owner fo ON fo.factory_id=ld.factory_id AND fo.owner_id=ld.owner_id
         WHERE $where
         ORDER BY ld.delivery_date DESC, ld.id DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total Deliveries' => count($reportData),
            'Total Gross (kg)' => number_format(array_sum(array_column($reportData,'gross_weight_kg')), 2),
            'Total Net (kg)'   => number_format(array_sum(array_column($reportData,'net_weight_kg')), 2),
            'Total Deductions' => number_format(
                array_sum(array_column($reportData,'sack_weight_kg')) +
                array_sum(array_column($reportData,'other_deductions')), 2
            ) . ' kg',
        ];
    }
}

// 2. Monthly Bill Report
elseif ($reportType === 'billing') {
    $reportTitle   = '🧾 Monthly Bill Report';
    $reportHeaders = ['Month','Year','Factory','Owner','Net Wt (kg)','Rate (Rs.)','Gross Value','Deductions','Net Payable','Paid','Outstanding','Status'];

    $where  = '1=1';
    $params = [];
    if ($selFactory) { $where .= ' AND mb.factory_id=?'; $params[] = $selFactory; }
    if ($selOwner)   { $where .= ' AND mb.owner_id=?';   $params[] = $selOwner;   }
    if ($role === 'Owner') { $where .= ' AND mb.owner_id=?'; $params[] = $ownerId; }

    // Date filter on bill year/month
    $fromY = date('Y', strtotime($dateFrom)); $fromM = date('n', strtotime($dateFrom));
    $toY   = date('Y', strtotime($dateTo));   $toM   = date('n', strtotime($dateTo));
    $where .= " AND (mb.bill_year*100+mb.bill_month) BETWEEN ? AND ?";
    $params[] = $fromY * 100 + $fromM;
    $params[] = $toY * 100 + $toM;

    $reportData = dbAll(
        "SELECT mb.bill_month, mb.bill_year, f.name AS factory, u.name AS owner,
                mb.net_weight_kg, mb.rate_per_kg, mb.gross_tea_value,
                mb.total_deductions, mb.net_payable, mb.amount_paid,
                mb.outstanding_balance, mb.payment_status
         FROM monthly_bills mb
         JOIN factories f  ON f.id  = mb.factory_id
         JOIN tea_owners o ON o.id  = mb.owner_id
         JOIN users u      ON u.id  = o.user_id
         WHERE $where
         ORDER BY mb.bill_year DESC, mb.bill_month DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total Bills'        => count($reportData),
            'Total Net Wt (kg)'  => number_format(array_sum(array_column($reportData,'net_weight_kg')), 2),
            'Total Value (Rs.)'  => 'Rs. '.number_format(array_sum(array_column($reportData,'gross_tea_value')), 2),
            'Total Payable (Rs.)'=> 'Rs. '.number_format(array_sum(array_column($reportData,'net_payable')), 2),
            'Total Paid (Rs.)'   => 'Rs. '.number_format(array_sum(array_column($reportData,'amount_paid')), 2),
            'Outstanding (Rs.)'  => 'Rs. '.number_format(array_sum(array_column($reportData,'outstanding_balance')), 2),
        ];
    }
}

// 3. Payment Report
elseif ($reportType === 'payment') {
    $reportTitle   = '💰 Payment Report';
    $reportHeaders = ['Date','Factory','Owner','Amount (Rs.)','Method','Reference','Bill Month'];

    $where  = 'p.payment_date BETWEEN ? AND ?';
    $params = [$dateFrom, $dateTo];
    if ($selFactory) { $where .= ' AND p.factory_id=?'; $params[] = $selFactory; }
    if ($selOwner)   { $where .= ' AND p.owner_id=?';   $params[] = $selOwner; }
    if ($role === 'Owner') { $where .= ' AND p.owner_id=?'; $params[] = $ownerId; }

    $reportData = dbAll(
        "SELECT p.payment_date, f.name AS factory, u.name AS owner,
                p.amount, p.payment_method, p.reference_no,
                CONCAT(mb.bill_month,'/',mb.bill_year) AS bill_period
         FROM payments p
         JOIN factories f   ON f.id  = p.factory_id
         JOIN tea_owners o  ON o.id  = p.owner_id
         JOIN users u       ON u.id  = o.user_id
         LEFT JOIN monthly_bills mb ON mb.id = p.bill_id
         WHERE $where
         ORDER BY p.payment_date DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total Payments'    => count($reportData),
            'Total Amount (Rs.)'=> 'Rs. '.number_format(array_sum(array_column($reportData,'amount')), 2),
        ];
    }
}

// 4. Fertilizer Distribution Report
elseif ($reportType === 'fertilizer') {
    $reportTitle   = '🌿 Fertilizer Distribution Report';
    $reportHeaders = ['Date','Factory','Owner','Fertilizer','Qty (kg)','Bags','Unit Price (Rs.)','Total (Rs.)','Deduct from Bill'];

    $where  = 'fd.distribution_date BETWEEN ? AND ?';
    $params = [$dateFrom, $dateTo];
    if ($selFactory) { $where .= ' AND fd.factory_id=?'; $params[] = $selFactory; }
    if ($selOwner)   { $where .= ' AND fd.owner_id=?';   $params[] = $selOwner; }
    if ($role === 'Owner') { $where .= ' AND fd.owner_id=?'; $params[] = $ownerId; }

    $reportData = dbAll(
        "SELECT fd.distribution_date, f.name AS factory, u.name AS owner,
                ft.name AS fertilizer, fd.quantity_kg, fd.bags_count,
                fd.unit_price, fd.total_price,
                IF(fd.deduct_from_bill,'Yes','No') AS deduct
         FROM fertilizer_distribution fd
         JOIN factories f      ON f.id  = fd.factory_id
         JOIN tea_owners o     ON o.id  = fd.owner_id
         JOIN users u          ON u.id  = o.user_id
         JOIN fertilizer_types ft ON ft.id = fd.fertilizer_id
         WHERE $where
         ORDER BY fd.distribution_date DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total Distributions' => count($reportData),
            'Total Qty (kg)'      => number_format(array_sum(array_column($reportData,'quantity_kg')), 2),
            'Total Value (Rs.)'   => 'Rs. '.number_format(array_sum(array_column($reportData,'total_price')), 2),
        ];
    }
}

// 5. Disease Reports
elseif ($reportType === 'disease') {
    $reportTitle   = '🐛 Disease Report';
    $reportHeaders = ['Date','Owner','Plantation','Disease','Severity','Status','Responses'];

    $where  = 'dr.report_date BETWEEN ? AND ?';
    $params = [$dateFrom, $dateTo];
    if ($selOwner) { $where .= ' AND dr.owner_id=?'; $params[] = $selOwner; }
    if ($role === 'Owner') { $where .= ' AND dr.owner_id=?'; $params[] = $ownerId; }

    $reportData = dbAll(
        "SELECT dr.report_date, u.name AS owner, p.name AS plantation,
                dc.name AS disease, dr.severity, dr.status,
                (SELECT COUNT(*) FROM officer_responses orr WHERE orr.report_id=dr.id) AS responses
         FROM disease_reports dr
         JOIN tea_owners o  ON o.id  = dr.owner_id
         JOIN users u       ON u.id  = o.user_id
         LEFT JOIN plantations p ON p.id = dr.plantation_id
         LEFT JOIN disease_categories dc ON dc.id = dr.disease_category_id
         WHERE $where
         ORDER BY dr.report_date DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total Reports' => count($reportData),
            'High Severity' => count(array_filter($reportData, fn($r) => $r['severity']==='high')),
            'Resolved'      => count(array_filter($reportData, fn($r) => in_array($r['status'],['resolved','closed']))),
            'Pending'       => count(array_filter($reportData, fn($r) => in_array($r['status'],['submitted','under_review']))),
        ];
    }
}

// 6. Complaint Report
elseif ($reportType === 'complaint') {
    $reportTitle   = '📢 Complaint Report';
    $reportHeaders = ['Date','Factory','Owner','Category','Subject','Status'];

    $where  = 'oc.created_at BETWEEN ? AND ?';
    $params = [$dateFrom.' 00:00:00', $dateTo.' 23:59:59'];
    if ($selFactory) { $where .= ' AND oc.factory_id=?'; $params[] = $selFactory; }
    if ($selOwner)   { $where .= ' AND oc.owner_id=?';   $params[] = $selOwner; }
    if ($role === 'Owner') { $where .= ' AND oc.owner_id=?'; $params[] = $ownerId; }

    $reportData = dbAll(
        "SELECT DATE(oc.created_at) AS date, f.name AS factory, u.name AS owner,
                oc.category, oc.subject, oc.status
         FROM owner_complaints oc
         JOIN factories f  ON f.id  = oc.factory_id
         JOIN tea_owners o ON o.id  = oc.owner_id
         JOIN users u      ON u.id  = o.user_id
         WHERE $where
         ORDER BY oc.created_at DESC",
        $params
    );

    if (!empty($reportData)) {
        $summary = [
            'Total' => count($reportData),
            'Resolved' => count(array_filter($reportData, fn($r) => in_array($r['status'],['resolved','closed']))),
            'Open'     => count(array_filter($reportData, fn($r) => in_array($r['status'],['submitted','under_investigation']))),
        ];
    }
}

// ── CSV Export ────────────────────────────────────────────
if ($export === 'csv' && !empty($reportData)) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.preg_replace('/[^a-z0-9]/i','_',$reportType).'_report_'.date('Y-m-d').'.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, $reportHeaders);
    foreach ($reportData as $row) fputcsv($out, array_values($row));
    fclose($out);
    exit();
}

// ── Report type config ────────────────────────────────────
$reportTypes = [
    'delivery'   => ['🍃', 'Deliveries',   'success'],
    'billing'    => ['🧾', 'Monthly Bills', 'primary'],
    'payment'    => ['💰', 'Payments',      'warning'],
    'fertilizer' => ['🌿', 'Fertilizer',    'info'],
    'disease'    => ['🐛', 'Disease',       'danger'],
    'complaint'  => ['📢', 'Complaints',    'secondary'],
];
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-file-earmark-bar-graph text-primary me-2"></i>Reports</h4>
    <p class="text-muted mb-0">Generate, view and export system reports</p>
  </div>
  <?php if (!empty($reportData)): ?>
  <div class="d-flex gap-2">
    <a href="?type=<?= $reportType ?>&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>&factory_id=<?= $selFactory ?>&owner_id=<?= $selOwner ?>&export=csv"
       class="btn btn-success btn-sm">
      <i class="bi bi-file-earmark-spreadsheet me-1"></i>Export CSV
    </a>
    <button class="btn btn-danger btn-sm" onclick="window.print()">
      <i class="bi bi-printer me-1"></i>Print / PDF
    </button>
  </div>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Report Type Selector -->
<div class="card mb-3">
  <div class="card-body py-2">
    <div class="d-flex flex-wrap gap-2">
      <?php foreach ($reportTypes as $t => [$icon, $label, $color]):
        // Owner cannot see complaint report (they have their own page)
        if ($role === 'Owner' && $t === 'complaint') continue;
      ?>
      <a href="?type=<?= $t ?>&date_from=<?= $dateFrom ?>&date_to=<?= $dateTo ?>"
         class="btn btn-sm <?= $reportType===$t ? "btn-$color" : "btn-outline-$color" ?>">
        <?= $icon ?> <?= $label ?>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Filters -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
      <input type="hidden" name="type" value="<?= $reportType ?>">

      <div>
        <label class="form-label small mb-1 fw-semibold">From</label>
        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $dateFrom ?>">
      </div>
      <div>
        <label class="form-label small mb-1 fw-semibold">To</label>
        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $dateTo ?>">
      </div>

      <?php if ($role !== 'Owner' && !empty($factories)): ?>
      <div>
        <label class="form-label small mb-1 fw-semibold">Factory</label>
        <select name="factory_id" class="form-select form-select-sm" style="min-width:160px;">
          <option value="">All Factories</option>
          <?php foreach ($factories as $fac): ?>
          <option value="<?= $fac['id'] ?>" <?= $selFactory==$fac['id']?'selected':'' ?>><?= htmlspecialchars($fac['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <?php if ($role !== 'Owner' && !empty($owners)): ?>
      <div>
        <label class="form-label small mb-1 fw-semibold">Owner</label>
        <select name="owner_id" class="form-select form-select-sm" style="min-width:160px;">
          <option value="">All Owners</option>
          <?php foreach ($owners as $ow): ?>
          <option value="<?= $ow['id'] ?>" <?= $selOwner==$ow['id']?'selected':'' ?>><?= htmlspecialchars($ow['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>

      <div class="d-flex gap-1 align-self-end">
        <button type="submit" class="btn btn-sm btn-primary">
          <i class="bi bi-funnel me-1"></i>Generate
        </button>
        <a href="?type=<?= $reportType ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Report Results -->
<div class="card" id="printArea">
  <!-- Header -->
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span class="fw-bold"><?= $reportTitle ?></span>
    <span class="text-muted small">
      <?= date('d M Y', strtotime($dateFrom)) ?> – <?= date('d M Y', strtotime($dateTo)) ?>
      &nbsp;|&nbsp; <?= count($reportData) ?> record(s)
    </span>
  </div>

  <?php if (empty($reportData)): ?>
  <div class="card-body text-center text-muted py-5">
    <i class="bi bi-file-earmark fs-2 d-block mb-2 opacity-25"></i>
    No data found. Try adjusting the filters.
  </div>

  <?php else: ?>

  <!-- Summary Bar -->
  <?php if (!empty($summary)): ?>
  <div class="card-body py-2 border-bottom bg-light d-flex flex-wrap gap-4">
    <?php foreach ($summary as $key => $val): ?>
    <div class="small"><strong><?= $key ?>:</strong> <?= $val ?></div>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>

  <!-- Table -->
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0 align-middle">
      <thead class="table-light">
        <tr>
          <?php foreach ($reportHeaders as $h): ?>
          <th><?= $h ?></th>
          <?php endforeach; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($reportData as $row):
          $cells = array_values($row);
        ?>
        <tr>
          <?php foreach ($cells as $i => $val): ?>
          <?php
            // Format date
            if ($i === 0 && preg_match('/^\d{4}-\d{2}-\d{2}/', $val ?? ''))
              $val = date('d M Y', strtotime($val));

            // Delivery report: Net weight highlight (index 7)
            if ($reportType === 'delivery' && $i === 7):
          ?>
            <td class="fw-bold text-success"><?= number_format((float)$val, 2) ?> kg</td>

          <?php // Billing: payment_status (index 11)
          elseif ($reportType === 'billing' && $i === 11):
            $bsc = ['pending'=>'warning text-dark','partially_paid'=>'info','fully_paid'=>'success'];
            $bsl = ['pending'=>'Pending','partially_paid'=>'Partial','fully_paid'=>'Paid'];
          ?>
            <td><span class="badge bg-<?= $bsc[$val??'pending']??'secondary' ?>"><?= $bsl[$val??'pending']??ucfirst($val) ?></span></td>

          <?php // Billing: currency columns (gross_tea_value=6, total_deductions=7, net_payable=8, amount_paid=9, outstanding=10)
          elseif ($reportType === 'billing' && in_array($i, [5,6,7,8,9,10])):
          ?>
            <td class="<?= $i===10 && $val>0 ? 'text-danger fw-semibold' : ($i===9?'text-success':'') ?>">
              Rs. <?= number_format((float)$val, 2) ?>
            </td>

          <?php // Payment: amount
          elseif ($reportType === 'payment' && $i === 3):
          ?>
            <td class="fw-bold text-success">Rs. <?= number_format((float)$val, 2) ?></td>

          <?php // Fertilizer: total_price (index 7)
          elseif ($reportType === 'fertilizer' && in_array($i, [6,7])):
          ?>
            <td>Rs. <?= number_format((float)$val, 2) ?></td>

          <?php // Disease: severity (index 3)
          elseif ($reportType === 'disease' && $i === 3):
            $sc = ['high'=>'danger','medium'=>'warning text-dark','low'=>'success'];
          ?>
            <td><span class="badge bg-<?= $sc[$val??'low']??'secondary' ?>"><?= ucfirst($val??'—') ?></span></td>

          <?php // Disease: status (index 4)
          elseif ($reportType === 'disease' && $i === 4):
            $ss = ['submitted'=>'warning text-dark','under_review'=>'info text-dark','response_provided'=>'primary','resolved'=>'success','closed'=>'secondary'];
          ?>
            <td><span class="badge bg-<?= $ss[$val??'submitted']??'secondary' ?>"><?= ucfirst(str_replace('_',' ',$val??'—')) ?></span></td>

          <?php // Complaint: category (index 3)
          elseif ($reportType === 'complaint' && $i === 3):
            $cats = ['tea_quality'=>'Tea Quality','weight_dispute'=>'Weight Dispute','payment_issue'=>'Payment','fertilizer_issue'=>'Fertilizer','credit_issue'=>'Credit','service_issue'=>'Service','other'=>'Other'];
          ?>
            <td><span class="badge bg-secondary bg-opacity-75"><?= $cats[$val??'other']??ucfirst($val) ?></span></td>

          <?php // Complaint: status (index 5)
          elseif ($reportType === 'complaint' && $i === 5):
            $cst = ['submitted'=>'warning text-dark','under_investigation'=>'info','response_provided'=>'primary','resolved'=>'success','rejected'=>'danger','closed'=>'secondary'];
          ?>
            <td><span class="badge bg-<?= $cst[$val??'submitted']??'secondary' ?>"><?= ucfirst(str_replace('_',' ',$val??'—')) ?></span></td>

          <?php else: ?>
            <td><?= htmlspecialchars($val ?? '—') ?></td>
          <?php endif; ?>
          <?php endforeach; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>

      <!-- Total Footer Row -->
      <?php if ($reportType === 'delivery'): ?>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="4" class="text-end">Total:</td>
          <td><?= number_format(array_sum(array_column($reportData,'gross_weight_kg')), 2) ?> kg</td>
          <td><?= number_format(array_sum(array_column($reportData,'sack_weight_kg')), 2) ?> kg</td>
          <td><?= number_format(array_sum(array_column($reportData,'other_deductions')), 2) ?> kg</td>
          <td><?= number_format(array_sum(array_column($reportData,'net_weight_kg')), 2) ?> kg</td>
          <td></td>
        </tr>
      </tfoot>
      <?php elseif ($reportType === 'payment'): ?>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="3" class="text-end">Total:</td>
          <td>Rs. <?= number_format(array_sum(array_column($reportData,'amount')), 2) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
      <?php elseif ($reportType === 'fertilizer'): ?>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="4" class="text-end">Total:</td>
          <td><?= number_format(array_sum(array_column($reportData,'quantity_kg')), 2) ?> kg</td>
          <td></td>
          <td></td>
          <td>Rs. <?= number_format(array_sum(array_column($reportData,'total_price')), 2) ?></td>
          <td></td>
        </tr>
      </tfoot>
      <?php endif; ?>

    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Print CSS -->
<style>
@media print {
  #sidebar, #page-content-wrapper > nav, .page-header .btn,
  .card:not(#printArea), form, .btn { display: none !important; }
  #printArea { box-shadow: none !important; border: 1px solid #dee2e6 !important; }
  body { background: white !important; }
  #page-content-wrapper { margin: 0 !important; }
}
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
