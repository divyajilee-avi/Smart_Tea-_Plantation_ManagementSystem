<?php
$pageTitle  = 'Dashboard';
$activePage = 'dashboard';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role      = $currentUser['role'];
$userId    = $currentUser['id'];
$ownerId   = $currentUser['owner_id']   ?? null;
$factId    = $currentUser['factory_id'] ?? null;
$curMonth  = (int)date('n');
$curYear   = (int)date('Y');
$monthNames= ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];

// ── Helpers ──────────────────────────────────────────────────
function kpiCard(string $label, $value, string $icon, string $iconBg, string $valueColor = '', string $suffix = ''): void {
    echo '<div class="col-6 col-md-4 col-xl-2">
      <div class="card h-100 p-3 kpi-card">
        <div class="d-flex align-items-center gap-3">
          <div class="kpi-icon '.$iconBg.'"><i class="bi '.$icon.'"></i></div>
          <div>
            <div class="kpi-value '.($valueColor ?: '').'">'.$value.($suffix ? '<span class="kpi-suffix">'.$suffix.'</span>' : '').'</div>
            <div class="kpi-label">'.$label.'</div>
          </div>
        </div>
      </div>
    </div>';
}

// ── ADMIN DATA ───────────────────────────────────────────────
if ($role === 'Admin') {
    $totalFactories  = (int)(dbOne("SELECT COUNT(*) c FROM factories WHERE is_active=1")['c'] ?? 0);
    $totalOwners     = (int)(dbOne("SELECT COUNT(*) c FROM tea_owners")['c'] ?? 0);
    $totalUsers      = (int)(dbOne("SELECT COUNT(*) c FROM users")['c'] ?? 0);
    $openComplaints  = (int)(dbOne("SELECT COUNT(*) c FROM owner_complaints WHERE status IN ('submitted','under_investigation')")['c'] ?? 0);
    $monthDeliveries = (int)(dbOne("SELECT COUNT(*) c FROM leaf_deliveries WHERE MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$curMonth,$curYear])['c'] ?? 0);
    $monthKg         = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$curMonth,$curYear])['s'] ?? 0);
    $monthPayments   = (float)(dbOne("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE MONTH(payment_date)=? AND YEAR(payment_date)=?", [$curMonth,$curYear])['s'] ?? 0);
    $pendingBills    = (int)(dbOne("SELECT COUNT(*) c FROM monthly_bills WHERE payment_status='pending'")['c'] ?? 0);
    $openDiseases    = (int)(dbOne("SELECT COUNT(*) c FROM disease_reports WHERE status IN ('submitted','under_review')")['c'] ?? 0);
    $totalPlantations= (int)(dbOne("SELECT COUNT(*) c FROM plantations")['c'] ?? 0);

    // Chart data — last 6 months kg
    $chartLabels = $chartKg = $chartPayments = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = $curMonth - $i; $y = $curYear;
        if ($m <= 0) { $m += 12; $y--; }
        $chartLabels[]  = $monthNames[$m-1];
        $chartKg[]      = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$m,$y])['s'] ?? 0);
        $chartPayments[]= (float)(dbOne("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE MONTH(payment_date)=? AND YEAR(payment_date)=?", [$m,$y])['s'] ?? 0);
    }

    // Factory summary
    $factorySummary = dbAll(
        "SELECT f.name, f.district,
                COUNT(DISTINCT fo.owner_id) AS owners,
                COALESCE(SUM(CASE WHEN MONTH(ld.delivery_date)=MONTH(NOW()) AND YEAR(ld.delivery_date)=YEAR(NOW()) THEN ld.net_weight_kg END),0) AS month_kg,
                COALESCE(SUM(CASE WHEN MONTH(p.payment_date)=MONTH(NOW()) AND YEAR(p.payment_date)=YEAR(NOW()) THEN p.amount END),0) AS month_paid
         FROM factories f
         LEFT JOIN factory_owner fo ON fo.factory_id=f.id AND fo.status='active'
         LEFT JOIN leaf_deliveries ld ON ld.factory_id=f.id
         LEFT JOIN payments p ON p.factory_id=f.id
         WHERE f.is_active=1
         GROUP BY f.id ORDER BY month_kg DESC"
    );

    // Recent deliveries
    $recentDeliveries = dbAll(
        "SELECT ld.delivery_date, ld.net_weight_kg, u.name AS owner_name, f.name AS factory_name
         FROM leaf_deliveries ld
         JOIN tea_owners own ON own.id=ld.owner_id
         JOIN users u ON u.id=own.user_id
         JOIN factories f ON f.id=ld.factory_id
         ORDER BY ld.created_at DESC LIMIT 8"
    );

    // Audit logs
    $auditLogs = dbAll(
        "SELECT al.action, al.module, al.description, al.created_at, u.name AS user_name
         FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id
         ORDER BY al.created_at DESC LIMIT 8"
    );

    // Open complaints list
    $complaintList = dbAll(
        "SELECT oc.subject, oc.category, oc.status, oc.created_at, u.name AS owner_name, f.name AS factory_name
         FROM owner_complaints oc
         JOIN tea_owners own ON own.id=oc.owner_id
         JOIN users u ON u.id=own.user_id
         JOIN factories f ON f.id=oc.factory_id
         WHERE oc.status IN ('submitted','under_investigation')
         ORDER BY oc.created_at DESC LIMIT 5"
    );
}

