<?php
$pageTitle  = 'Add Plantation';
$activePage = 'plantation';
require_once __DIR__ . '/../../includes/header.php';

$errors  = [];
$success = '';
$old     = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = $_POST;

    // Validation
    if (empty(trim($_POST['name'] ?? '')))       $errors['name']       = 'Plantation name is required.';
    if (empty(trim($_POST['location'] ?? '')))    $errors['location']   = 'Location is required.';
    if (empty($_POST['total_area']) || $_POST['total_area'] <= 0) $errors['total_area'] = 'Valid area is required.';

    if (empty($errors)) {
        try {
            require_once __DIR__ . '/../../includes/db.php';

            // Get owner_id for Owner role, else use user_id
            $ownerId = $currentUser['owner_id'] ?? null;
            if (!$ownerId && $currentUser['role'] === 'Owner') {
                $ownerRow = dbOne("SELECT id FROM tea_owners WHERE user_id=?", [$currentUser['id']]);
                $ownerId  = $ownerRow['id'] ?? null;
            }

            $newId = dbExec(
                "INSERT INTO plantations
                    (owner_id, name, location, extent_ha, altitude_m, established_year,
                     gps_lat, gps_lng, description, is_active, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())",
                [
                    $ownerId,
                    trim($_POST['name']),
                    trim($_POST['location']),
                    $_POST['total_area'],
                    !empty($_POST['altitude'])         ? $_POST['altitude']         : null,
                    !empty($_POST['established_year']) ? $_POST['established_year'] : null,
                    !empty($_POST['latitude'])         ? $_POST['latitude']         : null,
                    !empty($_POST['longitude'])        ? $_POST['longitude']        : null,
                    trim($_POST['description'] ?? ''),
                ]
            );

            logAudit('CREATE', 'plantations', $newId, 'Added plantation: ' . trim($_POST['name']));

            flash('success', 'Plantation added successfully!');
            header('Location: ' . APP_URL . '/pages/plantation/index.php');
            exit();

        } catch (PDOException $e) {
            $errors['db'] = 'Database error: ' . $e->getMessage();
        }
    }
}
?>

<div class="page-header">
  <nav aria-label="breadcrumb">
    <ol class="breadcrumb small mb-1">
      <li class="breadcrumb-item">
        <a href="<?= APP_URL ?>/pages/plantation/index.php" class="text-decoration-none text-success">
          Plantations
        </a>
      </li>
      <li class="breadcrumb-item active">Add Plantation</li>
    </ol>
  </nav>
  <h4>🌿 Add New Plantation</h4>
  <p>Register a new tea plantation and mark its location on the map.</p>
</div>

<?php if (!empty($errors['db'])): ?>
<div class="alert alert-danger small"><i class="bi bi-exclamation-circle me-1"></i><?= htmlspecialchars($errors['db']) ?></div>
<?php endif; ?>

