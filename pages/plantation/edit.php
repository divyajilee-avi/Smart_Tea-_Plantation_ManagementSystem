<?php
$pageTitle  = 'Edit Plantation';
$activePage = 'plantation';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Owner');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/plantation/index.php'); exit(); }

$p = dbOne("SELECT * FROM plantations WHERE id = ?", [$id]);
if (!$p) { flash('danger','Plantation not found.'); header('Location: ' . APP_URL . '/pages/plantation/index.php'); exit(); }

// Owner scope check
if ($currentUser['role'] === 'Owner' && $p['created_by'] != $currentUser['id']) {
    requireRole('__none__');
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name             = trim($_POST['name']             ?? '');
    $location         = trim($_POST['location']         ?? '');
    $total_area       = (float)($_POST['total_area']    ?? 0);
    $altitude         = (int)($_POST['altitude']        ?? 0);
    $established_year = (int)($_POST['established_year']?? 0);
    $latitude         = $_POST['latitude']  !== '' ? (float)$_POST['latitude']  : null;
    $longitude        = $_POST['longitude'] !== '' ? (float)$_POST['longitude'] : null;
    $description      = trim($_POST['description']      ?? '');
    $is_active        = isset($_POST['is_active']) ? 1 : 0;

    if (!$name)        $errors['name']       = 'Plantation name is required.';
    if (!$location)    $errors['location']   = 'Location is required.';
    if ($total_area <= 0) $errors['total_area'] = 'Valid area in hectares is required.';

    if (empty($errors)) {
        dbExec(
            "UPDATE plantations SET
               name=?, location=?, total_area=?, altitude=?,
               established_year=?, latitude=?, longitude=?,
               description=?, is_active=?, updated_at=NOW()
             WHERE id=?",
            [$name, $location, $total_area, $altitude,
             $established_year ?: null, $latitude, $longitude,
             $description, $is_active, $id]
        );
        logActivity('UPDATE', 'plantation', "Updated plantation: $name (ID $id)");
        flash('success', "Plantation \"$name\" updated successfully.");
        header('Location: ' . APP_URL . '/pages/plantation/view.php?id=' . $id);
        exit();
    }

    // Re-populate form with submitted data
    $p = array_merge($p, $_POST);
}
?>

<!-- Breadcrumb -->
<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/index.php">Plantations</a></li>
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $id ?>"><?= htmlspecialchars($p['name']) ?></a></li>
    <li class="breadcrumb-item active">Edit</li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <h4><i class="bi bi-pencil-fill text-primary me-2"></i>Edit Plantation</h4>
  <a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
</div>

<?php showFlash(); ?>

