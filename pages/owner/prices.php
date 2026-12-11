<?php
$pageTitle  = 'Factory Prices';
$activePage = 'factory_prices';
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/db.php';
requireRole('Owner', 'Admin');

$role    = $currentUser['role'];
$ownerId = $currentUser['owner_id'] ?? null;

// ── Factories to show ─────────────────────────────────────
if ($role === 'Admin') {
    // Admin — show ALL active factories
    $myFactories = dbAll(
        "SELECT id AS factory_id, name FROM factories WHERE is_active=1 ORDER BY name"
    );
} else {
    // Owner — only connected factories
    $myFactories = dbAll(
        "SELECT fo.factory_id, f.name
         FROM factory_owner fo
         JOIN factories f ON f.id = fo.factory_id
         WHERE fo.owner_id = ? AND fo.status = 'active'
         ORDER BY f.name",
        [$ownerId]
    );
}

// ── Build price data per factory ─────────────────────────
$factoryData = [];
foreach ($myFactories as $mf) {
    $fid = $mf['factory_id'];

    // Current leaf rate
    $currentRate = dbOne(
        "SELECT rate_per_kg, effective_date FROM tea_rates
         WHERE factory_id = ? AND effective_date <= CURDATE()
         ORDER BY effective_date DESC LIMIT 1",
        [$fid]
    );

    // Rate history (last 8)
    $priceHistory = dbAll(
        "SELECT rate_per_kg, effective_date, notes
         FROM tea_rates
         WHERE factory_id = ?
         ORDER BY effective_date DESC LIMIT 8",
        [$fid]
    );

    // Monthly price history (last 6 months)
    $monthlyPrices = dbAll(
        "SELECT price_per_kg, effective_month, effective_year
         FROM factory_tea_prices
         WHERE factory_id = ?
         ORDER BY effective_year DESC, effective_month DESC LIMIT 6",
        [$fid]
    );

    // Fertilizer prices (latest per fertilizer)
    $fertPrices = dbAll(
        "SELECT ffp.price_per_unit, ffp.effective_date,
                ft.name AS fertilizer_name, ft.unit, ft.category
         FROM factory_fertilizer_prices ffp
         JOIN fertilizer_types ft ON ft.id = ffp.fertilizer_id
         WHERE ffp.factory_id = ?
           AND (ffp.end_date IS NULL OR ffp.end_date >= CURDATE())
         ORDER BY ft.name",
        [$fid]
    );

    // Active offers
    $offers = dbAll(
        "SELECT * FROM factory_offers
         WHERE factory_id = ? AND is_active = 1
           AND (end_date IS NULL OR end_date >= CURDATE())
         ORDER BY created_at DESC",
        [$fid]
    );

    // Owner count (for admin view)
    $ownerCount = $role === 'Admin'
        ? (int)(dbOne("SELECT COUNT(*) AS c FROM factory_owner WHERE factory_id=? AND status='active'", [$fid])['c'] ?? 0)
        : null;

    $factoryData[] = [
        'id'            => $fid,
        'name'          => $mf['name'],
        'currentRate'   => $currentRate,
        'priceHistory'  => $priceHistory,
        'monthlyPrices' => $monthlyPrices,
        'fertPrices'    => $fertPrices,
        'offers'        => $offers,
        'ownerCount'    => $ownerCount,
    ];
}

$monthNames = [
    1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',
    7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'
];
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-start flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-tags text-success me-2"></i>Factory Prices</h4>
    <p class="text-muted mb-0">
      <?= $role === 'Admin'
        ? 'Tea leaf rates, fertilizer prices and offers across all factories'
        : 'Tea leaf rates, fertilizer prices and active offers from your factories' ?>
    </p>
  </div>
  <?php if ($role === 'Admin'): ?>
  <a href="<?= APP_URL ?>/pages/factory/prices.php" class="btn btn-sm btn-success">
    <i class="bi bi-pencil me-1"></i>Manage Rates
  </a>
  <?php endif; ?>
</div>

<?php showFlash(); ?>

