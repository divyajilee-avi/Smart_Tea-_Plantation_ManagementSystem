<?php
$pageTitle  = 'My Complaints';
$activePage = 'my_complaints';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];

// ── Handle POST: Submit new complaint ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit') {
    $factoryId   = (int)($_POST['factory_id'] ?? 0);
    $category    = trim($_POST['category']    ?? '');
    $subject     = trim($_POST['subject']     ?? '');
    $description = trim($_POST['description'] ?? '');

    $errors = [];
    if (!$factoryId)   $errors[] = 'Please select a factory.';
    if (!$category)    $errors[] = 'Please select a category.';
    if (!$subject)     $errors[] = 'Subject is required.';
    if (!$description) $errors[] = 'Description is required.';

    // Handle photo upload
    $photoPath = null;
    if (!empty($_FILES['photo']['name'])) {
        $ext     = strtolower(pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
        if (!in_array($ext, $allowed)) {
            $errors[] = 'Photo must be JPG, PNG, GIF or WEBP.';
        } elseif ($_FILES['photo']['size'] > 5 * 1024 * 1024) {
            $errors[] = 'Photo must be under 5 MB.';
        } else {
            $uploadDir = __DIR__ . '/../../assets/uploads/complaints/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
            $fileName  = 'complaint_' . time() . '_' . uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $fileName)) {
                $photoPath = 'complaints/' . $fileName;
            } else {
                $errors[] = 'Failed to upload photo.';
            }
        }
    }

    if (empty($errors)) {
        $newId = dbExec(
            "INSERT INTO owner_complaints
               (owner_id, factory_id, category, subject, description, image_path, status, created_at)
             VALUES (?, ?, ?, ?, ?, ?, 'submitted', NOW())",
            [$ownerId, $factoryId, $category, $subject, $description, $photoPath]
        );
        logAudit('CREATE', 'owner_complaints', $newId,
            "Owner submitted complaint: $subject (Category: $category)");
        flash('success', 'Complaint submitted successfully.');
        header('Location: ' . APP_URL . '/pages/owner/complaints.php');
        exit();
    } else {
        flash('danger', implode('<br>', $errors));
    }
}

// ── Fetch complaints ───────────────────────────────────────────────────────────
$complaints = dbAll(
    "SELECT oc.*, f.name AS factory_name
     FROM owner_complaints oc
     JOIN factories f ON f.id = oc.factory_id
     WHERE oc.owner_id = ?
     ORDER BY oc.created_at DESC",
    [$ownerId]
);

// Owner's factories for submission form
$myFactories = dbAll(
    "SELECT fo.factory_id, f.name
     FROM factory_owner fo
     JOIN factories f ON f.id = fo.factory_id
     WHERE fo.owner_id = ? AND fo.status = 'active'
     ORDER BY f.name",
    [$ownerId]
);

$statusBadge = [
    'submitted'          => 'warning text-dark',
    'under_investigation'=> 'info',
    'response_provided'  => 'primary',
    'resolved'           => 'success',
    'rejected'           => 'danger',
    'closed'             => 'secondary',
];
$statusLabel = [
    'submitted'          => 'Submitted',
    'under_investigation'=> 'Under Investigation',
    'response_provided'  => 'Response Provided',
    'resolved'           => 'Resolved',
    'rejected'           => 'Rejected',
    'closed'             => 'Closed',
];
$categories = [
    'tea_quality'    => 'Tea Quality',
    'weight_dispute' => 'Weight Dispute',
    'payment_issue'  => 'Payment Issue',
    'fertilizer_issue'=> 'Fertilizer Issue',
    'credit_issue'   => 'Credit Issue',
    'service_issue'  => 'Service Issue',
    'other'          => 'Other',
];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-chat-square-text text-success me-2"></i>My Complaints</h4>
    <p class="text-muted mb-0">Submit and track complaints to your factories</p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#submitComplaintModal">
    <i class="bi bi-plus-circle me-1"></i>Submit New Complaint
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<?php
$byStatus = array_count_values(array_column($complaints, 'status'));
$openCount = ($byStatus['submitted'] ?? 0) + ($byStatus['under_investigation'] ?? 0);
$resolvedCount = ($byStatus['resolved'] ?? 0) + ($byStatus['closed'] ?? 0);
?>
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Complaints', count($complaints),          'bi-chat-square-dots', 'icon-bg-blue',   'text-primary'],
    ['Open / Pending',   $openCount,                  'bi-hourglass-split',  'icon-bg-orange', 'text-warning'],
    ['Response Provided',($byStatus['response_provided']??0),'bi-chat-left-check','icon-bg-teal',''],
    ['Resolved',         $resolvedCount,              'bi-check-circle',     'icon-bg-green',  'text-success'],
  ] as [$label, $val, $icon, $bg, $tc]): ?>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3 shadow-sm">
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