<div class="row g-3">
  <!-- Form -->
  <div class="col-12 col-lg-7">
    <div class="card">
      <div class="card-header"><i class="bi bi-info-circle text-success me-2"></i>Plantation Details</div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="id" value="<?= $id ?>">

          <div class="row g-3">
            <!-- Name -->
            <div class="col-12">
              <label class="form-label fw-semibold">Plantation Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($p['name'] ?? '') ?>" placeholder="e.g. Deniyaya Estate A" required>
              <?php if (isset($errors['name'])): ?>
                <div class="invalid-feedback"><?= $errors['name'] ?></div>
              <?php endif; ?>
            </div>

            <!-- Location -->
            <div class="col-12">
              <label class="form-label fw-semibold">Location / Address <span class="text-danger">*</span></label>
              <input type="text" name="location" class="form-control <?= isset($errors['location']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($p['location'] ?? '') ?>" placeholder="e.g. Deniyaya, Matara">
              <?php if (isset($errors['location'])): ?>
                <div class="invalid-feedback"><?= $errors['location'] ?></div>
              <?php endif; ?>
            </div>

            <!-- Area & Altitude -->
            <div class="col-6">
              <label class="form-label fw-semibold">Total Area (hectares) <span class="text-danger">*</span></label>
              <input type="number" name="total_area" step="0.01" min="0.01"
                     class="form-control <?= isset($errors['total_area']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($p['total_area'] ?? '') ?>" placeholder="e.g. 12.5">
              <?php if (isset($errors['total_area'])): ?>
                <div class="invalid-feedback"><?= $errors['total_area'] ?></div>
              <?php endif; ?>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Altitude (metres)</label>
              <input type="number" name="altitude" min="0"
                     class="form-control"
                     value="<?= htmlspecialchars($p['altitude'] ?? '') ?>" placeholder="e.g. 1100">
            </div>

            <!-- Established Year -->
            <div class="col-6">
              <label class="form-label fw-semibold">Established Year</label>
              <input type="number" name="established_year" min="1800" max="<?= date('Y') ?>"
                     class="form-control"
                     value="<?= htmlspecialchars($p['established_year'] ?? '') ?>" placeholder="e.g. 1985">
            </div>

            <!-- Status -->
            <div class="col-6 d-flex align-items-end">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" name="is_active" id="isActive"
                       <?= ($p['is_active'] ?? 1) ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="isActive">Active Plantation</label>
              </div>
            </div>

            <!-- GPS Coordinates -->
            <div class="col-12">
              <label class="form-label fw-semibold"><i class="bi bi-pin-map me-1 text-success"></i>GPS Coordinates</label>
              <div class="row g-2">
                <div class="col-6">
                  <input type="number" name="latitude" id="latitude" step="0.000001"
                         class="form-control" placeholder="Latitude (e.g. 6.3399)"
                         value="<?= htmlspecialchars($p['latitude'] ?? '') ?>">
                </div>
                <div class="col-6">
                  <input type="number" name="longitude" id="longitude" step="0.000001"
                         class="form-control" placeholder="Longitude (e.g. 80.5513)"
                         value="<?= htmlspecialchars($p['longitude'] ?? '') ?>">
                </div>
              </div>
              <div class="form-text">Click on the map to update coordinates.</div>
            </div>

            <!-- Description -->
            <div class="col-12">
              <label class="form-label fw-semibold">Notes / Description</label>
              <textarea name="description" class="form-control" rows="3"
                        placeholder="Additional information..."><?= htmlspecialchars($p['description'] ?? '') ?></textarea>
            </div>

            <!-- Buttons -->
            <div class="col-12 d-flex gap-2 mt-2">
              <button type="submit" class="btn btn-primary flex-fill">
                <i class="bi bi-check-circle me-1"></i>Save Changes
              </button>
              <a href="<?= APP_URL ?>/pages/plantation/view.php?id=<?= $id ?>" class="btn btn-outline-secondary flex-fill">
                Cancel
              </a>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Map Picker -->
  <div class="col-12 col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-map text-success me-2"></i>Update Location on Map</div>
      <div class="card-body p-0">
        <div id="map" style="height:420px;border-radius:0 0 12px 12px;"></div>
      </div>
      <div class="card-footer">
        <div class="d-flex gap-2 flex-wrap">
          <div class="input-group input-group-sm flex-grow-1">
            <input type="text" id="searchBox" class="form-control" placeholder="Search location...">
            <button class="btn btn-outline-secondary" onclick="searchLocation()"><i class="bi bi-search"></i></button>
          </div>
          <button class="btn btn-sm btn-outline-success" onclick="getMyLocation()">
            <i class="bi bi-crosshair me-1"></i>My GPS
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
const initLat = <?= !empty($p['latitude'])  ? (float)$p['latitude']  : 6.3399 ?>;
const initLng = <?= !empty($p['longitude']) ? (float)$p['longitude'] : 80.5513 ?>;
const hasCoords = <?= (!empty($p['latitude'])) ? 'true' : 'false' ?>;

const map = L.map('map').setView([initLat, initLng], hasCoords ? 14 : 10);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{attribution:'© OpenStreetMap'}).addTo(map);

const greenIcon = L.icon({
  iconUrl:'https://raw.githubusercontent.com/pointhi/leaflet-color-markers/master/img/marker-icon-green.png',
  shadowUrl:'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/images/marker-shadow.png',
  iconSize:[25,41],iconAnchor:[12,41],popupAnchor:[1,-34],shadowSize:[41,41]
});

let marker = hasCoords
  ? L.marker([initLat, initLng], {icon: greenIcon, draggable: true}).addTo(map)
  : null;

function placeMarker(lat, lng) {
  if (marker) map.removeLayer(marker);
  marker = L.marker([lat, lng], {icon: greenIcon, draggable: true}).addTo(map);
  marker.on('dragend', e => setCoords(e.target.getLatLng().lat, e.target.getLatLng().lng));
  setCoords(lat, lng);
}

function setCoords(lat, lng) {
  document.getElementById('latitude').value  = lat.toFixed(6);
  document.getElementById('longitude').value = lng.toFixed(6);
}

map.on('click', e => { placeMarker(e.latlng.lat, e.latlng.lng); map.panTo(e.latlng); });
if (marker) marker.on('dragend', e => setCoords(e.target.getLatLng().lat, e.target.getLatLng().lng));

async function searchLocation() {
  const q = document.getElementById('searchBox').value.trim();
  if (!q) return;
  const r = await fetch(`https://nominatim.openstreetmap.org/search?format=json&q=${encodeURIComponent(q)}&limit=1`);
  const d = await r.json();
  if (d.length) { placeMarker(parseFloat(d[0].lat), parseFloat(d[0].lon)); map.setView([d[0].lat, d[0].lon], 14); }
}

function getMyLocation() {
  navigator.geolocation.getCurrentPosition(p => {
    placeMarker(p.coords.latitude, p.coords.longitude);
    map.setView([p.coords.latitude, p.coords.longitude], 15);
  });
}

document.getElementById('searchBox').addEventListener('keydown', e => { if(e.key==='Enter'){e.preventDefault();searchLocation();} });
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
