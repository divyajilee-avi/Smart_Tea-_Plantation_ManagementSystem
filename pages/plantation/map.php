<?php
$pageTitle  = 'Plantation Map';
$activePage = 'plantation';
require_once __DIR__ . '/../../includes/header.php';
?>

<div class="page-header">
  <h4>🗺️ Plantation Locations</h4>
  <p>View all plantation and field locations on the map.</p>
</div>

<div class="card">
  <div class="card-body p-0">
    <div id="main-map" style="height:600px;border-radius:12px;"></div>
  </div>
</div>

<script>
const plantationMap = L.map('main-map').setView([6.3399, 80.5513], 12);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
  attribution: '© OpenStreetMap contributors'
}).addTo(plantationMap);

const greenIcon = L.divIcon({
  html: '<div style="background:#2d6a4f;width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;color:white;font-size:14px;border:3px solid white;box-shadow:0 2px 8px rgba(0,0,0,0.3);">🍃</div>',
  iconSize: [28, 28], iconAnchor: [14, 14], popupAnchor: [0, -16], className: ''
});

async function loadMapData() {
  try {
    const res = await STPMS.get('/plantations');
    const plantations = res?.data ?? [];
    plantations.forEach(p => {
      if (p.latitude && p.longitude) {
        L.marker([p.latitude, p.longitude], { icon: greenIcon })
          .addTo(plantationMap)
          .bindPopup(`
            <div style="min-width:180px;">
              <strong style="color:#1b4332;">🍃 ${p.name}</strong><br/>
              <small class="text-muted">${p.location}</small><br/>
              <hr style="margin:6px 0;"/>
              <small><b>Area:</b> ${p.total_area} ha</small><br/>
              <small><b>Fields:</b> ${p.field_count}</small><br/>
              <a href="<?= APP_URL ?>/pages/plantation/view.php?id=${p.id}" style="color:#2d6a4f;font-size:12px;">View Details →</a>
            </div>`);
      }
    });
  } catch(e) {
    // Demo marker
    L.marker([6.3399, 80.5513], { icon: greenIcon })
      .addTo(plantationMap)
      .bindPopup('<strong>🍃 Deniyaya Estate A</strong><br/><small>Demo Location</small>')
      .openPopup();
  }
}
loadMapData();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
