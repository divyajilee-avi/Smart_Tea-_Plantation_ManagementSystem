<?php
$pageTitle  = 'User Management';
$activePage = 'users';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Admin');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $name=trim($_POST['name']??''); $email=trim($_POST['email']??''); $nic=trim($_POST['nic']??'');
        $phone=trim($_POST['phone']??''); $role_id=(int)$_POST['role_id']; $pass=$_POST['password']??'';
        if ($name && $email && strlen($pass)>=8 && $role_id) {
            $exists = dbOne("SELECT id FROM users WHERE email=?",[$email]);
            if ($exists) { flash('danger','Email already exists.'); }
            else {
                $hash = password_hash($pass,PASSWORD_BCRYPT,['cost'=>10]);
                dbExec("INSERT INTO users (name,email,nic,phone,password,role_id,is_active,created_at) VALUES (?,?,?,?,?,?,1,NOW())",
                       [$name,$email,$nic?:null,$phone?:null,$hash,$role_id]);
                logAudit('CREATE','users',null,"Added user: $name ($email)");
                flash('success',"User \"$name\" created.");
            }
        } else { flash('danger','Fill all required fields (password min 8 chars).'); }
        header('Location: '.APP_URL.'/pages/users/index.php'); exit();
    }
    if ($action === 'toggle') {
        $id=(int)$_POST['id']; $active=(int)$_POST['active'];
        if ($id !== $currentUser['id']) {
            dbExec("UPDATE users SET is_active=? WHERE id=?",[$active,$id]);
            flash('success',$active?'User activated.':'User deactivated.');
        }
        header('Location: '.APP_URL.'/pages/users/index.php'); exit();
    }
    if ($action === 'edit') {
        $id=$_POST['id']; $name=trim($_POST['name']??''); $email=trim($_POST['email']??'');
        $role_id=(int)$_POST['role_id']; $pass=$_POST['password']??'';
        if ($id && $name && $email && $role_id) {
            if (strlen($pass)>=8) {
                $hash=password_hash($pass,PASSWORD_BCRYPT,['cost'=>10]);
                dbExec("UPDATE users SET name=?,email=?,role_id=?,password=?,updated_at=NOW() WHERE id=?",[$name,$email,$role_id,$hash,$id]);
            } else {
                dbExec("UPDATE users SET name=?,email=?,role_id=?,updated_at=NOW() WHERE id=?",[$name,$email,$role_id,$id]);
            }
            logAudit('UPDATE','users',$id,"Updated user: $name");
            flash('success','User updated.');
        }
        header('Location: '.APP_URL.'/pages/users/index.php'); exit();
    }
}

$users = dbAll("SELECT u.*, r.name AS role_name FROM users u LEFT JOIN roles r ON r.id=u.role_id ORDER BY r.id, u.name");
$roles = dbAll("SELECT id, name FROM roles ORDER BY id");
$roleColors = ['Admin'=>'danger','Owner'=>'primary','FactoryAdmin'=>'warning','AgriculturalOfficer'=>'success'];
$roleIcons  = ['Admin'=>'👑','Owner'=>'🏢','FactoryAdmin'=>'🏭','AgriculturalOfficer'=>'🌱'];

// Chart data
$roleBreakdown = dbAll("SELECT r.name, COUNT(*) AS cnt FROM users u LEFT JOIN roles r ON r.id=u.role_id GROUP BY r.id ORDER BY cnt DESC");
$recentJoined  = dbAll("SELECT DATE(created_at) AS d, COUNT(*) AS cnt FROM users WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY DATE(created_at) ORDER BY d");
$activeCount   = count(array_filter($users, fn($u) => $u['is_active']));
$inactiveCount = count($users) - $activeCount;
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-people-fill" style="color:#2563eb;"></i> User Management</h4>
    <p class="text-muted">Manage system users, roles and access</p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addUserModal">
    <i class="bi bi-person-plus"></i> Add User
  </button>
</div>

<?php showFlash(); ?>

<!-- KPI Row -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-blue p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-people-fill"></i></div>
        <div><div class="stat-value"><?= count($users) ?></div><div class="stat-label">Total Users</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-green p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-person-check-fill"></i></div>
        <div><div class="stat-value"><?= $activeCount ?></div><div class="stat-label">Active</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-orange p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-person-x-fill"></i></div>
        <div><div class="stat-value"><?= $inactiveCount ?></div><div class="stat-label">Inactive</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-purple p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-purple"><i class="bi bi-shield-fill"></i></div>
        <div><div class="stat-value"><?= count($roles) ?></div><div class="stat-label">Roles</div></div>
      </div>
    </div>
  </div>
