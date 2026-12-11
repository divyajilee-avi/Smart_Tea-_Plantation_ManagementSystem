<?php
$pageTitle  = 'Credit & Advances';
$activePage = 'factory_credits';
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

    // ── Add Credit Item ───────────────────────────────────
    if ($action === 'add_credit') {
        $ownerId   = (int)($_POST['owner_id']          ?? 0);
        $itemName  = trim($_POST['item_name']           ?? '');
        $category  = trim($_POST['item_category']       ?? '');
        $qty       = (float)($_POST['quantity']         ?? 1);
        $unitPrice = (float)($_POST['unit_price']       ?? 0);
        $txDate    = $_POST['transaction_date']          ?? date('Y-m-d');
        $notes     = trim($_POST['notes']               ?? '');

        if (!$ownerId)   { flash('danger', 'Please select an owner.'); }
        elseif (!$itemName) { flash('danger', 'Item name is required.'); }
        elseif ($unitPrice <= 0) { flash('danger', 'Unit price must be greater than 0.'); }
        else {
            try {
                // total_price is GENERATED column — do NOT insert it
                dbExec(
                    "INSERT INTO owner_credit_items
                        (factory_id, owner_id, item_name, item_category,
                         quantity, unit_price, amount_paid, outstanding,
                         transaction_date, status, notes, created_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, 0, ?, ?, 'unpaid', ?, ?, NOW())",
                    [
                        $factId, $ownerId, $itemName, $category ?: null,
                        $qty, $unitPrice,
                        round($qty * $unitPrice, 2),  // outstanding = full amount initially
                        $txDate,
                        $notes ?: null,
                        $currentUser['id']
                    ]
                );
                logAudit('CREATE', 'owner_credit_items', 0,
                    "Credit item added: $itemName (owner $ownerId) Rs." . number_format($qty * $unitPrice, 2));
                flash('success', "Credit item \"$itemName\" added — " . lkr($qty * $unitPrice));
            } catch (Exception $e) {
                flash('danger', 'DB Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/credits.php?factory_id=' . $factId); exit();
    }

    // ── Pay Credit Item ───────────────────────────────────
    if ($action === 'pay_credit') {
        $creditId = (int)($_POST['credit_id']  ?? 0);
        $amount   = (float)($_POST['pay_amount'] ?? 0);

        if (!$creditId || $amount <= 0) {
            flash('danger', 'Credit item and payment amount required.');
        } else {
            try {
                $item = dbOne("SELECT * FROM owner_credit_items WHERE id=? AND factory_id=?", [$creditId, $factId]);
                if (!$item) throw new Exception('Credit item not found.');

                $newPaid  = (float)$item['amount_paid'] + $amount;
                // total_price is GENERATED: quantity * unit_price
                $totalVal = (float)$item['total_price'];
                $newOutst = max(0, $totalVal - $newPaid);
                $newSt    = $newOutst <= 0 ? 'paid' : 'partially_paid';

                dbExec(
                    "UPDATE owner_credit_items SET amount_paid=?, outstanding=?, status=? WHERE id=?",
                    [$newPaid, $newOutst, $newSt, $creditId]
                );
                logAudit('UPDATE', 'owner_credit_items', $creditId, "Credit payment " . lkr($amount));
                flash('success', 'Payment of ' . lkr($amount) . ' recorded.');
            } catch (Exception $e) {
                flash('danger', 'DB Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/credits.php?factory_id=' . $factId); exit();
    }

    // ── Issue Cash Advance ────────────────────────────────
    if ($action === 'issue_advance') {
        $ownerId = (int)($_POST['owner_id']       ?? 0);
        $amount  = (float)($_POST['advance_amount'] ?? 0);
        $date    = $_POST['advance_date']            ?? date('Y-m-d');
        $notes   = trim($_POST['advance_notes']      ?? '');

        if (!$ownerId)      { flash('danger', 'Please select an owner.'); }
        elseif ($amount <= 0) { flash('danger', 'Advance amount must be greater than 0.'); }
        else {
            try {
                $cnt    = (int)(dbOne("SELECT COUNT(*) AS c FROM owner_cash_advances WHERE factory_id=?", [$factId])['c'] ?? 0);
                $refNum = 'ADV-' . date('Y') . '-' . str_pad($cnt + 1, 3, '0', STR_PAD_LEFT);

                dbExec(
                    "INSERT INTO owner_cash_advances
                        (factory_id, owner_id, reference_no, advance_amount,
                         repaid_amount, outstanding, advance_date, status, notes, created_by, created_at)
                     VALUES (?, ?, ?, ?, 0, ?, ?, 'outstanding', ?, ?, NOW())",
                    [$factId, $ownerId, $refNum, $amount, $amount, $date, $notes ?: null, $currentUser['id']]
                );
                logAudit('CREATE', 'owner_cash_advances', 0,
                    "Cash advance issued $refNum: " . lkr($amount) . " to owner $ownerId");
                flash('success', "Advance issued: $refNum — " . lkr($amount));
            } catch (Exception $e) {
                flash('danger', 'DB Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/credits.php?factory_id=' . $factId . '?tab=advances'); exit();
    }

    // ── Repay Advance ─────────────────────────────────────
    if ($action === 'repay_advance') {
        $advId  = (int)($_POST['advance_id']  ?? 0);
        $amount = (float)($_POST['repay_amount'] ?? 0);

        if (!$advId || $amount <= 0) {
            flash('danger', 'Advance and repayment amount required.');
        } else {
            try {
                $adv = dbOne("SELECT * FROM owner_cash_advances WHERE id=? AND factory_id=?", [$advId, $factId]);
                if (!$adv) throw new Exception('Advance record not found.');

                $newRepaid = (float)$adv['repaid_amount'] + $amount;
                $newOutst  = max(0, (float)$adv['advance_amount'] - $newRepaid);
                $newSt     = $newOutst <= 0 ? 'fully_repaid' : 'partially_repaid';

                dbExec(
                    "UPDATE owner_cash_advances SET repaid_amount=?, outstanding=?, status=? WHERE id=?",
                    [$newRepaid, $newOutst, $newSt, $advId]
                );
                logAudit('UPDATE', 'owner_cash_advances', $advId, "Advance repayment " . lkr($amount));
                flash('success', 'Repayment of ' . lkr($amount) . ' recorded.');
            } catch (Exception $e) {
                flash('danger', 'DB Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/credits.php?factory_id=' . $factId . '?tab=advances'); exit();
    }
}

// ══════════════════════════════════════════════════════════
//  FETCH DATA
// ══════════════════════════════════════════════════════════
$creditItems = dbAll(
    "SELECT ci.*, u.name AS owner_name
     FROM owner_credit_items ci
     JOIN tea_owners own ON own.id = ci.owner_id
     JOIN users u ON u.id = own.user_id
     WHERE ci.factory_id = ?
     ORDER BY ci.transaction_date DESC",
    [$factId]
);

$advances = dbAll(
    "SELECT adv.*, u.name AS owner_name
     FROM owner_cash_advances adv
     JOIN tea_owners own ON own.id = adv.owner_id
     JOIN users u ON u.id = own.user_id
     WHERE adv.factory_id = ?
     ORDER BY adv.advance_date DESC",
    [$factId]
);

$ownersList = dbAll(
    "SELECT fo.owner_id, u.name, fo.owner_ref_number
     FROM factory_owner fo
     JOIN tea_owners to2 ON to2.id = fo.owner_id
     JOIN users u ON u.id = to2.user_id
     WHERE fo.factory_id = ? AND fo.status = 'active'
     ORDER BY u.name",
    [$factId]
);

// Summary totals — use correct schema column names
$totalCredits     = array_sum(array_column($creditItems, 'total_price'));
$outstandCredits  = array_sum(array_column($creditItems, 'outstanding'));
$totalAdvances    = array_sum(array_column($advances,    'advance_amount'));
$outstandAdvances = array_sum(array_column($advances,    'outstanding'));

$activeTab = $_GET['tab'] ?? 'credits';
?>

<!-- Page Header -->
<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-wallet2 text-success me-2"></i>Credit & Advances</h4>
    <p class="text-muted mb-0">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Manage credit purchases and cash advances for owners.
    </p>
  </div>
</div>

<?php showFlash(); ?>

<!-- Summary Stats -->
<div class="row g-3 mb-4">
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-blue"><i class="bi bi-credit-card"></i></div>
        <div>
          <div class="stat-value text-primary" style="font-size:1.1rem;"><?= lkr($totalCredits) ?></div>
          <div class="stat-label">Total Credits</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-orange"><i class="bi bi-exclamation-circle"></i></div>
        <div>
          <div class="stat-value text-warning" style="font-size:1.1rem;"><?= lkr($outstandCredits) ?></div>
          <div class="stat-label">Credit Outstanding</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-green"><i class="bi bi-cash-coin"></i></div>
        <div>
          <div class="stat-value text-green-dark" style="font-size:1.1rem;"><?= lkr($totalAdvances) ?></div>
          <div class="stat-label">Total Advances</div>
        </div>
      </div>
    </div>
  </div>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon icon-bg-red"><i class="bi bi-arrow-up-circle"></i></div>
        <div>
          <div class="stat-value text-danger" style="font-size:1.1rem;"><?= lkr($outstandAdvances) ?></div>
          <div class="stat-label">Advance Outstanding</div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Tabs -->
<ul class="nav nav-tabs mb-3">
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'credits' ? 'active' : '' ?>"
       href="?factory_id=<?= $factId ?>&tab=credits" id="tab-credits">
      <i class="bi bi-credit-card me-1"></i>Credit Items
      <span class="badge bg-primary ms-1"><?= count($creditItems) ?></span>
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link <?= $activeTab === 'advances' ? 'active' : '' ?>"
       href="?factory_id=<?= $factId ?>&tab=advances" id="tab-advances">
      <i class="bi bi-cash me-1"></i>Cash Advances
      <span class="badge bg-success ms-1"><?= count($advances) ?></span>
    </a>
  </li>
</ul>

<!-- ══ CREDIT ITEMS TAB ══ -->
<?php if ($activeTab === 'credits'): ?>
<div class="d-flex justify-content-end mb-3">
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addCreditModal">
    <i class="bi bi-plus-circle me-1"></i>Add Credit Item
  </button>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th>Date</th>
            <th>Owner</th>
            <th>Item</th>
            <th>Category</th>
            <th class="text-end">Qty</th>
            <th class="text-end">Unit Price</th>
            <th class="text-end">Total</th>
            <th class="text-end">Paid</th>
            <th class="text-end">Outstanding</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($creditItems)): ?>
          <tr><td colspan="11" class="text-center text-muted py-5">
            <i class="bi bi-credit-card fs-2 d-block mb-2 opacity-25"></i>No credit items yet.
            <br><small>Click "Add Credit Item" to add one.</small>
          </td></tr>
          <?php endif; ?>
          <?php foreach ($creditItems as $ci):
            $stColors = ['unpaid'=>'danger','partially_paid'=>'warning text-dark','paid'=>'success'];
            $stLabel  = ['unpaid'=>'Unpaid','partially_paid'=>'Partial','paid'=>'Paid'];
            $outstanding = (float)$ci['outstanding'];
            $totalPrice  = (float)$ci['total_price'];
          ?>
          <tr>
            <td class="small"><?= date('d M Y', strtotime($ci['transaction_date'])) ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($ci['owner_name']) ?></td>
            <td><?= htmlspecialchars($ci['item_name']) ?></td>
            <td class="small text-muted"><?= htmlspecialchars($ci['item_category'] ?? '—') ?></td>
            <td class="text-end"><?= number_format($ci['quantity'], 1) ?></td>
            <td class="text-end">Rs.<?= number_format($ci['unit_price'], 2) ?></td>
            <td class="text-end fw-bold">Rs.<?= number_format($totalPrice, 2) ?></td>
            <td class="text-end text-primary">Rs.<?= number_format($ci['amount_paid'], 2) ?></td>
            <td class="text-end fw-bold <?= $outstanding > 0 ? 'text-danger' : 'text-success' ?>">
              Rs.<?= number_format($outstanding, 2) ?>
            </td>
            <td>
              <span class="badge bg-<?= $stColors[$ci['status']] ?? 'secondary' ?>">
                <?= $stLabel[$ci['status']] ?? ucfirst($ci['status']) ?>
              </span>
            </td>
            <td>
              <?php if ($ci['status'] !== 'paid'): ?>
              <button class="btn btn-xs btn-outline-success"
                      onclick="openCreditPay(<?= $ci['id'] ?>, '<?= addslashes($ci['owner_name']) ?>', '<?= addslashes($ci['item_name']) ?>', <?= $outstanding ?>)">
                <i class="bi bi-cash me-1"></i>Pay
              </button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($creditItems)): ?>
        <tfoot class="table-light fw-semibold">
          <tr>
            <td colspan="6" class="text-end">Totals:</td>
            <td class="text-end">Rs.<?= number_format($totalCredits, 2) ?></td>
            <td class="text-end text-primary">Rs.<?= number_format(array_sum(array_column($creditItems,'amount_paid')), 2) ?></td>
            <td class="text-end text-danger">Rs.<?= number_format($outstandCredits, 2) ?></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>

<!-- ══ ADVANCES TAB ══ -->
<?php else: ?>
<div class="d-flex justify-content-end mb-3">
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#addAdvanceModal">
    <i class="bi bi-plus-circle me-1"></i>Issue Advance
  </button>
</div>

<div class="card">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover table-sm mb-0 align-middle">
        <thead class="table-light">
          <tr>
            <th>Date</th>
            <th>Owner</th>
            <th>Reference</th>
            <th class="text-end">Advance</th>
            <th class="text-end">Repaid</th>
            <th class="text-end">Outstanding</th>
            <th>Status</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($advances)): ?>
          <tr><td colspan="8" class="text-center text-muted py-5">
            <i class="bi bi-cash fs-2 d-block mb-2 opacity-25"></i>No cash advances issued yet.
            <br><small>Click "Issue Advance" to add one.</small>
          </td></tr>
          <?php endif; ?>
          <?php foreach ($advances as $adv):
            $stc = ['outstanding'=>'warning text-dark','partially_repaid'=>'info text-dark','fully_repaid'=>'success'];
            $stl = ['outstanding'=>'Outstanding','partially_repaid'=>'Partial','fully_repaid'=>'Fully Repaid'];
            $outstanding = (float)$adv['outstanding'];
          ?>
          <tr>
            <td class="small"><?= date('d M Y', strtotime($adv['advance_date'])) ?></td>
            <td class="fw-semibold"><?= htmlspecialchars($adv['owner_name']) ?></td>
            <td><span class="badge bg-secondary bg-opacity-75"><?= htmlspecialchars($adv['reference_no'] ?? '—') ?></span></td>
            <td class="text-end fw-bold">Rs.<?= number_format($adv['advance_amount'], 2) ?></td>
            <td class="text-end text-primary">Rs.<?= number_format($adv['repaid_amount'], 2) ?></td>
            <td class="text-end fw-bold <?= $outstanding > 0 ? 'text-danger' : 'text-success' ?>">
              Rs.<?= number_format($outstanding, 2) ?>
            </td>
            <td>
              <span class="badge bg-<?= $stc[$adv['status']] ?? 'secondary' ?>">
                <?= $stl[$adv['status']] ?? ucfirst(str_replace('_',' ',$adv['status'])) ?>
              </span>
            </td>
            <td>
              <?php if ($adv['status'] !== 'fully_repaid'): ?>
              <button class="btn btn-xs btn-outline-success"
                      onclick="openAdvRepay(<?= $adv['id'] ?>, '<?= addslashes($adv['owner_name']) ?>', '<?= $adv['reference_no'] ?>', <?= $outstanding ?>)">
                <i class="bi bi-arrow-return-left me-1"></i>Repay
              </button>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
        <?php if (!empty($advances)): ?>
        <tfoot class="table-light fw-semibold">
          <tr>
            <td colspan="3" class="text-end">Totals:</td>
            <td class="text-end">Rs.<?= number_format($totalAdvances, 2) ?></td>
            <td class="text-end text-primary">Rs.<?= number_format(array_sum(array_column($advances,'repaid_amount')), 2) ?></td>
            <td class="text-end text-danger">Rs.<?= number_format($outstandAdvances, 2) ?></td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
        <?php endif; ?>
      </table>
    </div>
  </div>
</div>
<?php endif; ?>

<!-- ══════════════════════════════════════
     MODALS
══════════════════════════════════════ -->

<!-- Add Credit Modal -->
<div class="modal fade" id="addCreditModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST" id="addCreditForm">
      <input type="hidden" name="action" value="add_credit">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-credit-card me-2"></i>Add Credit Item</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <!-- Owner -->
            <div class="col-12">
              <label class="form-label fw-semibold">Owner <span class="text-danger">*</span></label>
              <select name="owner_id" class="form-select" required>
                <option value="">— Select Owner —</option>
                <?php foreach ($ownersList as $ow): ?>
                <option value="<?= $ow['owner_id'] ?>">
                  <?= htmlspecialchars($ow['name']) ?>
                  <?php if ($ow['owner_ref_number']): ?>
                  (<?= htmlspecialchars($ow['owner_ref_number']) ?>)
                  <?php endif; ?>
                </option>
                <?php endforeach; ?>
              </select>
            </div>
            <!-- Item Name -->
            <div class="col-12">
              <label class="form-label fw-semibold">Item Name <span class="text-danger">*</span></label>
              <input type="text" name="item_name" class="form-control" required placeholder="e.g. Pruning Shears, Fertilizer Bag">
            </div>
            <!-- Category -->
            <div class="col-md-6">
              <label class="form-label fw-semibold">Category</label>
              <select name="item_category" class="form-select">
                <option value="">— Select —</option>
                <option value="Tools">Tools</option>
                <option value="Equipment">Equipment</option>
                <option value="Fertilizer">Fertilizer</option>
                <option value="Chemicals">Chemicals</option>
                <option value="Seeds">Seeds</option>
                <option value="Other">Other</option>
              </select>
            </div>
            <!-- Date -->
            <div class="col-md-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="transaction_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <!-- Quantity + Unit Price -->
            <div class="col-md-4">
              <label class="form-label fw-semibold">Quantity <span class="text-danger">*</span></label>
              <input type="number" name="quantity" id="creditQty" class="form-control"
                     min="0.01" step="0.01" value="1" required onchange="calcTotal()">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Unit Price (Rs.) <span class="text-danger">*</span></label>
              <input type="number" name="unit_price" id="creditPrice" class="form-control"
                     min="0.01" step="0.01" placeholder="0.00" required onchange="calcTotal()">
            </div>
            <div class="col-md-4">
              <label class="form-label fw-semibold">Total (Rs.)</label>
              <input type="text" id="creditTotal" class="form-control bg-light fw-bold text-success" readonly value="0.00">
            </div>
            <!-- Notes -->
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="notes" class="form-control" rows="2" placeholder="Optional notes..."></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success">
            <i class="bi bi-plus-circle me-1"></i>Add Credit Item
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Pay Credit Modal -->
<div class="modal fade" id="payCreditModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <form method="POST">
      <input type="hidden" name="action" value="pay_credit">
      <input type="hidden" name="credit_id" id="payCreditId">
      <div class="modal-content">
        <div class="modal-header border-0">
          <h6 class="modal-title"><i class="bi bi-cash text-success me-2"></i>Record Payment</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-1">Owner: <strong id="payCreditOwner"></strong></p>
          <p class="small text-muted mb-3">Item: <strong id="payCreditItem"></strong></p>
          <label class="form-label fw-semibold">Payment Amount (Rs.) <span class="text-danger">*</span></label>
          <input type="number" name="pay_amount" id="payCreditAmount" class="form-control"
                 min="0.01" step="0.01" required placeholder="0.00">
          <div class="form-text">Outstanding: <strong id="payCreditOutstanding" class="text-danger"></strong></div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check me-1"></i>Record</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Issue Advance Modal -->
<div class="modal fade" id="addAdvanceModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="issue_advance">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-cash-coin me-2"></i>Issue Cash Advance</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-12">
              <label class="form-label fw-semibold">Owner <span class="text-danger">*</span></label>
              <select name="owner_id" class="form-select" required>
                <option value="">— Select Owner —</option>
                <?php foreach ($ownersList as $ow): ?>
                <option value="<?= $ow['owner_id'] ?>"><?= htmlspecialchars($ow['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Advance Amount (Rs.) <span class="text-danger">*</span></label>
              <input type="number" name="advance_amount" class="form-control" min="1" step="0.01" required placeholder="0.00">
            </div>
            <div class="col-md-6">
              <label class="form-label fw-semibold">Date <span class="text-danger">*</span></label>
              <input type="date" name="advance_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-12">
              <label class="form-label fw-semibold">Notes</label>
              <textarea name="advance_notes" class="form-control" rows="2" placeholder="Reason for advance..."></textarea>
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success">
            <i class="bi bi-cash-coin me-1"></i>Issue Advance
          </button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Repay Advance Modal -->
<div class="modal fade" id="repayAdvanceModal" tabindex="-1">
  <div class="modal-dialog modal-sm">
    <form method="POST">
      <input type="hidden" name="action" value="repay_advance">
      <input type="hidden" name="advance_id" id="repayAdvId">
      <div class="modal-content">
        <div class="modal-header border-0">
          <h6 class="modal-title"><i class="bi bi-arrow-return-left text-success me-2"></i>Record Repayment</h6>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="small text-muted mb-1">Owner: <strong id="repayOwner"></strong></p>
          <p class="small text-muted mb-3">Reference: <strong id="repayRef"></strong></p>
          <label class="form-label fw-semibold">Repayment Amount (Rs.) <span class="text-danger">*</span></label>
          <input type="number" name="repay_amount" id="repayAmount" class="form-control"
                 min="0.01" step="0.01" required placeholder="0.00">
          <div class="form-text">Outstanding: <strong id="repayOutstanding" class="text-danger"></strong></div>
        </div>
        <div class="modal-footer border-0">
          <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success btn-sm"><i class="bi bi-check me-1"></i>Record</button>
        </div>
      </div>
    </form>
  </div>
</div>

<style>.btn-xs { padding:3px 8px; font-size:12px; }</style>

<script>
// Auto-calculate total in Add Credit modal
function calcTotal() {
  const qty   = parseFloat(document.getElementById('creditQty').value)   || 0;
  const price = parseFloat(document.getElementById('creditPrice').value) || 0;
  document.getElementById('creditTotal').value = 'Rs. ' + (qty * price).toLocaleString('en-LK', {minimumFractionDigits:2});
}

// Open credit pay modal
function openCreditPay(id, owner, item, outstanding) {
  document.getElementById('payCreditId').value          = id;
  document.getElementById('payCreditOwner').textContent = owner;
  document.getElementById('payCreditItem').textContent  = item;
  document.getElementById('payCreditAmount').max        = outstanding;
  document.getElementById('payCreditAmount').value      = '';
  document.getElementById('payCreditOutstanding').textContent = 'Rs. ' + outstanding.toLocaleString('en-LK', {minimumFractionDigits:2});
  new bootstrap.Modal(document.getElementById('payCreditModal')).show();
}

// Open advance repay modal
function openAdvRepay(id, owner, ref, outstanding) {
  document.getElementById('repayAdvId').value           = id;
  document.getElementById('repayOwner').textContent     = owner;
  document.getElementById('repayRef').textContent       = ref;
  document.getElementById('repayAmount').max            = outstanding;
  document.getElementById('repayAmount').value          = '';
  document.getElementById('repayOutstanding').textContent = 'Rs. ' + outstanding.toLocaleString('en-LK', {minimumFractionDigits:2});
  new bootstrap.Modal(document.getElementById('repayAdvanceModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
