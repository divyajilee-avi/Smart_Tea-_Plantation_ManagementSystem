<?php
$pageTitle  = 'Notifications';
$activePage = 'notifications';
require_once __DIR__ . '/../../includes/header.php';

$userId = $currentUser['id'];

if (isset($_GET['mark_all'])) {
    dbExec("UPDATE notifications SET is_read=1, read_at=NOW() WHERE user_id=?",[$userId]);
    flash('success','All notifications marked as read.');
    header('Location: '.APP_URL.'/pages/notifications/index.php'); exit();
}
if (isset($_GET['read'])) {
    dbExec("UPDATE notifications SET is_read=1, read_at=NOW() WHERE id=? AND user_id=?",[(int)$_GET['read'],$userId]);
}
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='delete') {
    dbExec("DELETE FROM notifications WHERE id=? AND user_id=?",[(int)$_POST['id'],$userId]);
    flash('success','Notification deleted.');
    header('Location: '.APP_URL.'/pages/notifications/index.php'); exit();
}

$filter = $_GET['type'] ?? 'all';
$sql    = "SELECT * FROM notifications WHERE user_id=?";
$params = [$userId];
if ($filter !== 'all') { $sql .= " AND type=?"; $params[] = $filter; }
$sql .= " ORDER BY created_at DESC LIMIT 80";

$notifications = dbAll($sql, $params);
$unread        = (int)(dbOne("SELECT COUNT(*) c FROM notifications WHERE user_id=? AND is_read=0",[$userId])['c']??0);
$totalCount    = (int)(dbOne("SELECT COUNT(*) c FROM notifications WHERE user_id=?",[$userId])['c']??0);

// Count per type
$typeCounts = dbAll("SELECT type, COUNT(*) cnt FROM notifications WHERE user_id=? GROUP BY type",[$userId]);
$typeCountMap = array_column($typeCounts,'cnt','type');

$typeInfo = [
    'payment'    => ['icon'=>'bi-cash-coin',         'color'=>'success', 'label'=>'Payment',    'bg'=>'#d8f3dc','fg'=>'#2d6a4f'],
    'disease'    => ['icon'=>'bi-bug-fill',           'color'=>'danger',  'label'=>'Disease',    'bg'=>'#fdecea','fg'=>'#dc3545'],
    'fertilizer' => ['icon'=>'bi-bag-fill',           'color'=>'warning', 'label'=>'Fertilizer', 'bg'=>'#fff3e0','fg'=>'#f57c00'],
    'complaint'  => ['icon'=>'bi-chat-left-dots-fill','color'=>'primary', 'label'=>'Complaint',  'bg'=>'#dbeafe','fg'=>'#2563eb'],
    'bill'       => ['icon'=>'bi-receipt-cutoff',     'color'=>'info',    'label'=>'Bill',       'bg'=>'#e0f2fe','fg'=>'#0891b2'],
    'system'     => ['icon'=>'bi-gear-fill',          'color'=>'secondary','label'=>'System',   'bg'=>'#f3f4f6','fg'=>'#6b7280'],
];
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4>
      <i class="bi bi-bell-fill" style="color:#f59e0b;"></i> Notifications
      <?php if ($unread > 0): ?>
      <span class="badge bg-danger ms-1"><?= $unread ?> new</span>
      <?php endif; ?>
    </h4>
    <p class="text-muted"><?= $totalCount ?> total notifications</p>
  </div>
  <?php if ($unread > 0): ?>
  <a href="?mark_all=1" class="btn btn-outline-secondary btn-sm">
    <i class="bi bi-check-all"></i> Mark All Read
  </a>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<!-- Type Summary Cards -->