<!-- Complaints Table -->
<div class="card shadow-sm">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table text-success me-2"></i>Complaints</span>
    <span class="badge bg-success"><?= count($complaints) ?> record(s)</span>
  </div>

  <?php if (empty($complaints)): ?>
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-chat-square fs-2 d-block mb-2 opacity-50"></i>
    No complaints submitted yet.
  </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-hover table-sm align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Factory</th>
          <th>Category</th>
          <th>Subject</th>
          <th class="text-center">Status</th>
          <th class="text-center">Response</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($complaints as $c):
          $st  = $c['status'] ?? 'submitted';
          $bc  = $statusBadge[$st]  ?? 'secondary';
          $btl = $statusLabel[$st]  ?? ucfirst($st);
          $catLabel = $categories[$c['category']] ?? ucfirst(str_replace('_', ' ', $c['category'] ?? ''));
        ?>
        <tr>
          <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($c['factory_name']) ?></td>
          <td>
            <span class="badge bg-secondary bg-opacity-75"><?= $catLabel ?></span>
          </td>
          <td><?= htmlspecialchars($c['subject']) ?></td>
          <td class="text-center">
            <span class="badge bg-<?= $bc ?>"><?= $btl ?></span>
          </td>
          <td class="text-center">
            <button class="btn btn-xs btn-outline-primary view-response-btn"
                    data-id="<?= $c['id'] ?>"
                    data-subject="<?= htmlspecialchars($c['subject'], ENT_QUOTES) ?>"
                    data-description="<?= htmlspecialchars($c['description'], ENT_QUOTES) ?>"
                    data-status="<?= $st ?>"
                    data-statuslabel="<?= $btl ?>"
                    data-statusbadge="<?= $bc ?>"
                    data-bs-toggle="modal"
                    data-bs-target="#viewResponseModal">
              <i class="bi bi-eye me-1"></i>View
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>
</div>

<!-- ══════════════════════════════════════
     MODAL: Submit New Complaint
