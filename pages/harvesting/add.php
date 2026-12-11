<?php
$pageTitle  = 'Log Harvest';
$activePage = 'harvesting';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Owner', 'Manager', 'Field Worker');

$fieldId = (int)($_GET['field_id'] ?? 0);
$errors  = [];

$fields = dbAll("SELECT f.id, f.name, p.name AS plantation_name
                 FROM fields f JOIN plantations p ON p.id = f.plantation_id
                 WHERE f.is_active = 1 ORDER BY p.name, f.name");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id      = (int)($_POST['field_id']      ?? 0);
    $harvest_date  = $_POST['harvest_date']          ?? '';
    $quantity_kg   = (float)($_POST['quantity_kg']  ?? 0);
    $quality_grade = trim($_POST['quality_grade']    ?? '');
    $plucker_count = (int)($_POST['plucker_count']  ?? 0);
    $notes         = trim($_POST['notes']            ?? '');

    if (!$field_id)      $errors['field_id']      = 'Please select a field.';
    if (!$harvest_date)  $errors['harvest_date']  = 'Harvest date is required.';
    if ($quantity_kg<=0) $errors['quantity_kg']   = 'Quantity must be greater than 0.';

    if (empty($errors)) {
        $newId = dbExec(
            "INSERT INTO production_records
                (field_id, harvest_date, quantity_kg, quality_grade, plucker_count, notes, recorded_by, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW())",
            [$field_id, $harvest_date, $quantity_kg,
             $quality_grade ?: null, $plucker_count ?: null, $notes ?: null,
             $currentUser['id']]
        );
        logActivity('CREATE', 'harvesting', "Logged harvest: {$quantity_kg}kg, field $field_id");
        flash('success', "Harvest of {$quantity_kg} kg logged successfully.");
        header('Location: ' . APP_URL . '/pages/harvesting/index.php');
        exit();
    }
}

$grades = ['Premium', 'Fine', 'BOP', 'OP', 'Dust', 'Mixed'];
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/harvesting/index.php">Harvesting</a></li>
    <li class="breadcrumb-item active">Log Harvest</li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <h4><i class="bi bi-basket-fill text-success me-2"></i>Log Harvest Record</h4>
  <a href="<?= APP_URL ?>/pages/harvesting/index.php" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
</div>

<?php showFlash(); ?>

<div class="row justify-content-center">
  <div class="col-12 col-lg-7">
    <div class="card">
      <div class="card-header bg-success text-white"><i class="bi bi-basket-fill me-2"></i>Harvest Details</div>
      <div class="card-body">
        <form method="POST">

          <div class="row g-3">
            <!-- Field -->
            <div class="col-12">
              <label class="form-label fw-semibold">Field <span class="text-danger">*</span></label>
              <select name="field_id" class="form-select <?= isset($errors['field_id']) ? 'is-invalid' : '' ?>" required>
                <option value="">— Select Field —</option>
                <?php foreach ($fields as $fi): ?>
                <option value="<?= $fi['id'] ?>"
                  <?= (($_POST['field_id'] ?? $fieldId) == $fi['id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($fi['plantation_name'] . ' – ' . $fi['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <?php if (isset($errors['field_id'])): ?><div class="invalid-feedback"><?= $errors['field_id'] ?></div><?php endif; ?>
            </div>

            <!-- Date -->
            <div class="col-6">
              <label class="form-label fw-semibold">Harvest Date <span class="text-danger">*</span></label>
              <input type="date" name="harvest_date"
                     class="form-control <?= isset($errors['harvest_date']) ? 'is-invalid' : '' ?>"
                     value="<?= htmlspecialchars($_POST['harvest_date'] ?? date('Y-m-d')) ?>"
                     max="<?= date('Y-m-d') ?>" required>
              <?php if (isset($errors['harvest_date'])): ?><div class="invalid-feedback"><?= $errors['harvest_date'] ?></div><?php endif; ?>
            </div>

            <!-- Quantity -->
            <div class="col-6">
              <label class="form-label fw-semibold">Quantity (kg) <span class="text-danger">*</span></label>
              <div class="input-group">
                <input type="number" name="quantity_kg" step="0.1" min="0.1"
                       class="form-control <?= isset($errors['quantity_kg']) ? 'is-invalid' : '' ?>"
                       value="<?= htmlspecialchars($_POST['quantity_kg'] ?? '') ?>"
                       placeholder="e.g. 125.5" required>
                <span class="input-group-text">kg</span>
              </div>
              <?php if (isset($errors['quantity_kg'])): ?><div class="invalid-feedback"><?= $errors['quantity_kg'] ?></div><?php endif; ?>
            </div>

            <!-- Grade -->
            <div class="col-6">
              <label class="form-label fw-semibold">Quality Grade</label>
              <select name="quality_grade" class="form-select">
                <option value="">— Select Grade —</option>
                <?php foreach ($grades as $g): ?>
                <option value="<?= $g ?>" <?= (($_POST['quality_grade'] ?? '') === $g) ? 'selected' : '' ?>><?= $g ?></option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Pluckers -->
            <div class="col-6">
              <label class="form-label fw-semibold">Number of Pluckers</label>
              <input type="number" name="plucker_count" min="1"
                     class="form-control"
                     value="<?= htmlspecialchars($_POST['plucker_count'] ?? '') ?>"
                     placeholder="e.g. 8">
            </div>

            <!-- Notes -->
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"
                        placeholder="Any additional notes..."><?= htmlspecialchars($_POST['notes'] ?? '') ?></textarea>
            </div>

            <!-- Submit -->
            <div class="col-12 d-flex gap-2">
              <button type="submit" class="btn btn-success flex-fill">
                <i class="bi bi-basket me-1"></i>Log Harvest
              </button>
              <a href="<?= APP_URL ?>/pages/harvesting/index.php" class="btn btn-outline-secondary flex-fill">Cancel</a>
            </div>
          </div>
        </form>
      </div>
    </div>

    <!-- Today's tip -->
    <div class="card mt-3 border-success border-opacity-25">
      <div class="card-body py-2 d-flex align-items-center gap-2">
        <span style="font-size:1.5rem">💡</span>
        <small class="text-muted">
          <strong>TRI Guideline:</strong> High-quality tea is harvested at 2-leaf-and-bud standard.
          Premium grade requires careful plucking on a 7-day cycle.
        </small>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