<form method="POST" id="addPlantationForm" novalidate>
<div class="row g-3">

  <!-- Left Column – Form Fields -->
  <div class="col-12 col-lg-5">
    <div class="card h-100">
      <div class="card-header">
        <i class="bi bi-info-circle me-2 text-success"></i>Plantation Details
      </div>
      <div class="card-body p-3">
        <div class="row g-3">

          <!-- Name -->
          <div class="col-12">
            <label class="form-label">Plantation Name <span class="text-danger">*</span></label>
            <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
              placeholder="e.g. Deniyaya Estate A"
              value="<?= htmlspecialchars($old['name'] ?? '') ?>" required />
            <?php if (isset($errors['name'])): ?>
              <div class="invalid-feedback"><?= $errors['name'] ?></div>
            <?php endif; ?>
          </div>

          <!-- Location -->
          <div class="col-12">
            <label class="form-label">Location <span class="text-danger">*</span></label>
            <input type="text" name="location" class="form-control <?= isset($errors['location']) ? 'is-invalid' : '' ?>"
              placeholder="e.g. Deniyaya, Matara District"
              value="<?= htmlspecialchars($old['location'] ?? '') ?>" required />
            <?php if (isset($errors['location'])): ?>
              <div class="invalid-feedback"><?= $errors['location'] ?></div>
            <?php endif; ?>
          </div>

          <!-- Area & Altitude -->
          <div class="col-6">
            <label class="form-label">Total Area (ha) <span class="text-danger">*</span></label>
            <input type="number" name="total_area" step="0.01" min="0.01"
              class="form-control <?= isset($errors['total_area']) ? 'is-invalid' : '' ?>"
              placeholder="e.g. 12.5"
              value="<?= htmlspecialchars($old['total_area'] ?? '') ?>" required />
            <?php if (isset($errors['total_area'])): ?>
              <div class="invalid-feedback"><?= $errors['total_area'] ?></div>
            <?php endif; ?>
          </div>

          <div class="col-6">
            <label class="form-label">Altitude (m)</label>
            <input type="number" name="altitude" class="form-control"
              placeholder="e.g. 1200"
              value="<?= htmlspecialchars($old['altitude'] ?? '') ?>" />
          </div>

          <!-- Established Year -->
          <div class="col-12">
            <label class="form-label">Established Year</label>
            <input type="number" name="established_year" class="form-control"
              placeholder="e.g. 1985" min="1800" max="<?= date('Y') ?>"
              value="<?= htmlspecialchars($old['established_year'] ?? '') ?>" />
          </div>

          <!-- GPS Coordinates (auto-filled by map) -->
          <div class="col-6">
            <label class="form-label">
              <i class="bi bi-geo-alt text-success me-1"></i>Latitude
            </label>
            <input type="text" name="latitude" id="latInput" class="form-control"
              placeholder="Click map →"
              value="<?= htmlspecialchars($old['latitude'] ?? '') ?>"
              readonly style="background:#f8fff9;" />
          </div>
          <div class="col-6">
            <label class="form-label">
              <i class="bi bi-geo-alt text-success me-1"></i>Longitude
            </label>
            <input type="text" name="longitude" id="lngInput" class="form-control"
              placeholder="Click map →"
              value="<?= htmlspecialchars($old['longitude'] ?? '') ?>"
              readonly style="background:#f8fff9;" />
          </div>
          <div class="col-12">
            <small class="text-muted">
              <i class="bi bi-info-circle me-1"></i>
              Map එකේ click කළාම GPS coordinates auto-fill වෙනවා.
            </small>
          </div>

          <!-- Description -->
          <div class="col-12">
            <label class="form-label">Description</label>
            <textarea name="description" class="form-control" rows="3"
              placeholder="Additional notes about this plantation..."><?= htmlspecialchars($old['description'] ?? '') ?></textarea>
          </div>

        </div><!-- end row -->
      </div><!-- end card-body -->

      <!-- Action Buttons -->
      <div class="card-footer bg-white d-flex gap-2 justify-content-end">
        <a href="<?= APP_URL ?>/pages/plantation/index.php"
           class="btn btn-sm btn-outline-secondary px-4">
          <i class="bi bi-x-lg me-1"></i>Cancel
        </a>
        <button type="submit" class="btn btn-sm btn-stpms px-4">
          <i class="bi bi-save me-1"></i>Save Plantation
        </button>
      </div>
    </div>
  </div>

  <!-- Right Column – Map -->
  <div class="col-12 col-lg-7">
    <div class="card h-100">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-map me-2 text-success"></i>Select Location on Map</span>
        <div class="d-flex gap-2">
          <!-- Search box -->
          <div class="input-group input-group-sm" style="width:220px;">
            <input type="text" id="mapSearchInput" class="form-control"
              placeholder="Search location..." />
            <button class="btn btn-outline-success" type="button" id="mapSearchBtn">
              <i class="bi bi-search"></i>
            </button>
          </div>
          <!-- Reset button -->
          <button type="button" class="btn btn-sm btn-outline-secondary" id="resetMarkerBtn" title="Clear marker">
            <i class="bi bi-x-circle"></i>
          </button>
        </div>
      </div>
      <div class="card-body p-0 position-relative">

        <!-- Map container -->
        <div id="add-map" style="height:480px;border-radius:0 0 12px 12px;"></div>

        <!-- Map Instructions overlay -->
        <div id="mapInstruction"
          style="position:absolute;bottom:16px;left:50%;transform:translateX(-50%);
                 background:rgba(255,255,255,0.92);border-radius:20px;padding:6px 16px;
                 font-size:12px;color:#2d6a4f;box-shadow:0 2px 8px rgba(0,0,0,0.15);
                 pointer-events:none;z-index:1000;white-space:nowrap;">
          <i class="bi bi-cursor me-1"></i>
          Map eka click karanna location set wenawa
        </div>

        <!-- Current location button -->
        <button type="button" id="myLocationBtn"
          style="position:absolute;top:70px;right:10px;z-index:1000;
                 background:white;border:2px solid #ccc;border-radius:4px;
                 width:34px;height:34px;cursor:pointer;font-size:16px;"
          title="Use my current location">📍</button>

      </div>
    </div>
  </div>

</div><!-- end main row -->
</form>

<script>
// ── Map Initialization ────────────────────────────────────
const defaultLat = <?= !empty($old['latitude'])  ? (float)$old['latitude']  : 6.3399 ?>;
const defaultLng = <?= !empty($old['longitude']) ? (float)$old['longitude'] : 80.5513 ?>;

