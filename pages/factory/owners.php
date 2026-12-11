<?php
$pageTitle  = 'Registered Owners';
$activePage = 'factory_owners';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) {
    flash('danger', 'No factory selected.');
    header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit();
}
$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ══════════════════════════════════════════════════════════
//  POST HANDLERS
// ══════════════════════════════════════════════════════════
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Register Brand New Owner ──────────────────────────
    if ($action === 'register_new') {
        $uname  = trim($_POST['name']     ?? '');
        $uemail = trim($_POST['email']    ?? '');
        $uphone = trim($_POST['phone']    ?? '');
        $nic    = trim($_POST['nic']      ?? '');
        $addr   = trim($_POST['address']  ?? '');
        $pass   = $_POST['password']       ?? '';

        // Validation
        $errors = [];
        if (!$uname)         $errors[] = 'Full name is required.';
        if (!$uemail)        $errors[] = 'Email is required.';
        if (!$nic)           $errors[] = 'NIC is required.';
        if (strlen($pass) < 6) $errors[] = 'Password must be at least 6 characters.';

        if ($errors) {
            flash('danger', implode('<br>', $errors));
        } else {
            try {
                // Check email duplicate
                $emailExists = dbOne("SELECT id FROM users WHERE email=?", [$uemail]);
                if ($emailExists) {
                    flash('danger', "Email \"$uemail\" is already registered in the system.");
                }
                // Check NIC duplicate
                elseif (dbOne("SELECT id FROM tea_owners WHERE nic=?", [$nic])) {
                    flash('danger', "NIC \"$nic\" is already registered. Use \"Connect Existing\" tab.");
                }
                else {
                    // 1. Get Owner role_id
                    $ownerRole = dbOne("SELECT id FROM roles WHERE name='Owner' LIMIT 1");
                    if (!$ownerRole) {
                        // Try alternate name
                        $ownerRole = dbOne("SELECT id FROM roles WHERE name LIKE '%wner%' LIMIT 1");
                    }
                    if (!$ownerRole) throw new Exception("Owner role not found in roles table.");

                    $roleId = $ownerRole['id'];

                    // 2. Create user account
                    $hash   = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 10]);
                    $userId = dbExec(
                        "INSERT INTO users (name, email, phone, password, role_id, is_active, created_at)
                         VALUES (?, ?, ?, ?, ?, 1, NOW())",
                        [$uname, $uemail, $uphone ?: null, $hash, $roleId]
                    );

                    if (!$userId) throw new Exception("Failed to create user account.");

                    // 3. Generate owner number
                    $ownerCount = (int)(dbOne("SELECT COUNT(*) AS c FROM tea_owners")['c'] ?? 0);
                    $ownerNum   = 'OWN-' . str_pad($ownerCount + 1, 4, '0', STR_PAD_LEFT);

                    // 4. Create tea_owner profile
                    $ownerId = dbExec(
                        "INSERT INTO tea_owners (user_id, nic, owner_number, address, created_at)
                         VALUES (?, ?, ?, ?, NOW())",
                        [$userId, $nic, $ownerNum, $addr ?: null]
                    );

                    if (!$ownerId) throw new Exception("Failed to create tea owner profile.");

                    // 5. Link to this factory
                    $foCount = (int)(dbOne("SELECT COUNT(*) AS c FROM factory_owner WHERE factory_id=?", [$factId])['c'] ?? 0);
                    $refNum  = ($factory['factory_code'] ?? 'FAC') . '-' . str_pad($foCount + 1, 4, '0', STR_PAD_LEFT);

                    dbExec(
                        "INSERT INTO factory_owner (factory_id, owner_id, owner_ref_number, registered_date, status, connected_by)
                         VALUES (?, ?, ?, CURDATE(), 'active', ?)",
                        [$factId, $ownerId, $refNum, $currentUser['id']]
                    );

                    logAudit('CREATE', 'tea_owners', $ownerId,
                        "New owner registered: $uname (NIC: $nic) linked to factory $factId as $refNum");

                    flash('success',
                        "✅ Owner <strong>$uname</strong> registered successfully!<br>" .
                        "Owner No: <strong>$ownerNum</strong> | Factory Ref: <strong>$refNum</strong><br>" .
                        "Login Email: <strong>$uemail</strong>"
                    );
                }
            } catch (Exception $e) {
                flash('danger', 'Registration failed: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/owners.php?factory_id=' . $factId);
        exit();
    }

    // ── Connect Existing Owner ────────────────────────────
    if ($action === 'connect_existing') {
        $nic = trim($_POST['existing_nic'] ?? '');
        if (!$nic) {
            flash('danger', 'Please enter the NIC number.');
        } else {
            try {
                $owner = dbOne(
                    "SELECT to2.*, u.name, u.email
                     FROM tea_owners to2
                     JOIN users u ON u.id = to2.user_id
                     WHERE to2.nic = ?",
                    [$nic]
                );

                if (!$owner) {
                    flash('danger', "No owner found with NIC \"$nic\". Please register as a new owner.");
                } else {
                    $already = dbOne(
                        "SELECT id FROM factory_owner WHERE factory_id=? AND owner_id=?",
                        [$factId, $owner['id']]
                    );
                    if ($already) {
                        flash('warning', "Owner <strong>{$owner['name']}</strong> is already connected to this factory.");
                    } else {
                        $foCount = (int)(dbOne("SELECT COUNT(*) AS c FROM factory_owner WHERE factory_id=?", [$factId])['c'] ?? 0);
                        $refNum  = ($factory['factory_code'] ?? 'FAC') . '-' . str_pad($foCount + 1, 4, '0', STR_PAD_LEFT);

                        dbExec(
                            "INSERT INTO factory_owner (factory_id, owner_id, owner_ref_number, registered_date, status, connected_by)
                             VALUES (?, ?, ?, CURDATE(), 'active', ?)",
                            [$factId, $owner['id'], $refNum, $currentUser['id']]
                        );

                        logAudit('CREATE', 'factory_owner', $owner['id'],
                            "Existing owner {$owner['name']} (NIC: $nic) connected to factory $factId as $refNum");

                        flash('success',
                            "✅ Owner <strong>{$owner['name']}</strong> connected!<br>" .
                            "Factory Ref: <strong>$refNum</strong>"
                        );
                    }
                }
            } catch (Exception $e) {
                flash('danger', 'Connection failed: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/owners.php?factory_id=' . $factId);
        exit();
    }

    // ── Toggle Owner Status ───────────────────────────────
    if ($action === 'toggle_status') {
        $foId  = (int)($_POST['fo_id']     ?? 0);
        $newSt = $_POST['new_status']       ?? 'inactive';
        dbExec("UPDATE factory_owner SET status=? WHERE id=? AND factory_id=?", [$newSt, $foId, $factId]);
        logAudit('UPDATE', 'factory_owner', $foId, "Owner link status → $newSt (factory $factId)");
        flash('success', 'Owner status updated.');
        header('Location: ' . APP_URL . '/pages/factory/owners.php?factory_id=' . $factId);
        exit();
    }
}

// ══════════════════════════════════════════════════════════
//  FETCH DATA
// ══════════════════════════════════════════════════════════
$owners = dbAll(
    "SELECT fo.id AS fo_id, fo.owner_id, fo.owner_ref_number, fo.registered_date,
            fo.status AS link_status,
            u.name, u.email, u.phone,
            to2.nic, to2.owner_number
     FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id = fo.owner_id
     JOIN users u ON u.id = to2.user_id
     WHERE fo.factory_id = ?
     ORDER BY u.name",
    [$factId]
);

$totalOwners    = count($owners);
$activeOwners   = count(array_filter($owners, fn($o) => $o['link_status'] === 'active'));
$inactiveOwners = $totalOwners - $activeOwners;

// This month kg per owner
$monthKgRows = dbAll(
    "SELECT owner_id, COALESCE(SUM(net_weight_kg),0) AS net_kg
     FROM leaf_deliveries
     WHERE factory_id=? AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())
     GROUP BY owner_id",
    [$factId]
);
$monthKgMap = array_column($monthKgRows, 'net_kg', 'owner_id');
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-people-fill text-success me-2"></i>Registered Owners</h4>
    <p class="text-muted mb-0">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage tea land owners linked to this factory.
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#registerOwnerModal">
    <i class="bi bi-person-plus me-1"></i>Register / Connect Owner
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <div class="col-4">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-people-fill"></i></div>
        <div>
          <div class="stat-value text-green-dark"><?= $totalOwners ?></div>
          <div class="stat-label">Total Owners</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-4">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-check-circle-fill"></i></div>
        <div>
          <div class="stat-value text-primary"><?= $activeOwners ?></div>
          <div class="stat-label">Active</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-4">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-pause-circle-fill"></i></div>
        <div>
          <div class="stat-value text-warning"><?= $inactiveOwners ?></div>
          <div class="stat-label">Inactive</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Owners Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table me-2"></i>Owner List</span>
    <input type="search" id="ownerSearch" class="form-control form-control-sm"
           style="max-width:220px;" placeholder="🔍 Search name, NIC…">
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0 align-middle" id="ownerTable">
      <thead class="table-light">
        <tr>
          <th>Ref No</th>
          <th>Name</th>
          <th>NIC</th>
          <th>Phone / Email</th>
          <th>Registered</th>
          <th>Status</th>
          <th class="text-end">Month (kg)</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($owners)): ?>
        <tr>
          <td colspan="8" class="text-center text-muted py-5">
            <i class="bi bi-people fs-2 d-block mb-2 opacity-25"></i>
            No owners registered yet.<br>
            <small>Click <strong>Register / Connect Owner</strong> to add one.</small>
          </td>
        </tr>
        <?php endif; ?>

        <?php foreach ($owners as $o):
          $monthKg = (float)($monthKgMap[$o['owner_id']] ?? 0);
          $lsc = ['active'=>'success','inactive'=>'secondary','suspended'=>'danger'];
        ?>
        <tr>
          <td>
            <span class="badge bg-dark bg-opacity-25 text-dark fw-normal">
              <?= htmlspecialchars($o['owner_ref_number'] ?? '—') ?>
            </span>
          </td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars($o['name']) ?></div>
            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($o['owner_number'] ?? '') ?></div>
          </td>
          <td class="text-muted small"><?= htmlspecialchars($o['nic'] ?? '—') ?></td>
          <td>
            <div class="small"><?= htmlspecialchars($o['phone'] ?? '—') ?></div>
            <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($o['email'] ?? '') ?></div>
          </td>
          <td class="small text-muted">
            <?= $o['registered_date'] ? date('d M Y', strtotime($o['registered_date'])) : '—' ?>
          </td>
          <td>
            <span class="badge bg-<?= $lsc[$o['link_status']] ?? 'secondary' ?>">
              <?= ucfirst($o['link_status']) ?>
            </span>
          </td>
          <td class="text-end fw-semibold <?= $monthKg > 0 ? 'text-success' : 'text-muted' ?>">
            <?= number_format($monthKg, 1) ?> kg
          </td>
          <td class="text-end">
            <div class="d-flex gap-1 justify-content-end">
              <a href="<?= APP_URL ?>/pages/factory/collections.php?factory_id=<?= $factId ?>&owner_id=<?= $o['owner_id'] ?>"
                 class="btn btn-xs btn-outline-success" title="Deliveries">
                <i class="bi bi-basket"></i>
              </a>
              <form method="POST" class="d-inline">
                <input type="hidden" name="action"     value="toggle_status">
                <input type="hidden" name="fo_id"      value="<?= $o['fo_id'] ?>">
                <?php if ($o['link_status'] === 'active'): ?>
                <input type="hidden" name="new_status" value="inactive">
                <button class="btn btn-xs btn-outline-warning"
                        onclick="return confirm('Deactivate <?= htmlspecialchars(addslashes($o['name'])) ?>?')"
                        title="Deactivate">
                  <i class="bi bi-pause"></i>
                </button>
                <?php else: ?>
                <input type="hidden" name="new_status" value="active">
                <button class="btn btn-xs btn-outline-primary"
                        onclick="return confirm('Reactivate <?= htmlspecialchars(addslashes($o['name'])) ?>?')"
                        title="Reactivate">
                  <i class="bi bi-play"></i>
                </button>
                <?php endif; ?>
              </form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ══════════════════════════════════════
     REGISTER OWNER MODAL
