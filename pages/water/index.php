<?php
$pageTitle  = 'Water & Soil';
$activePage = 'water';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role     = $currentUser['role'];
$userId   = $currentUser['id'];
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

$params = [$dateFrom, $dateTo];
$where  = 'wu.date BETWEEN ? AND ?';
if ($role === 'Field Worker') { $where .= ' AND wu.recorded_by = ?'; $params[] = $userId; }

$records = dbAll(
    "SELECT wu.*, f.name AS field_name, p.name AS plantation_name, u.name AS recorded_by_name
     FROM water_usage wu
     JOIN fields f ON f.id = wu.field_id
     JOIN plantations p ON p.id = f.plantation_id
     LEFT JOIN users u ON u.id = wu.recorded_by
     WHERE $where ORDER BY wu.date DESC",
    $params
);

$totalLitres = array_sum(array_column($records, 'volume_litres'));
$fields      = dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f JOIN plantations p ON p.id=f.plantation_id ORDER BY p.name, f.name");
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-droplet-fill text-info me-2"></i>Water & Soil Management</h4>
    <p class="text-muted mb-0">Track irrigation and water usage</p>
  </div>
  <button class="btn btn-info text-white" data-bs-toggle="modal" data-bs-target="#addWaterModal">
    <i class="bi bi-plus-circle me-1"></i>Log Water Usage
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-teal"><i class="bi bi-droplet-fill"></i></div>
        <div>
          <div class="stat-value" style="color:#0891b2;"><?= number_format($totalLitres) ?></div>
          <div class="stat-label">Total Litres</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-clipboard-data"></i></div>
        <div>
          <div class="stat-value text-primary"><?= count($records) ?></div>
          <div class="stat-label">Records</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-layout-split"></i></div>
        <div>
          <div class="stat-value text-success"><?= count(array_unique(array_column($records,'field_name'))) ?></div>
          <div class="stat-label">Fields</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-graph-up"></i></div>
        <div>
          <div class="stat-value text-warning">
            <?= count($records) ? number_format($totalLitres / count($records)) : '—' ?>
          </div>
          <div class="stat-label">Avg L/session</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Filter + Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><i class="bi bi-droplet text-info me-2"></i>Water Usage Records</span>
    <form method="GET" class="d-flex gap-1 align-items-center flex-wrap">
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $dateFrom ?>" style="width:130px">
      <span class="text-muted">–</span>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $dateTo ?>" style="width:130px">
      <button type="submit" class="btn btn-sm btn-outline-info">Filter</button>
      <a href="<?= APP_URL ?>/pages/water/index.php" class="btn btn-sm btn-outline-secondary">Clear</a>
    </form>
  </div>
  <?php if (empty($records)): ?>
  <div class="card-body text-center text-muted py-5">
    <i class="bi bi-droplet fs-2 d-block mb-2 opacity-25"></i>No water usage records in this period.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0 align-middle">
      <thead class="table-light">
        <tr>
          <th>Date</th><th>Field</th><th>Plantation</th><th>Volume (L)</th>
          <th>Method</th><th>Soil Moisture %</th><th>By</th>
          <?php if(hasRole('Admin','Manager')): ?><th></th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($records as $r): ?>
        <tr>
          <td><?= date('d M Y', strtotime($r['date'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($r['field_name']) ?></td>
          <td class="small text-muted"><?= htmlspecialchars($r['plantation_name']) ?></td>
          <td class="fw-bold" style="color:#0891b2;"><?= number_format($r['volume_litres']) ?> L</td>
          <td><span class="badge bg-info text-dark bg-opacity-75"><?= htmlspecialchars($r['irrigation_method'] ?? '—') ?></span></td>
          <td>
            <?php if (isset($r['soil_moisture_before'])): ?>
            <span class="text-muted"><?= $r['soil_moisture_before'] ?>%</span>
            → <span class="fw-semibold"><?= $r['soil_moisture_after'] ?? '—' ?>%</span>
            <?php else: ?>—<?php endif; ?>
          </td>
          <td class="small text-muted"><?= htmlspecialchars($r['recorded_by_name'] ?? '—') ?></td>
          <?php if(hasRole('Admin','Manager')): ?>
          <td>
            <form method="POST" action="<?= APP_URL ?>/pages/water/delete.php" onsubmit="return confirm('Delete?')">
              <input type="hidden" name="id" value="<?= $r['id'] ?>">
              <button class="btn btn-xs btn-outline-danger"><i class="bi bi-trash"></i></button>
            </form>
          </td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="3" class="text-end">Total:</td>
          <td style="color:#0891b2;"><?= number_format($totalLitres) ?> L</td>
          <td colspan="4"><?= count($records) ?> records</td>
        </tr>
      </tfoot>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Add Water Modal -->
<div class="modal fade" id="addWaterModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header border-0 bg-info bg-opacity-10">
        <h6 class="modal-title"><i class="bi bi-droplet-fill text-info me-2"></i>Log Water Usage</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="<?= APP_URL ?>/pages/water/add.php">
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
            <div class="col-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Volume (Litres) <span class="text-danger">*</span></label>
              <input type="number" name="volume_litres" min="1" class="form-control" placeholder="e.g. 5000" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Irrigation Method</label>
              <select name="irrigation_method" class="form-select">
                <option value="">— Select —</option>
                <option>Drip irrigation</option>
                <option>Sprinkler</option>
                <option>Flood irrigation</option>
                <option>Rain-fed</option>
                <option>Manual</option>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Soil Moisture Before (%)</label>
              <input type="number" name="soil_moisture_before" min="0" max="100" class="form-control" placeholder="e.g. 35">
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Soil Moisture After (%)</label>
              <input type="number" name="soil_moisture_after" min="0" max="100" class="form-control" placeholder="e.g. 65">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-info text-white"><i class="bi bi-droplet me-1"></i>Log Water</button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>.btn-xs{padding:2px 7px;font-size:12px;}</style>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
