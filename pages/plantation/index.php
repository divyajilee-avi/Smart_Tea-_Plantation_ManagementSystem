<?php
$pageTitle  = 'All Plantations';
$activePage = 'plantation';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Owner', 'FactoryAdmin', 'AgriculturalOfficer');

$role   = $currentUser['role'];
$userId = $currentUser['id'];

// Owner — own plantations only
if ($role === 'Owner') {
    $ownerId     = $currentUser['owner_id'];
    $plantations = dbAll(
        "SELECT p.*, COUNT(DISTINCT f.id) AS field_count,
                COALESCE(SUM(f.area_ha),0) AS total_field_area
         FROM plantations p
         LEFT JOIN fields f ON f.plantation_id = p.id
         WHERE p.owner_id = ?
         GROUP BY p.id ORDER BY p.created_at DESC",
        [$ownerId]
    );

// Admin — all plantations with owner name
} else {
    $plantations = dbAll(
        "SELECT p.*,
                u.name AS owner_name,
                COUNT(DISTINCT f.id) AS field_count,
                COALESCE(SUM(f.area_ha),0) AS total_field_area
         FROM plantations p
         LEFT JOIN tea_owners own ON own.id = p.owner_id
         LEFT JOIN users u ON u.id = own.user_id
         LEFT JOIN fields f ON f.plantation_id = p.id
         GROUP BY p.id ORDER BY u.name, p.name"
    );
}
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-geo-alt-fill text-success me-2"></i>Plantations</h4>
    <p class="text-muted mb-0">Manage tea plantation estates</p>
  </div>
  <?php if (hasRole('Admin', 'Owner')): ?>
  <a href="<?= APP_URL ?>/pages/plantation/add.php" class="btn btn-success">
    <i class="bi bi-plus-circle me-1"></i> Add Plantation
  </a>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Stats Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-geo-alt-fill"></i></div>
        <div>
          <div class="stat-value text-green-dark"><?= count($plantations) ?></div>
          <div class="stat-label">Plantations</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-teal"><i class="bi bi-layers-fill"></i></div>
        <div>
          <div class="stat-value" style="color:#0891b2;"><?= array_sum(array_column($plantations, 'field_count')) ?></div>
          <div class="stat-label">Total Fields</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-map-fill"></i></div>
        <div>
          <div class="stat-value text-primary"><?= number_format(array_sum(array_column($plantations, 'extent_ha')), 1) ?></div>
          <div class="stat-label">Total Area (ha)</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-arrow-up-circle-fill"></i></div>
        <div>
          <div class="stat-value text-warning">
            <?php
            $avg = count($plantations) ? array_sum(array_column($plantations,'altitude_m')) / count($plantations) : 0;
            echo number_format($avg, 0);
            ?>
          </div>
          <div class="stat-label">Avg Altitude (m)</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Search Bar -->
<div class="card mb-3">
  <div class="card-body py-2">
    <div class="d-flex gap-2 flex-wrap">
      <input type="text" id="searchInput" class="form-control form-control-sm w-auto flex-grow-1"
             placeholder="🔍 Search plantation name, location...">
      <select id="filterStatus" class="form-select form-select-sm w-auto">
        <option value="">All Status</option>
        <option value="active">Active</option>
        <option value="inactive">Inactive</option>
      </select>
    </div>
  </div>
</div>

<!-- Plantation Cards Grid -->
<?php if (empty($plantations)): ?>
<div class="card">
  <div class="card-body text-center py-5">
    <div style="font-size:4rem">🌿</div>
    <h5 class="mt-3 text-muted">No plantations found</h5>
    <?php if (hasRole('Admin','Owner')): ?>
    <a href="<?= APP_URL ?>/pages/plantation/add.php" class="btn btn-success mt-2">
      <i class="bi bi-plus-circle me-1"></i> Add First Plantation
    </a>
    <?php endif; ?>
  </div>
