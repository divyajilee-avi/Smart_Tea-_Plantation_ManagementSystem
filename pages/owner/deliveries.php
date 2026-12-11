<?php
$pageTitle  = 'My Deliveries';
$activePage = 'my_deliveries';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId   = $currentUser['owner_id'];
$factoryId = (int)($_GET['factory_id'] ?? 0);
$dateFrom  = $_GET['date_from'] ?? date('Y-m-01');
$dateTo    = $_GET['date_to']   ?? date('Y-m-d');

// Validate dates
if (!strtotime($dateFrom)) $dateFrom = date('Y-m-01');
if (!strtotime($dateTo))   $dateTo   = date('Y-m-d');

// Build query
$params = [$ownerId, $dateFrom, $dateTo];
$sql = "SELECT ld.*, f.name AS factory_name
        FROM leaf_deliveries ld
        JOIN factories f ON f.id = ld.factory_id
        WHERE ld.owner_id = ?
          AND ld.delivery_date BETWEEN ? AND ?";
if ($factoryId) {
    $sql .= " AND ld.factory_id = ?";
    $params[] = $factoryId;
}
$sql .= " ORDER BY ld.delivery_date DESC";

$deliveries = dbAll($sql, $params);

// Summary stats
$totalDeliveries  = count($deliveries);
$totalGross       = array_sum(array_column($deliveries, 'gross_weight_kg'));
$totalNet         = array_sum(array_column($deliveries, 'net_weight_kg'));
$totalSack        = array_sum(array_column($deliveries, 'sack_weight_kg'));
$totalOther       = array_sum(array_column($deliveries, 'other_deductions'));
$totalDeductions  = $totalSack + $totalOther;

// Owner's factories for filter dropdown
$myFactories = dbAll(
    "SELECT fo.factory_id, f.name
     FROM factory_owner fo
     JOIN factories f ON f.id = fo.factory_id
     WHERE fo.owner_id = ? AND fo.status = 'active'
     ORDER BY f.name",
    [$ownerId]
);
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-truck text-success me-2"></i>My Deliveries</h4>
    <p class="text-muted mb-0">Tea leaf delivery records</p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Deliveries',  $totalDeliveries,                    'bi-list-ol',        'icon-bg-blue',   'text-primary'],
    ['Total Gross (kg)',  number_format($totalGross, 1).' kg',  'bi-basket-fill',    'icon-bg-green',  'text-green-dark'],
    ['Total Net (kg)',    number_format($totalNet, 1).' kg',    'bi-check-circle',   'icon-bg-teal',   'text-success'],
    ['Total Deductions',  number_format($totalDeductions,1).' kg','bi-dash-circle', 'icon-bg-orange', 'text-warning'],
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

<!-- Filter Bar -->
<div class="card shadow-sm mb-4">
  <div class="card-body">
    <form method="GET" class="row g-2 align-items-end">
      <div class="col-12 col-md-3">
        <label class="form-label small fw-semibold">Factory</label>
        <select name="factory_id" class="form-select form-select-sm">
          <option value="">All Factories</option>
          <?php foreach ($myFactories as $mf): ?>
          <option value="<?= $mf['factory_id'] ?>"
            <?= $factoryId == $mf['factory_id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($mf['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small fw-semibold">Date From</label>
        <input type="date" name="date_from" class="form-control form-control-sm"
               value="<?= htmlspecialchars($dateFrom) ?>">
      </div>
      <div class="col-6 col-md-3">
        <label class="form-label small fw-semibold">Date To</label>
        <input type="date" name="date_to" class="form-control form-control-sm"
               value="<?= htmlspecialchars($dateTo) ?>">
      </div>
      <div class="col-12 col-md-3 d-flex gap-2">
        <button type="submit" class="btn btn-success btn-sm flex-fill">
          <i class="bi bi-funnel me-1"></i>Filter
        </button>
        <a href="<?= APP_URL ?>/pages/owner/deliveries.php" class="btn btn-outline-secondary btn-sm flex-fill">
          <i class="bi bi-arrow-counterclockwise me-1"></i>Reset
        </a>
      </div>
    </form>
  </div>
</div>

<!-- Formula Note -->
<div class="alert alert-info d-flex align-items-center gap-2 py-2 mb-3" style="font-size:13px;">
  <i class="bi bi-info-circle-fill"></i>
  <span><strong>Net Weight Formula:</strong>
    Net Weight = Gross Weight &minus; Sack Weight &minus; Other Deductions
  </span>
</div>

<!-- Deliveries Table -->
<div class="card shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table text-success me-2"></i>Delivery Records</span>
    <span class="badge bg-success"><?= $totalDeliveries ?> record(s)</span>
  </div>

  <?php if (empty($deliveries)): ?>
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-inbox fs-2 d-block mb-2 opacity-50"></i>
    No deliveries found for the selected period.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Factory</th>
          <th class="text-end">Gross (kg)</th>
          <th class="text-end">Sack Wt (kg)</th>
          <th class="text-end">Other Deduct (kg)</th>
          <th class="text-end">Net Weight (kg)</th>
          <th class="text-center">Status</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($deliveries as $d): ?>
        <tr>
          <td><?= date('d M Y', strtotime($d['delivery_date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($d['factory_name']) ?></td>
          <td class="text-end"><?= number_format($d['gross_weight_kg'], 2) ?></td>
          <td class="text-end text-danger"><?= number_format($d['sack_weight_kg'], 2) ?></td>
          <td class="text-end text-danger"><?= number_format($d['other_deductions'], 2) ?></td>
          <td class="text-end fw-bold" style="color:#1b4332;">
            <?= number_format($d['net_weight_kg'], 2) ?>
          </td>
          <td class="text-center">
            <?php if (!empty($d['is_verified'])): ?>
            <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>Verified</span>
            <?php else: ?>
            <span class="badge bg-warning text-dark"><i class="bi bi-clock me-1"></i>Pending</span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-success fw-bold">
        <tr>
          <td colspan="2">Totals (<?= $totalDeliveries ?> deliveries)</td>
          <td class="text-end"><?= number_format($totalGross, 2) ?></td>
          <td class="text-end text-danger"><?= number_format($totalSack, 2) ?></td>
          <td class="text-end text-danger"><?= number_format($totalOther, 2) ?></td>
          <td class="text-end" style="color:#1b4332;"><?= number_format($totalNet, 2) ?></td>
          <td></td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
