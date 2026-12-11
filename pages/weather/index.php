<?php
$pageTitle  = 'Weather & Environment';
$activePage = 'weather';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$dateFrom = $_GET['date_from'] ?? date('Y-m-d', strtotime('-7 days'));
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$fieldId  = (int)($_GET['field_id'] ?? 0);

$params = [$dateFrom, $dateTo];
$where  = 'DATE(wr.recorded_date) BETWEEN ? AND ?';
if ($fieldId) { $where .= ' AND wr.field_id = ?'; $params[] = $fieldId; }

$weatherRecords = dbAll(
    "SELECT wr.*, f.name AS field_name, p.name AS plantation_name
     FROM weather_records wr
     LEFT JOIN fields f ON f.id = wr.field_id
     LEFT JOIN plantations p ON p.id = f.plantation_id
     WHERE $where ORDER BY wr.recorded_date DESC",
    $params
);

$latestSensor = dbAll(
    "SELECT sr.*, f.name AS field_name FROM sensor_readings sr
     JOIN fields f ON f.id = sr.field_id
     WHERE sr.recorded_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
     ORDER BY sr.recorded_at DESC LIMIT 10"
);

$fields = dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f JOIN plantations p ON p.id=f.plantation_id ORDER BY p.name, f.name");
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-cloud-sun-fill text-info me-2"></i>Weather & Environment</h4>
    <p class="text-muted mb-0">Monitor field conditions and weather data</p>
  </div>
  <?php if (hasRole('Admin','Manager','Agronomist')): ?>
  <button class="btn btn-info text-white" data-bs-toggle="modal" data-bs-target="#addWeatherModal">
    <i class="bi bi-plus-circle me-1"></i>Log Weather Data
  </button>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Live Sensor Cards -->
<?php if (!empty($latestSensor)): ?>
<div class="card mb-4">
  <div class="card-header"><i class="bi bi-cpu text-info me-2"></i>Live Sensor Readings (Last 24h)</div>
  <div class="card-body">
    <div class="row g-3">
      <?php foreach ($latestSensor as $s): ?>
      <div class="col-6 col-md-3">
        <div class="border rounded p-3 text-center h-100">
          <div class="text-muted small mb-1"><?= htmlspecialchars($s['field_name']) ?></div>
          <div class="d-flex justify-content-around mt-2">
            <div><div class="fw-bold"><?= $s['temperature'] ?>°C</div><div class="text-muted" style="font-size:10px;">Temp</div></div>
            <div><div class="fw-bold"><?= $s['humidity'] ?>%</div><div class="text-muted" style="font-size:10px;">Humidity</div></div>
            <div><div class="fw-bold"><?= $s['soil_moisture'] ?>%</div><div class="text-muted" style="font-size:10px;">Soil</div></div>
          </div>
          <div class="text-muted mt-2" style="font-size:10px;"><?= date('H:i', strtotime($s['recorded_at'])) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Field Conditions Summary (Agronomist FR-32) -->
