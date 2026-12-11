<?php
$pageTitle  = 'Owner Complaints';
$activePage = 'factory_complaints';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'respond') {
        $compId    = (int)($_POST['complaint_id'] ?? 0);
        $response  = trim($_POST['response_text'] ?? '');
        $newStatus = $_POST['new_status'] ?? 'under_investigation';

        if (!$compId || !$response) {
            flash('danger', 'Complaint and response text are required.');
        } else {
            try {
                dbExec(
                    "INSERT INTO complaint_responses (complaint_id, responded_by, response, new_status, created_at)
                     VALUES (?, ?, ?, ?, NOW())",
                    [$compId, $currentUser['id'], $response, $newStatus]
                );
                dbExec("UPDATE owner_complaints SET status=?, updated_at=NOW() WHERE id=? AND factory_id=?",
                       [$newStatus, $compId, $factId]);
                logAudit('UPDATE', 'owner_complaints', $compId, "Responded to complaint #$compId, new status: $newStatus");
                flash('success', 'Response recorded and status updated.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/complaints.php?factory_id=' . $factId);
        exit();
    }
}

// ── Filter tab ───────────────────────────────────────────────
$filterStatus = $_GET['status'] ?? '';

$params = [$factId];
$statusFilter = '';
if ($filterStatus && $filterStatus !== 'all') {
    $statusFilter = ' AND oc.status=?';
    $params[] = $filterStatus;
}

$complaints = dbAll(
    "SELECT oc.*, u.name AS owner_name
     FROM owner_complaints oc
     JOIN tea_owners own ON own.id=oc.owner_id
     JOIN users u ON u.id=own.user_id
     WHERE oc.factory_id=? $statusFilter
     ORDER BY oc.created_at DESC",
    $params
);

// Latest response per complaint
$allResponses = dbAll(
    "SELECT cr.*, u.name AS responder_name
     FROM complaint_responses cr
     JOIN users u ON u.id=cr.responded_by
     WHERE cr.complaint_id IN (
         SELECT id FROM owner_complaints WHERE factory_id=?
     )
     ORDER BY cr.created_at DESC",
    [$factId]
);
$responseMap = [];
foreach ($allResponses as $r) {
    if (!isset($responseMap[$r['complaint_id']])) {
        $responseMap[$r['complaint_id']] = $r;
    }
}

// Stats
$allComplaints = dbAll("SELECT status FROM owner_complaints WHERE factory_id=?", [$factId]);
$totalComp     = count($allComplaints);
$submittedComp = count(array_filter($allComplaints, fn($c) => $c['status'] === 'submitted'));
$underInvComp  = count(array_filter($allComplaints, fn($c) => $c['status'] === 'under_investigation'));
$resolvedComp  = count(array_filter($allComplaints, fn($c) => in_array($c['status'], ['resolved','closed'])));
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-chat-left-dots me-2 text-success"></i>Owner Complaints</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Review and respond to owner complaints.
    </p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total',         $totalComp,    'bi-chat-dots',          'icon-bg-blue',   'text-primary'],
    ['New (Submitted)',$submittedComp,'bi-envelope',          'icon-bg-orange', 'text-warning'],
    ['Investigating', $underInvComp, 'bi-search',             'icon-bg-teal',   ''],
    ['Resolved',      $resolvedComp, 'bi-check-circle-fill',  'icon-bg-green',  'text-green-dark'],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-6 col-md-3">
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

<!-- Filter tabs -->
<div class="card mb-3">
  <div class="card-body py-2">
    <div class="d-flex gap-2 flex-wrap">
      <?php foreach ([
        [''                    , 'All',            'secondary'],
        ['submitted'           , 'New',            'warning text-dark'],
        ['under_investigation' , 'Investigating',  'info text-dark'],
        ['resolved'            , 'Resolved',       'success'],
        ['closed'              , 'Closed',         'dark'],
        ['rejected'            , 'Rejected',       'danger'],
      ] as [$st, $label, $btn]): ?>
      <a href="?factory_id=<?= $factId ?>&status=<?= $st ?>"
         class="btn btn-sm btn-<?= $filterStatus===$st ? $btn : 'outline-'.$btn ?>">
        <?= $label ?>
        <?php
          $cnt = count(array_filter($allComplaints, fn($c) => $st === '' ? true : $c['status'] === $st));
          if ($cnt > 0 && $st !== '') echo "<span class='badge bg-light text-dark ms-1'>$cnt</span>";
        ?>
      </a>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Complaints Table -->
<div class="card">
  <div class="card-header"><i class="bi bi-table me-2"></i>Complaints</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th>
          <th>Owner</th>
          <th>Category</th>
          <th>Subject</th>
          <th>Status</th>
          <th>Last Response</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($complaints)): ?>
        <tr><td colspan="7" class="text-center text-muted py-4">No complaints found.</td></tr>
        <?php endif; ?>
        <?php foreach ($complaints as $c):
          $stc = [
            'submitted'           => 'warning text-dark',
            'under_investigation' => 'info text-dark',
            'resolved'            => 'success',
            'closed'              => 'dark',
            'rejected'            => 'danger',
          ];
          $latestResp = $responseMap[$c['id']] ?? null;
        ?>
        <tr>
          <td><?= date('d M Y', strtotime($c['created_at'])) ?></td>
          <td class="fw-semibold"><?= htmlspecialchars($c['owner_name']) ?></td>
          <td>
            <span class="badge bg-secondary bg-opacity-75">
              <?= htmlspecialchars(ucfirst(str_replace('_',' ',$c['category'] ?? ''))) ?>
            </span>
          </td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars($c['subject'] ?? '') ?></div>
            <?php if ($c['description']): ?>
            <small class="text-muted"><?= htmlspecialchars(mb_substr($c['description'], 0, 60)) ?>…</small>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge bg-<?= $stc[$c['status']] ?? 'secondary' ?>">
              <?= ucfirst(str_replace('_',' ',$c['status'])) ?>
            </span>
          </td>
          <td class="text-muted small">
            <?php if ($latestResp): ?>
            <div><?= htmlspecialchars(mb_substr($latestResp['response'], 0, 50)) ?>…</div>
            <div class="text-muted" style="font-size:10px;">by <?= htmlspecialchars($latestResp['responder_name']) ?>, <?= date('d M H:i', strtotime($latestResp['created_at'])) ?></div>
            <?php else: ?>
            <span class="text-warning">No response yet</span>
            <?php endif; ?>
          </td>
          <td class="text-end">
            <?php if (!in_array($c['status'], ['resolved','closed','rejected'])): ?>
            <button class="btn btn-xs btn-outline-success"
                    onclick="openRespondModal(<?= $c['id'] ?>, '<?= htmlspecialchars($c['owner_name']) ?>', '<?= htmlspecialchars($c['subject'] ?? '') ?>', '<?= $c['status'] ?>')">
              <i class="bi bi-reply me-1"></i>Respond
            </button>
            <?php else: ?>
            <button class="btn btn-xs btn-outline-secondary"
                    onclick="openRespondModal(<?= $c['id'] ?>, '<?= htmlspecialchars($c['owner_name']) ?>', '<?= htmlspecialchars($c['subject'] ?? '') ?>', '<?= $c['status'] ?>')">
              <i class="bi bi-eye me-1"></i>View
            </button>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ Respond Modal ═══ -->