const map = L.map('add-map', {
  center:  [defaultLat, defaultLng],
  zoom:    13,
  zoomControl: true
});

// OpenStreetMap tiles
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
  maxZoom: 19
}).addTo(map);

// Custom green marker icon
const greenIcon = L.divIcon({
  html: `<div style="
    background:#2d6a4f;
    width:36px;height:36px;
    border-radius:50% 50% 50% 0;
    transform:rotate(-45deg);
    border:3px solid white;
    box-shadow:0 3px 10px rgba(0,0,0,0.3);
    display:flex;align-items:center;justify-content:center;">
    <span style="transform:rotate(45deg);font-size:16px;">🍃</span>
  </div>`,
  iconSize:    [36, 36],
  iconAnchor:  [18, 36],
  popupAnchor: [0, -38],
  className:   ''
});

let marker = null;

// Restore marker if editing
<?php if (!empty($old['latitude']) && !empty($old['longitude'])): ?>
  marker = L.marker([<?= (float)$old['latitude'] ?>, <?= (float)$old['longitude'] ?>], { icon: greenIcon })
    .addTo(map)
    .bindPopup('<b>Selected Location</b>')
    .openPopup();
<?php endif; ?>

// ── Click to place marker ─────────────────────────────────
map.on('click', function(e) {
  placeMarker(e.latlng.lat, e.latlng.lng);
});

function placeMarker(lat, lng) {
  lat = parseFloat(lat.toFixed(6));
  lng = parseFloat(lng.toFixed(6));

  document.getElementById('latInput').value = lat;
  document.getElementById('lngInput').value = lng;

  if (marker) {
    marker.setLatLng([lat, lng]);
  } else {
    marker = L.marker([lat, lng], { icon: greenIcon, draggable: true }).addTo(map);

    // Allow dragging marker
    marker.on('dragend', function(ev) {
      const pos = ev.target.getLatLng();
      placeMarker(pos.lat, pos.lng);
    });
  }

  marker.bindPopup(
    `<div style="text-align:center;">
      <b style="color:#2d6a4f;">📍 Selected Location</b><br/>
      <small>Lat: ${lat}</small><br/>
      <small>Lng: ${lng}</small>
    </div>`
  ).openPopup();

  // Hide instruction
  document.getElementById('mapInstruction').style.display = 'none';
}

// ── Reset marker ─────────────────────────────────────────
document.getElementById('resetMarkerBtn').addEventListener('click', function() {
  if (marker) { map.removeLayer(marker); marker = null; }
  document.getElementById('latInput').value = '';
  document.getElementById('lngInput').value = '';
  document.getElementById('mapInstruction').style.display = '';
});

// ── My Location ──────────────────────────────────────────
document.getElementById('myLocationBtn').addEventListener('click', function() {
  if (navigator.geolocation) {
    this.textContent = '⏳';
    navigator.geolocation.getCurrentPosition(
      (pos) => {
        map.setView([pos.coords.latitude, pos.coords.longitude], 15);
        placeMarker(pos.coords.latitude, pos.coords.longitude);
        this.textContent = '📍';
      },
      () => {
        alert('Location access denied.');
        this.textContent = '📍';
      }
    );
  }
});

// ── Location Search (Nominatim) ──────────────────────────
document.getElementById('mapSearchBtn').addEventListener('click', searchLocation);
document.getElementById('mapSearchInput').addEventListener('keypress', function(e) {
  if (e.key === 'Enter') { e.preventDefault(); searchLocation(); }
});

async function searchLocation() {
  const query = document.getElementById('mapSearchInput').value.trim();
  if (!query) return;

  const btn = document.getElementById('mapSearchBtn');
  btn.innerHTML = '<span class="spinner-border spinner-border-sm"></span>';
  btn.disabled = true;

  try {
    const res = await fetch(
      `https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(query + ', Sri Lanka')}&format=json&limit=1`,
      { headers: { 'Accept-Language': 'en' } }
    );
    const data = await res.json();

    if (data.length > 0) {
      const lat = parseFloat(data[0].lat);
      const lng = parseFloat(data[0].lon);
      map.setView([lat, lng], 14);
      placeMarker(lat, lng);
    } else {
      alert('Location not found. Try a different search term.');
    }
  } catch(e) {
    alert('Search failed. Check your internet connection.');
  }

  btn.innerHTML = '<i class="bi bi-search"></i>';
  btn.disabled  = false;
}

// ── Form Validation ──────────────────────────────────────
document.getElementById('addPlantationForm').addEventListener('submit', function(e) {
  if (!this.checkValidity()) {
    e.preventDefault();
    this.classList.add('was-validated');
  }
  // Allow submit even without map pin (location is optional)
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
