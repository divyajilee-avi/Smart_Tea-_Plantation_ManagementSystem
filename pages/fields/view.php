<?php
$pageTitle  = 'View Field';
$activePage = 'fields';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/fields/index.php'); exit(); }

$f = dbOne("SELECT f.*, p.name AS plantation_name, t.name AS variety_name
            FROM fields f
            LEFT JOIN plantations p ON p.id = f.plantation_id
            LEFT JOIN tea_varieties t ON t.id = f.tea_variety_id
            WHERE f.id = ?", [$id]);
if (!$f) { flash('danger','Field not found.'); header('Location: ' . APP_URL . '/pages/fields/index.php'); exit(); }

$recentHarvest = dbAll(
    "SELECT * FROM production_records WHERE field_id = ? ORDER BY harvest_date DESC LIMIT 10", [$id]);
$totalHarvest  = dbOne("SELECT COALESCE(SUM(quantity_kg),0) AS total FROM production_records WHERE field_id = ?", [$id]);
$latestSensor  = dbOne("SELECT * FROM sensor_readings WHERE field_id = ? ORDER BY recorded_at DESC LIMIT 1", [$id]);
$diseases      = dbAll("SELECT dd.*, dc.name AS category_name FROM disease_detections dd
                        LEFT JOIN disease_categories dc ON dc.id = dd.disease_category_id
                        WHERE dd.field_id = ? ORDER BY dd.detected_at DESC LIMIT 5", [$id]);
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/index.php">Plantations</a></li>
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $f['plantation_id'] ?>"><?= htmlspecialchars($f['plantation_name']) ?></a></li>
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/fields/index.php?plantation_id=<?= $f['plantation_id'] ?>">Fields</a></li>
    <li class="breadcrumb-item active"><?= htmlspecialchars($f['name']) ?></li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-layout-split text-success me-2"></i><?= htmlspecialchars($f['name']) ?></h4>
    <p class="text-muted mb-0"><?= htmlspecialchars($f['plantation_name']) ?></p>
  </div>
  <div class="d-flex gap-2">
    <?php if (hasRole('Admin','Owner','Manager')): ?>
    <a href="<?= APP_URL ?>/pages/fields/edit.php?id=<?= $id ?>" class="btn btn-primary btn-sm">
      <i class="bi bi-pencil me-1"></i>Edit
    </a>
    <?php endif; ?>
    <?php if (hasRole('Admin','Owner','Manager','Field Worker')): ?>
    <a href="<?= APP_URL ?>/pages/harvesting/add.php?field_id=<?= $id ?>" class="btn btn-success btn-sm">
      <i class="bi bi-basket me-1"></i>Log Harvest
    </a>
    <?php endif; ?>
    <a href="<?= APP_URL ?>/pages/fields/index.php?plantation_id=<?= $f['plantation_id'] ?>" class="btn btn-outline-secondary btn-sm">
      <i class="bi bi-arrow-left me-1"></i>Back
    </a>
  </div>
</div>

<?php showFlash(); ?>

<!-- Stat Cards -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-green mx-auto mb-2"><i class="bi bi-map-fill"></i></div>
      <div class="stat-value text-green-dark text-center"><?= number_format($f['area_ha'],2) ?> ha</div>
      <div class="stat-label text-center">Field Area</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-blue mx-auto mb-2"><i class="bi bi-basket-fill"></i></div>
      <div class="stat-value text-primary text-center"><?= number_format($totalHarvest['total'],1) ?></div>
      <div class="stat-label text-center">Total Harvest (kg)</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-orange mx-auto mb-2"><i class="bi bi-thermometer-half"></i></div>
      <div class="stat-value text-warning text-center"><?= $latestSensor ? $latestSensor['temperature'].'°C' : '—' ?></div>
      <div class="stat-label text-center">Temperature</div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 h-100">
      <div class="stat-icon icon-bg-teal mx-auto mb-2"><i class="bi bi-droplet-fill"></i></div>
      <div class="stat-value text-center" style="color:#0891b2;"><?= $latestSensor ? $latestSensor['soil_moisture'].'%' : '—' ?></div>
      <div class="stat-label text-center">Soil Moisture</div>
    </div>
  </div>
</div>

<div class="row g-3">
  <!-- Field Details -->
  <div class="col-12 col-md-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-info-circle text-success me-2"></i>Field Information</div>
      <div class="card-body">
        <table class="table table-sm mb-0">
          <tr><th class="text-muted fw-normal" width="40%">Name</th><td><?= htmlspecialchars($f['name']) ?></td></tr>
          <tr><th class="text-muted fw-normal">Plantation</th>
              <td><a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $f['plantation_id'] ?>" class="text-success"><?= htmlspecialchars($f['plantation_name']) ?></a></td></tr>
          <tr><th class="text-muted fw-normal">Tea Variety</th><td><?= htmlspecialchars($f['variety_name'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Area</th><td><?= number_format($f['area_ha'],2) ?> ha</td></tr>
          <tr><th class="text-muted fw-normal">Planting Date</th><td><?= $f['planting_date'] ? date('d M Y', strtotime($f['planting_date'])) : '—' ?></td></tr>
          <tr><th class="text-muted fw-normal">Pruning Cycle</th><td><?= htmlspecialchars($f['pruning_cycle'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Status</th>
              <td><span class="badge <?= ($f['is_active']??1) ? 'bg-success' : 'bg-secondary' ?>">
                <?= ($f['is_active']??1) ? 'Active' : 'Inactive' ?></span></td></tr>
        </table>
      </div>
    </div>
  </div>

  <!-- Sensor Readings -->
  <div class="col-12 col-md-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-cpu text-info me-2"></i>Latest Sensor Data
        <?php if ($latestSensor): ?>
        <small class="text-muted ms-2"><?= date('d M Y H:i', strtotime($latestSensor['recorded_at'])) ?></small>
        <?php endif; ?>
      </div>
      <div class="card-body">
        <?php if ($latestSensor): ?>
        <div class="row g-3 text-center">
          <div class="col-6">
            <div class="border rounded p-3">
              <div class="fs-4">🌡️</div>
              <div class="fw-bold fs-5"><?= $latestSensor['temperature'] ?> °C</div>
              <div class="text-muted small">Temperature</div>
            </div>
          </div>
          <div class="col-6">
            <div class="border rounded p-3">
              <div class="fs-4">💧</div>
              <div class="fw-bold fs-5"><?= $latestSensor['humidity'] ?> %</div>
              <div class="text-muted small">Humidity</div>
            </div>
          </div>
          <div class="col-6">
            <div class="border rounded p-3">
              <div class="fs-4">🌱</div>
              <div class="fw-bold fs-5"><?= $latestSensor['soil_moisture'] ?> %</div>
              <div class="text-muted small">Soil Moisture</div>
            </div>
          </div>
          <div class="col-6">
            <div class="border rounded p-3">
              <div class="fs-4">🌧️</div>
              <div class="fw-bold fs-5"><?= $latestSensor['rainfall'] ?? 0 ?> mm</div>
              <div class="text-muted small">Rainfall</div>
            </div>
          </div>
        </div>
        <?php else: ?>
        <div class="text-center text-muted py-4">
          <i class="bi bi-cpu fs-2 d-block mb-2 opacity-25"></i>No sensor data available.
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Recent Harvest -->
  <div class="col-12">
    <div class="card">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-basket text-success me-2"></i>Harvest History</span>
        <a href="<?= APP_URL ?>/pages/harvesting/add.php?field_id=<?= $id ?>" class="btn btn-success btn-sm">
          <i class="bi bi-plus me-1"></i>Log Harvest
        </a>
      </div>
      <?php if (empty($recentHarvest)): ?>
      <div class="card-body text-center text-muted py-4">
        <i class="bi bi-basket fs-2 d-block mb-2 opacity-25"></i>No harvest records yet.
      </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Date</th><th>Quantity</th><th>Grade</th><th>Pluckers</th></tr>
          </thead>
          <tbody>
            <?php foreach ($recentHarvest as $h): ?>
            <tr>
              <td><?= date('d M Y', strtotime($h['harvest_date'])) ?></td>
              <td class="fw-semibold text-success"><?= number_format($h['quantity_kg'],1) ?> kg</td>
              <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($h['quality_grade'] ?? '—') ?></span></td>
              <td><?= $h['plucker_count'] ?? '—' ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Disease Reports -->
  <?php if (!empty($diseases)): ?>
  <div class="col-12">
    <div class="card">
      <div class="card-header"><i class="bi bi-bug text-danger me-2"></i>Recent Disease Reports</div>
      <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
          <thead class="table-light">
            <tr><th>Date</th><th>Disease</th><th>Severity</th><th>Status</th></tr>
          </thead>
          <tbody>
            <?php foreach ($diseases as $d): ?>
            <tr>
              <td><?= date('d M Y', strtotime($d['detected_at'])) ?></td>
              <td><?= htmlspecialchars($d['category_name'] ?? $d['description'] ?? '—') ?></td>
              <td><span class="badge bg-<?= $d['severity'] === 'high' ? 'danger' : ($d['severity'] === 'medium' ? 'warning text-dark' : 'success') ?>">
                <?= ucfirst($d['severity'] ?? 'low') ?></span></td>
              <td><span class="badge bg-secondary"><?= ucfirst($d['status'] ?? 'open') ?></span></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