<div class="modal fade" id="respondModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action" value="respond">
      <input type="hidden" name="complaint_id" id="resp_comp_id">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-reply me-2"></i>Respond to Complaint</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="alert alert-info d-flex gap-2 py-2">
            <i class="bi bi-info-circle flex-shrink-0 mt-1"></i>
            <div>
              <strong id="resp_owner"></strong>:
              <span id="resp_subject" class="text-muted"></span>
            </div>
          </div>
          <div class="mb-3">
            <label class="form-label">Response <span class="text-danger">*</span></label>
            <textarea name="response_text" class="form-control" rows="4" required
                      placeholder="Write your response to the owner..."></textarea>
          </div>
          <div>
            <label class="form-label">Update Status</label>
            <select name="new_status" id="resp_status" class="form-select">
              <option value="under_investigation">Under Investigation</option>
              <option value="resolved">Resolved</option>
              <option value="closed">Closed</option>
              <option value="rejected">Rejected</option>
            </select>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-send me-1"></i>Send Response</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openRespondModal(id, owner, subject, status) {
  document.getElementById('resp_comp_id').value      = id;
  document.getElementById('resp_owner').textContent  = owner;
  document.getElementById('resp_subject').textContent = subject;
  const sel = document.getElementById('resp_status');
  if (status === 'under_investigation') sel.value = 'resolved';
  else sel.value = 'under_investigation';
  new bootstrap.Modal(document.getElementById('respondModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