════════════════════════════════════════ -->
<div class="modal fade" id="submitComplaintModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form method="POST" enctype="multipart/form-data">
        <input type="hidden" name="action" value="submit">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);">
          <h5 class="modal-title text-white">
            <i class="bi bi-plus-circle me-2"></i>Submit New Complaint
          </h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <?php if (empty($myFactories)): ?>
          <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle me-2"></i>
            You are not connected to any active factory. Cannot submit a complaint.
          </div>
          <?php else: ?>
          <div class="row g-3">
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Factory <span class="text-danger">*</span></label>
              <select name="factory_id" class="form-select" required>
                <option value="">— Select Factory —</option>
                <?php foreach ($myFactories as $mf): ?>
                <option value="<?= $mf['factory_id'] ?>"><?= htmlspecialchars($mf['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12 col-md-6">
              <label class="form-label fw-semibold">Category <span class="text-danger">*</span></label>
              <select name="category" class="form-select" required>
                <option value="">— Select Category —</option>
                <?php foreach ($categories as $val => $lbl): ?>
                <option value="<?= $val ?>"><?= $lbl ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
              <input type="text" name="subject" class="form-control"
                     placeholder="Brief subject of your complaint" required maxlength="255">
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Description <span class="text-danger">*</span></label>
              <textarea name="description" class="form-control" rows="4"
                        placeholder="Provide full details of your complaint..." required></textarea>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Supporting Photo (optional)</label>
              <input type="file" name="photo" class="form-control" accept="image/*">
              <div class="form-text">JPG, PNG, GIF or WEBP. Max 5 MB.</div>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <?php if (!empty($myFactories)): ?>
          <button type="submit" class="btn btn-success">
            <i class="bi bi-send me-1"></i>Submit Complaint
          </button>
          <?php endif; ?>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ══════════════════════════════════════
     MODAL: View Response
════════════════════════════════════════ -->
<div class="modal fade" id="viewResponseModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);">
        <h5 class="modal-title text-white">
          <i class="bi bi-chat-left-dots me-2"></i>Complaint Details & Responses
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">

        <!-- Complaint Summary -->
        <div class="mb-3 p-3 rounded border">
          <div class="d-flex justify-content-between align-items-start mb-2">
            <h6 class="fw-bold mb-0" id="modal-subject">—</h6>
            <span class="badge" id="modal-status-badge">—</span>
          </div>
          <p class="text-muted small mb-0" id="modal-description">—</p>
        </div>

        <!-- Responses -->
        <h6 class="fw-semibold text-muted mb-2 small text-uppercase">Factory Responses</h6>
        <div id="modal-responses-container">
          <div class="text-center py-3 text-muted small">
            <div class="spinner-border spinner-border-sm me-2"></div>Loading responses...
          </div>
        </div>

      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

<style>
.btn-xs { padding: 2px 10px; font-size: 12px; }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
  document.querySelectorAll('.view-response-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var id          = this.dataset.id;
      var subject     = this.dataset.subject;
      var description = this.dataset.description;
      var statusLabel = this.dataset.statuslabel;
      var statusBadge = this.dataset.statusbadge;

      document.getElementById('modal-subject').textContent     = subject;
      document.getElementById('modal-description').textContent = description;

      var sb = document.getElementById('modal-status-badge');
      sb.textContent  = statusLabel;
      sb.className    = 'badge bg-' + statusBadge;

      var container = document.getElementById('modal-responses-container');
      container.innerHTML = '<div class="text-center py-3 text-muted small"><div class="spinner-border spinner-border-sm me-2"></div>Loading responses...</div>';

      fetch('<?= APP_URL ?>/pages/owner/get_complaint_responses.php?complaint_id=' + id)
        .then(function(r){ return r.json(); })
        .then(function(data){
          if (!data.length) {
            container.innerHTML = '<div class="text-center py-4 text-muted"><i class="bi bi-chat-left fs-3 d-block mb-2 opacity-50"></i>No responses yet.</div>';
            return;
          }
          var html = '';
          data.forEach(function(r) {
            html += '<div class="d-flex gap-3 mb-3 p-3 border rounded">'
              + '<div class="flex-shrink-0"><div class="rounded-circle bg-success text-white d-flex align-items-center justify-content-center" style="width:36px;height:36px;font-size:14px;">'
              + (r.responded_by_name ? r.responded_by_name.charAt(0).toUpperCase() : '?')
              + '</div></div>'
              + '<div class="flex-grow-1">'
              + '<div class="d-flex justify-content-between align-items-center mb-1">'
              + '<span class="fw-semibold small">' + (r.responded_by_name || 'Factory Admin') + '</span>'
              + '<span class="text-muted" style="font-size:11px;">' + (r.created_at || '') + '</span>'
              + '</div>'
              + '<p class="mb-0 small">' + (r.response_text || r.message || '') + '</p>'
              + '</div></div>';
          });
          container.innerHTML = html;
        })
        .catch(function(){
          container.innerHTML = '<div class="alert alert-danger small">Failed to load responses.</div>';
        });
    });
  });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
