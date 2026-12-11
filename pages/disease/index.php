<?php
$pageTitle  = 'Disease Reports';
$activePage = 'disease';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';

$role    = $currentUser['role'];
$userId  = $currentUser['id'];
$ownerId = $currentUser['owner_id'] ?? null;

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'submit' && $ownerId) {
        $plantationId       = (int)($_POST['plantation_id']        ?? 0);
        $fieldId            = (int)($_POST['field_id']             ?? 0);
        $diseaseCategoryId  = (int)($_POST['disease_category_id']  ?? 0);
        $description        = trim($_POST['description']           ?? '');
        $severity           = $_POST['severity']                    ?? 'medium';
        $reportDate         = $_POST['report_date']                 ?? date('Y-m-d');
        $affectedArea       = (float)($_POST['affected_area_ha']   ?? 0);

        if ($description) {
            $reportId = dbExec(
                "INSERT INTO disease_reports (owner_id, plantation_id, field_id, disease_category_id, report_date, description, severity, affected_area_ha, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'submitted')",
                [$ownerId, $plantationId ?: null, $fieldId ?: null,
                 $diseaseCategoryId ?: null, $reportDate, $description, $severity,
                 $affectedArea ?: null]
            );
            // Handle image uploads
            if (!empty($_FILES['images']['name'][0])) {
                $uploadDir = UPLOAD_PATH . 'disease/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                foreach ($_FILES['images']['tmp_name'] as $i => $tmp) {
                    if (!$tmp) continue;
                    $ext = strtolower(pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg','jpeg','png','webp']) && $_FILES['images']['size'][$i] <= 5*1024*1024) {
                        $fname = 'disease_' . time() . '_' . $i . '.' . $ext;
                        move_uploaded_file($tmp, $uploadDir . $fname);
                        dbExec("INSERT INTO disease_images (report_id, image_path) VALUES (?, ?)", [$reportId, 'disease/'.$fname]);
                    }
                }
            }
            // Notify agricultural officers
            $officers = dbAll("SELECT u.id FROM users u JOIN roles r ON r.id=u.role_id WHERE r.name='AgriculturalOfficer' AND u.is_active=1");
            foreach ($officers as $o) {
                notify($o['id'], 'disease', 'New Disease Report', "A new disease report has been submitted by {$currentUser['name']}.", APP_URL . '/pages/disease/view.php?id=' . $reportId);
            }
            logAudit('CREATE', 'disease', $reportId, "Submitted disease report (severity: $severity)");
            flash('success', 'Disease report submitted. Agricultural officers have been notified.');
        } else {
            flash('danger', 'Description is required.');
        }
        header('Location: ' . APP_URL . '/pages/disease/index.php'); exit();
    }

    if ($action === 'respond' && in_array($role, ['AgriculturalOfficer','Admin'])) {
        $reportId        = (int)$_POST['report_id'];
        $diseaseVerified = trim($_POST['disease_verified']           ?? '');
        $treatment       = trim($_POST['treatment_recommendation']   ?? '');
        $fertilizer      = trim($_POST['fertilizer_recommendation']  ?? '');
        $notes           = trim($_POST['response_notes']             ?? '');
        $newStatus       = $_POST['new_status']                      ?? 'response_provided';

        dbExec("INSERT INTO officer_responses (report_id, officer_user_id, disease_verified, treatment_recommendation, fertilizer_recommendation, response_notes) VALUES (?, ?, ?, ?, ?, ?)",
               [$reportId, $userId, $diseaseVerified ?: null, $treatment ?: null, $fertilizer ?: null, $notes ?: null]);
        dbExec("UPDATE disease_reports SET status=? WHERE id=?", [$newStatus, $reportId]);

        // Notify owner
        $report = dbOne("SELECT dr.owner_id, u.id AS user_id FROM disease_reports dr JOIN tea_owners own ON own.id=dr.owner_id JOIN users u ON u.id=own.user_id WHERE dr.id=?", [$reportId]);
        if ($report) notify($report['user_id'], 'disease', 'Expert Response Received', "An agricultural officer has responded to your disease report.", APP_URL . '/pages/disease/view.php?id=' . $reportId);

        logAudit('UPDATE', 'disease', $reportId, "Officer response added, status set to $newStatus");
        flash('success', 'Response submitted successfully.');
        header('Location: ' . APP_URL . '/pages/disease/index.php'); exit();
    }
}

