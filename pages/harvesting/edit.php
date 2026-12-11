<?php
$pageTitle  = 'Edit Harvest Record';
$activePage = 'harvesting';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

requireRole('Admin', 'Manager');

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if (!$id) { header('Location: ' . APP_URL . '/pages/harvesting/index.php'); exit(); }

$r = dbOne("SELECT * FROM production_records WHERE id = ?", [$id]);
if (!$r) { flash('danger','Record not found.'); header('Location: ' . APP_URL . '/pages/harvesting/index.php'); exit(); }

$fields  = dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f JOIN plantations p ON p.id = f.plantation_id ORDER BY p.name, f.name");
$grades  = ['Premium','Fine','BOP','OP','Dust','Mixed'];
$errors  = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $field_id      = (int)$_POST['field_id'];
    $harvest_date  = $_POST['harvest_date'];
    $quantity_kg   = (float)$_POST['quantity_kg'];
    $quality_grade = trim($_POST['quality_grade'] ?? '');
    $plucker_count = (int)($_POST['plucker_count'] ?? 0);
    $notes         = trim($_POST['notes'] ?? '');

    if (!$field_id)     $errors['field_id']     = 'Select a field.';
    if (!$harvest_date) $errors['harvest_date'] = 'Date required.';
    if ($quantity_kg<=0)$errors['quantity_kg']  = 'Quantity must be > 0.';

    if (empty($errors)) {
        dbExec("UPDATE production_records SET field_id=?,harvest_date=?,quantity_kg=?,quality_grade=?,
                plucker_count=?,notes=?,updated_at=NOW() WHERE id=?",
               [$field_id,$harvest_date,$quantity_kg,$quality_grade?:null,$plucker_count?:null,$notes?:null,$id]);
        logActivity('UPDATE','harvesting',"Updated harvest record ID $id");
        flash('success','Harvest record updated.');
        header('Location: ' . APP_URL . '/pages/harvesting/index.php');
        exit();
    }
    $r = array_merge($r, $_POST);
}
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/harvesting/index.php">Harvesting</a></li>
    <li class="breadcrumb-item active">Edit Record</li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <h4><i class="bi bi-pencil-fill text-primary me-2"></i>Edit Harvest Record</h4>
  <a href="<?= APP_URL ?>/pages/harvesting/index.php" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
</div>

<?php showFlash(); ?>

<div class="row justify-content-center">
  <div class="col-12 col-lg-7">
    <div class="card">
      <div class="card-header"><i class="bi bi-basket text-success me-2"></i>Edit Harvest Details</div>
      <div class="card-body">
        <form method="POST">
          <input type="hidden" name="id" value="<?= $id ?>">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Field <span class="text-danger">*</span></label>
              <select name="field_id" class="form-select <?= isset($errors['field_id'])?'is-invalid':'' ?>">
                <option value="">— Select —</option>
                <?php foreach ($fields as $fi): ?>
                <option value="<?= $fi['id'] ?>" <?= ($r['field_id']==$fi['id'])?'selected':'' ?>>
                  <?= htmlspecialchars($fi['plantation_name'].' – '.$fi['name']) ?>
                </option>
                <?php endforeach; ?>
              </select>
              <?php if(isset($errors['field_id'])): ?><div class="invalid-feedback"><?= $errors['field_id'] ?></div><?php endif; ?>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="harvest_date" class="form-control <?= isset($errors['harvest_date'])?'is-invalid':'' ?>"
                     value="<?= htmlspecialchars($r['harvest_date']) ?>">
              <?php if(isset($errors['harvest_date'])): ?><div class="invalid-feedback"><?= $errors['harvest_date'] ?></div><?php endif; ?>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Quantity (kg) <span class="text-danger">*</span></label>
              <input type="number" name="quantity_kg" step="0.1" min="0.1"
                     class="form-control <?= isset($errors['quantity_kg'])?'is-invalid':'' ?>"
                     value="<?= htmlspecialchars($r['quantity_kg']) ?>">
              <?php if(isset($errors['quantity_kg'])): ?><div class="invalid-feedback"><?= $errors['quantity_kg'] ?></div><?php endif; ?>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Grade</label>
              <select name="quality_grade" class="form-select">
                <option value="">— Select —</option>
                <?php foreach ($grades as $g): ?>
                <option value="<?= $g ?>" <?= ($r['quality_grade']===$g)?'selected':'' ?>><?= $g ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label fw-semibold">Pluckers</label>
              <input type="number" name="plucker_count" min="0" class="form-control"
                     value="<?= htmlspecialchars($r['plucker_count'] ?? '') ?>">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2"><?= htmlspecialchars($r['notes'] ?? '') ?></textarea>
            </div>
            <div class="col-12 d-flex gap-2">
              <button type="submit" class="btn btn-primary flex-fill"><i class="bi bi-check-circle me-1"></i>Save Changes</button>
              <a href="<?= APP_URL ?>/pages/harvesting/index.php" class="btn btn-outline-secondary flex-fill">Cancel</a>
            </div>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
