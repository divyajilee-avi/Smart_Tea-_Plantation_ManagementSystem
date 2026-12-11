<?php
$pageTitle  = 'Fertilizer Management';
$activePage = 'fertilizer';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role   = $currentUser['role'];
$userId = $currentUser['id'];

// Date filter
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

$params = [$dateFrom, $dateTo];
$where  = 'fa.application_date BETWEEN ? AND ?';
if ($role === 'Field Worker') { $where .= ' AND fa.applied_by = ?'; $params[] = $userId; }

$applications = dbAll(
    "SELECT fa.*, f.name AS field_name, p.name AS plantation_name,
            fert.name AS fertilizer_name, fert.type AS fertilizer_type,
            u.name AS applied_by_name
     FROM fertilizer_applications fa
     JOIN fields f ON f.id = fa.field_id
     JOIN plantations p ON p.id = f.plantation_id
     JOIN fertilizers fert ON fert.id = fa.fertilizer_id
     LEFT JOIN users u ON u.id = fa.applied_by
     WHERE $where
     ORDER BY fa.application_date DESC",
    $params
);

$stock        = dbAll("SELECT fs.*, fert.name, fert.type, fert.unit FROM fertilizer_stock fs JOIN fertilizers fert ON fert.id = fs.fertilizer_id ORDER BY fert.name");
$fertilizers  = dbAll("SELECT id, name, type FROM fertilizers ORDER BY name");
$fields       = dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f JOIN plantations p ON p.id=f.plantation_id ORDER BY p.name, f.name");
$totalApplied = array_sum(array_column($applications, 'quantity_kg'));
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-bag-fill text-warning me-2"></i>Fertilizer Management</h4>
    <p class="text-muted mb-0">Track fertilizer applications and stock levels</p>
  </div>
  <?php if (hasRole('Admin','Owner','Manager','Field Worker')): ?>
  <button class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#addApplicationModal">
    <i class="bi bi-plus-circle me-1"></i>Log Application
  </button>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Stock Alert Banner -->
<?php foreach ($stock as $s):
  if ($s['quantity_kg'] < $s['minimum_threshold']): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 py-2 mb-2">
  <i class="bi bi-exclamation-triangle-fill"></i>
  <span><strong><?= htmlspecialchars($s['name']) ?>:</strong> Low stock! 
    <?= number_format($s['quantity_kg'],1) ?> kg remaining (min: <?= number_format($s['minimum_threshold'],1) ?> kg)</span>
