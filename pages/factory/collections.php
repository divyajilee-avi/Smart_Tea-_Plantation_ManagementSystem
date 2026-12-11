<?php
$pageTitle  = 'Leaf Collections';
$activePage = 'collections';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger','No factory selected.'); header('Location: '.APP_URL.'/pages/dashboard/index.php'); exit(); }
$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $ownerId = (int)($_POST['owner_id'] ?? 0);
        $date    = $_POST['delivery_date'] ?? date('Y-m-d');
        $time    = $_POST['delivery_time'] ?? date('H:i');
        $gross   = (float)($_POST['gross_weight_kg'] ?? 0);
        $sack    = (float)($_POST['sack_weight_kg'] ?? 0);
        $other   = (float)($_POST['other_deductions'] ?? 0);
        $net     = max(0, $gross - $sack - $other);
        $vehicle = trim($_POST['vehicle_number'] ?? '');
        $notes   = trim($_POST['notes'] ?? '');
        if (!$ownerId || $gross <= 0) { flash('danger','Owner and gross weight are required.'); }
        else {
            try {
                $newId = dbExec(
                    "INSERT INTO leaf_deliveries (factory_id,owner_id,delivery_date,delivery_time,gross_weight_kg,sack_weight_kg,other_deductions,net_weight_kg,vehicle_number,notes,recorded_by,created_at)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,NOW())",
                    [$factId,$ownerId,$date,$time,$gross,$sack,$other,$net,$vehicle,$notes,$currentUser['id']]
                );
                logAudit('CREATE','leaf_deliveries',$newId,"Recorded delivery: owner $ownerId, net {$net}kg on $date");
                flash('success',"Delivery recorded. Net: ".number_format($net,2)." kg");
            } catch (Exception $e) { flash('danger','Error: '.$e->getMessage()); }
        }
        header('Location: '.APP_URL.'/pages/factory/collections.php?factory_id='.$factId); exit();
    }
    if ($action === 'verify') {
        $delId = (int)($_POST['delivery_id'] ?? 0);
        dbExec("UPDATE leaf_deliveries SET is_verified=1, verified_by=? WHERE id=? AND factory_id=?",
               [$currentUser['id'],$delId,$factId]);
        logAudit('UPDATE','leaf_deliveries',$delId,"Verified delivery #$delId");
        flash('success','Delivery verified.');
        header('Location: '.APP_URL.'/pages/factory/collections.php?factory_id='.$factId); exit();
    }
}

$dateFrom = $_GET['date_from'] ?? date('Y-m-01');
$dateTo   = $_GET['date_to']   ?? date('Y-m-d');
$ownerId  = (int)($_GET['owner_id'] ?? 0);

// Stats
$todayNet    = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) t FROM leaf_deliveries WHERE factory_id=? AND delivery_date=CURDATE()",[$factId])['t']??0);
$todayCount  = (int)(dbOne("SELECT COUNT(*) c FROM leaf_deliveries WHERE factory_id=? AND delivery_date=CURDATE()",[$factId])['c']??0);
$monthNet    = (float)(dbOne("SELECT COALESCE(SUM(net_weight_kg),0) t FROM leaf_deliveries WHERE factory_id=? AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())",[$factId])['t']??0);
$monthCount  = (int)(dbOne("SELECT COUNT(*) c FROM leaf_deliveries WHERE factory_id=? AND MONTH(delivery_date)=MONTH(NOW()) AND YEAR(delivery_date)=YEAR(NOW())",[$factId])['c']??0);
$unverified  = (int)(dbOne("SELECT COUNT(*) c FROM leaf_deliveries WHERE factory_id=? AND is_verified=0",[$factId])['c']??0);

// Chart: daily kg last 14 days
$dailyData = dbAll("SELECT delivery_date, COALESCE(SUM(net_weight_kg),0) AS kg FROM leaf_deliveries WHERE factory_id=? AND delivery_date >= DATE_SUB(CURDATE(),INTERVAL 13 DAY) GROUP BY delivery_date ORDER BY delivery_date", [$factId]);
$allDays = []; $allKg = [];
for ($i=13;$i>=0;$i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $found = array_filter($dailyData, fn($r) => $r['delivery_date']==$d);
    $allDays[] = date('d M', strtotime($d));
    $allKg[]   = $found ? (float)array_values($found)[0]['kg'] : 0;
}