<?php if (empty($factoryData)): ?>
<div class="card">
  <div class="card-body text-center py-5 text-muted">
    <i class="bi bi-building fs-2 d-block mb-2 opacity-25"></i>
    <h5>No factories found</h5>
    <p class="small">
      <?= $role === 'Admin' ? 'No active factories registered.' : 'You are not connected to any active factory.' ?>
    </p>
  </div>
</div>

<?php else: ?>

<!-- Summary Cards (rate overview) -->
<div class="row g-3 mb-4">
  <?php foreach ($factoryData as $fd): ?>
  <div class="col-12 col-md-6 col-xl-4">
    <div class="card h-100" style="border-left:4px solid #2d6a4f;">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-3">
          <div>
            <h6 class="fw-bold mb-1"><?= htmlspecialchars($fd['name']) ?></h6>
            <?php if ($fd['ownerCount'] !== null): ?>
            <span class="badge bg-info text-dark">
              <i class="bi bi-people me-1"></i><?= $fd['ownerCount'] ?> owners
            </span>
            <?php endif; ?>
            <?php if (!empty($fd['offers'])): ?>
            <span class="badge bg-warning text-dark ms-1">
              <i class="bi bi-gift me-1"></i><?= count($fd['offers']) ?> offer<?= count($fd['offers'])>1?'s':'' ?>
            </span>
            <?php endif; ?>
          </div>
          <?php if ($fd['currentRate']): ?>
          <div class="text-end">
            <div class="fw-bold text-success" style="font-size:1.3rem;">
              Rs. <?= number_format($fd['currentRate']['rate_per_kg'], 2) ?>
            </div>
            <div class="text-muted" style="font-size:11px;">per kg</div>
          </div>
          <?php else: ?>
          <span class="badge bg-secondary">Rate not set</span>
          <?php endif; ?>
        </div>
        <?php if ($fd['currentRate']): ?>
        <div class="text-muted small">
          <i class="bi bi-calendar3 me-1"></i>
          Effective from <?= date('d M Y', strtotime($fd['currentRate']['effective_date'])) ?>
        </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Detailed Accordion -->
