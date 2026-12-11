<?php
$pageTitle  = 'My Factories';
$activePage = 'my_factories';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];

$factories = dbAll(
    "SELECT fo.*, f.name, f.address, f.phone, f.email, f.district,
            f.factory_code, fo.owner_ref_number, fo.status AS link_status,
            fo.registered_date
     FROM factory_owner fo
     JOIN factories f ON f.id = fo.factory_id
     WHERE fo.owner_id = ?
     ORDER BY f.name",
    [$ownerId]
);

// Enrich each factory with rate and this-month net weight
foreach ($factories as &$fac) {
    $rate = dbOne(
        "SELECT rate_per_kg FROM tea_rates
         WHERE factory_id = ? AND effective_date <= CURDATE()
         ORDER BY effective_date DESC LIMIT 1",
        [$fac['factory_id']]
    );
    $fac['current_rate'] = $rate['rate_per_kg'] ?? null;

    $net = dbOne(
        "SELECT COALESCE(SUM(net_weight_kg), 0) AS t
         FROM leaf_deliveries
         WHERE factory_id = ? AND owner_id = ?
           AND MONTH(delivery_date) = MONTH(NOW())
           AND YEAR(delivery_date)  = YEAR(NOW())",
        [$fac['factory_id'], $ownerId]
    );
    $fac['month_net'] = $net['t'] ?? 0;
}
unset($fac);
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-building-fill text-success me-2"></i>My Factories</h4>
    <p class="text-muted mb-0">All factories you are registered with</p>
  </div>
  <span class="badge bg-success bg-opacity-75 fs-6"><?= count($factories) ?> Factory/Factories Connected</span>
</div>

<?php showFlash(); ?>

<?php if (empty($factories)): ?>
<div class="card shadow-sm">
  <div class="card-body text-center py-5">
    <i class="bi bi-building fs-1 d-block mb-3 text-muted opacity-50"></i>
    <h5 class="text-muted">Not connected to any factory</h5>
    <p class="text-muted mb-0">Contact a factory administrator to register your account.</p>
  </div>
</div>
<?php else: ?>

<div class="row g-4">
  <?php foreach ($factories as $fac):
    $isActive  = $fac['link_status'] === 'active';
    $badgeCls  = $isActive ? 'success' : 'secondary';
    $badgeTxt  = ucfirst($fac['link_status']);
  ?>
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card h-100 shadow-sm border-0 overflow-hidden">

      <!-- Card Header – green gradient -->
      <div class="card-header border-0 py-3"
           style="background: linear-gradient(135deg, #1b4332, #2d6a4f);">
        <div class="d-flex justify-content-between align-items-start">
          <div>
            <h6 class="text-white fw-bold mb-1">
              <i class="bi bi-building-fill me-2 opacity-75"></i>
              <?= htmlspecialchars($fac['name']) ?>
            </h6>
            <?php if ($fac['factory_code']): ?>
            <span class="badge bg-white bg-opacity-25 text-white" style="font-size:11px;">
              Code: <?= htmlspecialchars($fac['factory_code']) ?>
            </span>
            <?php endif; ?>
          </div>
          <span class="badge bg-<?= $badgeCls ?>"><?= $badgeTxt ?></span>
        </div>
      </div>

      <div class="card-body">

        <!-- Ref Number -->
        <?php if ($fac['owner_ref_number']): ?>
        <div class="d-flex align-items-center gap-2 mb-3 p-2 rounded"
             style="background:#f0fdf4;">
          <i class="bi bi-person-badge text-success"></i>
          <div>
            <div class="text-muted" style="font-size:11px;">Your Reference Number</div>
            <div class="fw-bold text-success"><?= htmlspecialchars($fac['owner_ref_number']) ?></div>
          </div>
        </div>
        <?php endif; ?>

        <!-- Contact Info -->
        <div class="mb-3 small text-muted">
          <?php if ($fac['address']): ?>
          <div class="mb-1"><i class="bi bi-geo-alt me-1 text-success"></i><?= htmlspecialchars($fac['address']) ?></div>
          <?php endif; ?>
          <?php if ($fac['district']): ?>
          <div class="mb-1"><i class="bi bi-map me-1 text-success"></i><?= htmlspecialchars($fac['district']) ?></div>
          <?php endif; ?>
          <?php if ($fac['phone']): ?>
          <div class="mb-1"><i class="bi bi-telephone me-1 text-success"></i><?= htmlspecialchars($fac['phone']) ?></div>
          <?php endif; ?>
          <?php if ($fac['email']): ?>
          <div><i class="bi bi-envelope me-1 text-success"></i><?= htmlspecialchars($fac['email']) ?></div>
          <?php endif; ?>
        </div>

        <!-- Stats Row -->
        <div class="row g-2 mb-3">
          <div class="col-6">
            <div class="text-center border rounded py-2 px-1">
              <div class="fw-bold text-success fs-6">
                <?= $fac['current_rate'] !== null
                    ? 'Rs. ' . number_format($fac['current_rate'], 2)
                    : '—' ?>
              </div>
              <div class="text-muted" style="font-size:11px;">Current Rate / kg</div>
            </div>
          </div>
          <div class="col-6">
            <div class="text-center border rounded py-2 px-1">
              <div class="fw-bold text-primary fs-6"><?= number_format($fac['month_net'], 1) ?> kg</div>
              <div class="text-muted" style="font-size:11px;">This Month Delivered</div>
            </div>
          </div>
        </div>

        <?php if ($fac['registered_date']): ?>
        <div class="text-muted mb-3" style="font-size:11px;">
          <i class="bi bi-calendar-check me-1"></i>
          Registered: <?= date('d M Y', strtotime($fac['registered_date'])) ?>
        </div>
        <?php endif; ?>

        <!-- Action Buttons -->
        <div class="d-flex gap-2 flex-wrap">
          <a href="<?= APP_URL ?>/pages/owner/deliveries.php?factory_id=<?= $fac['factory_id'] ?>"
             class="btn btn-sm btn-success flex-fill">
            <i class="bi bi-truck me-1"></i>Deliveries
          </a>
          <a href="<?= APP_URL ?>/pages/owner/bills.php?factory_id=<?= $fac['factory_id'] ?>"
             class="btn btn-sm btn-primary flex-fill">
            <i class="bi bi-receipt me-1"></i>Bills
          </a>
          <a href="<?= APP_URL ?>/pages/owner/prices.php?factory_id=<?= $fac['factory_id'] ?>"
             class="btn btn-sm btn-outline-secondary flex-fill">
            <i class="bi bi-tags me-1"></i>Prices
          </a>
        </div>

      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
