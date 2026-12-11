<?php
$pageTitle  = 'View Disease Report';
$activePage = 'disease';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$id   = (int)($_GET['id'] ?? 0);
$role = $currentUser['role'];
if (!$id) { header('Location: ' . APP_URL . '/pages/disease/index.php'); exit(); }

$report = dbOne("SELECT dr.*, dc.name AS disease_name, p.name AS plantation_name, f.name AS field_name,
                        u.name AS owner_name FROM disease_reports dr
                 LEFT JOIN disease_categories dc ON dc.id=dr.disease_category_id
                 LEFT JOIN plantations p ON p.id=dr.plantation_id
                 LEFT JOIN fields f ON f.id=dr.field_id
                 JOIN tea_owners own ON own.id=dr.owner_id
                 JOIN users u ON u.id=own.user_id
                 WHERE dr.id=?", [$id]);
if (!$report) { flash('danger','Report not found.'); header('Location: ' . APP_URL . '/pages/disease/index.php'); exit(); }

$images    = dbAll("SELECT * FROM disease_images WHERE report_id=?", [$id]);
$responses = dbAll("SELECT orr.*, u.name AS officer_name FROM officer_responses orr JOIN users u ON u.id=orr.officer_user_id WHERE orr.report_id=? ORDER BY orr.responded_at ASC", [$id]);
$sc = ['low'=>'success','medium'=>'warning text-dark','high'=>'danger'];
$ss = ['submitted'=>'warning text-dark','under_review'=>'info text-dark','response_provided'=>'primary','resolved'=>'success','closed'=>'secondary'];
?>

<nav aria-label="breadcrumb" class="mb-3">
  <ol class="breadcrumb">
    <li class="breadcrumb-item"><a href="<?= APP_URL ?>/pages/disease/index.php">Disease Reports</a></li>
    <li class="breadcrumb-item active">Report #<?= $id ?></li>
  </ol>
</nav>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-bug-fill text-danger me-2"></i>Disease Report #<?= $id ?></h4>
    <p class="text-muted mb-0"><?= date('d M Y', strtotime($report['report_date'])) ?></p>
  </div>
  <a href="<?= APP_URL ?>/pages/disease/index.php" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-arrow-left me-1"></i>Back
  </a>
</div>

<?php showFlash(); ?>

<div class="row g-3">
  <!-- Report Details -->
  <div class="col-12 col-md-5">
    <div class="card">
      <div class="card-header"><i class="bi bi-info-circle text-danger me-2"></i>Report Details</div>
      <div class="card-body">
        <table class="table table-sm mb-0">
          <tr><th class="text-muted fw-normal" width="40%">Owner</th><td class="fw-semibold"><?= htmlspecialchars($report['owner_name']) ?></td></tr>
          <tr><th class="text-muted fw-normal">Plantation</th><td><?= htmlspecialchars($report['plantation_name'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Field</th><td><?= htmlspecialchars($report['field_name'] ?? '—') ?></td></tr>
          <tr><th class="text-muted fw-normal">Disease</th><td><span class="badge bg-danger bg-opacity-75"><?= htmlspecialchars($report['disease_name'] ?? 'Unknown') ?></span></td></tr>
          <tr><th class="text-muted fw-normal">Severity</th><td><span class="badge bg-<?= $sc[$report['severity']] ?? 'secondary' ?>"><?= ucfirst($report['severity']) ?></span></td></tr>
          <tr><th class="text-muted fw-normal">Status</th><td><span class="badge bg-<?= $ss[$report['status']] ?? 'secondary' ?>"><?= ucfirst(str_replace('_',' ',$report['status'])) ?></span></td></tr>
          <?php if ($report['affected_area_ha']): ?>
          <tr><th class="text-muted fw-normal">Affected Area</th><td><?= $report['affected_area_ha'] ?> ha</td></tr>
          <?php endif; ?>
        </table>
        <div class="mt-3 p-3 bg-light rounded">
          <div class="fw-semibold small mb-1">Description:</div>
          <p class="mb-0 small"><?= nl2br(htmlspecialchars($report['description'])) ?></p>
        </div>
      </div>
    </div>

    <!-- Photos -->
    <?php if (!empty($images)): ?>
    <div class="card mt-3">
      <div class="card-header"><i class="bi bi-images text-muted me-2"></i>Photos (<?= count($images) ?>)</div>
      <div class="card-body">
        <div class="row g-2">
          <?php foreach ($images as $img): ?>
          <div class="col-6">
            <a href="<?= UPLOAD_URL . $img['image_path'] ?>" target="_blank">
              <img src="<?= UPLOAD_URL . $img['image_path'] ?>" class="img-fluid rounded" style="height:120px;object-fit:cover;width:100%;">
            </a>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </div>

  <!-- Expert Responses -->
  <div class="col-12 col-md-7">
    <div class="card">
      <div class="card-header"><i class="bi bi-chat-left-check text-success me-2"></i>
        Expert Responses (<?= count($responses) ?>)
      </div>
      <div class="card-body">
        <?php if (empty($responses)): ?>
        <div class="text-center text-muted py-4">
          <i class="bi bi-hourglass-split fs-2 d-block mb-2 opacity-25"></i>
          Awaiting expert response...
        </div>
        <?php else: ?>
        <?php foreach ($responses as $resp): ?>
        <div class="border rounded p-3 mb-3" style="border-left:4px solid #2d6a4f !important;">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <div class="fw-semibold text-success"><i class="bi bi-person-badge me-1"></i><?= htmlspecialchars($resp['officer_name']) ?></div>
            <small class="text-muted"><?= date('d M Y H:i', strtotime($resp['responded_at'])) ?></small>
          </div>
          <?php if ($resp['disease_verified']): ?>
          <div class="mb-2"><span class="badge bg-danger me-1">Identified:</span> <?= htmlspecialchars($resp['disease_verified']) ?></div>
          <?php endif; ?>
          <?php if ($resp['treatment_recommendation']): ?>
          <div class="mb-2"><strong class="small">🌿 Treatment:</strong><p class="small mb-0 mt-1"><?= nl2br(htmlspecialchars($resp['treatment_recommendation'])) ?></p></div>
          <?php endif; ?>
          <?php if ($resp['fertilizer_recommendation']): ?>
          <div class="mb-2"><strong class="small">🧪 Fertilizer Advice:</strong><p class="small mb-0 mt-1"><?= nl2br(htmlspecialchars($resp['fertilizer_recommendation'])) ?></p></div>
          <?php endif; ?>
          <?php if ($resp['response_notes']): ?>
          <div><strong class="small">📝 Notes:</strong><p class="small mb-0 mt-1"><?= nl2br(htmlspecialchars($resp['response_notes'])) ?></p></div>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
