<?php
$pageTitle  = 'Harvesting';
$activePage = 'harvesting';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role           = $currentUser['role'];
$userId         = $currentUser['id'];
$plantationId   = (int)($_GET['plantation_id'] ?? 0);
$fieldId        = (int)($_GET['field_id'] ?? 0);

// Date filter
$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');

// Build WHERE clause
$params = [$dateFrom, $dateTo];
$where  = 'pr.harvest_date BETWEEN ? AND ?';

if ($plantationId) { $where .= ' AND p.id = ?'; $params[] = $plantationId; }
if ($fieldId)      { $where .= ' AND f.id = ?'; $params[] = $fieldId; }
if ($role === 'Field Worker') { $where .= ' AND pr.recorded_by = ?'; $params[] = $userId; }

$records = dbAll(
    "SELECT pr.*, f.name AS field_name, p.name AS plantation_name,
            u.name AS recorded_by_name
     FROM production_records pr
     JOIN fields f ON f.id = pr.field_id
     JOIN plantations p ON p.id = f.plantation_id
     LEFT JOIN users u ON u.id = pr.recorded_by
     WHERE $where
     ORDER BY pr.harvest_date DESC, pr.id DESC",
    $params
);

$totalKg       = array_sum(array_column($records, 'quantity_kg'));
$plantations   = dbAll("SELECT id, name FROM plantations ORDER BY name");
$fields        = dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f
                        JOIN plantations p ON p.id = f.plantation_id ORDER BY p.name, f.name");
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-basket-fill text-success me-2"></i>Harvesting Records</h4>
    <p class="text-muted mb-0">Tea leaf harvest production log</p>
  </div>
  <?php if (hasRole('Admin','Owner','Manager','Field Worker')): ?>
  <a href="<?= APP_URL ?>/pages/harvesting/add.php" class="btn btn-success">
    <i class="bi bi-plus-circle me-1"></i>Log Harvest
  </a>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-basket-fill"></i></div>
        <div>
          <div class="stat-value text-green-dark"><?= number_format($totalKg, 1) ?></div>
          <div class="stat-label">Total kg</div>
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
        <div class="stat-icon icon-bg-teal"><i class="bi bi-layout-split"></i></div>
        <div>
          <div class="stat-value" style="color:#0891b2;"><?= count(array_unique(array_column($records,'field_name'))) ?></div>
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
            <?= count($records) ? number_format($totalKg / count($records), 1) : '—' ?>
          </div>
          <div class="stat-label">Avg kg/day</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Filters -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-end">
      <div>
        <label class="form-label small mb-1">From</label>
        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $dateFrom ?>">
      </div>
      <div>
        <label class="form-label small mb-1">To</label>
        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $dateTo ?>">
      </div>
      <div>
        <label class="form-label small mb-1">Plantation</label>
        <select name="plantation_id" class="form-select form-select-sm w-auto">
          <option value="">All Plantations</option>
          <?php foreach ($plantations as $pl): ?>
          <option value="<?= $pl['id'] ?>" <?= $plantationId == $pl['id'] ? 'selected' : '' ?>><?= htmlspecialchars($pl['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="form-label small mb-1">Field</label>
        <select name="field_id" class="form-select form-select-sm w-auto">
          <option value="">All Fields</option>
          <?php foreach ($fields as $fi): ?>
          <option value="<?= $fi['id'] ?>" <?= $fieldId == $fi['id'] ? 'selected' : '' ?>>
            <?= htmlspecialchars($fi['plantation_name'] . ' – ' . $fi['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-flex gap-1 align-self-end">
        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="<?= APP_URL ?>/pages/harvesting/index.php" class="btn btn-sm btn-outline-secondary">Clear</a>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<?php if (empty($records)): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <div style="font-size:4rem">🌿</div>
    <h5 class="mt-3 text-muted">No harvest records found</h5>
    <?php if (hasRole('Admin','Owner','Manager','Field Worker')): ?>
    <a href="<?= APP_URL ?>/pages/harvesting/add.php" class="btn btn-success mt-2">
      <i class="bi bi-plus-circle me-1"></i>Log First Harvest
    </a>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>
<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th>Date</th>
            <th>Plantation</th>
            <th>Field</th>
            <th>Quantity (kg)</th>
            <th>Grade</th>
            <th>Pluckers</th>
            <th>Recorded By</th>
            <?php if (hasRole('Admin','Manager')): ?><th>Actions</th><?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($records as $r): ?>
          <tr>
            <td><?= date('d M Y', strtotime($r['harvest_date'])) ?></td>
            <td class="small text-muted"><?= htmlspecialchars($r['plantation_name']) ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($r['field_name']) ?></td>
            <td class="fw-bold text-success"><?= number_format($r['quantity_kg'], 1) ?> kg</td>
            <td>
              <?php
              $gradeColors = ['Premium'=>'success','Fine'=>'info','BOP'=>'primary','OP'=>'warning','Dust'=>'secondary'];
              $gc = $gradeColors[$r['quality_grade'] ?? ''] ?? 'secondary';
              ?>
              <span class="badge bg-<?= $gc ?> bg-opacity-75"><?= htmlspecialchars($r['quality_grade'] ?? '—') ?></span>
            </td>
            <td><?= $r['plucker_count'] ?? '—' ?></td>
            <td class="small text-muted"><?= htmlspecialchars($r['recorded_by_name'] ?? '—') ?></td>
            <?php if (hasRole('Admin','Manager')): ?>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= APP_URL ?>/pages/harvesting/edit.php?id=<?= $r['id'] ?>" class="btn btn-xs btn-outline-primary" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <button class="btn btn-xs btn-outline-danger" onclick="confirmDelete(<?= $r['id'] ?>)" title="Delete">
                  <i class="bi bi-trash"></i>
                </button>
              </div>
            </td>
            <?php endif; ?>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot class="table-light fw-bold">
          <tr>
            <td colspan="3" class="text-end">Total:</td>
            <td class="text-success"><?= number_format($totalKg, 1) ?> kg</td>
            <td colspan="<?= hasRole('Admin','Manager') ? 4 : 3 ?>">
              <?= count($records) ?> records
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h6 class="modal-title text-danger"><i class="bi bi-trash me-2"></i>Delete Record</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <p>Delete this harvest record?</p>
        <p class="small text-muted">This action is auditable but cannot be undone.</p>
      </div>
      <div class="modal-footer border-0 justify-content-center gap-2">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <form method="POST" action="<?= APP_URL ?>/pages/harvesting/delete.php">
          <input type="hidden" name="id" id="deleteHarvestId">
          <button type="submit" class="btn btn-danger btn-sm">Delete</button>
        </form>
      </div>
    </div>
  </div>
</div>

<style>.btn-xs{padding:2px 7px;font-size:12px;}</style>
<script>
function confirmDelete(id) {
  document.getElementById('deleteHarvestId').value = id;
  new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
