<?php
$pageTitle  = 'Fields';
$activePage = 'fields';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role           = $currentUser['role'];
$userId         = $currentUser['id'];
$plantationId   = (int)($_GET['plantation_id'] ?? 0);

// Build query
$params  = [];
$where   = '';
if ($plantationId) {
    $where    = ' AND f.plantation_id = ?';
    $params[] = $plantationId;
}

$fields = dbAll(
    "SELECT f.*, p.name AS plantation_name, t.name AS variety_name,
            (SELECT COUNT(*) FROM production_records pr WHERE pr.field_id = f.id) AS harvest_count,
            (SELECT COALESCE(SUM(pr.quantity_kg),0) FROM production_records pr WHERE pr.field_id = f.id) AS total_harvest
     FROM fields f
     LEFT JOIN plantations p ON p.id = f.plantation_id
     LEFT JOIN tea_varieties t ON t.id = f.tea_variety_id
     WHERE 1=1 $where
     ORDER BY p.name, f.name",
    $params
);

$varieties    = dbAll("SELECT id, name FROM tea_varieties ORDER BY name");
$plantations  = dbAll("SELECT id, name FROM plantations ORDER BY name");
$parentPlantation = $plantationId ? dbOne("SELECT name FROM plantations WHERE id = ?", [$plantationId]) : null;
?>

<!-- Breadcrumb -->
<?php if ($parentPlantation): ?>
<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/index.php">Plantations</a></li>
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $plantationId ?>"><?= htmlspecialchars($parentPlantation['name']) ?></a></li>
    <li class="breadcrumb-item active">Fields</li>
  </ol>
</nav>
<?php endif; ?>

<!-- Header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-layout-split text-success me-2"></i>
      <?= $parentPlantation ? htmlspecialchars($parentPlantation['name']) . ' – Fields' : 'All Fields' ?>
    </h4>
    <p class="text-muted mb-0">Tea cultivation fields</p>
  </div>
  <?php if (hasRole('Admin','Owner','Manager')): ?>
  <a href="<?= APP_URL ?>/pages/fields/add.php<?= $plantationId ? '?plantation_id='.$plantationId : '' ?>" class="btn btn-success">
    <i class="bi bi-plus-circle me-1"></i>Add Field
  </a>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Filter Bar -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex gap-2 flex-wrap align-items-center">
      <input type="text" name="q" class="form-control form-control-sm" style="max-width:220px"
             placeholder="🔍 Search field name..." value="<?= htmlspecialchars($_GET['q'] ?? '') ?>">
      <select name="plantation_id" class="form-select form-select-sm w-auto">
        <option value="">All Plantations</option>
        <?php foreach ($plantations as $pl): ?>
        <option value="<?= $pl['id'] ?>" <?= $plantationId == $pl['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($pl['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <select name="variety" class="form-select form-select-sm w-auto">
        <option value="">All Varieties</option>
        <?php foreach ($varieties as $v): ?>
        <option value="<?= $v['id'] ?>" <?= ($_GET['variety'] ?? '') == $v['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($v['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <button type="submit" class="btn btn-sm btn-outline-success">Filter</button>
      <a href="<?= APP_URL ?>/pages/fields/index.php" class="btn btn-sm btn-outline-secondary">Clear</a>
    </form>
  </div>
</div>

<!-- Fields Table -->
<?php if (empty($fields)): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <div style="font-size:4rem">🌿</div>
    <h5 class="mt-3 text-muted">No fields found</h5>
    <?php if (hasRole('Admin','Owner','Manager')): ?>
    <a href="<?= APP_URL ?>/pages/fields/add.php<?= $plantationId ? '?plantation_id='.$plantationId : '' ?>" class="btn btn-success mt-2">
      <i class="bi bi-plus-circle me-1"></i>Add First Field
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
            <th>#</th>
            <th>Field Name</th>
            <th>Plantation</th>
            <th>Tea Variety</th>
            <th>Area (ha)</th>
            <th>Planting Date</th>
            <th>Harvests</th>
            <th>Total Yield</th>
            <th>Status</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($fields as $i => $f): ?>
          <tr>
            <td class="text-muted"><?= $i + 1 ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($f['name']) ?></td>
            <td>
              <a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $f['plantation_id'] ?>"
                 class="text-decoration-none text-success small">
                <?= htmlspecialchars($f['plantation_name'] ?? '—') ?>
              </a>
            </td>
            <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($f['variety_name'] ?? '—') ?></span></td>
            <td><?= number_format($f['area_ha'], 2) ?></td>
            <td><?= $f['planting_date'] ? date('d M Y', strtotime($f['planting_date'])) : '—' ?></td>
            <td class="text-center"><?= $f['harvest_count'] ?></td>
            <td class="fw-semibold text-success"><?= number_format($f['total_harvest'], 1) ?> kg</td>
            <td>
              <span class="badge <?= ($f['is_active'] ?? 1) ? 'bg-success' : 'bg-secondary' ?> bg-opacity-75">
                <?= ($f['is_active'] ?? 1) ? 'Active' : 'Inactive' ?>
              </span>
            </td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= APP_URL ?>/pages/fields/view.php?id=<?= $f['id'] ?>" class="btn btn-xs btn-outline-success" title="View">
                  <i class="bi bi-eye"></i>
                </a>
                <?php if (hasRole('Admin','Owner','Manager')): ?>
                <a href="<?= APP_URL ?>/pages/fields/edit.php?id=<?= $f['id'] ?>" class="btn btn-xs btn-outline-primary" title="Edit">
                  <i class="bi bi-pencil"></i>
                </a>
                <?php endif; ?>
                <?php if (hasRole('Admin')): ?>
                <button class="btn btn-xs btn-outline-danger" onclick="confirmDelete(<?= $f['id'] ?>, '<?= htmlspecialchars(addslashes($f['name'])) ?>')" title="Delete">
                  <i class="bi bi-trash"></i>
                </button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <tfoot class="table-light fw-semibold">
          <tr>
            <td colspan="4" class="text-end">Total:</td>
            <td><?= number_format(array_sum(array_column($fields,'area_ha')), 2) ?> ha</td>
            <td></td>
            <td class="text-center"><?= array_sum(array_column($fields,'harvest_count')) ?></td>
            <td class="text-success"><?= number_format(array_sum(array_column($fields,'total_harvest')), 1) ?> kg</td>
            <td colspan="2"></td>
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
        <h6 class="modal-title text-danger"><i class="bi bi-trash me-2"></i>Delete Field</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <p>Delete field <strong id="deleteFieldName" class="text-danger"></strong>?</p>
        <p class="small text-muted">All harvest and fertilizer records for this field will also be deleted.</p>
      </div>
      <div class="modal-footer border-0 justify-content-center gap-2">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <form method="POST" action="<?= APP_URL ?>/pages/fields/delete.php">
          <input type="hidden" name="id" id="deleteFieldId">
          <button type="submit" class="btn btn-danger btn-sm">Delete</button>
        </form>
      </div>
    </div>
  </div>
</div>

<style>.btn-xs{padding:2px 7px;font-size:12px;}</style>
<script>
function confirmDelete(id, name) {
  document.getElementById('deleteFieldId').value = id;
  document.getElementById('deleteFieldName').textContent = name;
  new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