// ── FACTORY ADMIN DATA ───────────────────────────────────────
if ($role === 'FactoryAdmin' && $factId) {
    $factory         = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);
    $totalOwners     = (int)(dbOne("SELECT COUNT(*) c FROM factory_owner WHERE factory_id=? AND status='active'", [$factId])['c'] ?? 0);
    $monthDeliveries = (int)(dbOne("SELECT COUNT(*) c FROM leaf_deliveries WHERE factory_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$factId,$curMonth,$curYear])['c'] ?? 0);
    $todayKg         = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE factory_id=? AND delivery_date=CURDATE()", [$factId])['s'] ?? 0);
    $monthKg         = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE factory_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$factId,$curMonth,$curYear])['s'] ?? 0);
    $monthPayments   = (float)(dbOne("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE factory_id=? AND MONTH(payment_date)=? AND YEAR(payment_date)=?", [$factId,$curMonth,$curYear])['s'] ?? 0);
    $pendingBills    = (int)(dbOne("SELECT COUNT(*) c FROM monthly_bills WHERE factory_id=? AND payment_status='pending'", [$factId])['c'] ?? 0);
    $openComplaints  = (int)(dbOne("SELECT COUNT(*) c FROM owner_complaints WHERE factory_id=? AND status IN ('submitted','under_investigation')", [$factId])['c'] ?? 0);
    $pendingFert     = (int)(dbOne("SELECT COUNT(*) c FROM fertilizer_requests WHERE factory_id=? AND status='pending'", [$factId])['c'] ?? 0);
    $curRate         = dbOne("SELECT rate_per_kg FROM tea_rates WHERE factory_id=? AND effective_date<=CURDATE() ORDER BY effective_date DESC LIMIT 1", [$factId]);

    $chartLabels = $chartKg = $chartPayments = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = $curMonth - $i; $y = $curYear;
        if ($m <= 0) { $m += 12; $y--; }
        $chartLabels[]  = $monthNames[$m-1];
        $chartKg[]      = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE factory_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$factId,$m,$y])['s'] ?? 0);
        $chartPayments[]= (float)(dbOne("SELECT COALESCE(SUM(amount),0) s FROM payments WHERE factory_id=? AND MONTH(payment_date)=? AND YEAR(payment_date)=?", [$factId,$m,$y])['s'] ?? 0);
    }

    $topOwners = dbAll(
        "SELECT u.name, COALESCE(SUM(ld.net_weight_kg),0) AS total_kg
         FROM leaf_deliveries ld JOIN tea_owners own ON own.id=ld.owner_id JOIN users u ON u.id=own.user_id
         WHERE ld.factory_id=? AND MONTH(ld.delivery_date)=? AND YEAR(ld.delivery_date)=?
         GROUP BY own.id ORDER BY total_kg DESC LIMIT 5", [$factId,$curMonth,$curYear]
    );

    $recentDeliveries = dbAll(
        "SELECT ld.delivery_date, ld.net_weight_kg, u.name AS owner_name
         FROM leaf_deliveries ld JOIN tea_owners own ON own.id=ld.owner_id JOIN users u ON u.id=own.user_id
         WHERE ld.factory_id=? ORDER BY ld.created_at DESC LIMIT 8", [$factId]
    );
}

// ── OWNER DATA ───────────────────────────────────────────────
if ($role === 'Owner' && $ownerId) {
    $myFactories     = dbAll("SELECT f.*, fo.owner_ref_number FROM factory_owner fo JOIN factories f ON f.id=fo.factory_id WHERE fo.owner_id=? AND fo.status='active'", [$ownerId]);
    $monthKg         = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE owner_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$ownerId,$curMonth,$curYear])['s'] ?? 0);
    $totalPlantations= (int)(dbOne("SELECT COUNT(*) c FROM plantations WHERE owner_id=?", [$ownerId])['c'] ?? 0);
    $pendingBills    = (int)(dbOne("SELECT COUNT(*) c FROM monthly_bills WHERE owner_id=? AND payment_status='pending'", [$ownerId])['c'] ?? 0);
    $outstandingBal  = (float)(dbOne("SELECT COALESCE(SUM(outstanding_balance),0) s FROM monthly_bills WHERE owner_id=?", [$ownerId])['s'] ?? 0);
    $openComplaints  = (int)(dbOne("SELECT COUNT(*) c FROM owner_complaints WHERE owner_id=? AND status NOT IN ('resolved','closed','rejected')", [$ownerId])['c'] ?? 0);

    $recentDeliveries = dbAll(
        "SELECT ld.*, f.name AS factory_name FROM leaf_deliveries ld JOIN factories f ON f.id=ld.factory_id
         WHERE ld.owner_id=? ORDER BY ld.delivery_date DESC LIMIT 8", [$ownerId]
    );

    $chartLabels = $chartKg = [];
    for ($i = 5; $i >= 0; $i--) {
        $m = $curMonth - $i; $y = $curYear;
        if ($m <= 0) { $m += 12; $y--; }
        $chartLabels[] = $monthNames[$m-1];
        $chartKg[]     = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE owner_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?", [$ownerId,$m,$y])['s'] ?? 0);
    }
}

// ── AGRI OFFICER ─────────────────────────────────────────────
if ($role === 'AgriculturalOfficer') {

    // Handle respond POST directly from dashboard
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'respond') {
        $reportId   = (int)$_POST['report_id'];
        $verified   = trim($_POST['disease_verified']            ?? '');
        $treatment  = trim($_POST['treatment_recommendation']    ?? '');
        $fertilizer = trim($_POST['fertilizer_recommendation']   ?? '');
        $notes      = trim($_POST['response_notes']              ?? '');
        $newStatus  = $_POST['new_status']                        ?? 'response_provided';

        if ($reportId) {
            dbExec(
                "INSERT INTO officer_responses
                    (report_id, officer_user_id, disease_verified,
                     treatment_recommendation, fertilizer_recommendation,
                     response_notes, responded_at)
                 VALUES (?, ?, ?, ?, ?, ?, NOW())",
                [$reportId, $userId,
                 $verified    ?: null,
                 $treatment   ?: null,
                 $fertilizer  ?: null,
                 $notes       ?: null]
            );
            dbExec("UPDATE disease_reports SET status=? WHERE id=?", [$newStatus, $reportId]);

            // Notify owner
            $rpt = dbOne(
                "SELECT dr.owner_id, u.id AS uid, u.name AS oname
                 FROM disease_reports dr
                 JOIN tea_owners own ON own.id = dr.owner_id
                 JOIN users u ON u.id = own.user_id
                 WHERE dr.id = ?", [$reportId]
            );
            if ($rpt) {
                notify($rpt['uid'], 'disease',
                    'Expert Response Received',
                    "An agricultural officer has responded to your disease report.",
                    APP_URL . '/pages/disease/view.php?id=' . $reportId
                );
            }
            logAudit('UPDATE', 'disease', $reportId, "Officer responded, status → $newStatus");
            flash('success', 'Response submitted successfully.');
        }
        header('Location: ' . APP_URL . '/pages/dashboard/index.php');
        exit();
    }

    $pendingReports = dbAll(
        "SELECT dr.*, u.name AS owner_name, dc.name AS disease_name, p.name AS plantation_name
         FROM disease_reports dr
         JOIN tea_owners own ON own.id=dr.owner_id
         JOIN users u ON u.id=own.user_id
         LEFT JOIN disease_categories dc ON dc.id=dr.disease_category_id
         LEFT JOIN plantations p ON p.id=dr.plantation_id
         WHERE dr.status IN ('submitted','under_review')
         ORDER BY
           CASE dr.severity WHEN 'high' THEN 1 WHEN 'medium' THEN 2 ELSE 3 END,
           dr.report_date DESC
         LIMIT 15"
    );
    $myResponses  = (int)(dbOne("SELECT COUNT(*) c FROM officer_responses WHERE officer_user_id=?", [$userId])['c'] ?? 0);
    $totalReports = (int)(dbOne("SELECT COUNT(*) c FROM disease_reports")['c'] ?? 0);
    $highSeverity = (int)(dbOne("SELECT COUNT(*) c FROM disease_reports WHERE severity='high' AND status NOT IN ('resolved','closed')")['c'] ?? 0);
    $resolvedCount= (int)(dbOne("SELECT COUNT(*) c FROM disease_reports WHERE status IN ('resolved','closed')")['c'] ?? 0);
}
?>