</div>
<?php else: ?>
<div class="row g-3" id="plantationGrid">
  <?php foreach ($plantations as $p): ?>
  <div class="col-12 col-md-6 col-xl-4 plantation-card-wrap"
       data-name="<?= strtolower(htmlspecialchars($p['name'])) ?>"
       data-location="<?= strtolower(htmlspecialchars($p['location'] ?? '')) ?>"
       data-status="<?= $p['is_active'] ?? 1 ? 'active' : 'inactive' ?>">
    <div class="card h-100 shadow-sm hover-card">
      <!-- Card Header with map background feel -->
      <div class="card-header d-flex justify-content-between align-items-start py-3"
           style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;border-radius:12px 12px 0 0;">
        <div>
          <h6 class="mb-1 fw-bold"><?= htmlspecialchars($p['name']) ?></h6>
          <div class="small opacity-75"><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($p['location'] ?? 'N/A') ?></div>
        </div>
        <span class="badge <?= ($p['is_active'] ?? 1) ? 'bg-success' : 'bg-secondary' ?> mt-1">
          <?= ($p['is_active'] ?? 1) ? 'Active' : 'Inactive' ?>
        </span>
      </div>
      <div class="card-body">
        <!-- Stats Row -->
        <div class="row g-2 text-center mb-3">
          <div class="col-4">
            <div class="fw-bold text-success"><?= number_format($p['extent_ha'] ?? 0, 1) ?></div>
            <div class="text-muted" style="font-size:11px;">Area (ha)</div>
          </div>
          <div class="col-4">
            <div class="fw-bold text-primary"><?= $p['field_count'] ?></div>
            <div class="text-muted" style="font-size:11px;">Fields</div>
          </div>
          <div class="col-4">
            <div class="fw-bold text-warning"><?= number_format($p['altitude_m'] ?? 0) ?></div>
            <div class="text-muted" style="font-size:11px;">Alt (m)</div>
          </div>
        </div>

        <div class="d-flex flex-wrap gap-1 mb-2">
          <?php if (!empty($p['established_year'])): ?>
          <span class="badge bg-light text-dark border"><i class="bi bi-calendar3 me-1"></i>Est. <?= $p['established_year'] ?></span>
          <?php endif; ?>
          <?php if (!empty($p['gps_lat'])): ?>
          <span class="badge bg-light text-dark border"><i class="bi bi-pin-map me-1"></i>GPS</span>
          <?php endif; ?>
          <?php if (!empty($p['owner_name'])): ?>
          <span class="badge bg-info text-dark border"><i class="bi bi-person me-1"></i><?= htmlspecialchars($p['owner_name']) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <!-- Card Actions -->
      <div class="card-footer bg-transparent d-flex gap-2">
        <a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $p['id'] ?>"
           class="btn btn-sm btn-outline-success flex-fill">
          <i class="bi bi-eye me-1"></i>View
        </a>
        <?php if (hasRole('Admin','Owner')): ?>
        <a href="<?= APP_URL ?>/pages/plantation/edit.php?id=<?= $p['id'] ?>"
           class="btn btn-sm btn-outline-primary flex-fill">
          <i class="bi bi-pencil me-1"></i>Edit
        </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/pages/fields/index.php?plantation_id=<?= $p['id'] ?>"
           class="btn btn-sm btn-outline-secondary flex-fill">
          <i class="bi bi-layout-split me-1"></i>Fields
        </a>
        <?php if (hasRole('Admin')): ?>
        <button class="btn btn-sm btn-outline-danger" onclick="confirmDelete(<?= $p['id'] ?>, '<?= htmlspecialchars(addslashes($p['name'])) ?>')" title="Delete">
          <i class="bi bi-trash"></i>
        </button>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Delete Modal -->
<div class="modal fade" id="deleteModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <div class="modal-content">
      <div class="modal-header border-0">
        <h6 class="modal-title text-danger"><i class="bi bi-trash me-2"></i>Delete Plantation</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body text-center">
        <p class="mb-1">Are you sure you want to delete</p>
        <strong id="deleteItemName" class="text-danger"></strong>?
        <p class="small text-muted mt-2">This will also delete all fields and records.</p>
      </div>
      <div class="modal-footer border-0 justify-content-center gap-2">
        <button class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
        <form method="POST" action="<?= APP_URL ?>/pages/plantation/delete.php">
          <input type="hidden" name="id" id="deleteItemId">
          <button type="submit" class="btn btn-danger btn-sm">Yes, Delete</button>
        </form>
      </div>
    </div>
  </div>
</div>

<style>
.hover-card { transition: transform 0.15s, box-shadow 0.15s; border-radius: 12px !important; }
.hover-card:hover { transform: translateY(-3px); box-shadow: 0 8px 25px rgba(0,0,0,0.12) !important; }
</style>

<script>
// Search and Filter
const searchInput  = document.getElementById('searchInput');
const filterStatus = document.getElementById('filterStatus');
const cards        = document.querySelectorAll('.plantation-card-wrap');

function filterCards() {
  const q  = searchInput.value.toLowerCase();
  const st = filterStatus.value;
  cards.forEach(c => {
    const matchText   = c.dataset.name.includes(q) || c.dataset.location.includes(q);
    const matchStatus = !st || c.dataset.status === st;
    c.style.display = matchText && matchStatus ? '' : 'none';
  });
}
searchInput.addEventListener('input', filterCards);
filterStatus.addEventListener('change', filterCards);

// Delete modal
function confirmDelete(id, name) {
  document.getElementById('deleteItemId').value = id;
  document.getElementById('deleteItemName').textContent = name;
  new bootstrap.Modal(document.getElementById('deleteModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