<div class="accordion" id="pricesAccordion">
  <?php foreach ($factoryData as $i => $fd): ?>
  <div class="accordion-item border shadow-sm mb-3 rounded overflow-hidden">

    <h2 class="accordion-header">
      <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?> fw-semibold"
              type="button"
              data-bs-toggle="collapse"
              data-bs-target="#fac-<?= $fd['id'] ?>">
        <span class="me-2 fs-5">🏭</span>
        <?= htmlspecialchars($fd['name']) ?>
        <?php if ($fd['currentRate']): ?>
        <span class="badge bg-success ms-3">
          Rs. <?= number_format($fd['currentRate']['rate_per_kg'], 2) ?> / kg
        </span>
        <?php endif; ?>
        <?php if (!empty($fd['offers'])): ?>
        <span class="badge bg-warning text-dark ms-2">
          <i class="bi bi-gift me-1"></i><?= count($fd['offers']) ?> offer<?= count($fd['offers'])>1?'s':'' ?>
        </span>
        <?php endif; ?>
      </button>
    </h2>

    <div id="fac-<?= $fd['id'] ?>"
         class="accordion-collapse collapse <?= $i===0?'show':'' ?>">
      <div class="accordion-body p-0">

        <!-- Inner Tabs -->
        <ul class="nav nav-pills gap-2 p-3 border-bottom bg-light">
          <li class="nav-item">
            <button class="nav-link active small py-1 px-3"
                    data-bs-toggle="pill" data-bs-target="#rate-<?= $fd['id'] ?>">
              <i class="bi bi-currency-exchange me-1"></i>Tea Rates
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link small py-1 px-3"
                    data-bs-toggle="pill" data-bs-target="#monthly-<?= $fd['id'] ?>">
              <i class="bi bi-calendar3 me-1"></i>Monthly History
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link small py-1 px-3"
                    data-bs-toggle="pill" data-bs-target="#fert-<?= $fd['id'] ?>">
              <i class="bi bi-bag me-1"></i>Fertilizer Prices
              <?php if (!empty($fd['fertPrices'])): ?>
              <span class="badge bg-success ms-1"><?= count($fd['fertPrices']) ?></span>
              <?php endif; ?>
            </button>
          </li>
          <li class="nav-item">
            <button class="nav-link small py-1 px-3"
                    data-bs-toggle="pill" data-bs-target="#offers-<?= $fd['id'] ?>">
              <i class="bi bi-gift me-1"></i>Offers
              <?php if (!empty($fd['offers'])): ?>
              <span class="badge bg-warning text-dark ms-1"><?= count($fd['offers']) ?></span>
              <?php endif; ?>
            </button>
          </li>
        </ul>

        <div class="tab-content p-3">

          <!-- Tea Rates Tab -->
          <div class="tab-pane fade show active" id="rate-<?= $fd['id'] ?>">
            <?php if ($fd['currentRate']): ?>
            <div class="d-flex align-items-center gap-4 p-3 rounded mb-4"
                 style="background:linear-gradient(135deg,#f0fdf4,#dcfce7);border:1px solid #bbf7d0;">
              <div>
                <div class="text-muted small mb-1">Current Tea Leaf Rate</div>
                <div class="fw-bold text-success" style="font-size:2rem;">
                  Rs. <?= number_format($fd['currentRate']['rate_per_kg'], 2) ?>
                  <span class="text-muted" style="font-size:1rem;font-weight:400;">/ kg</span>
                </div>
                <div class="text-muted small">
                  <i class="bi bi-calendar-check me-1"></i>
                  Effective from <?= date('d F Y', strtotime($fd['currentRate']['effective_date'])) ?>
                </div>
              </div>
            </div>
            <?php else: ?>
            <div class="alert alert-warning py-2">
              <i class="bi bi-exclamation-triangle me-2"></i>
              No rate set for this factory yet.
            </div>
            <?php endif; ?>

            <?php if (!empty($fd['priceHistory'])): ?>
            <h6 class="fw-semibold text-muted mb-2 small text-uppercase">
              <i class="bi bi-clock-history me-1"></i>Rate History
            </h6>
            <div class="table-responsive">
              <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                  <tr>
                    <th>Effective Date</th>
                    <th class="text-end">Rate / kg</th>
                    <th>Notes</th>
                  </tr>
                </thead>
                <tbody>
                  <?php foreach ($fd['priceHistory'] as $k => $ph): ?>
                  <tr <?= $k===0?'class="table-success fw-semibold"':'' ?>>
                    <td>
                      <?= date('d M Y', strtotime($ph['effective_date'])) ?>
                      <?= $k===0 ? '<span class="badge bg-success ms-1 small">Current</span>' : '' ?>
                    </td>
                    <td class="text-end">Rs. <?= number_format($ph['rate_per_kg'], 2) ?></td>
                    <td class="text-muted small"><?= htmlspecialchars($ph['notes'] ?? '—') ?></td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <?php endif; ?>
          </div>

          <!-- Monthly Price History Tab -->
          <div class="tab-pane fade" id="monthly-<?= $fd['id'] ?>">
            <?php if (empty($fd['monthlyPrices'])): ?>
            <div class="text-center py-4 text-muted small">
              <i class="bi bi-calendar3 fs-3 d-block mb-2 opacity-25"></i>
              No monthly price history available.
            </div>
            <?php else: ?>
            <div class="row g-2">
              <?php foreach ($fd['monthlyPrices'] as $mp): ?>
              <div class="col-6 col-md-4">
                <div class="border rounded p-3 text-center">
                  <div class="text-muted small"><?= $monthNames[(int)$mp['effective_month']] ?> <?= $mp['effective_year'] ?></div>
                  <div class="fw-bold text-success mt-1" style="font-size:1.1rem;">
                    Rs. <?= number_format($mp['price_per_kg'], 2) ?>
                  </div>
                  <div class="text-muted" style="font-size:10px;">per kg</div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <!-- Fertilizer Prices Tab -->
          <div class="tab-pane fade" id="fert-<?= $fd['id'] ?>">
            <?php if (empty($fd['fertPrices'])): ?>
            <div class="text-center py-4 text-muted small">
              <i class="bi bi-bag fs-3 d-block mb-2 opacity-25"></i>
              No fertilizer prices configured for this factory.
            </div>
            <?php else: ?>
            <div class="row g-3">
              <?php foreach ($fd['fertPrices'] as $fp): ?>
              <div class="col-12 col-md-6 col-xl-4">
                <div class="d-flex align-items-center gap-3 border rounded p-3 h-100">
                  <div class="kpi-icon icon-bg-orange" style="flex-shrink:0;">
                    <i class="bi bi-bag-fill"></i>
                  </div>
                  <div>
                    <div class="fw-semibold"><?= htmlspecialchars($fp['fertilizer_name']) ?></div>
                    <div class="text-muted small"><?= htmlspecialchars($fp['category'] ?? '') ?></div>
                    <div class="fw-bold text-success mt-1">
                      Rs. <?= number_format($fp['price_per_unit'], 2) ?>
                      <span class="text-muted fw-normal" style="font-size:12px;">/ <?= htmlspecialchars($fp['unit'] ?? 'kg') ?></span>
                    </div>
                    <?php if ($fp['effective_date']): ?>
                    <div class="text-muted" style="font-size:10px;">
                      From <?= date('d M Y', strtotime($fp['effective_date'])) ?>
                    </div>
                    <?php endif; ?>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <!-- Offers Tab -->
          <div class="tab-pane fade" id="offers-<?= $fd['id'] ?>">
            <?php if (empty($fd['offers'])): ?>
            <div class="text-center py-4 text-muted small">
              <i class="bi bi-gift fs-3 d-block mb-2 opacity-25"></i>
              No active offers at the moment.
            </div>
            <?php else: ?>
            <div class="row g-3">
              <?php
              $offerTypeLabels = [
                'price_bonus'          => ['🎯','Price Bonus','success'],
                'fertilizer_discount'  => ['🌿','Fertilizer Discount','warning'],
                'payment_advance'      => ['💰','Payment Advance','primary'],
                'other'                => ['🎁','Special Offer','info'],
              ];
              foreach ($fd['offers'] as $offer):
                $isExpired = $offer['end_date'] && $offer['end_date'] < date('Y-m-d');
                [$tIcon, $tLabel, $tColor] = $offerTypeLabels[$offer['offer_type'] ?? 'other'] ?? ['🎁','Offer','secondary'];
              ?>
              <div class="col-12 col-md-6">
                <div class="card h-100 border-<?= $isExpired ? 'secondary' : $tColor ?> border-opacity-50">
                  <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                      <h6 class="fw-bold mb-0">
                        <?= $tIcon ?> <?= htmlspecialchars($offer['title'] ?? 'Special Offer') ?>
                      </h6>
                      <div class="d-flex gap-1">
                        <span class="badge bg-<?= $tColor ?> bg-opacity-75"><?= $tLabel ?></span>
                        <?php if ($isExpired): ?>
                        <span class="badge bg-secondary">Expired</span>
                        <?php else: ?>
                        <span class="badge bg-success">Active</span>
                        <?php endif; ?>
                      </div>
                    </div>

                    <?php if ($offer['description']): ?>
                    <p class="text-muted small mb-2"><?= htmlspecialchars($offer['description']) ?></p>
                    <?php endif; ?>

                    <div class="text-muted mt-2 d-flex gap-3" style="font-size:11px;">
                      <?php if ($offer['start_date']): ?>
                      <span>
                        <i class="bi bi-calendar-event me-1"></i>
                        <?= date('d M Y', strtotime($offer['start_date'])) ?>
                        <?php if ($offer['end_date']): ?>
                        → <?= date('d M Y', strtotime($offer['end_date'])) ?>
                        <?php else: ?>
                        → Ongoing
                        <?php endif; ?>
                      </span>
                      <?php endif; ?>
                    </div>
                  </div>
                </div>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

        </div><!-- /tab-content -->
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<?php endif; ?>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