// Fetch reports
if ($role === 'Owner' && $ownerId) {
    $reports = dbAll("SELECT dr.*, dc.name AS disease_name, p.name AS plantation_name FROM disease_reports dr LEFT JOIN disease_categories dc ON dc.id=dr.disease_category_id LEFT JOIN plantations p ON p.id=dr.plantation_id WHERE dr.owner_id=? ORDER BY dr.report_date DESC", [$ownerId]);
} elseif ($role === 'AgriculturalOfficer') {
    $reports = dbAll("SELECT dr.*, dc.name AS disease_name, p.name AS plantation_name, u.name AS owner_name FROM disease_reports dr LEFT JOIN disease_categories dc ON dc.id=dr.disease_category_id LEFT JOIN plantations p ON p.id=dr.plantation_id JOIN tea_owners own ON own.id=dr.owner_id JOIN users u ON u.id=own.user_id ORDER BY dr.report_date DESC");
} else {
    $reports = dbAll("SELECT dr.*, dc.name AS disease_name, p.name AS plantation_name, u.name AS owner_name FROM disease_reports dr LEFT JOIN disease_categories dc ON dc.id=dr.disease_category_id LEFT JOIN plantations p ON p.id=dr.plantation_id JOIN tea_owners own ON own.id=dr.owner_id JOIN users u ON u.id=own.user_id ORDER BY dr.report_date DESC");
}

$categories  = dbAll("SELECT id, name FROM disease_categories ORDER BY name");
$plantations = $ownerId ? dbAll("SELECT id, name FROM plantations WHERE owner_id=? ORDER BY name", [$ownerId]) : [];
$fields      = $ownerId ? dbAll("SELECT f.id, f.name, p.name AS plantation_name FROM fields f JOIN plantations p ON p.id=f.plantation_id WHERE p.owner_id=? ORDER BY p.name, f.name", [$ownerId]) : [];

$statusCount = array_count_values(array_column($reports, 'status'));
?>

<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-bug-fill text-danger me-2"></i>Disease Reports</h4>
    <p class="text-muted mb-0">Tea plantation disease monitoring and expert consultation</p>
  </div>
  <?php if ($role === 'Owner'): ?>
  <button class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#reportModal">
    <i class="bi bi-plus-circle me-1"></i>Report Disease
  </button>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total', count($reports), 'bi-clipboard-data','icon-bg-blue','text-primary'],
    ['Pending', ($statusCount['submitted'] ?? 0) + ($statusCount['under_review'] ?? 0), 'bi-hourglass-split','icon-bg-orange','text-warning'],
    ['Responded', $statusCount['response_provided'] ?? 0, 'bi-chat-left-check','icon-bg-teal',''],
    ['Resolved', ($statusCount['resolved'] ?? 0) + ($statusCount['closed'] ?? 0), 'bi-check-circle','icon-bg-green','text-green-dark'],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
        <div><div class="stat-value <?= $tc ?>"><?= $val ?></div><div class="stat-label"><?= $label ?></div></div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Reports Table -->
<?php if (empty($reports)): ?>
<div class="card"><div class="card-body text-center py-5 text-muted">
  <i class="bi bi-bug fs-2 d-block mb-2 opacity-25"></i>No disease reports found.
</div></div>
<?php else: ?>
<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th>Date</th>
            <?= !($role==='Owner') ? '<th>Owner</th>' : '' ?>
            <th>Plantation</th>
            <th>Disease</th>
            <th>Severity</th>
            <th>Status</th>
            <th>Images</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($reports as $r):
            $sc = ['low'=>'success','medium'=>'warning text-dark','high'=>'danger'];
            $ss = ['submitted'=>'warning text-dark','under_review'=>'info text-dark','response_provided'=>'primary','resolved'=>'success','closed'=>'secondary'];
            $imgCount = dbOne("SELECT COUNT(*) AS c FROM disease_images WHERE report_id=?", [$r['id']])['c'] ?? 0;
          ?>
          <tr>
            <td><?= date('d M Y', strtotime($r['report_date'])) ?></td>
            <?php if ($role !== 'Owner'): ?>
            <td class="fw-semibold"><?= htmlspecialchars($r['owner_name'] ?? '—') ?></td>
            <?php endif; ?>
            <td><?= htmlspecialchars($r['plantation_name'] ?? '—') ?></td>
            <td><span class="badge bg-danger bg-opacity-75"><?= htmlspecialchars($r['disease_name'] ?? 'Unknown') ?></span></td>
            <td><span class="badge bg-<?= $sc[$r['severity']] ?? 'secondary' ?>"><?= ucfirst($r['severity']) ?></span></td>
            <td><span class="badge bg-<?= $ss[$r['status']] ?? 'secondary' ?>"><?= ucfirst(str_replace('_',' ',$r['status'])) ?></span></td>
            <td><?= $imgCount > 0 ? '<span class="badge bg-secondary">'.$imgCount.' 📷</span>' : '—' ?></td>
            <td>
              <div class="d-flex gap-1">
                <a href="<?= APP_URL ?>/pages/disease/view.php?id=<?= $r['id'] ?>" class="btn btn-xs btn-outline-primary">View</a>
                <?php if (in_array($role,['AgriculturalOfficer','Admin']) && in_array($r['status'],['submitted','under_review'])): ?>
                <button class="btn btn-xs btn-outline-success" onclick="openRespond(<?= $r['id'] ?>)">Respond</button>
                <?php endif; ?>
              </div>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Report Disease Modal (Owner) -->