// Chart: top owners this month
$topOwners = dbAll("SELECT u.name, SUM(ld.net_weight_kg) AS kg FROM leaf_deliveries ld JOIN tea_owners own ON own.id=ld.owner_id JOIN users u ON u.id=own.user_id WHERE ld.factory_id=? AND MONTH(ld.delivery_date)=MONTH(NOW()) AND YEAR(ld.delivery_date)=YEAR(NOW()) GROUP BY own.id ORDER BY kg DESC LIMIT 6", [$factId]);

// Deliveries
$params = [$factId,$dateFrom,$dateTo];
$ownerFilter = '';
if ($ownerId) { $ownerFilter = ' AND ld.owner_id=?'; $params[] = $ownerId; }
$deliveries = dbAll(
    "SELECT ld.*, u.name AS owner_name, fo.owner_ref_number
     FROM leaf_deliveries ld
     JOIN tea_owners own ON own.id=ld.owner_id
     JOIN users u ON u.id=own.user_id
     LEFT JOIN factory_owner fo ON fo.factory_id=ld.factory_id AND fo.owner_id=ld.owner_id
     WHERE ld.factory_id=? AND ld.delivery_date BETWEEN ? AND ? $ownerFilter
     ORDER BY ld.delivery_date DESC, ld.id DESC",
    $params
);

$ownersList = dbAll("SELECT fo.owner_id, u.name, fo.owner_ref_number FROM factory_owner fo JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name", [$factId]);
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-basket-fill" style="color:#2d6a4f;"></i> Leaf Collections</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name']??'') ?></span>
      Record and manage green leaf deliveries
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addDeliveryModal">
    <i class="bi bi-plus-lg"></i> Record Delivery
  </button>
</div>

<?php showFlash(); ?>

<!-- KPIs -->
<div class="row g-3 mb-4">
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-green p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-basket-fill"></i></div>
        <div><div class="stat-value"><?= number_format($todayNet,1) ?></div><div class="stat-label">kg Today</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-blue p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-truck"></i></div>
        <div><div class="stat-value"><?= $todayCount ?></div><div class="stat-label">Deliveries Today</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-teal p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-teal"><i class="bi bi-graph-up"></i></div>
        <div><div class="stat-value"><?= number_format($monthNet,0) ?></div><div class="stat-label">kg This Month</div></div>
      </div>
    </div>
  </div>
  <div class="col-6 col-lg-3">
    <div class="card stat-card sc-<?= $unverified>0?'orange':'green' ?> p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-<?= $unverified>0?'orange':'green' ?>"><i class="bi bi-clock-history"></i></div>
        <div><div class="stat-value"><?= $unverified ?></div><div class="stat-label">Unverified</div></div>
      </div>
    </div>
  </div>
</div>

<!-- Charts -->
<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-bar-chart-fill" style="color:#2d6a4f;"></i> Daily Collection — Last 14 Days</div>
      <div class="card-body"><div style="height:220px;"><canvas id="chartDaily"></canvas></div></div>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-trophy-fill" style="color:#f59e0b;"></i> Top Owners — <?= date('M Y') ?></div>
      <div class="card-body">
        <?php if (empty($topOwners)): ?>
        <div class="text-muted text-center py-3" style="font-size:13px;">No data yet.</div>
        <?php else:
          $maxKg = max(array_column($topOwners,'kg')) ?: 1;
          foreach ($topOwners as $idx => $ow):
            $pct = round($ow['kg']/$maxKg*100);
        ?>
        <div class="mb-2">
          <div class="d-flex justify-content-between" style="font-size:12px;font-weight:600;">
            <span><?= $idx+1 ?>. <?= htmlspecialchars(mb_substr($ow['name'],0,18)) ?></span>
            <span style="color:#2d6a4f;"><?= number_format($ow['kg'],1) ?> kg</span>
          </div>
          <div style="background:#e9f5ee;border-radius:20px;height:7px;overflow:hidden;margin-top:2px;">
            <div style="width:<?= $pct ?>%;background:linear-gradient(90deg,#2d6a4f,#52b788);height:7px;border-radius:20px;"></div>
          </div>
        </div>
        <?php endforeach; endif; ?>
      </div>
    </div>
  </div>
</div>