══════════════════════════════════════ -->
<div class="modal fade" id="registerOwnerModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header" style="background:linear-gradient(135deg,#0f2419,#2d6a4f);color:#fff;">
        <h5 class="modal-title">
          <i class="bi bi-person-plus me-2"></i>Register / Connect Owner
        </h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">

        <!-- Tabs -->
        <ul class="nav nav-tabs mb-4">
          <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabNew" type="button">
              <i class="bi bi-person-plus me-1"></i>Register New Owner
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabExisting" type="button">
              <i class="bi bi-link-45deg me-1"></i>Connect Existing Owner
            </button>
          </li>
        </ul>

        <div class="tab-content">

          <!-- ── New Owner Tab ── -->
          <div class="tab-pane fade show active" id="tabNew">
            <form method="POST">
              <input type="hidden" name="action" value="register_new">
              <div class="row g-3">
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Full Name <span class="text-danger">*</span></label>
                  <input type="text" name="name" class="form-control" required
                         placeholder="e.g. Kamal Perera">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">NIC Number <span class="text-danger">*</span></label>
                  <input type="text" name="nic" class="form-control" required
                         placeholder="e.g. 199012345678 or 901234567V">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Email Address <span class="text-danger">*</span></label>
                  <input type="email" name="email" class="form-control" required
                         placeholder="owner@email.com">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Phone Number</label>
                  <input type="text" name="phone" class="form-control"
                         placeholder="07X-XXXXXXX">
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                  <div class="input-group">
                    <input type="password" name="password" id="regPwField" class="form-control"
                           required minlength="6" placeholder="Min 6 characters">
                    <button type="button" class="btn btn-outline-secondary"
                            onclick="toggleRegPw()">
                      <i class="bi bi-eye" id="regPwEye"></i>
                    </button>
                  </div>
                </div>
                <div class="col-md-6">
                  <label class="form-label fw-semibold">Address</label>
                  <input type="text" name="address" class="form-control"
                         placeholder="Owner's address">
                </div>

                <!-- Factory Ref Preview -->
                <div class="col-12">
                  <div class="alert alert-success py-2 mb-0 d-flex align-items-center gap-2">
                    <i class="bi bi-info-circle-fill"></i>
                    <span class="small">
                      This owner will be linked to <strong><?= htmlspecialchars($factory['name'] ?? '') ?></strong>
                      with factory ref
                      <strong><?= ($factory['factory_code'] ?? 'FAC') . '-' . str_pad($totalOwners + 1, 4, '0', STR_PAD_LEFT) ?></strong>
                    </span>
                  </div>
                </div>
              </div>
              <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success px-4">
                  <i class="bi bi-person-plus me-1"></i>Register Owner
                </button>
              </div>
            </form>
          </div>

          <!-- ── Connect Existing Tab ── -->
          <div class="tab-pane fade" id="tabExisting">
            <form method="POST">
              <input type="hidden" name="action" value="connect_existing">
              <div class="mb-4">
                <label class="form-label fw-semibold">Owner NIC Number <span class="text-danger">*</span></label>
                <input type="text" name="existing_nic" class="form-control form-control-lg"
                       required placeholder="Enter NIC of existing owner">
                <div class="form-text">
                  <i class="bi bi-info-circle me-1"></i>
                  Enter the NIC of a tea owner already registered in the system to connect them to this factory.
                </div>
              </div>
              <div class="alert alert-info py-2 d-flex align-items-center gap-2">
                <i class="bi bi-lightbulb-fill"></i>
                <span class="small">
                  An owner can supply to <strong>multiple factories</strong> using one account.
                  This creates a new factory link without creating a duplicate account.
                </span>
              </div>
              <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary px-4">
                  <i class="bi bi-link-45deg me-1"></i>Connect Owner
                </button>
              </div>
            </form>
          </div>

        </div><!-- end tab-content -->
      </div><!-- end modal-body -->
    </div>
  </div>
</div>

<style>.btn-xs { padding:3px 8px; font-size:12px; }</style>

<script>
// Search
document.getElementById('ownerSearch').addEventListener('input', function() {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#ownerTable tbody tr').forEach(r => {
    r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
});

// Password toggle
function toggleRegPw() {
  const f = document.getElementById('regPwField');
  const e = document.getElementById('regPwEye');
  f.type = f.type === 'password' ? 'text' : 'password';
  e.className = f.type === 'password' ? 'bi bi-eye' : 'bi bi-eye-slash';
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