<?php if ($role === 'Owner'): ?>
<div class="modal fade" id="reportModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header border-0 bg-danger bg-opacity-10">
        <h6 class="modal-title"><i class="bi bi-bug-fill text-danger me-2"></i>Report Disease / Pest</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="submit">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label fw-semibold">Plantation</label>
              <select name="plantation_id" class="form-select">
                <option value="">— Select Plantation —</option>
                <?php foreach ($plantations as $pl): ?>
                <option value="<?= $pl['id'] ?>"><?= htmlspecialchars($pl['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Field (optional)</label>
              <select name="field_id" class="form-select">
                <option value="">— Select Field —</option>
                <?php foreach ($fields as $fi): ?>
                <option value="<?= $fi['id'] ?>"><?= htmlspecialchars($fi['plantation_name'].' – '.$fi['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Disease Category</label>
              <select name="disease_category_id" class="form-select">
                <option value="">— Unknown / Other —</option>
                <?php foreach ($categories as $c): ?>
                <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Severity <span class="text-danger">*</span></label>
              <select name="severity" class="form-select">
                <option value="low">🟢 Low</option>
                <option value="medium" selected>🟡 Medium</option>
                <option value="high">🔴 High</option>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label fw-semibold">Report Date</label>
              <input type="date" name="report_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Affected Area (ha)</label>
              <input type="number" name="affected_area_ha" step="0.01" min="0" class="form-control" placeholder="e.g. 0.5">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Description <span class="text-danger">*</span></label>
              <textarea name="description" class="form-control" rows="4" placeholder="Describe the symptoms, affected area, and when it was first noticed..." required></textarea>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Upload Photos (up to 5)</label>
              <input type="file" name="images[]" class="form-control" accept="image/*" multiple>
              <div class="form-text">Max 5MB each. JPG/PNG/WEBP.</div>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-danger"><i class="bi bi-bug me-1"></i>Submit Report</button>
        </div>
      </form>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- Respond Modal (Agri Officer / Admin) -->
<div class="modal fade" id="respondModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header border-0 bg-success bg-opacity-10">
        <h6 class="modal-title"><i class="bi bi-chat-left-check text-success me-2"></i>Provide Expert Response</h6>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <form method="POST">
        <input type="hidden" name="action" value="respond">
        <input type="hidden" name="report_id" id="respondReportId">
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Disease Verified As</label>
              <input type="text" name="disease_verified" class="form-control" placeholder="e.g. Blister Blight (Exobasidium vexans)">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Treatment Recommendation</label>
              <textarea name="treatment_recommendation" class="form-control" rows="3" placeholder="Recommended treatment steps..."></textarea>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Fertilizer / Cultivation Recommendation</label>
              <textarea name="fertilizer_recommendation" class="form-control" rows="2" placeholder="Fertilizer advice..."></textarea>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Additional Notes</label>
              <textarea name="response_notes" class="form-control" rows="2"></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Update Status</label>
              <select name="new_status" class="form-select">
                <option value="under_review">Under Review</option>
                <option value="response_provided" selected>Response Provided</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
              </select>
            </div>
          </div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-send me-1"></i>Submit Response</button>
        </div>
      </form>
    </div>
  </div>
</div>

<style>.btn-xs{padding:2px 8px;font-size:12px;}</style>
<script>
function openRespond(id) {
  document.getElementById('respondReportId').value = id;
  new bootstrap.Modal(document.getElementById('respondModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