<?php if (hasRole('Agronomist','Admin','Manager')): ?>
<div class="card mb-4">
  <div class="card-header"><i class="bi bi-table text-success me-2"></i>Field Conditions Summary</div>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0">
      <thead class="table-light">
        <tr>
          <th>Field</th><th>Plantation</th>
          <th>Temp (°C)</th><th>Humidity (%)</th>
          <th>Soil Moisture (%)</th><th>Rainfall (mm)</th>
          <th>Last Updated</th><th>Condition</th>
        </tr>
      </thead>
      <tbody>
        <?php
        $fieldConditions = dbAll(
            "SELECT f.name AS field_name, p.name AS plantation_name,
                    sr.temperature, sr.humidity, sr.soil_moisture, sr.rainfall, sr.recorded_at
             FROM sensor_readings sr
             JOIN fields f ON f.id = sr.field_id
             JOIN plantations p ON p.id = f.plantation_id
             WHERE sr.id IN (SELECT MAX(id) FROM sensor_readings GROUP BY field_id)
             ORDER BY p.name, f.name"
        );
        foreach ($fieldConditions as $fc):
            $condition = 'Optimal';
            $badge = 'success';
            if (($fc['soil_moisture'] ?? 50) < 40) { $condition = 'Needs Water'; $badge = 'warning text-dark'; }
            if (($fc['soil_moisture'] ?? 50) > 80) { $condition = 'Wet'; $badge = 'info text-dark'; }
            if (($fc['temperature'] ?? 25) > 30)   { $condition = 'Too Hot'; $badge = 'danger'; }
        ?>
        <tr>
          <td class="fw-semibold"><?= htmlspecialchars($fc['field_name']) ?></td>
          <td class="text-muted small"><?= htmlspecialchars($fc['plantation_name']) ?></td>
          <td><?= $fc['temperature'] ?? '—' ?></td>
          <td><?= $fc['humidity'] ?? '—' ?></td>
          <td><?= $fc['soil_moisture'] ?? '—' ?></td>
          <td><?= $fc['rainfall'] ?? '0' ?></td>
          <td class="text-muted small"><?= $fc['recorded_at'] ? date('d M H:i', strtotime($fc['recorded_at'])) : '—' ?></td>
          <td><span class="badge bg-<?= $badge ?>"><?= $condition ?></span></td>
        </tr>
        <?php endforeach; ?>
        <?php if (empty($fieldConditions)): ?>
        <tr><td colspan="8" class="text-center text-muted py-3">No sensor data available.</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<!-- Historical Weather Records -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span><i class="bi bi-calendar3 text-info me-2"></i>Weather Records</span>
    <form method="GET" class="d-flex gap-1 align-items-center flex-wrap">
      <select name="field_id" class="form-select form-select-sm w-auto">
        <option value="">All Fields</option>
        <?php foreach ($fields as $fi): ?>
        <option value="<?= $fi['id'] ?>" <?= $fieldId==$fi['id']?'selected':'' ?>>
          <?= htmlspecialchars($fi['plantation_name'].' – '.$fi['name']) ?>
        </option>
        <?php endforeach; ?>
      </select>
      <input type="date" name="date_from" class="form-control form-control-sm" value="<?= $dateFrom ?>" style="width:130px">
      <span class="text-muted">–</span>
      <input type="date" name="date_to" class="form-control form-control-sm" value="<?= $dateTo ?>" style="width:130px">
      <button type="submit" class="btn btn-sm btn-outline-info">Filter</button>
    </form>
  </div>
  <?php if (empty($weatherRecords)): ?>
  <div class="card-body text-center text-muted py-5">
    <i class="bi bi-cloud fs-2 d-block mb-2 opacity-25"></i>No weather records in this period.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0">
      <thead class="table-light">
        <tr><th>Date</th><th>Field</th><th>Rainfall (mm)</th><th>Temp Min/Max</th><th>Humidity</th><th>Notes</th></tr>
      </thead>
      <tbody>
        <?php foreach ($weatherRecords as $w): ?>
        <tr>
          <td><?= date('d M Y', strtotime($w['recorded_date'])) ?></td>
          <td class="small"><?= htmlspecialchars($w['field_name'] ?? $w['location'] ?? '—') ?></td>
          <td class="fw-semibold text-info"><?= number_format($w['rainfall_mm'] ?? 0, 1) ?> mm</td>
          <td><?= $w['temp_min'] ?? '—' ?> / <?= $w['temp_max'] ?? '—' ?> °C</td>
          <td><?= $w['humidity'] ?? '—' ?>%</td>
          <td class="text-muted small"><?= htmlspecialchars($w['notes'] ?? '—') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- Add Weather Modal -->
<div class="modal fade" id="addWeatherModal" tabindex="-1">
  <div class="modal-dialog">
    <div class="modal-content">
      <div class="modal-header border-0 bg-info bg-opacity-10">
        <h6 class="modal-title"><i class="bi bi-cloud-sun text-info me-2"></i>Log Weather Data</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" action="<?= APP_URL ?>/pages/weather/add.php">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Field (optional)</label>
              <select name="field_id" class="form-select">
                <option value="">— General / Estate-wide —</option>
                <?php foreach ($fields as $fi): ?>
                <option value="<?= $fi['id'] ?>"><?= htmlspecialchars($fi['plantation_name'].' – '.$fi['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="recorded_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Rainfall (mm)</label>
              <input type="number" name="rainfall_mm" step="0.1" min="0" class="form-control" placeholder="e.g. 12.5">
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Temp Min (°C)</label>
              <input type="number" name="temp_min" step="0.1" class="form-control" placeholder="e.g. 18">
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Temp Max (°C)</label>
              <input type="number" name="temp_max" step="0.1" class="form-control" placeholder="e.g. 28">
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Humidity (%)</label>
              <input type="number" name="humidity" min="0" max="100" class="form-control" placeholder="e.g. 78">
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Location/Region</label>
              <input type="text" name="location" class="form-control" placeholder="e.g. Deniyaya">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-info text-white"><i class="bi bi-cloud me-1"></i>Log Weather</button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