</div>
<?php endif; endforeach; ?>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-bag-fill"></i></div>
        <div>
          <div class="stat-value text-warning"><?= number_format($totalApplied,1) ?></div>
          <div class="stat-label">Applied (kg)</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-clipboard-data"></i></div>
        <div>
          <div class="stat-value text-primary"><?= count($applications) ?></div>
          <div class="stat-label">Applications</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-boxes"></i></div>
        <div>
          <div class="stat-value text-success"><?= count($stock) ?></div>
          <div class="stat-label">Fertilizer Types</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-red"><i class="bi bi-exclamation-triangle-fill"></i></div>
        <div>
          <div class="stat-value text-danger">
            <?= count(array_filter($stock, fn($s) => $s['quantity_kg'] < $s['minimum_threshold'])) ?>
          </div>
          <div class="stat-label">Low Stock</div>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Stock Table -->
  <div class="col-12 col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-boxes text-success me-2"></i>Current Stock</div>
      <div class="table-responsive">
        <table class="table table-sm mb-0">
          <thead class="table-light">
            <tr><th>Fertilizer</th><th>Stock</th><th>Min</th></tr>
          </thead>
          <tbody>
            <?php foreach ($stock as $s):
              $low = $s['quantity_kg'] < $s['minimum_threshold'];
            ?>
            <tr class="<?= $low ? 'table-warning' : '' ?>">
              <td>
                <div class="fw-semibold"><?= htmlspecialchars($s['name']) ?></div>
                <div class="text-muted" style="font-size:11px;"><?= $s['type'] ?></div>
              </td>
              <td class="<?= $low ? 'text-danger fw-bold' : 'fw-semibold' ?>">
                <?= number_format($s['quantity_kg'],1) ?> <?= $s['unit'] ?>
                <?= $low ? '<i class="bi bi-exclamation-triangle-fill ms-1"></i>' : '' ?>
              </td>
              <td class="text-muted"><?= number_format($s['minimum_threshold'],1) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- Applications Table -->
  <div class="col-12 col-lg-8">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-clipboard-data text-warning me-2"></i>Applications</span>
        <!-- Date Filter -->
        <form method="GET" class="d-flex gap-1 align-items-center">
          <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $dateFrom ?>" style="width:130px">
          <span class="text-muted small">–</span>
          <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $dateTo ?>" style="width:130px">
          <button type="submit" class="btn btn-sm btn-outline-warning">Go</button>
        </form>
      </div>
      <?php if (empty($applications)): ?>
      <div class="card-body text-center text-muted py-5">
        <i class="bi bi-bag fs-2 d-block mb-2 opacity-25"></i>No applications in this period.
      </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Date</th><th>Field</th><th>Fertilizer</th><th>Qty (kg)</th><th>By</th>
              <?php if(hasRole('Admin','Manager')): ?><th>Del</th><?php endif; ?></tr>
          </thead>
          <tbody>
            <?php foreach ($applications as $a): ?>
            <tr>
              <td><?= date('d M', strtotime($a['application_date'])) ?></td>
              <td class="small"><?= htmlspecialchars($a['field_name']) ?></td>
              <td>
                <span class="badge bg-warning text-dark"><?= htmlspecialchars($a['fertilizer_name']) ?></span>
              </td>
              <td class="fw-semibold"><?= number_format($a['quantity_kg'],1) ?></td>
              <td class="small text-muted"><?= htmlspecialchars($a['applied_by_name'] ?? '—') ?></td>
              <?php if(hasRole('Admin','Manager')): ?>
              <td>
                <form method="POST" action="<?= APP_URL ?>/pages/fertilizer/delete.php" onsubmit="return confirm('Delete this record?')">
                  <input type="hidden" name="id" value="<?= $a['id'] ?>">
                  <button class="btn btn-xs btn-outline-danger"><i class="bi bi-trash"></i></button>
                </form>
              </td>
              <?php endif; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!-- Add Application Modal -->
<div class="modal fade" id="addApplicationModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header border-0 bg-warning bg-opacity-10">
        <h6 class="modal-title"><i class="bi bi-bag-fill text-warning me-2"></i>Log Fertilizer Application</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="<?= APP_URL ?>/pages/fertilizer/apply.php">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Field <span class="text-danger">*</span></label>
              <select name="field_id" class="form-select" required>
                <option value="">— Select Field —</option>
                <?php foreach ($fields as $fi): ?>
                <option value="<?= $fi['id'] ?>"><?= htmlspecialchars($fi['plantation_name'].' – '.$fi['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Fertilizer <span class="text-danger">*</span></label>
              <select name="fertilizer_id" class="form-select" required>
                <option value="">— Select Fertilizer —</option>
                <?php foreach ($fertilizers as $fert): ?>
                <option value="<?= $fert['id'] ?>"><?= htmlspecialchars($fert['name']) ?> (<?= $fert['type'] ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="application_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Quantity (kg) <span class="text-danger">*</span></label>
              <input type="number" name="quantity_kg" step="0.1" min="0.1" class="form-control" placeholder="e.g. 25" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Method</label>
              <select name="method" class="form-select">
                <option value="">— Select —</option>
                <option>Broadcast</option>
                <option>Ring placement</option>
                <option>Foliar spray</option>
                <option>Drip irrigation</option>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0 justify-content-center gap-2">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-warning"><i class="bi bi-bag me-1"></i>Log Application</button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>.btn-xs{padding:2px 7px;font-size:12px;}</style>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
