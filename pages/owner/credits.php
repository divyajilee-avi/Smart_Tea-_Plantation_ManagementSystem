<?php
$pageTitle  = 'Credit & Advances';
$activePage = 'my_credits';
require_once __DIR__ . '/../../includes/header.php';
requireRole('Owner', 'Admin');

$ownerId = $currentUser['owner_id'];

// Credit Items
$creditItems = dbAll(
    "SELECT ci.*, f.name AS factory_name
     FROM owner_credit_items ci
     JOIN factories f ON f.id = ci.factory_id
     WHERE ci.owner_id = ?
     ORDER BY ci.transaction_date DESC",
    [$ownerId]
);

// Cash Advances
$cashAdvances = dbAll(
    "SELECT ca.*, f.name AS factory_name
     FROM owner_cash_advances ca
     JOIN factories f ON f.id = ca.factory_id
     WHERE ca.owner_id = ?
     ORDER BY ca.advance_date DESC",
    [$ownerId]
);

// Summary
$totalCreditOutstanding  = array_sum(array_column($creditItems,  'outstanding_amount'));
$totalAdvanceOutstanding = array_sum(array_column($cashAdvances, 'outstanding_amount'));

$creditStatusBadge = [
    'pending'      => 'warning text-dark',
    'active'       => 'primary',
    'partially_paid'=> 'info',
    'fully_paid'   => 'success',
    'cancelled'    => 'secondary',
];
$advanceStatusBadge = [
    'pending'      => 'warning text-dark',
    'approved'     => 'primary',
    'active'       => 'info',
    'fully_repaid' => 'success',
    'cancelled'    => 'secondary',
];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
  <div>
    <h4><i class="bi bi-credit-card text-success me-2"></i>Credit & Advances</h4>
    <p class="text-muted mb-0">Your credit items and cash advances from factories</p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <div class="col-12 col-md-6">
    <div class="card stat-card p-3 shadow-sm">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-bag-fill"></i></div>
        <div>
          <div class="stat-value text-warning"><?= lkr($totalCreditOutstanding) ?></div>
          <div class="stat-label">Total Credit Outstanding</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-12 col-md-6">
    <div class="card stat-card p-3 shadow-sm">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-red"><i class="bi bi-wallet2"></i></div>
        <div>
          <div class="stat-value text-danger"><?= lkr($totalAdvanceOutstanding) ?></div>
          <div class="stat-label">Total Advance Outstanding</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Tabs -->
