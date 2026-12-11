<?php
$pageTitle  = 'Tea Prices & Rates';
$activePage = 'tea_prices';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'set_rate') {
        $rate    = (float)($_POST['rate_per_kg'] ?? 0);
        $effDate = $_POST['effective_date'] ?? date('Y-m-d');
        $notes   = trim($_POST['rate_notes'] ?? '');

        if ($rate <= 0) { flash('danger', 'Rate must be greater than 0.'); }
        else {
            try {
                dbExec(
                    "INSERT INTO tea_rates (factory_id, rate_per_kg, effective_date, notes, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, NOW())",
                    [$factId, $rate, $effDate, $notes, $currentUser['id']]
                );
                logAudit('CREATE', 'tea_rates', 0, "Set new tea rate " . lkr($rate) . "/kg effective $effDate");
                flash('success', 'New rate ' . lkr($rate) . '/kg set, effective ' . date('d M Y', strtotime($effDate)));
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/prices.php?factory_id=' . $factId);
        exit();
    }

    if ($action === 'set_monthly_price') {
        $month = (int)($_POST['price_month'] ?? date('n'));
        $year  = (int)($_POST['price_year']  ?? date('Y'));
        $price = (float)($_POST['price_amount'] ?? 0);

        if ($price <= 0) { flash('danger', 'Price must be greater than 0.'); }
        else {
            try {
                $existing = dbOne("SELECT id FROM factory_tea_prices WHERE factory_id=? AND effective_month=? AND effective_year=?",
                    [$factId, $month, $year]);
                if ($existing) {
                    dbExec("UPDATE factory_tea_prices SET price_per_kg=? WHERE id=?",
                           [$price, $existing['id']]);
                    flash('success', 'Monthly price updated.');
                } else {
                    dbExec("INSERT INTO factory_tea_prices (factory_id, effective_month, effective_year, price_per_kg, set_by, created_at)
                            VALUES (?, ?, ?, ?, ?, NOW())",
                           [$factId, $month, $year, $price, $currentUser['id']]);
                    flash('success', 'Monthly price set.');
                }
                logAudit('UPDATE', 'factory_tea_prices', 0, "Set factory tea price $month/$year: " . lkr($price));
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/prices.php?factory_id=' . $factId);
        exit();
    }

    if ($action === 'update_fertilizer_price') {
        $fertId = (int)($_POST['fertilizer_id'] ?? 0);
        $price  = (float)($_POST['fert_price'] ?? 0);

        if (!$fertId || $price < 0) { flash('danger', 'Fertilizer and price required.'); }
        else {
            try {
                $existing = dbOne("SELECT id FROM factory_fertilizer_prices WHERE factory_id=? AND fertilizer_id=? AND (end_date IS NULL OR end_date >= CURDATE())", [$factId, $fertId]);
                if ($existing) {
                    dbExec("UPDATE factory_fertilizer_prices SET price_per_unit=? WHERE id=?",
                           [$price, $existing['id']]);
                } else {
                    dbExec("INSERT INTO factory_fertilizer_prices (factory_id, fertilizer_id, price_per_unit, effective_date, created_at)
                            VALUES (?, ?, ?, CURDATE(), NOW())",
                           [$factId, $fertId, $price]);
                }
                logAudit('UPDATE', 'factory_fertilizer_prices', $fertId, "Updated fertilizer $fertId price to " . lkr($price));
                flash('success', 'Fertilizer price updated.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/prices.php?factory_id=' . $factId);
        exit();
    }
}

// ── Data ────────────────────────────────────────────────────
$currentRate  = dbOne("SELECT * FROM tea_rates WHERE factory_id=? AND effective_date<=CURDATE() ORDER BY effective_date DESC LIMIT 1", [$factId]);
$rateHistory  = dbAll("SELECT tr.*, u.name AS created_by_name FROM tea_rates tr LEFT JOIN users u ON u.id=tr.created_by WHERE tr.factory_id=? ORDER BY tr.effective_date DESC LIMIT 12", [$factId]);
$monthlyPrices= dbAll("SELECT * FROM factory_tea_prices WHERE factory_id=? ORDER BY effective_year DESC, effective_month DESC LIMIT 12", [$factId]);
$fertPrices   = dbAll(
    "SELECT fp.*, ft.name AS fertilizer_name, ft.unit FROM factory_fertilizer_prices fp
     RIGHT JOIN fertilizer_types ft ON ft.id=fp.fertilizer_id
     WHERE fp.factory_id=? OR fp.factory_id IS NULL
     GROUP BY ft.id",
    [$factId]
);
// If no factory-specific fertilizer prices, get all fertilizer types
$allFertTypes = dbAll("SELECT * FROM fertilizer_types ORDER BY name");

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-currency-exchange me-2 text-success"></i>Tea Prices & Rates</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage leaf rates, monthly prices and fertilizer pricing.
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#setRateModal">
    <i class="bi bi-plus-lg me-1"></i>Set New Rate
  </button>
</div>

<?php showFlash(); ?>

<!-- Current Rate Card -->
<div class="row g-3 mb-4">
  <div class="col-12 col-md-5">
    <div class="card text-center p-4 h-100" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;border-radius:16px;">
      <div style="font-size:2.5rem">🍃</div>
      <div class="mt-2 opacity-75 small text-uppercase fw-bold">Current Tea Leaf Rate</div>
      <?php if ($currentRate): ?>
      <div class="display-4 fw-bold mt-1">Rs. <?= number_format($currentRate['rate_per_kg'], 2) ?></div>
      <div class="opacity-75 small">per kilogram</div>
      <div class="mt-2 opacity-75 small">
        Effective from <?= date('d M Y', strtotime($currentRate['effective_date'])) ?>
      </div>
      <?php if ($currentRate['notes']): ?>
      <div class="mt-1 opacity-75 small"><?= htmlspecialchars($currentRate['notes']) ?></div>
      <?php endif; ?>
      <?php else: ?>
      <div class="display-4 fw-bold mt-1 opacity-50">No Rate Set</div>
      <div class="opacity-75 small">Click "Set New Rate" to configure</div>
      <?php endif; ?>
      <button class="btn btn-light btn-sm mt-3 opacity-75" data-bs-toggle="modal" data-bs-target="#setRateModal">
        <i class="bi bi-pencil me-1"></i>Update Rate
      </button>
    </div>
  </div>

  <!-- Rate History -->
  <div class="col-12 col-md-7">
    <div class="card h-100">
      <div class="card-header"><i class="bi bi-clock-history me-2"></i>Rate History</div>
      <div class="table-responsive">
        <table class="table table-hover table-sm mb-0">
          <thead class="table-light">
            <tr><th>Effective Date</th><th class="text-end">Rate / kg</th><th>Notes</th><th>Set By</th></tr>
          </thead>
          <tbody>
            <?php if (empty($rateHistory)): ?>
            <tr><td colspan="4" class="text-center text-muted py-3">No rate history.</td></tr>
            <?php endif; ?>
            <?php foreach ($rateHistory as $i => $r): ?>
            <tr class="<?= $i===0 ? 'table-success' : '' ?>">
              <td>
                <?= date('d M Y', strtotime($r['effective_date'])) ?>
                <?php if ($i===0): ?><span class="badge bg-success ms-1" style="font-size:10px;">Current</span><?php endif; ?>
              </td>
              <td class="text-end fw-bold"><?= lkr($r['rate_per_kg']) ?></td>
              <td class="text-muted small"><?= htmlspecialchars($r['notes'] ?? '—') ?></td>
              <td class="text-muted small"><?= htmlspecialchars($r['created_by_name'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>
</div>

<!-- Monthly Prices -->
<div class="card mb-4">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-calendar3 me-2"></i>Monthly Price History</span>
    <button class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#setMonthlyPriceModal">
      <i class="bi bi-plus me-1"></i>Set Monthly Price
    </button>
  </div>
  <div class="table-responsive">
    <table class="table table-hover table-sm mb-0">
      <thead class="table-light">
        <tr><th>Month</th><th>Year</th><th class="text-end">Price / kg</th></tr>
      </thead>
      <tbody>
        <?php if (empty($monthlyPrices)): ?>
        <tr><td colspan="3" class="text-center text-muted py-3">No monthly prices set.</td></tr>
        <?php endif; ?>
        <?php foreach ($monthlyPrices as $mp): ?>
        <tr>
          <td class="fw-semibold"><?= $months[$mp['effective_month']-1] ?></td>
          <td><?= $mp['effective_year'] ?></td>
          <td class="text-end text-success fw-bold"><?= lkr($mp['price_per_kg']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- Fertilizer Prices -->
<div class="card">
  <div class="card-header"><i class="bi bi-bag-fill me-2 text-success"></i>Fertilizer Prices</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr><th>Fertilizer</th><th>Unit</th><th class="text-end">Price / kg</th><th class="text-end">Actions</th></tr>
      </thead>
      <tbody>
        <?php if (empty($allFertTypes)): ?>
        <tr><td colspan="4" class="text-center text-muted py-3">No fertilizer types configured.</td></tr>
        <?php endif; ?>
        <?php foreach ($allFertTypes as $ft):
          $fp = dbOne("SELECT price_per_unit FROM factory_fertilizer_prices WHERE factory_id=? AND fertilizer_id=? AND (end_date IS NULL OR end_date >= CURDATE()) LIMIT 1", [$factId, $ft['id']]);
          $price = $fp['price_per_unit'] ?? null;
        ?>
        <tr>
          <td class="fw-semibold"><?= htmlspecialchars($ft['name']) ?></td>
          <td class="text-muted"><?= htmlspecialchars($ft['unit'] ?? 'kg') ?></td>
          <td class="text-end <?= $price ? 'fw-bold text-success' : 'text-muted' ?>">
            <?= $price ? lkr($price) : 'Not Set' ?>
          </td>
          <td class="text-end">
            <button class="btn btn-xs btn-outline-success"
                    onclick="openFertPriceModal(<?= $ft['id'] ?>, '<?= htmlspecialchars($ft['name']) ?>', <?= $price ?? 0 ?>)">
              <i class="bi bi-pencil me-1"></i>Update
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ Set Rate Modal ═══ -->
<div class="modal fade" id="setRateModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="set_rate">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-currency-exchange me-2"></i>Set New Tea Rate</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Rate per kg (Rs.) <span class="text-danger">*</span></label>
              <input type="number" name="rate_per_kg" class="form-control" min="0.01" step="0.01" required placeholder="e.g. 95.50">
            </div>
            <div class="col-md-6">
              <label class="form-label">Effective Date</label>
              <input type="date" name="effective_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Notes</label>
              <input type="text" name="rate_notes" class="form-control" placeholder="Reason for rate change">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Set Rate</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Monthly Price Modal ═══ -->
<div class="modal fade" id="setMonthlyPriceModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="set_monthly_price">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-calendar3 me-2"></i>Set Monthly Price</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-md-5">
              <label class="form-label">Month</label>
              <select name="price_month" class="form-select">
                <?php foreach ($months as $i => $mn): ?>
                <option value="<?= $i+1 ?>" <?= (date('n')==$i+1)?'selected':'' ?>><?= $mn ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4">
              <label class="form-label">Year</label>
              <select name="price_year" class="form-select">
                <?php for ($y=date('Y'); $y>=date('Y')-2; $y--): ?>
                <option value="<?= $y ?>"><?= $y ?></option>
                <?php endfor; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Price (Rs.)</label>
              <input type="number" name="price_amount" class="form-control" min="0.01" step="0.01" required placeholder="0.00">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Set Price</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Fertilizer Price Modal ═══ -->
<div class="modal fade" id="fertPriceModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="update_fertilizer_price">
      <input type="hidden" name="fertilizer_id" id="fp_fert_id">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-bag me-2"></i>Update Fertilizer Price</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small mb-3">Fertilizer: <strong id="fp_fert_name"></strong></p>
          <label class="form-label">Price per kg (Rs.) <span class="text-danger">*</span></label>
          <input type="number" name="fert_price" id="fp_price" class="form-control" min="0" step="0.01" required placeholder="0.00">
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Update Price</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openFertPriceModal(fertId, fertName, currentPrice) {
  document.getElementById('fp_fert_id').value       = fertId;
  document.getElementById('fp_fert_name').textContent = fertName;
  document.getElementById('fp_price').value         = parseFloat(currentPrice).toFixed(2);
  new bootstrap.Modal(document.getElementById('fertPriceModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