<!-- Filter Bar -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-end">
      <input type="hidden" name="factory_id" value="<?= $factId ?>">
      <div>
        <label class="form-label small mb-1">From</label>
        <input type="date" name="date_from" class="form-control form-control-sm" value="<?= htmlspecialchars($dateFrom) ?>">
      </div>
      <div>
        <label class="form-label small mb-1">To</label>
        <input type="date" name="date_to" class="form-control form-control-sm" value="<?= htmlspecialchars($dateTo) ?>">
      </div>
      <div>
        <label class="form-label small mb-1">Owner</label>
        <select name="owner_id" class="form-select form-select-sm" style="min-width:160px;">
          <option value="">All Owners</option>
          <?php foreach ($ownersList as $ow): ?>
          <option value="<?= $ow['owner_id'] ?>" <?= $ownerId==$ow['owner_id']?'selected':'' ?>>
            <?= htmlspecialchars($ow['name']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="d-flex gap-1">
        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-funnel"></i> Filter</button>
        <a href="?factory_id=<?= $factId ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Table -->
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-table"></i> Deliveries
      <span class="text-muted fw-normal ms-1" style="font-size:12px;">
        <?= date('d M',strtotime($dateFrom)) ?> – <?= date('d M Y',strtotime($dateTo)) ?>
      </span>
    </span>
    <span class="badge bg-success"><?= count($deliveries) ?> records</span>
  </div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>Date</th><th>Time</th><th>Owner (Ref)</th>
          <th class="text-end">Gross (kg)</th><th class="text-end">Sack (kg)</th>
          <th class="text-end">Other (kg)</th><th class="text-end">Net (kg)</th>
          <th>Vehicle</th><th>Status</th><th class="text-end">Action</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($deliveries)): ?>
        <tr><td colspan="10" class="text-center text-muted py-4">No deliveries found for the selected period.</td></tr>
        <?php endif; ?>
        <?php foreach ($deliveries as $d): ?>
        <tr>
          <td><?= date('d M Y',strtotime($d['delivery_date'])) ?></td>
          <td class="text-muted"><?= substr($d['delivery_time']??'',0,5) ?></td>
          <td>
            <div class="fw-semibold"><?= htmlspecialchars($d['owner_name']) ?></div>
            <small class="text-muted"><?= htmlspecialchars($d['owner_ref_number']??'—') ?></small>
          </td>
          <td class="text-end"><?= number_format($d['gross_weight_kg'],2) ?></td>
          <td class="text-end text-danger">-<?= number_format($d['sack_weight_kg'],2) ?></td>
          <td class="text-end text-danger">-<?= number_format($d['other_deductions'],2) ?></td>
          <td class="text-end fw-bold" style="color:#1b4332;"><?= number_format($d['net_weight_kg'],2) ?></td>
          <td class="text-muted" style="font-size:12px;"><?= htmlspecialchars($d['vehicle_number']??'—') ?></td>
          <td>
            <?php if ($d['is_verified']): ?>
            <span class="badge bg-success"><i class="bi bi-check me-1"></i>Verified</span>
            <?php else: ?>
            <span class="badge bg-warning text-dark">Pending</span>
            <?php endif; ?>
          </td>
          <td class="text-end">
            <?php if (!$d['is_verified']): ?>
            <form method="POST" class="d-inline">
              <input type="hidden" name="action" value="verify">
              <input type="hidden" name="delivery_id" value="<?= $d['id'] ?>">
              <button type="submit" class="btn btn-xs btn-outline-success"
                      onclick="return confirm('Verify this delivery?')">
                <i class="bi bi-check2-circle"></i> Verify
              </button>
            </form>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
      <?php if (!empty($deliveries)):
        $sumGross=array_sum(array_column($deliveries,'gross_weight_kg'));
        $sumSack=array_sum(array_column($deliveries,'sack_weight_kg'));
        $sumOther=array_sum(array_column($deliveries,'other_deductions'));
        $sumNet=array_sum(array_column($deliveries,'net_weight_kg'));
      ?>
      <tfoot class="table-light fw-bold">
        <tr>
          <td colspan="3">Total (<?= count($deliveries) ?> deliveries)</td>
          <td class="text-end"><?= number_format($sumGross,2) ?></td>
          <td class="text-end text-danger">-<?= number_format($sumSack,2) ?></td>
          <td class="text-end text-danger">-<?= number_format($sumOther,2) ?></td>
          <td class="text-end" style="color:#1b4332;"><?= number_format($sumNet,2) ?></td>
          <td colspan="3"></td>
        </tr>
      </tfoot>
      <?php endif; ?>
    </table>
  </div>