<div class="card shadow-sm">
  <div class="card-header pb-0 border-bottom-0">
    <ul class="nav nav-tabs card-header-tabs" id="creditTabs" role="tablist">
      <li class="nav-item" role="presentation">
        <button class="nav-link active" id="items-tab" data-bs-toggle="tab"
                data-bs-target="#items-pane" type="button" role="tab">
          <i class="bi bi-bag me-1"></i>Credit Items
          <span class="badge bg-primary ms-1"><?= count($creditItems) ?></span>
        </button>
      </li>
      <li class="nav-item" role="presentation">
        <button class="nav-link" id="advances-tab" data-bs-toggle="tab"
                data-bs-target="#advances-pane" type="button" role="tab">
          <i class="bi bi-cash-stack me-1"></i>Cash Advances
          <span class="badge bg-primary ms-1"><?= count($cashAdvances) ?></span>
        </button>
      </li>
    </ul>
  </div>

  <div class="tab-content" id="creditTabsContent">

    <!-- Credit Items Tab -->
    <div class="tab-pane fade show active" id="items-pane" role="tabpanel">
      <?php if (empty($creditItems)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-bag fs-2 d-block mb-2 opacity-50"></i>No credit items found.
      </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Date</th>
              <th>Factory</th>
              <th>Item</th>
              <th class="text-end">Qty</th>
              <th class="text-end">Unit Price</th>
              <th class="text-end">Total</th>
              <th class="text-end">Paid</th>
              <th class="text-end">Outstanding</th>
              <th class="text-center">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($creditItems as $ci):
              $st = $ci['status'] ?? 'active';
              $bc = $creditStatusBadge[$st] ?? 'secondary';
            ?>
            <tr>
              <td><?= date('d M Y', strtotime($ci['transaction_date'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($ci['factory_name']) ?></td>
              <td><?= htmlspecialchars($ci['item_name'] ?? $ci['description'] ?? '—') ?></td>
              <td class="text-end"><?= number_format($ci['quantity'] ?? 0, 2) ?></td>
              <td class="text-end"><?= lkr($ci['unit_price'] ?? 0) ?></td>
              <td class="text-end fw-semibold"><?= lkr($ci['total_amount'] ?? 0) ?></td>
              <td class="text-end text-primary"><?= lkr($ci['paid_amount'] ?? 0) ?></td>
              <td class="text-end <?= ($ci['outstanding_amount'] ?? 0) > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                <?= lkr($ci['outstanding_amount'] ?? 0) ?>
              </td>
              <td class="text-center">
                <span class="badge bg-<?= $bc ?>"><?= ucfirst(str_replace('_', ' ', $st)) ?></span>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-warning fw-bold">
            <tr>
              <td colspan="5">Totals</td>
              <td class="text-end"><?= lkr(array_sum(array_column($creditItems, 'total_amount'))) ?></td>
              <td class="text-end text-primary"><?= lkr(array_sum(array_column($creditItems, 'paid_amount'))) ?></td>
              <td class="text-end text-danger"><?= lkr($totalCreditOutstanding) ?></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

    <!-- Cash Advances Tab -->
    <div class="tab-pane fade" id="advances-pane" role="tabpanel">
      <?php if (empty($cashAdvances)): ?>
      <div class="text-center py-5 text-muted">
        <i class="bi bi-cash-stack fs-2 d-block mb-2 opacity-50"></i>No cash advances found.
      </div>
      <?php else: ?>
      <div class="table-responsive">
        <table class="table table-hover table-sm align-middle mb-0">
          <thead class="table-light">
            <tr>
              <th>Date</th>
              <th>Factory</th>
              <th>Reference</th>
              <th class="text-end">Advance Amount</th>
              <th class="text-end">Repaid</th>
              <th class="text-end">Outstanding</th>
              <th class="text-center">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($cashAdvances as $ca):
              $st = $ca['status'] ?? 'active';
              $bc = $advanceStatusBadge[$st] ?? 'secondary';
            ?>
            <tr>
              <td><?= date('d M Y', strtotime($ca['advance_date'])) ?></td>
              <td class="fw-semibold"><?= htmlspecialchars($ca['factory_name']) ?></td>
              <td class="text-muted small"><?= htmlspecialchars($ca['reference_number'] ?? '—') ?></td>
              <td class="text-end fw-semibold"><?= lkr($ca['advance_amount'] ?? 0) ?></td>
              <td class="text-end text-primary"><?= lkr($ca['repaid_amount'] ?? 0) ?></td>
              <td class="text-end <?= ($ca['outstanding_amount'] ?? 0) > 0 ? 'text-danger fw-bold' : 'text-success' ?>">
                <?= lkr($ca['outstanding_amount'] ?? 0) ?>
              </td>
              <td class="text-center">
                <span class="badge bg-<?= $bc ?>"><?= ucfirst(str_replace('_', ' ', $st)) ?></span>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot class="table-warning fw-bold">
            <tr>
              <td colspan="3">Totals</td>
              <td class="text-end"><?= lkr(array_sum(array_column($cashAdvances, 'advance_amount'))) ?></td>
              <td class="text-end text-primary"><?= lkr(array_sum(array_column($cashAdvances, 'repaid_amount'))) ?></td>
              <td class="text-end text-danger"><?= lkr($totalAdvanceOutstanding) ?></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /tab-content -->
</div><!-- /card -->

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
