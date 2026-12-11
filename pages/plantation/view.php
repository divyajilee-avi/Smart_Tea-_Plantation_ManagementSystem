<?php
$pageTitle  = 'View Plantation';
$activePage = 'plantation';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin','Owner','Manager','Agronomist');

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/plantation/index.php'); exit(); }

$p = dbOne("SELECT p.*, u.name AS owner_name FROM plantations p
            LEFT JOIN users u ON u.id = p.created_by WHERE p.id = ?", [$id]);
if (!$p) { flash('danger','Plantation not found.'); header('Location: ' . APP_URL . '/pages/plantation/index.php'); exit(); }

// Owner scope check
if ($currentUser['role'] === 'Owner' && $p['created_by'] != $currentUser['id']) {
    requireRole('__none__'); // triggers 403
}

$fields = dbAll("SELECT f.*, t.name AS variety_name FROM fields f
                 LEFT JOIN tea_varieties t ON t.id = f.tea_variety_id
                 WHERE f.plantation_id = ? ORDER BY f.name", [$id]);

$recentHarvest = dbAll("SELECT pr.*, f.name AS field_name FROM production_records pr
                        JOIN fields f ON f.id = pr.field_id
                        WHERE f.plantation_id = ? ORDER BY pr.harvest_date DESC LIMIT 10", [$id]);

$diseaseCnt = dbOne("SELECT COUNT(*) AS cnt FROM disease_detections dd
                     JOIN fields f ON f.id = dd.field_id WHERE f.plantation_id = ?", [$id]);
?>

<!-- Breadcrumb -->
<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/index.php">Plantations</a></li>
    <li class="breadcrumb-item active"><?= htmlspecialchars($p['name']) ?></li>
  </ol>
</nav>

<?php showFlash(); ?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-geo-alt-fill text-success me-2"></i><?= htmlspecialchars($p['name']) ?></h4>
    <p class="text-muted mb-0"><i class="bi bi-pin-map me-1"></i><?= htmlspecialchars($p['location'] ?? 'N/A') ?></p>
  </div>
  <div class="d-flex gap-2">
    <?php if (hasRole('Admin','Owner')): ?>
    <a href="<?= APP_URL ?>/pages/plantation/edit.php?id=<?= $id ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-pencil me-1"></i>Edit
    </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/pages/fields/add.php?plantation_id=<?= $id ?>" class="btn btn-success btn-sm">
      <i class="bi bi-plus me-1"></i>Add Field
    </a>
    <a href="<?= APP_URL ?>/pages/plantation/index.php" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
  </div>
</div>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-green mx-auto mb-2"><i class="bi bi-map-fill"></i></div>
      <div class="stat-value text-green-dark text-center"><?= number_format($p['total_area'],1) ?> ha</div>
      <div class="stat-label text-center">Total Area</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-teal mx-auto mb-2"><i class="bi bi-layout-split"></i></div>
      <div class="stat-value text-center" style="color:#0891b2;"><?= count($fields) ?></div>
      <div class="stat-label text-center">Fields</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-orange mx-auto mb-2"><i class="bi bi-arrow-up-circle-fill"></i></div>
      <div class="stat-value text-warning text-center"><?= number_format($p['altitude']??0) ?> m</div>
      <div class="stat-label text-center">Altitude</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-red mx-auto mb-2"><i class="bi bi-bug-fill"></i></div>
      <div class="stat-value text-danger text-center"><?= $diseaseCnt['cnt'] ?? 0 ?></div>
      <div class="stat-label text-center">Disease Reports</div>
    </div>
  </div>
</div>

<div class="row g-3">

  <!-- Plantation Details -->
  <div class="col-12 col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-info-circle text-success me-2"></i>Plantation Details</div>
      <div class="card-body">
        <table class="table table-sm mb-0">
          <tr><th class="text-muted fw-normal" style="width:40%">Name</th><td><?= htmlspecialchars($p['name']) ?></td></tr>
          <tr><th class="text-muted fw-normal">Location</th><td><?= htmlspecialchars($p['location'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Total Area</th><td><?= number_format($p['total_area'],2) ?> ha</td></tr>
          <tr><th class="text-muted fw-normal">Altitude</th><td><?= number_format($p['altitude']??0) ?> m</td></tr>
          <tr><th class="text-muted fw-normal">Established</th><td><?= $p['established_year'] ?? '—' ?></td></tr>
          <tr><th class="text-muted fw-normal">Owner</th><td><?= htmlspecialchars($p['owner_name'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Status</th>
              <td><span class="badge <?= ($p['is_active']??1) ? 'bg-success' : 'bg-secondary' ?>">
                <?= ($p['is_active']??1) ? 'Active' : 'Inactive' ?></span></td></tr>
          <?php if (!empty($p['latitude'])): ?>
          <tr><th class="text-muted fw-normal">GPS</th>
              <td><?= $p['latitude'] ?>, <?= $p['longitude'] ?></td></tr>
          <?php endif; ?>
          <?php if (!empty($p['description'])): ?>
          <tr><th class="text-muted fw-normal">Notes</th><td><?= nl2br(htmlspecialchars($p['description'])) ?></td></tr>
          <?php endif; ?>
        </table>
      </div>
    </div>
  </div>

  <!-- Map -->
  <div class="col-12 col-lg-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-map text-success me-2"></i>Location on Map</div>
      <div class="card-body p-0">
        <?php if (!empty($p['latitude']) && !empty($p['longitude'])): ?>
        <div id="viewMap" style="height:300px;border-radius:0 0 12px 12px;"></div>
        <?php else: ?>
        <div class="text-center text-muted py-5">
          <i class="bi bi-geo-alt fs-1 opacity-25 d-block mb-2"></i>
          No GPS coordinates set.
          <?php if (hasRole('Admin','Owner')): ?>
          <a href="<?= APP_URL ?>/pages/plantation/edit.php?id=<?= $id ?>">Edit to add location</a>
          <?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Fields List -->
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-layout-split text-success me-2"></i>Fields (<?= count($fields) ?>)</span>
        <?php if (hasRole('Admin','Owner','Manager')): ?>
        <a href="<?= APP_URL ?>/pages/fields/add.php?plantation_id=<?= $id ?>" class="btn btn-success btn-sm">
          <i class="bi bi-plus me-1"></i>Add Field
        </a>
        <?php endif; ?>
      </div>
      <?php if (empty($fields)): ?>
      <div class="card-body text-center text-muted py-4">
        <i class="bi bi-layout-split fs-2 d-block mb-2 opacity-25"></i>No fields yet.
      </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr>
              <th>Field Name</th><th>Variety</th><th>Area (ha)</th>
              <th>Planting Date</th><th>Status</th><th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($fields as $f): ?>
            <tr>
              <td class="fw-semibold"><?= htmlspecialchars($f['name']) ?></td>
              <td><?= htmlspecialchars($f['variety_name'] ?? '—') ?></td>
              <td><?= number_format($f['area_ha'],2) ?></td>
              <td><?= $f['planting_date'] ? date('d M Y', strtotime($f['planting_date'])) : '—' ?></td>
              <td><span class="badge <?= ($f['is_active']??1) ? 'bg-success' : 'bg-secondary' ?> bg-opacity-75">
                  <?= ($f['is_active']??1) ? 'Active' : 'Inactive' ?></span></td>
              <td>
                <a href="<?= APP_URL ?>/pages/fields/view.php?id=<?= $f['id'] ?>" class="btn btn-xs btn-outline-success">View</a>
                <?php if (hasRole('Admin','Owner','Manager')): ?>
                <a href="<?= APP_URL ?>/pages/fields/edit.php?id=<?= $f['id'] ?>" class="btn btn-xs btn-outline-primary">Edit</a>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Recent Harvest -->
  <?php if (!empty($recentHarvest)): ?>
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-basket text-success me-2"></i>Recent Harvest Records</span>
        <a href="<?= APP_URL ?>/pages/harvesting/index.php?plantation_id=<?= $id ?>" class="small text-success text-decoration-none">View All</a>
      </div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Date</th><th>Field</th><th>Quantity (kg)</th><th>Grade</th><th>Pluckers</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentHarvest as $h): ?>
            <tr>
              <td><?= date('d M Y', strtotime($h['harvest_date'])) ?></td>
              <td><?= htmlspecialchars($h['field_name']) ?></td>
              <td class="fw-semibold text-success"><?= number_format($h['quantity_kg'],1) ?> kg</td>
              <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($h['quality_grade'] ?? '—') ?></span></td>
              <td><?= $h['plucker_count'] ?? '—' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php if (!empty($p['latitude'])): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const map = L.map('viewMap').setView([<?= $p['latitude'] ?>, <?= $p['longitude'] ?>], 14);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '© OpenStreetMap contributors'
}).addTo(map);
const greenIcon = L.icon({
  iconUrl: 'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-green.png',
  shadowUrl: 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
  iconSize:[25,41], iconAnchor:[12,41], popupAnchor:[1,-34], shadowSize:[41,41]
});
L.marker([<?= $p['latitude'] ?>, <?= $p['longitude'] ?>], {icon: greenIcon})
 .addTo(map)
 .bindPopup('<strong><?= htmlspecialchars(addslashes($p['name'])) ?></strong><br><?= htmlspecialchars(addslashes($p['location'] ?? '')) ?>')
 .openPopup();
</script>
<?php endif; ?>

<style>
.btn-xs { padding: 2px 8px; font-size: 12px; }
</style>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