<!-- ═══════════════════════════════════════════════════
     PAGE HEADER
══════════════════════════════════════════════════ -->
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
  <div>
    <h4 class="fw-bold mb-1" style="color:#0f2419;">
      <?php
      $icons = ['Admin'=>'👑','Owner'=>'🏢','FactoryAdmin'=>'🏭','AgriculturalOfficer'=>'🌱'];
      echo ($icons[$role] ?? '🍃') . ' ';
      if ($role === 'FactoryAdmin') echo htmlspecialchars($factory['name'] ?? 'Factory') . ' Dashboard';
      else echo $role . ' Dashboard';
      ?>
    </h4>
    <p class="text-muted mb-0 small">
      Welcome back, <strong><?= htmlspecialchars($currentUser['name']) ?></strong> &nbsp;·&nbsp;
      <?= date('l, d F Y') ?>
    </p>
  </div>
  <div class="d-flex gap-2">
    <?php if ($role === 'Admin'): ?>
      <a href="<?= APP_URL ?>/pages/users/index.php"       class="btn btn-sm btn-outline-primary"><i class="bi bi-person-plus me-1"></i>Add User</a>
      <a href="<?= APP_URL ?>/pages/factory/index.php"     class="btn btn-sm btn-success"><i class="bi bi-building me-1"></i>Factories</a>
    <?php elseif ($role === 'FactoryAdmin'): ?>
      <a href="<?= APP_URL ?>/pages/factory/collections.php" class="btn btn-sm btn-success"><i class="bi bi-plus me-1"></i>Record Delivery</a>
      <a href="<?= APP_URL ?>/pages/factory/billing.php"     class="btn btn-sm btn-primary"><i class="bi bi-receipt me-1"></i>Generate Bill</a>
    <?php elseif ($role === 'Owner'): ?>
      <a href="<?= APP_URL ?>/pages/owner/deliveries.php"   class="btn btn-sm btn-success"><i class="bi bi-truck me-1"></i>My Deliveries</a>
      <a href="<?= APP_URL ?>/pages/owner/bills.php"         class="btn btn-sm btn-primary"><i class="bi bi-receipt me-1"></i>My Bills</a>
    <?php endif; ?>
  </div>
</div>

<?php showFlash(); ?>

<?php /* ══════════ ADMIN ══════════ */ if ($role === 'Admin'): ?>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
  <?php
  kpiCard('Active Factories',   $totalFactories,              'bi-building-fill',          'kpi-bg-green',  'kpi-green');
  kpiCard('Tea Land Owners',    $totalOwners,                 'bi-people-fill',             'kpi-bg-blue',   'kpi-blue');
  kpiCard('System Users',       $totalUsers,                  'bi-person-badge-fill',       'kpi-bg-purple', 'kpi-purple');
  kpiCard('Month Deliveries',   $monthDeliveries,             'bi-truck',                   'kpi-bg-teal',   'kpi-teal');
  kpiCard('Month Collection',   number_format($monthKg,0),    'bi-basket-fill',             'kpi-bg-orange', 'kpi-orange', ' kg');
  kpiCard('Open Complaints',    $openComplaints,              'bi-chat-left-dots-fill',     'kpi-bg-red',    'kpi-red');
  kpiCard('Pending Bills',      $pendingBills,                'bi-receipt',                 'kpi-bg-yellow', 'kpi-yellow');
  kpiCard('Disease Reports',    $openDiseases,                'bi-bug-fill',                'kpi-bg-red',    'kpi-red');
  kpiCard('Total Plantations',  $totalPlantations,            'bi-geo-alt-fill',            'kpi-bg-green',  'kpi-green');
  kpiCard('Month Payments',     'Rs.'.number_format($monthPayments/1000,1).'K', 'bi-cash-stack', 'kpi-bg-blue', 'kpi-blue');
  ?>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
  <!-- Bar: Monthly Tea Collection -->
  <div class="col-12 col-lg-8">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-bar-chart-fill text-success me-2"></i>Monthly Tea Collection (kg) – Last 6 Months</span>
      </div>
      <div class="card-body" style="position:relative;height:280px;">
        <canvas id="chartKg"></canvas>
      </div>
    </div>
  </div>
  <!-- Line: Monthly Payments -->
  <div class="col-12 col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-graph-up text-primary me-2"></i>Monthly Payments (Rs.)</div>
      <div class="card-body" style="position:relative;height:280px;">
        <canvas id="chartPay"></canvas>
      </div>
    </div>
  </div>
</div>

