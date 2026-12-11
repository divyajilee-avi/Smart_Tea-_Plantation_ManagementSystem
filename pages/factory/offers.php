<?php
$pageTitle  = 'Offers & Rates';
$activePage = 'offers';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $title    = trim($_POST['title'] ?? '');
        $desc     = trim($_POST['description'] ?? '');
        $type     = $_POST['offer_type'] ?? '';
        $start    = $_POST['start_date'] ?? date('Y-m-d');
        $end      = $_POST['end_date'] ?? '';

        if (!$title || !$type) { flash('danger', 'Title and offer type are required.'); }
        else {
            try {
                dbExec(
                    "INSERT INTO factory_offers (factory_id, title, description, offer_type, start_date, end_date, is_active, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, 1, ?, NOW())",
                    [$factId, $title, $desc, $type, $start, $end ?: null, $currentUser['id']]
                );
                logAudit('CREATE', 'factory_offers', 0, "Created offer: $title");
                flash('success', "Offer \"$title\" created successfully.");
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/offers.php?factory_id=' . $factId);
        exit();
    }

    if ($action === 'edit') {
        $id    = (int)($_POST['offer_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $desc  = trim($_POST['description'] ?? '');
        $type  = $_POST['offer_type'] ?? '';
        $start = $_POST['start_date'] ?? '';
        $end   = $_POST['end_date'] ?? '';

        if (!$id || !$title) { flash('danger', 'Title is required.'); }
        else {
            try {
                dbExec(
                    "UPDATE factory_offers SET title=?, description=?, offer_type=?, start_date=?, end_date=?
                     WHERE id=? AND factory_id=?",
                    [$title, $desc ?: null, $type, $start, $end ?: null, $id, $factId]
                );
                logAudit('UPDATE', 'factory_offers', $id, "Updated offer: $title");
                flash('success', 'Offer updated.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/offers.php?factory_id=' . $factId);
        exit();
    }

    if ($action === 'toggle') {
        $id     = (int)($_POST['offer_id'] ?? 0);
        $newVal = (int)($_POST['new_active'] ?? 0);
        dbExec("UPDATE factory_offers SET is_active=? WHERE id=? AND factory_id=?",
               [$newVal, $id, $factId]);
        logAudit('UPDATE', 'factory_offers', $id, "Toggled offer #$id active=$newVal");
        flash('success', 'Offer ' . ($newVal ? 'activated' : 'deactivated') . '.');
        header('Location: ' . APP_URL . '/pages/factory/offers.php?factory_id=' . $factId);
        exit();
    }
}

// ── Data ────────────────────────────────────────────────────
$offers = dbAll(
    "SELECT fo.*, u.name AS created_by_name FROM factory_offers fo
     LEFT JOIN users u ON u.id=fo.created_by
     WHERE fo.factory_id=?
     ORDER BY fo.created_at DESC",
    [$factId]
);

$activeOffers   = count(array_filter($offers, fn($o) => $o['is_active']));
$expiredOffers  = count(array_filter($offers, fn($o) => $o['end_date'] && $o['end_date'] < date('Y-m-d')));

$offerTypes = [
    'bonus_rate'      => 'Bonus Rate',
    'discount'        => 'Discount',
    'fertilizer'      => 'Fertilizer Offer',
    'loyalty'         => 'Loyalty Reward',
    'seasonal'        => 'Seasonal Offer',
    'promotion'       => 'Promotion',
    'other'           => 'Other',
];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-gift me-2 text-success"></i>Offers & Rates</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage factory offers and incentives for tea owners.
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addOfferModal">
    <i class="bi bi-plus-lg me-1"></i>Add Offer
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Offers',  count($offers),  'bi-gift',         'icon-bg-green',  'text-green-dark'],
    ['Active',        $activeOffers,   'bi-check-circle', 'icon-bg-blue',   'text-primary'],
    ['Expired',       $expiredOffers,  'bi-clock-history','icon-bg-orange', 'text-warning'],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-4">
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

<!-- Active Offers Grid (highlighted) -->
<?php $activeList = array_filter($offers, fn($o) => $o['is_active']); ?>
<?php if (!empty($activeList)): ?>
<h6 class="fw-bold text-muted mb-2"><i class="bi bi-star-fill text-warning me-1"></i>Active Offers</h6>
<div class="row g-3 mb-4">
  <?php foreach ($activeList as $o):
    $isExpired = $o['end_date'] && $o['end_date'] < date('Y-m-d');
    $typeLabel = $offerTypes[$o['offer_type']] ?? ucfirst($o['offer_type']);
  ?>
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card h-100" style="border-left:4px solid <?= $isExpired ? '#dc3545' : '#2d6a4f' ?>;">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($typeLabel) ?></span>
          <?php if ($isExpired): ?>
          <span class="badge bg-danger">Expired</span>
          <?php endif; ?>
        </div>
        <h6 class="fw-bold mb-2"><?= htmlspecialchars($o['title']) ?></h6>
        <?php if ($o['description']): ?>
        <p class="text-muted small mb-3"><?= htmlspecialchars($o['description']) ?></p>
        <?php endif; ?>
        <div class="text-muted small mb-3">
          <i class="bi bi-calendar me-1"></i>
          <?= date('d M Y', strtotime($o['start_date'])) ?>
          <?php if ($o['end_date']): ?> → <?= date('d M Y', strtotime($o['end_date'])) ?><?php endif; ?>
        </div>
        <div class="d-flex gap-2">
          <button class="btn btn-sm btn-outline-secondary flex-fill"
                  onclick="openEditModal(<?= htmlspecialchars(json_encode($o), ENT_QUOTES) ?>)">
            <i class="bi bi-pencil me-1"></i>Edit
          </button>
          <form method="POST" class="flex-fill">
            <input type="hidden" name="action" value="toggle">
            <input type="hidden" name="offer_id" value="<?= $o['id'] ?>">
            <input type="hidden" name="new_active" value="0">
            <button type="submit" class="btn btn-sm btn-outline-warning w-100"
                    onclick="return confirm('Deactivate this offer?')">
              <i class="bi bi-pause me-1"></i>Deactivate
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- All Offers Table -->
<div class="card">
  <div class="card-header"><i class="bi bi-table me-2"></i>All Offers</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>Title</th>
          <th>Type</th>
          <th>Start Date</th>
          <th>End Date</th>
          <th>Status</th>
          <th>Created By</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($offers)): ?>
        <tr><td colspan="7" class="text-center text-muted py-4">No offers created yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($offers as $o):
          $isExpired = $o['end_date'] && $o['end_date'] < date('Y-m-d');
          $typeLabel = $offerTypes[$o['offer_type']] ?? ucfirst($o['offer_type']);
        ?>
        <tr>
          <td class="fw-semibold"><?= htmlspecialchars($o['title']) ?></td>
          <td><span class="badge bg-secondary bg-opacity-75"><?= htmlspecialchars($typeLabel) ?></span></td>
          <td><?= date('d M Y', strtotime($o['start_date'])) ?></td>
          <td><?= $o['end_date'] ? date('d M Y', strtotime($o['end_date'])) : '<span class="text-muted">No end date</span>' ?></td>
          <td>
            <?php if ($isExpired): ?>
            <span class="badge bg-danger">Expired</span>
            <?php elseif ($o['is_active']): ?>
            <span class="badge bg-success">Active</span>
            <?php else: ?>
            <span class="badge bg-secondary">Inactive</span>
            <?php endif; ?>
          </td>
          <td class="text-muted small"><?= htmlspecialchars($o['created_by_name'] ?? '—') ?></td>
          <td class="text-end">
            <div class="d-flex gap-1 justify-content-end">
              <button class="btn btn-xs btn-outline-secondary"
                      onclick="openEditModal(<?= htmlspecialchars(json_encode($o), ENT_QUOTES) ?>)">
                <i class="bi bi-pencil"></i>
              </button>
              <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="offer_id" value="<?= $o['id'] ?>">
                <input type="hidden" name="new_active" value="<?= $o['is_active'] ? 0 : 1 ?>">
                <button type="submit" class="btn btn-xs btn-outline-<?= $o['is_active'] ? 'warning' : 'success' ?>"
                        title="<?= $o['is_active'] ? 'Deactivate' : 'Activate' ?>">
                  <i class="bi bi-<?= $o['is_active'] ? 'pause' : 'play' ?>"></i>
                </button>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ Add Offer Modal ═══ -->
<div class="modal fade" id="addOfferModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-gift me-2"></i>Add New Offer</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">Title <span class="text-danger">*</span></label>
              <input type="text" name="title" class="form-control" required placeholder="Offer title">
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea name="description" class="form-control" rows="3" placeholder="Detailed description of the offer..."></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Offer Type <span class="text-danger">*</span></label>
              <select name="offer_type" class="form-select" required>
                <option value="">Select Type</option>
                <?php foreach ($offerTypes as $val => $label): ?>
                <option value="<?= $val ?>"><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Start Date</label>
              <input type="date" name="start_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">End Date (optional)</label>
              <input type="date" name="end_date" class="form-control">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Create Offer</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Edit Offer Modal ═══ -->
<div class="modal fade" id="editOfferModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="offer_id" id="edit_offer_id">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-pencil me-2"></i>Edit Offer</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">Title <span class="text-danger">*</span></label>
              <input type="text" name="title" id="edit_offer_title" class="form-control" required>
            </div>
            <div class="col-12">
              <label class="form-label">Description</label>
              <textarea name="description" id="edit_offer_desc" class="form-control" rows="3"></textarea>
            </div>
            <div class="col-12">
              <label class="form-label">Offer Type</label>
              <select name="offer_type" id="edit_offer_type" class="form-select">
                <?php foreach ($offerTypes as $val => $label): ?>
                <option value="<?= $val ?>"><?= $label ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Start Date</label>
              <input type="date" name="start_date" id="edit_offer_start" class="form-control">
            </div>
            <div class="col-md-6">
              <label class="form-label">End Date</label>
              <input type="date" name="end_date" id="edit_offer_end" class="form-control">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Save Changes</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openEditModal(o) {
  document.getElementById('edit_offer_id').value     = o.id;
  document.getElementById('edit_offer_title').value  = o.title || '';
  document.getElementById('edit_offer_desc').value   = o.description || '';
  document.getElementById('edit_offer_start').value  = o.start_date || '';
  document.getElementById('edit_offer_end').value    = o.end_date || '';
  const ts = document.getElementById('edit_offer_type');
  for (let op of ts.options) if (op.value === o.offer_type) { op.selected = true; break; }
  new bootstrap.Modal(document.getElementById('editOfferModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