</div>

<!-- Record Delivery Modal -->
<div class="modal fade" id="addDeliveryModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="modal-content">
        <div class="modal-header modal-green">
          <h5 class="modal-title"><i class="bi bi-basket-fill"></i> Record Leaf Delivery</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label">Owner *</label>
              <select name="owner_id" class="form-select" required>
                <option value="">— Select Owner —</option>
                <?php foreach ($ownersList as $ow): ?>
                <option value="<?= $ow['owner_id'] ?>"><?= htmlspecialchars($ow['name']) ?> (<?= htmlspecialchars($ow['owner_ref_number']??'') ?>)</option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Date *</label>
              <input type="date" name="delivery_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Time</label>
              <input type="time" name="delivery_time" class="form-control" value="<?= date('H:i') ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Gross Weight (kg) *</label>
              <input type="number" name="gross_weight_kg" id="grossWt" class="form-control" min="0" step="0.01" required placeholder="0.00" oninput="calcNet()">
            </div>
            <div class="col-md-4">
              <label class="form-label">Sack Weight (kg)</label>
              <input type="number" name="sack_weight_kg" id="sackWt" class="form-control" min="0" step="0.01" value="0" oninput="calcNet()">
            </div>
            <div class="col-md-4">
              <label class="form-label">Other Deductions (kg)</label>
              <input type="number" name="other_deductions" id="otherDed" class="form-control" min="0" step="0.01" value="0" oninput="calcNet()">
            </div>
            <div class="col-12">
              <div class="p-3 rounded text-center" style="background:#d8f3dc;border:2px dashed #2d6a4f;">
                <div class="text-muted small mb-1">Net Weight = Gross − Sack − Other</div>
                <div class="display-6 fw-bold" id="netDisplay" style="color:#1b4332;">0.00 kg</div>
              </div>
            </div>
            <div class="col-md-6">
              <label class="form-label">Vehicle Number</label>
              <input type="text" name="vehicle_number" class="form-control" placeholder="e.g. WP ABC-1234">
            </div>
            <div class="col-md-6">
              <label class="form-label">Notes</label>
              <input type="text" name="notes" class="form-control" placeholder="Optional notes">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check"></i> Record Delivery</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function calcNet() {
  const g = parseFloat(document.getElementById('grossWt').value)||0;
  const s = parseFloat(document.getElementById('sackWt').value)||0;
  const o = parseFloat(document.getElementById('otherDed').value)||0;
  const n = Math.max(0,g-s-o);
  const el = document.getElementById('netDisplay');
  el.textContent = n.toFixed(2)+' kg';
  el.style.color = n>0?'#1b4332':'#dc3545';
}

document.addEventListener('DOMContentLoaded',()=>{
  Chart.defaults.font.family="'Segoe UI',system-ui,sans-serif";
  Chart.defaults.font.size=11;

  const ctx = document.getElementById('chartDaily').getContext('2d');
  const grad = ctx.createLinearGradient(0,0,0,220);
  grad.addColorStop(0,'rgba(45,106,79,.8)');
  grad.addColorStop(1,'rgba(45,106,79,.1)');

  new Chart(ctx, {
    type: 'bar',
    data: {
      labels: <?= json_encode($allDays) ?>,
      datasets: [{
        label: 'Net kg',
        data: <?= json_encode($allKg) ?>,
        backgroundColor: grad,
        borderColor: '#2d6a4f',
        borderWidth: 1.5,
        borderRadius: 5,
        borderSkipped: false
      }]
    },
    options: {
      responsive: true, maintainAspectRatio: false,
      plugins: { legend:{display:false}, tooltip:{ callbacks:{ label: c=>' '+c.parsed.y.toFixed(2)+' kg' }} },
      scales: {
        x: { grid:{display:false}, ticks:{maxRotation:45,font:{size:10}} },
        y: { beginAtZero:true, grid:{color:'#f0f4f1'}, ticks:{ callback: v=>v>=1000?(v/1000).toFixed(1)+'k':v } }
      }
    }
  });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