</div>

<!-- Charts Row -->
<div class="row g-3 mb-4">
  <div class="col-lg-5">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-pie-chart-fill" style="color:#7c3aed;"></i> Users by Role</div>
      <div class="card-body d-flex align-items-center justify-content-center">
        <div style="max-width:260px;width:100%;"><canvas id="chartRoles" height="220"></canvas></div>
      </div>
    </div>
  </div>
  <div class="col-lg-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-graph-up" style="color:#2563eb;"></i> New Users — Last 30 Days</div>
      <div class="card-body">
        <div style="height:200px;"><canvas id="chartJoined"></canvas></div>
      </div>
    </div>
  </div>
</div>

<!-- Filter + Table -->
<div class="card">
  <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
    <span><i class="bi bi-table"></i> All Users</span>
    <input type="text" id="userSearch" class="form-control form-control-sm" style="max-width:240px;"
           placeholder="🔍 Search name, email, role…">
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0" id="usersTable">
      <thead class="table-light">
        <tr>
          <th>#</th>
          <th>User</th>
          <th>Email</th>
          <th>NIC</th>
          <th>Role</th>
          <th>Status</th>
          <th>Joined</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $i => $u):
          $rc = $roleColors[$u['role_name'] ?? ''] ?? 'secondary';
          $ri = $roleIcons[$u['role_name'] ?? ''] ?? '👤';
        ?>
        <tr>
          <td class="text-muted"><?= $i+1 ?></td>
          <td>
            <div class="d-flex align-items-center gap-2">
              <div class="avatar-sm" style="background:linear-gradient(135deg,#2d6a4f,#52b788);color:#fff;">
                <?= strtoupper(substr($u['name'],0,1)) ?>
              </div>
              <div>
                <div class="fw-semibold">
                  <?= htmlspecialchars($u['name']) ?>
                  <?= $u['id']==$currentUser['id'] ? ' <span class="badge bg-info text-dark" style="font-size:10px;">You</span>' : '' ?>
                </div>
                <div class="text-muted" style="font-size:11px;"><?= htmlspecialchars($u['phone'] ?? '') ?></div>
              </div>
            </div>
          </td>
          <td class="text-muted" style="font-size:12.5px;"><?= htmlspecialchars($u['email']) ?></td>
          <td style="font-size:12.5px;"><?= htmlspecialchars($u['nic'] ?? '—') ?></td>
          <td>
            <span class="badge bg-<?= $rc ?>">
              <?= $ri ?> <?= htmlspecialchars($u['role_name'] ?? '—') ?>
            </span>
          </td>
          <td>
            <span class="badge <?= $u['is_active'] ? 'bg-success' : 'bg-secondary' ?>">
              <?= $u['is_active'] ? '● Active' : '○ Inactive' ?>
            </span>
          </td>
          <td style="font-size:12px;" class="text-muted">
            <?= $u['created_at'] ? date('d M Y', strtotime($u['created_at'])) : '—' ?>
          </td>
          <td class="text-end">
            <div class="d-flex gap-1 justify-content-end">
              <button class="btn btn-xs btn-outline-primary" onclick='editUser(<?= json_encode($u) ?>)'>
                <i class="bi bi-pencil"></i>
              </button>
              <?php if ($u['id'] != $currentUser['id']): ?>
              <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="toggle">
                <input type="hidden" name="id" value="<?= $u['id'] ?>">
                <input type="hidden" name="active" value="<?= $u['is_active'] ? 0 : 1 ?>">
                <button class="btn btn-xs <?= $u['is_active'] ? 'btn-outline-warning' : 'btn-outline-success' ?>"
                        onclick="return confirm('<?= $u['is_active']?'Deactivate':'Activate' ?> this user?')">
                  <i class="bi <?= $u['is_active'] ? 'bi-person-x' : 'bi-person-check' ?>"></i>
                </button>
              </form>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Add Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header modal-green">
      <h6 class="modal-title"><i class="bi bi-person-plus"></i> Add New User</h6>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <form method="POST"><input type="hidden" name="action" value="add">
      <div class="modal-body"><div class="row g-3">
        <div class="col-12"><label class="form-label">Full Name *</label><input type="text" name="name" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Email *</label><input type="email" name="email" class="form-control" required></div>
        <div class="col-md-6"><label class="form-label">NIC</label><input type="text" name="nic" class="form-control" placeholder="XXXXXXXXXX"></div>
        <div class="col-md-6"><label class="form-label">Phone</label><input type="text" name="phone" class="form-control"></div>
        <div class="col-12"><label class="form-label">Password * (min 8 chars)</label><input type="password" name="password" class="form-control" minlength="8" required></div>
        <div class="col-12"><label class="form-label">Role *</label>
          <select name="role_id" class="form-select" required><option value="">— Select Role —</option>
            <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-success"><i class="bi bi-check"></i> Create User</button>
      </div>
    </form>
  </div></div>
