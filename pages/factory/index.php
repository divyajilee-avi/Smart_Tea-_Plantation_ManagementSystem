<?php
$pageTitle  = 'Factories';
$activePage = 'factories';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Admin');

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $name        = trim($_POST['name'] ?? '');
        $reg_no      = trim($_POST['registration_number'] ?? '');
        $address     = trim($_POST['address'] ?? '');
        $district    = trim($_POST['district'] ?? '');
        $phone       = trim($_POST['phone'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $contact     = trim($_POST['contact_person'] ?? '');
        $capacity    = (float)($_POST['capacity_kg_per_day'] ?? 0);
        $est_year    = (int)($_POST['established_year'] ?? date('Y'));

        if (!$name) {
            flash('danger', 'Factory name is required.');
        } else {
            try {
                $newId = dbExec(
                    "INSERT INTO factories (name, registration_number, address, district, phone, email, contact_person, capacity_kg_per_day, established_year, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$name, $reg_no, $address, $district, $phone, $email, $contact, $capacity, $est_year, $currentUser['id']]
                );
                $code = 'FAC-' . str_pad($newId, 3, '0', STR_PAD_LEFT);
                dbExec("UPDATE factories SET factory_code=? WHERE id=?", [$code, $newId]);
                logAudit('CREATE', 'factories', $newId, "Created factory: $name ($code)");
                flash('success', "Factory \"$name\" created successfully with code $code.");
            } catch (Exception $e) {
                flash('danger', 'Error creating factory: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/index.php');
        exit();
    }

    if ($action === 'edit') {
        $id       = (int)($_POST['id'] ?? 0);
        $name     = trim($_POST['name'] ?? '');
        $reg_no   = trim($_POST['registration_number'] ?? '');
        $address  = trim($_POST['address'] ?? '');
        $district = trim($_POST['district'] ?? '');
        $phone    = trim($_POST['phone'] ?? '');
        $email    = trim($_POST['email'] ?? '');
        $contact  = trim($_POST['contact_person'] ?? '');
        $capacity = (float)($_POST['capacity_kg_per_day'] ?? 0);
        $est_year = (int)($_POST['established_year'] ?? date('Y'));
        $status   = $_POST['status'] ?? 'active';

        try {
            dbExec(
                "UPDATE factories SET name=?, registration_number=?, address=?, district=?, phone=?, email=?, contact_person=?, capacity_kg_per_day=?, established_year=?, status=? WHERE id=?",
                [$name, $reg_no, $address, $district, $phone, $email, $contact, $capacity, $est_year, $status, $id]
            );
            logAudit('UPDATE', 'factories', $id, "Updated factory: $name");
            flash('success', "Factory updated successfully.");
        } catch (Exception $e) {
            flash('danger', 'Error updating factory: ' . $e->getMessage());
        }
        header('Location: ' . APP_URL . '/pages/factory/index.php');
        exit();
    }
}

// ── Fetch data ───────────────────────────────────────────────
$factories = dbAll(
    "SELECT f.*, COUNT(DISTINCT fo.owner_id) AS owner_count, u.name AS created_by_name
     FROM factories f
     LEFT JOIN factory_owner fo ON fo.factory_id=f.id AND fo.status='active'
     LEFT JOIN users u ON u.id=f.created_by
     GROUP BY f.id
     ORDER BY f.name"
);

$districts = ['Kandy','Nuwara Eliya','Badulla','Ratnapura','Kegalle','Matara','Galle','Colombo','Gampaha','Kalutara','Kurunegala','Other'];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-building-fill me-2 text-success"></i>Factories</h4>
    <p class="text-muted">Manage all tea processing factories in the system.</p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addFactoryModal">
    <i class="bi bi-plus-lg me-1"></i>Add Factory
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats row -->
<div class="row g-3 mb-4">
  <?php
  $total  = count($factories);
  $active = count(array_filter($factories, fn($f) => ($f['status']??'active') === 'active'));
  $inactive = $total - $active;
  ?>
  <?php foreach ([
    ['Total Factories', $total,    'bi-building-fill',   'icon-bg-green',  'text-green-dark'],
    ['Active',          $active,   'bi-check-circle',    'icon-bg-blue',   'text-primary'],
    ['Inactive',        $inactive, 'bi-pause-circle',    'icon-bg-orange', 'text-warning'],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-6 col-md-4">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
        <div>
          <div class="stat-value <?= $tc ?>"><?= $val ?></div>
          <div class="stat-label"><?= $label ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Factory cards grid -->
<?php if (empty($factories)): ?>
<div class="card"><div class="card-body text-center py-5 text-muted">
  <i class="bi bi-building fs-2 d-block mb-2 opacity-25"></i>No factories found. Click "Add Factory" to create one.
</div></div>
<?php else: ?>
<div class="row g-3">
  <?php foreach ($factories as $f):
    $status    = $f['status'] ?? 'active';
    $badgeColor = $status === 'active' ? 'success' : ($status === 'inactive' ? 'secondary' : 'warning');
  ?>
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card h-100" style="border-left:4px solid <?= $status==='active'?'#2d6a4f':'#adb5bd' ?>;">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <div>
            <h6 class="fw-bold mb-1 text-green-dark"><?= htmlspecialchars($f['name']) ?></h6>
            <span class="badge bg-dark bg-opacity-25 text-dark" style="font-size:11px;"><?= htmlspecialchars($f['factory_code'] ?? '—') ?></span>
          </div>
          <span class="badge bg-<?= $badgeColor ?>"><?= ucfirst($status) ?></span>
        </div>

        <div class="text-muted small mb-3">
          <div><i class="bi bi-geo-alt me-1"></i><?= htmlspecialchars($f['district'] ?? '—') ?></div>
          <?php if ($f['phone']): ?>
          <div><i class="bi bi-telephone me-1"></i><?= htmlspecialchars($f['phone']) ?></div>
          <?php endif; ?>
          <?php if ($f['contact_person']): ?>
          <div><i class="bi bi-person me-1"></i><?= htmlspecialchars($f['contact_person']) ?></div>
          <?php endif; ?>
        </div>

        <div class="row text-center g-2 mb-3">
          <div class="col-6">
            <div class="bg-green-pale rounded py-2">
              <div class="fw-bold text-success"><?= $f['owner_count'] ?></div>
              <div class="text-muted" style="font-size:11px;">Owners</div>
            </div>
          </div>
          <div class="col-6">
            <div class="bg-green-pale rounded py-2">
              <div class="fw-bold text-success"><?= number_format($f['capacity_kg_per_day'] ?? 0, 0) ?></div>
              <div class="text-muted" style="font-size:11px;">Capacity (kg/day)</div>
            </div>
          </div>
        </div>

        <?php if ($f['established_year']): ?>
        <div class="text-muted small mb-3"><i class="bi bi-calendar me-1"></i>Est. <?= $f['established_year'] ?></div>
        <?php endif; ?>

        <div class="d-flex gap-2">
          <a href="<?= APP_URL ?>/pages/factory/owners.php?factory_id=<?= $f['id'] ?>"
             class="btn btn-sm btn-success flex-fill">
            <i class="bi bi-eye me-1"></i>View
          </a>
          <button class="btn btn-sm btn-outline-secondary flex-fill"
                  onclick="openEditModal(<?= htmlspecialchars(json_encode($f), ENT_QUOTES) ?>)">
            <i class="bi bi-pencil me-1"></i>Edit
          </button>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ═══ Add Factory Modal ═══ -->
<div class="modal fade" id="addFactoryModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-building-fill me-2"></i>Add New Factory</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Factory Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control" required placeholder="e.g. Nuwara Eliya Tea Factory">
            </div>
            <div class="col-md-6">
              <label class="form-label">Registration Number</label>
              <input type="text" name="registration_number" class="form-control" placeholder="e.g. TF-001">
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <input type="text" name="address" class="form-control" placeholder="Full address">
            </div>
            <div class="col-md-6">
              <label class="form-label">District</label>
              <select name="district" class="form-select">
                <option value="">Select District</option>
                <?php foreach ($districts as $d): ?>
                <option value="<?= $d ?>"><?= $d ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone</label>
              <input type="text" name="phone" class="form-control" placeholder="0XX-XXXXXXX">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="email" class="form-control" placeholder="factory@example.com">
            </div>
            <div class="col-md-6">
              <label class="form-label">Contact Person</label>
              <input type="text" name="contact_person" class="form-control" placeholder="Manager name">
            </div>
            <div class="col-md-6">
              <label class="form-label">Capacity (kg/day)</label>
              <input type="number" name="capacity_kg_per_day" class="form-control" min="0" step="0.01" placeholder="e.g. 5000">
            </div>
            <div class="col-md-6">
              <label class="form-label">Established Year</label>
              <input type="number" name="established_year" class="form-control" min="1900" max="<?= date('Y') ?>" value="<?= date('Y') ?>">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Create Factory</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Edit Factory Modal ═══ -->
<div class="modal fade" id="editFactoryModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="edit_id">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Factory</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Factory Name <span class="text-danger">*</span></label>
              <input type="text" name="name" id="edit_name" class="form-control" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Registration Number</label>
              <input type="text" name="registration_number" id="edit_reg_no" class="form-control">
            </div>
            <div class="col-12">
              <label class="form-label">Address</label>
              <input type="text" name="address" id="edit_address" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">District</label>
              <select name="district" id="edit_district" class="form-select">
                <option value="">Select District</option>
                <?php foreach ($districts as $d): ?>
                <option value="<?= $d ?>"><?= $d ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Phone</label>
              <input type="text" name="phone" id="edit_phone" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Email</label>
              <input type="email" name="email" id="edit_email" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Contact Person</label>
              <input type="text" name="contact_person" id="edit_contact" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">Capacity (kg/day)</label>
              <input type="number" name="capacity_kg_per_day" id="edit_capacity" class="form-control" min="0" step="0.01">
            </div>
            <div class="col-md-4">
              <label class="form-label">Established Year</label>
              <input type="number" name="established_year" id="edit_year" class="form-control" min="1900" max="<?= date('Y') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Status</label>
              <select name="status" id="edit_status" class="form-select">
                <option value="active">Active</option>
                <option value="inactive">Inactive</option>
                <option value="suspended">Suspended</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check-lg me-1"></i>Save Changes</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(f) {
  document.getElementById('edit_id').value       = f.id;
  document.getElementById('edit_name').value     = f.name || '';
  document.getElementById('edit_reg_no').value   = f.registration_number || '';
  document.getElementById('edit_address').value  = f.address || '';
  document.getElementById('edit_phone').value    = f.phone || '';
  document.getElementById('edit_email').value    = f.email || '';
  document.getElementById('edit_contact').value  = f.contact_person || '';
  document.getElementById('edit_capacity').value = f.capacity_kg_per_day || '';
  document.getElementById('edit_year').value     = f.established_year || '';
  const ds = document.getElementById('edit_district');
  for (let o of ds.options) if (o.value === f.district) { o.selected = true; break; }
  const ss = document.getElementById('edit_status');
  for (let o of ss.options) if (o.value === f.status) { o.selected = true; break; }
  new bootstrap.Modal(document.getElementById('editFactoryModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