<div class="row g-2 mb-4">
  <div class="col-6 col-sm-4 col-lg-2">
    <a href="?type=all" class="text-decoration-none">
      <div class="card p-3 text-center card-hover <?= $filter==='all'?'border-success':'' ?>" style="border-width:2px;">
        <div style="font-size:1.6rem;">🔔</div>
        <div class="fw-bold mt-1"><?= $totalCount ?></div>
        <div class="text-muted" style="font-size:11px;">All</div>
      </div>
    </a>
  </div>
  <?php foreach ($typeInfo as $t => $ti): ?>
  <div class="col-6 col-sm-4 col-lg-2">
    <a href="?type=<?= $t ?>" class="text-decoration-none">
      <div class="card p-3 text-center card-hover <?= $filter===$t?'border-'.$ti['color']:'' ?>" style="border-width:2px;">
        <div style="background:<?= $ti['bg'] ?>;color:<?= $ti['fg'] ?>;width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;margin:0 auto;font-size:1rem;">
          <i class="bi <?= $ti['icon'] ?>"></i>
        </div>
        <div class="fw-bold mt-1"><?= $typeCountMap[$t] ?? 0 ?></div>
        <div class="text-muted" style="font-size:11px;"><?= $ti['label'] ?></div>
      </div>
    </a>
  </div>
  <?php endforeach; ?>
</div>

<!-- Notifications List -->
<?php if (empty($notifications)): ?>
<div class="card">
  <div class="card-body empty-state">
    <span class="empty-icon">🔔</span>
    <h6>No notifications<?= $filter!=='all'?' of this type':'' ?></h6>
    <p><?= $filter!=='all' ? '<a href="?type=all">View all notifications</a>' : 'You\'re all caught up!' ?></p>
  </div>
</div>
<?php else: ?>
<div class="card">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-list-ul"></i> <?= $filter==='all'?'All Notifications':($typeInfo[$filter]['label']??'Notifications') ?></span>
    <span class="badge bg-secondary"><?= count($notifications) ?></span>
  </div>
  <?php foreach ($notifications as $n):
    $ti   = $typeInfo[$n['type']??'system'] ?? $typeInfo['system'];
    $isNew= !$n['is_read'];
  ?>
  <div class="d-flex align-items-start gap-3 px-4 py-3 border-bottom <?= $isNew ? 'bg-'.$ti['color'].' bg-opacity-10' : '' ?>"
       style="transition:background .15s;">
    <!-- Icon -->
    <div style="width:38px;height:38px;border-radius:10px;background:<?= $ti['bg'] ?>;color:<?= $ti['fg'] ?>;display:flex;align-items:center;justify-content:center;font-size:1.1rem;flex-shrink:0;margin-top:2px;">
      <i class="bi <?= $ti['icon'] ?>"></i>
    </div>
    <!-- Content -->
    <div class="flex-grow-1 min-width-0">
      <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
        <div class="fw-semibold" style="font-size:13.5px;">
          <?= htmlspecialchars($n['title']) ?>
          <?php if ($isNew): ?>
          <span class="badge bg-<?= $ti['color'] ?> ms-1" style="font-size:10px;font-weight:700;">NEW</span>
          <?php endif; ?>
        </div>
        <div class="d-flex gap-1 align-items-center flex-shrink-0">
          <span class="text-muted" style="font-size:11px;"><?= date('d M Y H:i',strtotime($n['created_at'])) ?></span>
          <?php if ($isNew): ?>
          <a href="?read=<?= $n['id'] ?>" class="btn btn-xs btn-outline-secondary" title="Mark read">
            <i class="bi bi-check"></i>
          </a>
          <?php endif; ?>
          <form method="POST" class="d-inline" onsubmit="return confirm('Delete?')">
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="id" value="<?= $n['id'] ?>">
            <button class="btn btn-xs btn-outline-danger"><i class="bi bi-x"></i></button>
          </form>
        </div>
      </div>
      <div class="text-muted mt-1" style="font-size:12.5px;"><?= htmlspecialchars($n['message']??'') ?></div>
      <?php if (!empty($n['link'])): ?>
      <a href="<?= htmlspecialchars($n['link']) ?>" class="btn btn-xs btn-outline-<?= $ti['color'] ?> mt-2">
        <i class="bi bi-arrow-right-circle me-1"></i>View Details
      </a>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