<!-- Factory Summary + Recent Deliveries + Charts -->
<div class="row g-3 mb-4">

  <!-- Factory Summary with mini bar chart -->
  <div class="col-12 col-xl-5">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-building-fill text-success me-2"></i>Factory Summary – This Month</span>
        <a href="<?= APP_URL ?>/pages/factory/index.php" class="btn btn-xs btn-outline-success">Manage</a>
      </div>
      <div class="card-body">
        <!-- Mini Horizontal Bar Chart -->
        <div style="position:relative;height:160px;" class="mb-3">
          <canvas id="chartFactoryKg"></canvas>
        </div>
        <!-- Summary Table -->
        <div class="table-responsive">
          <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
              <tr><th>Factory</th><th class="text-center">Owners</th><th class="text-end">Net (kg)</th><th class="text-end">Paid (Rs.)</th></tr>
            </thead>
            <tbody>
              <?php foreach ($factorySummary as $fs): ?>
              <tr>
                <td>
                  <div class="fw-semibold small"><?= htmlspecialchars($fs['name']) ?></div>
                  <div class="text-muted" style="font-size:10px;"><?= htmlspecialchars($fs['district'] ?? '—') ?></div>
                </td>
                <td class="text-center"><?= $fs['owners'] ?></td>
                <td class="text-end fw-bold text-success"><?= number_format($fs['month_kg'],0) ?></td>
                <td class="text-end text-primary small">Rs.<?= number_format($fs['month_paid']/1000,1) ?>K</td>
              </tr>
              <?php endforeach; ?>
              <?php if (empty($factorySummary)): ?>
              <tr><td colspan="4" class="text-center text-muted py-3 small">No factories yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>

  <!-- Recent Deliveries with Donut Chart -->
  <div class="col-12 col-xl-7">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-truck text-info me-2"></i>Recent Deliveries</span>
        <a href="<?= APP_URL ?>/pages/factory/collections.php" class="btn btn-xs btn-outline-info">View All</a>
      </div>
      <div class="card-body">
        <div class="row g-2 mb-3">
          <!-- Delivery summary cards -->
          <div class="col-4">
            <div class="border rounded p-2 text-center">
              <div class="fw-bold text-success" style="font-size:1.3rem;"><?= count($recentDeliveries) ?></div>
              <div class="text-muted" style="font-size:11px;">Recent</div>
            </div>
          </div>
          <div class="col-4">
            <div class="border rounded p-2 text-center">
              <div class="fw-bold text-primary" style="font-size:1.3rem;"><?= number_format(array_sum(array_column($recentDeliveries,'net_weight_kg')),0) ?></div>
              <div class="text-muted" style="font-size:11px;">Net kg</div>
            </div>
          </div>
          <div class="col-4">
            <div class="border rounded p-2 text-center">
              <div class="fw-bold text-warning" style="font-size:1.3rem;"><?= $monthDeliveries ?></div>
              <div class="text-muted" style="font-size:11px;">This Month</div>
            </div>
          </div>
        </div>
        <div class="table-responsive" style="max-height:220px;overflow-y:auto;">
          <table class="table table-hover table-sm mb-0 align-middle">
            <thead class="table-light sticky-top">
              <tr><th>Date</th><th>Owner</th><th>Factory</th><th class="text-end">Net (kg)</th></tr>
            </thead>
            <tbody>
              <?php foreach ($recentDeliveries as $d): ?>
              <tr>
                <td class="small text-muted"><?= date('d M', strtotime($d['delivery_date'])) ?></td>
                <td class="fw-semibold small"><?= htmlspecialchars($d['owner_name']) ?></td>
                <td class="small text-muted"><?= htmlspecialchars($d['factory_name']) ?></td>
                <td class="text-end fw-bold text-success"><?= number_format($d['net_weight_kg'],1) ?></td>
              </tr>
              <?php endforeach; ?>
              <?php if (empty($recentDeliveries)): ?>
              <tr><td colspan="4" class="text-center text-muted py-3 small">No deliveries yet.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Open Complaints + System Activity -->
<div class="row g-3">

  <!-- Complaints + Donut Chart -->
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>
          <i class="bi bi-chat-left-dots text-warning me-2"></i>Complaints Overview
          <?php if ($openComplaints): ?>
          <span class="badge bg-danger ms-1"><?= $openComplaints ?> open</span>
          <?php endif; ?>
        </span>
        <a href="<?= APP_URL ?>/pages/factory/complaints.php" class="btn btn-xs btn-outline-warning">View All</a>
      </div>
      <div class="card-body">
        <!-- Donut Chart -->
        <div class="row align-items-center g-2 mb-3">
          <div class="col-5" style="position:relative;height:140px;">
            <canvas id="chartComplaints"></canvas>
          </div>
          <div class="col-7">
            <?php
            $allComplaints = dbAll("SELECT status, COUNT(*) cnt FROM owner_complaints GROUP BY status");
            $statusLabels  = ['submitted'=>'Submitted','under_investigation'=>'Investigating','response_provided'=>'Responded','resolved'=>'Resolved','rejected'=>'Rejected','closed'=>'Closed'];
            $statusColors  = ['submitted'=>'#ffc107','under_investigation'=>'#0dcaf0','response_provided'=>'#0d6efd','resolved'=>'#198754','rejected'=>'#dc3545','closed'=>'#6c757d'];
            $cLabels = $cData = $cColors = [];
            foreach ($allComplaints as $cs) {
                $cLabels[] = $statusLabels[$cs['status']] ?? ucfirst($cs['status']);
                $cData[]   = (int)$cs['cnt'];
                $cColors[] = $statusColors[$cs['status']] ?? '#6c757d';
            }
            ?>
            <?php foreach ($allComplaints as $i => $cs): ?>
            <div class="d-flex align-items-center gap-2 mb-1">
              <div style="width:10px;height:10px;border-radius:50%;background:<?= $statusColors[$cs['status']]??'#6c757d' ?>;flex-shrink:0;"></div>
              <div class="small flex-grow-1"><?= $statusLabels[$cs['status']] ?? ucfirst($cs['status']) ?></div>
              <div class="fw-bold small"><?= $cs['cnt'] ?></div>
            </div>
            <?php endforeach; ?>
            <?php if (empty($allComplaints)): ?>
            <p class="text-muted small text-center mt-3">No complaints yet.</p>
            <?php endif; ?>
          </div>
        </div>
        <!-- Recent Complaints List -->
        <?php foreach ($complaintList as $c):
          $catLabels = ['tea_quality'=>'Tea Quality','weight_dispute'=>'Weight','payment_issue'=>'Payment','fertilizer_issue'=>'Fertilizer','credit_issue'=>'Credit','service_issue'=>'Service','other'=>'Other'];
          $stClr = ['submitted'=>'warning text-dark','under_investigation'=>'info'];
        ?>
        <div class="d-flex align-items-start gap-2 py-2 border-top">
          <div class="flex-grow-1">
            <div class="small fw-semibold"><?= htmlspecialchars($c['subject']) ?></div>
            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($c['owner_name']) ?> → <?= htmlspecialchars($c['factory_name']) ?></div>
          </div>
          <span class="badge bg-<?= $stClr[$c['status']] ?? 'secondary' ?>" style="font-size:10px;flex-shrink:0;"><?= ucfirst(str_replace('_',' ',$c['status'])) ?></span>
        </div>
        <?php endforeach; ?>
        <?php if (empty($complaintList)): ?>
        <div class="text-center text-muted py-2 small"><i class="bi bi-check-circle-fill text-success me-1"></i>No open complaints</div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- System Activity with Action Breakdown Chart -->
  <div class="col-12 col-lg-6">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-check text-primary me-2"></i>System Activity</span>
        <a href="<?= APP_URL ?>/pages/settings/index.php" class="btn btn-xs btn-outline-primary">View All</a>
      </div>
      <div class="card-body">
        <!-- Mini Bar: Action types count -->
        <div style="position:relative;height:100px;" class="mb-3">
          <canvas id="chartActivity"></canvas>
        </div>
        <!-- Activity list -->
        <div style="max-height:220px;overflow-y:auto;">
          <?php foreach ($auditLogs as $log):
            $ac = ['LOGIN'=>'primary','CREATE'=>'success','UPDATE'=>'warning text-dark','DELETE'=>'danger'];
          ?>
          <div class="d-flex align-items-center gap-2 py-2 border-bottom">
            <span class="badge bg-<?= $ac[$log['action']] ?? 'secondary' ?>" style="font-size:10px;width:50px;text-align:center;"><?= $log['action'] ?></span>
            <div class="flex-grow-1 small overflow-hidden">
              <span class="fw-semibold"><?= htmlspecialchars($log['user_name'] ?? 'System') ?></span>
              <span class="text-muted d-block text-truncate" style="font-size:11px;"><?= htmlspecialchars($log['description']) ?></span>
            </div>
            <span class="text-muted" style="font-size:10px;white-space:nowrap;"><?= date('d M H:i', strtotime($log['created_at'])) ?></span>
          </div>
          <?php endforeach; ?>
          <?php if (empty($auditLogs)): ?>
          <div class="text-center text-muted py-4 small">No activity yet.</div>
          <?php endif; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php /* ══════════ FACTORY ADMIN ══════════ */ elseif ($role === 'FactoryAdmin' && $factId): ?>

