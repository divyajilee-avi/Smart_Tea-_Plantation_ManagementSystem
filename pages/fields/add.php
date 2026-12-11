<?php
$pageTitle  = 'Add Field';
$activePage = 'fields';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Owner', 'Manager');

$plantationId = (int)($_GET['plantation_id'] ?? 0);
$errors       = [];

$varieties   = dbAll("SELECT id, name FROM tea_varieties ORDER BY name");
$plantations = dbAll("SELECT id, name FROM plantations ORDER BY name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $plantation_id  = (int)($_POST['plantation_id']  ?? 0);
    $name           = trim($_POST['name']            ?? '');
    $variety_id     = (int)($_POST['tea_variety_id'] ?? 0);
    $area_ha        = (float)($_POST['area_ha']       ?? 0);
    $planting_date  = $_POST['planting_date']          ?? '';
    $pruning_cycle  = trim($_POST['pruning_cycle']     ?? '');
    $description    = trim($_POST['description']       ?? '');

    if (!$name)         $errors['name']           = 'Field name is required.';
    if (!$plantation_id)$errors['plantation_id']  = 'Please select a plantation.';
    if ($area_ha <= 0)  $errors['area_ha']         = 'Valid area is required.';

    if (empty($errors)) {
        $newId = dbExec(
            "INSERT INTO fields (name, plantation_id, tea_variety_id, area_ha, planting_date,
                                  pruning_cycle, description, is_active, created_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1, ?, NOW())",
            [$name, $plantation_id, $variety_id ?: null, $area_ha,
             $planting_date ?: null, $pruning_cycle ?: null, $description,
             $currentUser['id']]
        );
        logActivity('CREATE', 'fields', "Added field: $name (plantation $plantation_id)");
        flash('success', "Field \"$name\" added successfully.");
        header('Location: ' . APP_URL . '/pages/fields/view.php?id=' . $newId);
        exit();
    }
}
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/fields/index.php">Fields</a></li>
    <li class="breadcrumb-item active">Add Field</li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <h4><i class="bi bi-plus-circle text-success me-2"></i>Add New Field</h4>
  <a href="<?= APP_URL ?>/pages/fields/index.php" class="btn btn-outline-secondary btn-sm">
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

          <div class="row g-3">
            <!-- Plantation -->
            <div class="col-12">
              <label class="form-label fw-semibold">Plantation <span class="text-danger">*</span></label>
              <select name="plantation_id" class="form-select <?= isset($errors['plantation_id']) ? 'is-invalid' : '' ?>" required>
                <option value="">— Select Plantation —</option>
                <?php foreach ($plantations as $pl): ?>
                <option value="<?= $pl['id'] ?>"
                  <?= (($_POST['plantation_id'] ?? $plantationId) == $pl['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($pl['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['plantation_id'])): ?>
                <div class="invalid-feedback"><?= $errors['plantation_id'] ?></div>
              <?php endif; ?>
            </div>

            <!-- Field Name -->
            <div class="col-12 col-md-8">
              <label class="form-label fw-semibold">Field Name <span class="text-danger">*</span></label>
              <input type="text" name="name" class="form-control <?= isset($errors['name']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($_POST['name'] ?? '') ?>"
                     placeholder="e.g. Field A – Block 1" required>
              <?php if (isset($errors['name'])): ?>
                <div class="invalid-feedback"><?= $errors['name'] ?></div>
              <?php endif; ?>
            </div>

            <!-- Area -->
            <div class="col-12 col-md-4">
              <label class="form-label fw-semibold">Area (hectares) <span class="text-danger">*</span></label>
              <input type="number" name="area_ha" step="0.01" min="0.01"
                     class="form-control <?= isset($errors['area_ha']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($_POST['area_ha'] ?? '') ?>"
                     placeholder="e.g. 3.5" required>
              <?php if (isset($errors['area_ha'])): ?>
                <div class="invalid-feedback"><?= $errors['area_ha'] ?></div>
              <?php endif; ?>
            </div>

            <!-- Tea Variety -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Tea Variety</label>
              <select name="tea_variety_id" class="form-select">
                <option value="">— Select Variety —</option>
                <?php foreach ($varieties as $v): ?>
                <option value="<?= $v['id'] ?>" <?= (($_POST['tea_variety_id'] ?? '') == $v['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($v['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Planting Date -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Planting Date</label>
              <input type="date" name="planting_date" class="form-control"
                     value="<?= htmlspecialchars($_POST['planting_date'] ?? '') ?>"
                     max="<?= date('Y-m-d') ?>">
            </div>

            <!-- Pruning Cycle -->
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Pruning Cycle</label>
              <select name="pruning_cycle" class="form-select">
                <option value="">— Select —</option>
                <option value="2 years">Every 2 Years</option>
                <option value="3 years">Every 3 Years</option>
                <option value="4 years">Every 4 Years</option>
                <option value="5 years">Every 5 Years</option>
              </select>
            </div>

            <!-- Description -->
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="description" class="form-control" rows="2"
                        placeholder="Additional information about this field..."><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
            </div>

            <!-- Buttons -->
            <div class="col-12 d-flex gap-2">
              <button type="submit" class="btn btn-success flex-fill">
                <i class="bi bi-plus-circle me-1"></i>Add Field
              </button>
              <a href="<?= APP_URL ?>/pages/fields/index.php" class="btn btn-outline-secondary flex-fill">
                Cancel
              </a>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
