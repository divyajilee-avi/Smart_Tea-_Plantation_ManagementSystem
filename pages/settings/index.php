<?php
$pageTitle  = 'Settings';
$activePage = 'settings';
require_once __DIR__ . '/../../includes/header.php';

$logs = hasRole('Admin') ? dbAll("SELECT al.*, u.name AS uname FROM audit_logs al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.created_at DESC LIMIT 100") : [];
$tables = ['users','tea_owners','plantations','factories','factory_owner','leaf_deliveries','monthly_bills','payments','notifications','audit_logs','disease_reports','owner_complaints','fertilizer_stock'];

// DB row counts
$dbStats = [];
foreach ($tables as $t) {
    try { $dbStats[$t] = (int)(dbOne("SELECT COUNT(*) c FROM $t")['c']??0); } catch(Exception $e){ $dbStats[$t]=0; }
}

// System health
$totalUsers    = $dbStats['users'] ?? 0;
$totalFactories= $dbStats['factories'] ?? 0;
$totalBills    = $dbStats['monthly_bills'] ?? 0;
$totalPayments = $dbStats['payments'] ?? 0;

$actionColors = ['LOGIN'=>['primary','bi-box-arrow-in-right'],'CREATE'=>['success','bi-plus-circle'],'UPDATE'=>['warning','bi-pencil'],'DELETE'=>['danger','bi-trash']];
?>

<div class="page-header">
  <h4><i class="bi bi-gear-fill" style="color:#6b7280;"></i> Settings & System</h4>
  <p class="text-muted">System information, database summary and audit trail</p>
</div>

<?php showFlash(); ?>

<div class="row g-3">

  <!-- Left Column: System Info + DB Summary -->
  <div class="col-lg-4">

    <!-- System Info Card -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-info-circle-fill" style="color:#2563eb;"></i> System Information</div>
      <div class="card-body p-0">
        <?php foreach ([
          ['Application', APP_SHORT],
          ['Full Name',   APP_NAME],
          ['Version',     APP_VERSION],
          ['Database',    DB_NAME],
          ['PHP Version', PHP_VERSION],
          ['Server Date', date('d M Y')],
          ['Server Time', date('H:i:s')],
          ['Timezone',    date_default_timezone_get()],
        ] as [$k,$v]): ?>
        <div class="d-flex px-3 py-2 border-bottom" style="font-size:13px;">
          <span class="text-muted" style="min-width:120px;"><?= $k ?></span>
          <span class="fw-semibold text-break"><?= htmlspecialchars($v) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if (hasRole('Admin')): ?>
    <!-- DB Summary -->
    <div class="card mb-3">
      <div class="card-header"><i class="bi bi-database-fill" style="color:#2563eb;"></i> Database Summary</div>
      <div class="card-body p-2">
        <?php foreach ($dbStats as $table => $count): ?>
        <div class="d-flex align-items-center justify-content-between px-1 py-1 rounded mb-1"
             style="font-size:12.5px;<?= $count>0?'background:#f8faf8;':'' ?>">
          <span class="text-muted"><i class="bi bi-table me-1" style="font-size:10px;"></i><?= $table ?></span>
          <span class="badge <?= $count>0?'bg-success bg-opacity-75':'bg-secondary bg-opacity-50' ?>"><?= number_format($count) ?></span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- DB Chart -->
    <div class="card">
      <div class="card-header"><i class="bi bi-bar-chart-fill" style="color:#2d6a4f;"></i> Key Table Sizes</div>
      <div class="card-body">
        <div style="height:180px;"><canvas id="chartDB"></canvas></div>
      </div>
    </div>
    <?php endif; ?>

  </div>

  <!-- Right Column: Audit Log -->
  <?php if (hasRole('Admin')): ?>
  <div class="col-lg-8">
    <div class="card" style="height:calc(100vh - 160px);display:flex;flex-direction:column;">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><i class="bi bi-shield-check" style="color:#2563eb;"></i> Audit Log</span>
        <span class="badge bg-secondary"><?= count($logs) ?> entries</span>
      </div>
      <div style="flex:1;overflow-y:auto;">
        <table class="table table-hover mb-0">
          <thead class="table-light" style="position:sticky;top:0;z-index:1;">
            <tr>
              <th>Time</th>
              <th>User</th>
              <th>Action</th>
              <th>Module</th>
              <th>Description</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($logs as $l):
              [$ac,$icon] = $actionColors[$l['action']] ?? ['secondary','bi-circle'];
            ?>
            <tr>
              <td style="font-size:11px;" class="text-muted white-space:nowrap;">
                <?= date('d M H:i',strtotime($l['created_at'])) ?>
              </td>
              <td style="font-size:12px;" class="fw-semibold"><?= htmlspecialchars($l['uname']??'—') ?></td>
              <td>
                <span class="badge bg-<?= $ac ?>">
                  <i class="bi <?= $icon ?> me-1"></i><?= $l['action'] ?>
                </span>
              </td>
              <td>
                <span class="badge bg-light text-dark border" style="font-size:10.5px;"><?= $l['module'] ?></span>
              </td>
              <td style="font-size:12px;"><?= htmlspecialchars(mb_substr($l['description']??'',0,80)) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($logs)): ?>
            <tr><td colspan="5" class="text-center text-muted py-5">No audit logs yet.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
  <?php endif; ?>

</div>

<?php if (hasRole('Admin')): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const keyTables = ['users','factories','leaf_deliveries','monthly_bills','payments','disease_reports','owner_complaints'];
  const keyLabels = ['Users','Factories','Deliveries','Bills','Payments','Disease','Complaints'];
  const keyData   = <?= json_encode(array_map(fn($t) => $dbStats[$t]??0, ['users','factories','leaf_deliveries','monthly_bills','payments','disease_reports','owner_complaints'])) ?>;
  const colors    = ['#2563eb','#2d6a4f','#52b788','#f59e0b','#06b6d4','#ef4444','#f97316'];

  new Chart(document.getElementById('chartDB'), {
    type: 'bar',
    data: {
      labels: keyLabels,
      datasets: [{ data: keyData, backgroundColor: colors, borderRadius: 5, borderSkipped: false }]
    },
    options: {
      responsive:true, maintainAspectRatio:false,
      plugins:{ legend:{display:false} },
      scales:{
        x:{grid:{display:false},ticks:{font:{size:10}}},
        y:{beginAtZero:true,grid:{color:'#f0f4f1'},ticks:{stepSize:1}}
      }
    }
  });
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