<!-- KPI Cards -->
<div class="row g-3 mb-4">
  <?php
  kpiCard('Registered Owners',  $totalOwners,                       'bi-people-fill',       'kpi-bg-green',  'kpi-green');
  kpiCard("Today's Kg",         number_format($todayKg,1),          'bi-basket-fill',       'kpi-bg-blue',   'kpi-blue',  ' kg');
  kpiCard('Month Collection',   number_format($monthKg,0),          'bi-graph-up',          'kpi-bg-teal',   'kpi-teal',  ' kg');
  kpiCard('Month Payments',     'Rs.'.number_format($monthPayments/1000,1).'K', 'bi-cash-stack', 'kpi-bg-orange','kpi-orange');
  kpiCard('Pending Bills',      $pendingBills,                      'bi-receipt',           'kpi-bg-yellow', 'kpi-yellow');
  kpiCard('Open Complaints',    $openComplaints,                    'bi-chat-left-dots',    'kpi-bg-red',    'kpi-red');
  ?>
</div>

<!-- Current Rate Hero + Charts -->
<div class="row g-3 mb-4">
  <div class="col-12 col-md-4 col-lg-3">
    <div class="card h-100 text-white text-center p-4" style="background:linear-gradient(135deg,#0f2419,#2d6a4f);border-radius:16px;">
      <div style="font-size:2.5rem">🍃</div>
      <div class="opacity-75 small mt-2">Current Tea Rate</div>
      <div class="display-5 fw-bold mt-1">Rs. <?= number_format($curRate['rate_per_kg'] ?? 0, 2) ?></div>
      <div class="opacity-75 small">per kilogram</div>
      <a href="<?= APP_URL ?>/pages/factory/prices.php" class="btn btn-sm btn-light mt-3 opacity-75">
        Update Rate <i class="bi bi-arrow-right ms-1"></i>
      </a>
    </div>
  </div>
  <div class="col-12 col-md-8 col-lg-9">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-bar-chart text-success me-2"></i>Monthly Collection (kg) – Last 6 Months</div>
      <div class="card-body" style="position:relative;height:260px;"><canvas id="chartKg"></canvas></div>
    </div>
  </div>
</div>

