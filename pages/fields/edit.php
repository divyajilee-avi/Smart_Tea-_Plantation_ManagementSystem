<?php
$pageTitle  = 'Edit Field';
$activePage = 'fields';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Owner', 'Manager');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/fields/index.php'); exit(); }

$f = dbOne("SELECT * FROM fields WHERE id = ?", [$id]);
if (!$f) { flash('danger','Field not found.'); header('Location: ' . APP_URL . '/pages/fields/index.php'); exit(); }

$varieties   = dbAll("SELECT id, name FROM tea_varieties ORDER BY name");
$plantations = dbAll("SELECT id, name FROM plantations ORDER BY name");
$errors      = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name           = trim($_POST['name']            ?? '');
    $plantation_id  = (int)($_POST['plantation_id']  ?? 0);
    $variety_id     = (int)($_POST['tea_variety_id'] ?? 0);
    $area_ha        = (float)($_POST['area_ha']       ?? 0);
    $planting_date  = $_POST['planting_date']          ?? '';
    $pruning_cycle  = trim($_POST['pruning_cycle']     ?? '');
    $description    = trim($_POST['description']       ?? '');
    $is_active      = isset($_POST['is_active']) ? 1 : 0;

    if (!$name)         $errors['name']           = 'Field name is required.';
    if (!$plantation_id)$errors['plantation_id']  = 'Please select a plantation.';
    if ($area_ha <= 0)  $errors['area_ha']         = 'Valid area is required.';

    if (empty($errors)) {
        dbExec(
            "UPDATE fields SET name=?, plantation_id=?, tea_variety_id=?, area_ha=?,
             planting_date=?, pruning_cycle=?, description=?, is_active=?, updated_at=NOW()
             WHERE id=?",
            [$name, $plantation_id, $variety_id ?: null, $area_ha,
             $planting_date ?: null, $pruning_cycle ?: null, $description, $is_active, $id]
        );
        logActivity('UPDATE', 'fields', "Updated field: $name (ID $id)");
        flash('success', "Field \"$name\" updated.");
        header('Location: ' . APP_URL . '/pages/fields/view.php?id=' . $id);
        exit();
    }
    $f = array_merge($f, $_POST);
}
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/fields/index.php">Fields</a></li>
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/fields/view.php?id=<?= $id ?>"><?= htmlspecialchars($f['name']) ?></a></li>
    <li class="breadcrumb-item active">Edit</li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <h4><i class="bi bi-pencil-fill text-primary me-2"></i>Edit Field</h4>
  <a href="<?= APP_URL ?>/pages/fields/view.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
</div>

<?php showFlash(); ?>

<div class="row justify-content-center">
  <div class="col-12 col-lg-8">
    <div class="card">
      <div class="card-header"><i class="bi bi-layout-split text-success me-2"></i>Field Details</div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="id" value="<?= $id ?>">

          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Plantation <span class="text-danger">*</span></label>
              <select name="plantation_id" class="form-select <?= isset($errors['plantation_id']) ? 'is-invalid' : '' ?>">
                <option value="">— Select Plantation —</option>
                <?php foreach ($plantations as $pl): ?>
                <option value="<?= $pl['id'] ?>" <?= ($f['plantation_id'] == $pl['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($pl['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['plantation_id'])): ?>
                <div class="invalid-feedback"><?= $errors['plantation_id'] ?></div>
              <?php endif; ?>
            </div>

            <div class="col-12 col-md-8">
              <label class="form-label fw-semibold">Field Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($f['name']) ?>" required>
              <?php if (isset($errors['name'])): ?><div class="invalid-feedback"><?= $errors['name'] ?></div><?php endif; ?>
            </div>

            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Area (hectares) <span class="text-danger">*</span></label>
              <input type="number" name="area_ha" step="0.01" min="0.01"
                     class="form-control <?= isset($errors['area_ha']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($f['area_ha']) ?>">
              <?php if (isset($errors['area_ha'])): ?><div class="invalid-feedback"><?= $errors['area_ha'] ?></div><?php endif; ?>
            </div>

            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Tea Variety</label>
              <select name="tea_variety_id" class="form-select">
                <option value="">— Select Variety —</option>
                <?php foreach ($varieties as $v): ?>
                <option value="<?= $v['id'] ?>" <?= ($f['tea_variety_id'] == $v['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($v['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Planting Date</label>
              <input type="date" name="planting_date" class="form-control"
                     value="<?= htmlspecialchars($f['planting_date'] ?? '') ?>">
            </div>

            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Pruning Cycle</label>
              <select name="pruning_cycle" class="form-select">
                <option value="">— Select —</option>
                <?php foreach (['2 years','3 years','4 years','5 years'] as $pc): ?>
                <option value="<?= $pc ?>" <?= ($f['pruning_cycle'] === $pc) ? 'selected' : '' ?>><?= $pc ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <div class="col-12 col-md-6 d-flex align-items-end">
              <div class="form-check form-switch mb-2">
                <input class="form-check-input" type="checkbox" name="is_active" id="isActive"
                       <?= ($f['is_active'] ?? 1) ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="isActive">Active Field</label>
              </div>
            </div>

            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="description" class="form-control" rows="2"><?= htmlspecialchars($f['description'] ?? '') ?></textarea>
            </div>

            <div class="col-12 d-flex gap-2">
              <button type="submit" class="btn btn-primary flex-fill">
                <i class="bi bi-check-circle me-1"></i>Save Changes
              </button>
              <a href="<?= APP_URL ?>/pages/fields/view.php?id=<?= $id ?>" class="btn btn-outline-secondary flex-fill">Cancel</a>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