</div>

<!-- Edit Modal -->
<div class="modal fade" id="editUserModal" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header" style="background:#fff3cd;">
      <h6 class="modal-title text-dark"><i class="bi bi-pencil-fill" style="color:#f57c00;"></i> Edit User</h6>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <form method="POST"><input type="hidden" name="action" value="edit"><input type="hidden" name="id" id="edit_id">
      <div class="modal-body"><div class="row g-3">
        <div class="col-12"><label class="form-label">Full Name *</label><input type="text" name="name" id="edit_name" class="form-control" required></div>
        <div class="col-12"><label class="form-label">Email *</label><input type="email" name="email" id="edit_email" class="form-control" required></div>
        <div class="col-12"><label class="form-label">New Password <small class="text-muted">(leave blank to keep)</small></label><input type="password" name="password" class="form-control" minlength="8"></div>
        <div class="col-12"><label class="form-label">Role *</label>
          <select name="role_id" id="edit_role_id" class="form-select">
            <?php foreach ($roles as $r): ?><option value="<?= $r['id'] ?>"><?= htmlspecialchars($r['name']) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div></div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" class="btn btn-warning"><i class="bi bi-check"></i> Save Changes</button>
      </div>
    </form>
  </div></div>
</div>

<script>
// Search
document.getElementById('userSearch').addEventListener('input', function () {
  const q = this.value.toLowerCase();
  document.querySelectorAll('#usersTable tbody tr').forEach(r => {
    r.style.display = r.textContent.toLowerCase().includes(q) ? '' : 'none';
  });
});

// Edit modal populate
function editUser(u) {
  document.getElementById('edit_id').value      = u.id;
  document.getElementById('edit_name').value    = u.name;
  document.getElementById('edit_email').value   = u.email;
  document.getElementById('edit_role_id').value = u.role_id;
  new bootstrap.Modal(document.getElementById('editUserModal')).show();
}

// Charts
document.addEventListener('DOMContentLoaded', () => {
  Chart.defaults.font.family = "'Segoe UI', system-ui, sans-serif";
  Chart.defaults.font.size   = 11;

  // Role donut
  new Chart(document.getElementById('chartRoles'), {
    type: 'doughnut',
    data: {
      labels: <?= json_encode(array_column($roleBreakdown,'name')) ?>,
      datasets: [{
        data: <?= json_encode(array_map('intval', array_column($roleBreakdown,'cnt'))) ?>,
        backgroundColor: ['#dc3545','#2563eb','#f59e0b','#22c55e','#7c3aed'],
        borderWidth: 3, borderColor: '#fff', hoverOffset: 6
      }]
    },
    options: {
      responsive: true, cutout: '62%',
      plugins: { legend: { position: 'bottom', labels: { padding: 10 } } }
    }
  });

  // Joined line chart
  const joinedDates  = <?= json_encode(array_column($recentJoined,'d')) ?>;
  const joinedCounts = <?= json_encode(array_map('intval', array_column($recentJoined,'cnt'))) ?>;
  const ctx = document.getElementById('chartJoined').getContext('2d');
  const grad = ctx.createLinearGradient(0,0,0,200);
  grad.addColorStop(0,'rgba(37,99,235,.4)');
  grad.addColorStop(1,'rgba(37,99,235,.02)');

  new Chart(ctx, {
    type: 'line',
    data: {
      labels: joinedDates,
      datasets: [{
        label: 'Users Joined',
        data: joinedCounts,
        fill: true,
        backgroundColor: grad,
        borderColor: '#2563eb',
        borderWidth: 2,
        tension: 0.4,
        pointRadius: 3,
        pointBackgroundColor: '#2563eb'
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend: { display: false } },
      scales: {
        x: { grid: { display: false }, ticks: { maxRotation: 0, maxTicksLimit: 8 } },
        y: { beginAtZero: true, grid: { color: '#f0f4f1' }, ticks: { stepSize: 1 } }
      }
    }
  });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