<!-- Top Owners + Recent Deliveries -->
<div class="row g-3">
  <div class="col-12 col-md-5">
    <div class="card">
      <div class="card-header"><i class="bi bi-trophy text-warning me-2"></i>Top Suppliers – This Month</div>
      <div class="card-body p-0">
        <?php foreach ($topOwners as $i => $t): ?>
        <div class="d-flex align-items-center gap-3 px-3 py-2 border-bottom">
          <span class="fw-bold text-muted" style="width:20px;">#<?= $i+1 ?></span>
          <div class="flex-grow-1 fw-semibold"><?= htmlspecialchars($t['name']) ?></div>
          <span class="badge bg-success bg-opacity-75"><?= number_format($t['total_kg'],1) ?> kg</span>
        </div>
        <?php endforeach; ?>
        <?php if (empty($topOwners)): ?>
        <div class="text-center text-muted py-4 small">No deliveries this month.</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-7">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-truck text-info me-2"></i>Recent Deliveries</span>
        <a href="<?= APP_URL ?>/pages/factory/collections.php" class="btn btn-xs btn-outline-info">View All</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light"><tr><th>Date</th><th>Owner</th><th>Net (kg)</th></tr></thead>
          <tbody>
            <?php foreach ($recentDeliveries as $d): ?>
            <tr>
              <td class="small"><?= date('d M', strtotime($d['delivery_date'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($d['owner_name']) ?></td>
              <td class="fw-bold text-success"><?= number_format($d['net_weight_kg'],1) ?> kg</td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<?php /* ══════════ OWNER ══════════ */ elseif ($role === 'Owner'): ?>

<div class="row g-3 mb-4">
  <?php
  kpiCard('Linked Factories',   count($myFactories ?? []),     'bi-building-fill',    'kpi-bg-green',  'kpi-green');
  kpiCard('My Plantations',     $totalPlantations,             'bi-geo-alt-fill',     'kpi-bg-teal',   'kpi-teal');
  kpiCard('Month Collection',   number_format($monthKg,1),     'bi-basket-fill',      'kpi-bg-blue',   'kpi-blue',  ' kg');
  kpiCard('Pending Bills',      $pendingBills,                 'bi-receipt',          'kpi-bg-orange', 'kpi-orange');
  kpiCard('Outstanding',        'Rs.'.number_format($outstandingBal/1000,1).'K', 'bi-cash-coin', 'kpi-bg-red','kpi-red');
  kpiCard('Open Complaints',    $openComplaints,               'bi-chat-square-text', 'kpi-bg-purple', 'kpi-purple');
  ?>
</div>

<!-- My Factories -->
<h6 class="fw-bold mb-3" style="color:#0f2419;"><i class="bi bi-building me-2"></i>My Connected Factories</h6>
<div class="row g-3 mb-4">
  <?php foreach ($myFactories as $mf):
    $fRate = dbOne("SELECT rate_per_kg FROM tea_rates WHERE factory_id=? AND effective_date<=CURDATE() ORDER BY effective_date DESC LIMIT 1", [$mf['id']]);
    $fNet  = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) s FROM leaf_deliveries WHERE factory_id=? AND owner_id=? AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())", [$mf['id'], $ownerId])['s'] ?? 0);
  ?>
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card h-100" style="border-left:4px solid #2d6a4f;">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div>
            <h6 class="fw-bold mb-1"><?= htmlspecialchars($mf['name']) ?></h6>
            <span class="badge bg-success bg-opacity-75 small">Ref: <?= htmlspecialchars($mf['owner_ref_number'] ?? '—') ?></span>
          </div>
          <span class="badge bg-success">Active</span>
        </div>
        <div class="row text-center g-2 mb-3">
          <div class="col-6">
            <div class="border rounded py-2">
              <div class="fw-bold text-success"><?= number_format($fNet,1) ?> kg</div>
              <div class="text-muted" style="font-size:11px;">This Month</div>
            </div>
          </div>
          <div class="col-6">
            <div class="border rounded py-2">
              <div class="fw-bold text-primary">Rs. <?= number_format($fRate['rate_per_kg'] ?? 0,2) ?></div>
              <div class="text-muted" style="font-size:11px;">Rate / kg</div>
            </div>
          </div>
        </div>
        <div class="d-flex gap-2">
          <a href="<?= APP_URL ?>/pages/owner/deliveries.php?factory_id=<?= $mf['id'] ?>" class="btn btn-sm btn-outline-success flex-fill">Deliveries</a>
          <a href="<?= APP_URL ?>/pages/owner/bills.php?factory_id=<?= $mf['id'] ?>"      class="btn btn-sm btn-outline-primary flex-fill">Bills</a>
          <a href="<?= APP_URL ?>/pages/owner/prices.php?factory_id=<?= $mf['id'] ?>"     class="btn btn-sm btn-outline-secondary flex-fill">Prices</a>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
  <?php if (empty($myFactories)): ?>
  <div class="col-12">
    <div class="card"><div class="card-body text-center py-4 text-muted">
      <i class="bi bi-building fs-2 d-block mb-2 opacity-25"></i>Not connected to any factory yet.
    </div></div>
  </div>
  <?php endif; ?>
</div>

<!-- Recent Deliveries -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-truck text-success me-2"></i>Recent Deliveries</span>
    <a href="<?= APP_URL ?>/pages/owner/deliveries.php" class="btn btn-xs btn-outline-success">View All</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0">
      <thead class="table-light"><tr><th>Date</th><th>Factory</th><th>Gross (kg)</th><th>Deductions</th><th>Net (kg)</th></tr></thead>
      <tbody>
        <?php foreach ($recentDeliveries as $d): ?>
        <tr>
          <td><?= date('d M Y', strtotime($d['delivery_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($d['factory_name']) ?></td>
          <td><?= number_format($d['gross_weight_kg'],1) ?></td>
          <td class="text-danger">-<?= number_format($d['sack_weight_kg']+$d['other_deductions'],1) ?></td>
          <td class="fw-bold text-success"><?= number_format($d['net_weight_kg'],1) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<?php /* ══════════ AGRI OFFICER ══════════ */ elseif ($role === 'AgriculturalOfficer'): ?>

<?php
// Handle POST respond directly from dashboard
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'agri_respond') {
    $rptId     = (int)$_POST['report_id'];
    $verified  = trim($_POST['disease_verified']           ?? '');
    $treatment = trim($_POST['treatment_recommendation']   ?? '');
    $fertAdv   = trim($_POST['fertilizer_recommendation']  ?? '');
    $notes     = trim($_POST['response_notes']             ?? '');
    $newStatus = $_POST['new_status']                       ?? 'response_provided';

    if ($rptId && $treatment) {
        dbExec(
            "INSERT INTO officer_responses
                (report_id, officer_user_id, disease_verified,
                 treatment_recommendation, fertilizer_recommendation,
                 response_notes, responded_at)
             VALUES (?,?,?,?,?,?,NOW())",
            [$rptId, $userId,
             $verified   ?: null,
             $treatment,
             $fertAdv    ?: null,
             $notes      ?: null]
        );
        dbExec("UPDATE disease_reports SET status=? WHERE id=?", [$newStatus, $rptId]);

        // Notify owner
        $rpt = dbOne(
            "SELECT u.id AS uid FROM disease_reports dr
             JOIN tea_owners own ON own.id=dr.owner_id
             JOIN users u ON u.id=own.user_id
             WHERE dr.id=?", [$rptId]
        );
        if ($rpt) {
            notify($rpt['uid'], 'disease',
                'Expert Response Received',
                'An agricultural officer has responded to your disease report.',
                APP_URL . '/pages/disease/view.php?id=' . $rptId
            );
        }
        logAudit('UPDATE', 'disease', $rptId, "Officer responded → $newStatus");
        flash('success', '✅ Response submitted successfully. Owner has been notified.');
    } else {
        flash('danger', 'Treatment recommendation is required.');
    }
    header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit();
}
?>

<!-- KPI Stats -->
<div class="row g-3 mb-4">
  <?php
  kpiCard('Total Reports',  $totalReports,         'bi-clipboard-data',   'kpi-bg-blue',   'kpi-blue');
  kpiCard('Pending Review', count($pendingReports), 'bi-hourglass-split',  'kpi-bg-orange', 'kpi-orange');
  kpiCard('High Severity',  $highSeverity,          'bi-fire',             'kpi-bg-red',    'kpi-red');
  kpiCard('My Responses',   $myResponses,           'bi-chat-left-check',  'kpi-bg-green',  'kpi-green');
  ?>
</div>

<!-- Pending Reports Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span>
      <i class="bi bi-bug text-danger me-2"></i>Pending Disease Reports
      <?php if (count($pendingReports)): ?>
      <span class="badge bg-danger ms-1"><?= count($pendingReports) ?></span>
      <?php endif; ?>
    </span>
    <a href="<?= APP_URL ?>/pages/disease/index.php" class="btn btn-xs btn-outline-danger">View All</a>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0 align-middle">
      <thead class="table-light">
        <tr>
          <th>Date</th><th>Owner</th><th>Plantation</th>
          <th>Disease</th><th>Severity</th><th>Status</th>
          <th class="text-center">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($pendingReports as $r):
          $sc = ['high'=>'danger','medium'=>'warning text-dark','low'=>'success'];
          $ss = ['submitted'=>'warning text-dark','under_review'=>'info text-dark'];
        ?>
        <tr class="<?= $r['severity']==='high' ? 'table-danger bg-opacity-10' : '' ?>">
          <td class="small"><?= date('d M Y', strtotime($r['report_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($r['owner_name']) ?></td>
          <td class="small text-muted"><?= htmlspecialchars($r['plantation_name'] ?? '—') ?></td>
          <td><span class="badge bg-danger bg-opacity-75"><?= htmlspecialchars($r['disease_name'] ?? 'Unknown') ?></span></td>
          <td><span class="badge bg-<?= $sc[$r['severity']] ?? 'secondary' ?>"><?= ucfirst($r['severity']) ?></span></td>
          <td><span class="badge bg-<?= $ss[$r['status']] ?? 'secondary' ?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
          <td class="text-center">
            <div class="d-flex gap-1 justify-content-center">
              <a href="<?= APP_URL ?>/pages/disease/view.php?id=<?= $r['id'] ?>"
                 class="btn btn-xs btn-outline-primary" title="View full report">
                <i class="bi bi-eye"></i>
              </a>
              <button class="btn btn-xs btn-success"
                      onclick="openRespondModal(
                        <?= $r['id'] ?>,
                        '<?= htmlspecialchars(addslashes($r['owner_name'])) ?>',
                        '<?= htmlspecialchars(addslashes($r['plantation_name'] ?? '—')) ?>',
                        '<?= htmlspecialchars(addslashes($r['disease_name'] ?? 'Unknown')) ?>',
                        '<?= ucfirst($r['severity']) ?>',
                        '<?= htmlspecialchars(addslashes(mb_substr($r['description']??'',0,180))) ?>'
                      )">
                <i class="bi bi-chat-left-check me-1"></i>Respond
              </button>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($pendingReports)): ?>
        <tr>
          <td colspan="7" class="text-center text-muted py-5">
            <i class="bi bi-check-circle-fill text-success d-block fs-2 mb-2"></i>
            No pending reports. All caught up!
          </td>
        </tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ RESPOND MODAL ═══ -->
<div class="modal fade" id="respondModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action"    value="agri_respond">
      <input type="hidden" name="report_id" id="respondReportId">
      <div class="modal-content">

        <div class="modal-header" style="background:linear-gradient(135deg,#0f2419,#2d6a4f);color:#fff;">
          <h5 class="modal-title">
            <i class="bi bi-chat-left-check me-2"></i>Provide Expert Response
          </h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
          <!-- Report Summary Banner -->
          <div class="rounded p-3 mb-4" style="background:#f0fdf4;border:1px solid #bbf7d0;">
            <div class="row g-2 small">
              <div class="col-md-3">
                <span class="text-muted d-block">Owner</span>
                <strong id="respondOwner">—</strong>
              </div>
              <div class="col-md-3">
                <span class="text-muted d-block">Plantation</span>
                <strong id="respondPlantation">—</strong>
              </div>
              <div class="col-md-3">
                <span class="text-muted d-block">Suspected Disease</span>
                <strong id="respondDisease" class="text-danger">—</strong>
              </div>
              <div class="col-md-3">
                <span class="text-muted d-block">Severity</span>
                <strong id="respondSeverity" class="text-warning">—</strong>
              </div>
              <div class="col-12 mt-2 pt-2 border-top">
                <span class="text-muted d-block small">Owner's Description:</span>
                <p class="mb-0 small fst-italic text-muted" id="respondDescription">—</p>
              </div>
            </div>
          </div>

          <!-- Response Fields -->
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">
                <i class="bi bi-patch-check text-success me-1"></i>
                Disease Identified / Verified As
              </label>
              <input type="text" name="disease_verified" class="form-control"
                     placeholder="e.g. Blister Blight (Exobasidium vexans)">
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold">
                <i class="bi bi-capsule text-warning me-1"></i>
                Treatment Recommendation <span class="text-danger">*</span>
              </label>
              <textarea name="treatment_recommendation" class="form-control" rows="4" required
                        placeholder="e.g. Apply copper-based fungicide (Blitox 50 WP) at 0.3% concentration. Spray affected areas every 7 days for 3 weeks. Remove severely affected shoots."></textarea>
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold">
                <i class="bi bi-bag-fill text-success me-1"></i>
                Fertilizer / Cultivation Advice
              </label>
              <textarea name="fertilizer_recommendation" class="form-control" rows="3"
                        placeholder="e.g. Avoid high-nitrogen fertilizer during outbreak period. Apply dolomite to maintain soil pH 4.5–5.5."></textarea>
            </div>

            <div class="col-md-7">
              <label class="form-label fw-semibold">Additional Notes</label>
              <textarea name="response_notes" class="form-control" rows="3"
                        placeholder="Any other observations or preventive measures..."></textarea>
            </div>

            <div class="col-md-5">
              <label class="form-label fw-semibold">Update Status</label>
              <select name="new_status" class="form-select">
                <option value="under_review">🔍 Under Review</option>
                <option value="response_provided" selected>✅ Response Provided</option>
                <option value="resolved">🎉 Resolved</option>
                <option value="closed">🔒 Closed</option>
              </select>
              <div class="alert alert-info py-2 mt-2 small mb-0">
                <i class="bi bi-bell me-1"></i>
                Owner will be notified automatically.
              </div>
            </div>
          </div>
        </div>

        <div class="modal-footer border-0 pt-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success px-4">
            <i class="bi bi-send me-1"></i>Submit Response
          </button>
        </div>

      </div>
    </form>
  </div>
</div>

<style>.btn-xs{padding:3px 8px;font-size:12px;}</style>

<script>
function openRespondModal(id, owner, plantation, disease, severity, description) {
  document.getElementById('respondReportId').value          = id;
  document.getElementById('respondOwner').textContent       = owner;
  document.getElementById('respondPlantation').textContent  = plantation || '—';
  document.getElementById('respondDisease').textContent     = disease;
  document.getElementById('respondSeverity').textContent    = severity;
  document.getElementById('respondDescription').textContent = description || '—';

  // Clear previous input
  ['disease_verified','treatment_recommendation',
   'fertilizer_recommendation','response_notes'].forEach(n => {
    document.querySelector('[name="'+n+'"]').value = '';
  });
  document.querySelector('[name="new_status"]').value = 'response_provided';

  new bootstrap.Modal(document.getElementById('respondModal')).show();
}
</script>

<?php endif; // ═══ END AGRI OFFICER ═══ ?>

<!-- Charts Script -->
<?php if (in_array($role, ['Admin','FactoryAdmin','Owner']) && !empty($chartLabels)): ?>
<script>
window.addEventListener('load', function () {
  const labels   = <?= json_encode($chartLabels) ?>;
  const kgData   = <?= json_encode($chartKg) ?>;
  <?php if (in_array($role,['Admin','FactoryAdmin'])): ?>
  const payData  = <?= json_encode($chartPayments) ?>;
  <?php endif; ?>

  // ── Bar chart: Monthly Collection ─────────────────────────
  const ctx1 = document.getElementById('chartKg');
  if (ctx1) {
    new Chart(ctx1, {
      type: 'bar',
      data: {
        labels,
        datasets: [{
          label: 'Net Collection (kg)',
          data: kgData,
          backgroundColor: kgData.map((v,i) => i === kgData.length-1 ? 'rgba(45,106,79,1)' : 'rgba(45,106,79,0.6)'),
          borderRadius: 6,
          borderSkipped: false,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false },
          tooltip: { callbacks: { label: ctx => ctx.parsed.y.toLocaleString() + ' kg' } }
        },
        scales: {
          y: { beginAtZero: true, grid: { color: '#f0f0f0' }, ticks: { font: { size: 11 } } },
          x: { grid: { display: false }, ticks: { font: { size: 11 } } }
        }
      }
    });
  }

  <?php if (in_array($role,['Admin','FactoryAdmin'])): ?>
  // ── Line chart: Payments ──────────────────────────────────
  const ctx2 = document.getElementById('chartPay');
  if (ctx2) {
    new Chart(ctx2, {
      type: 'line',
      data: {
        labels,
        datasets: [{
          label: 'Payments (Rs.)',
          data: payData,
          borderColor: '#0d6efd',
          backgroundColor: 'rgba(13,110,253,0.08)',
          borderWidth: 2.5,
          pointBackgroundColor: '#0d6efd',
          pointRadius: 5,
          tension: 0.4,
          fill: true,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false },
          tooltip: { callbacks: { label: ctx => 'Rs. ' + ctx.parsed.y.toLocaleString() } }
        },
        scales: {
          y: { beginAtZero: true, grid: { color: '#f0f0f0' }, ticks: { font: { size: 11 }, callback: v => 'Rs.'+v.toLocaleString() } },
          x: { grid: { display: false }, ticks: { font: { size: 11 } } }
        }
      }
    });
  }
  <?php endif; ?>

  <?php if ($role === 'Admin'): ?>
  // ── Horizontal Bar: Factory kg comparison ────────────────
  const ctxFac = document.getElementById('chartFactoryKg');
  if (ctxFac) {
    const facNames = <?= json_encode(array_map(fn($f) => substr($f['name'],0,20), $factorySummary)) ?>;
    const facKg    = <?= json_encode(array_map(fn($f) => round($f['month_kg'],1), $factorySummary)) ?>;
    const facColors= ['rgba(45,106,79,0.8)','rgba(13,110,253,0.75)','rgba(255,193,7,0.8)','rgba(220,53,69,0.75)','rgba(23,162,184,0.75)'];
    new Chart(ctxFac, {
      type: 'bar',
      data: {
        labels: facNames,
        datasets: [{
          label: 'Net kg',
          data: facKg,
          backgroundColor: facNames.map((_,i) => facColors[i % facColors.length]),
          borderRadius: 5,
        }]
      },
      options: {
        indexAxis: 'y',
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false },
          tooltip: { callbacks: { label: ctx => ctx.parsed.x.toLocaleString() + ' kg' } }
        },
        scales: {
          x: { beginAtZero: true, grid: { color: '#f0f0f0' }, ticks: { font: { size: 10 } } },
          y: { grid: { display: false }, ticks: { font: { size: 10 } } }
        }
      }
    });
  }

  // ── Doughnut: Complaint Status ────────────────────────────
  const ctxCmp = document.getElementById('chartComplaints');
  if (ctxCmp) {
    const cLabels = <?= json_encode($cLabels ?? []) ?>;
    const cData   = <?= json_encode($cData ?? []) ?>;
    const cColors = <?= json_encode($cColors ?? []) ?>;
    if (cData.length) {
      new Chart(ctxCmp, {
        type: 'doughnut',
        data: { labels: cLabels, datasets: [{ data: cData, backgroundColor: cColors, borderWidth: 2 }] },
        options: {
          responsive: true, maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          cutout: '65%'
        }
      });
    }
  }

  // ── Bar: Activity types ───────────────────────────────────
  const ctxAct = document.getElementById('chartActivity');
  if (ctxAct) {
    <?php
    $actStats = dbAll("SELECT action, COUNT(*) cnt FROM audit_logs GROUP BY action ORDER BY cnt DESC LIMIT 6");
    $actLabels = array_column($actStats,'action');
    $actData   = array_map(fn($a) => (int)$a['cnt'], $actStats);
    $actColors = ['LOGIN'=>'rgba(13,110,253,0.75)','CREATE'=>'rgba(25,135,84,0.75)','UPDATE'=>'rgba(255,193,7,0.8)','DELETE'=>'rgba(220,53,69,0.75)'];
    $actBgColors = array_map(fn($a) => $actColors[$a] ?? 'rgba(108,117,125,0.6)', $actLabels);
    ?>
    new Chart(ctxAct, {
      type: 'bar',
      data: {
        labels: <?= json_encode($actLabels) ?>,
        datasets: [{
          data: <?= json_encode($actData) ?>,
          backgroundColor: <?= json_encode($actBgColors) ?>,
          borderRadius: 5,
        }]
      },
      options: {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
          y: { beginAtZero: true, grid: { color: '#f0f0f0' }, ticks: { font: { size: 10 }, stepSize: 1 } },
          x: { grid: { display: false }, ticks: { font: { size: 10 } } }
        }
      }
    });
  }
  <?php endif; ?>
});
</script>
<?php endif; ?>

<!-- Dashboard Styles -->
<style>
/* KPI Cards */
.kpi-card  { border:none; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,.07); transition:transform .2s,box-shadow .2s; }
.kpi-card:hover { transform:translateY(-3px); box-shadow:0 6px 20px rgba(0,0,0,.12); }
.kpi-icon  { width:46px; height:46px; border-radius:10px; display:flex; align-items:center; justify-content:center; font-size:20px; flex-shrink:0; }
.kpi-value { font-size:1.6rem; font-weight:700; line-height:1.1; }
.kpi-suffix{ font-size:.9rem; font-weight:500; }
.kpi-label { font-size:11px; color:#6c757d; text-transform:uppercase; letter-spacing:.4px; margin-top:1px; }

/* KPI Colors */
.kpi-bg-green  { background:#d8f3dc; } .kpi-green  { color:#1b4332; }
.kpi-bg-blue   { background:#dbeafe; } .kpi-blue   { color:#1d4ed8; }
.kpi-bg-teal   { background:#e0f2fe; } .kpi-teal   { color:#0369a1; }
.kpi-bg-orange { background:#fff3e0; } .kpi-orange { color:#c2410c; }
.kpi-bg-red    { background:#fdecea; } .kpi-red    { color:#b91c1c; }
.kpi-bg-purple { background:#f3e8ff; } .kpi-purple { color:#6d28d9; }
.kpi-bg-yellow { background:#fef9c3; } .kpi-yellow { color:#92400e; }

.btn-xs { padding:3px 10px; font-size:12px; }

/* Card */
.card { border:none; border-radius:12px; box-shadow:0 2px 10px rgba(0,0,0,.06); }
.card-header { background:transparent; border-bottom:1px solid #f0f0f0; font-weight:600; font-size:13.5px; padding:.9rem 1.2rem; }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
