<?php
$pageTitle  = 'Monthly Billing';
$activePage = 'billing';
require_once __DIR__ . '/../../includes/header.php';
requireRole('FactoryAdmin', 'Admin');

$factId = currentFactoryId() ?: (int)($_GET['factory_id'] ?? 0);
if (!$factId) { flash('danger', 'No factory selected.'); header('Location: ' . APP_URL . '/pages/dashboard/index.php'); exit(); }

$factory = dbOne("SELECT * FROM factories WHERE id=?", [$factId]);

// ── Handle POST ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // ── Generate Bill ────────────────────────────────────────
    if ($action === 'generate') {
        $ownerId   = (int)($_POST['owner_id'] ?? 0);
        $billMonth = (int)($_POST['bill_month'] ?? date('n'));
        $billYear  = (int)($_POST['bill_year']  ?? date('Y'));

        if (!$ownerId) { flash('danger', 'Please select an owner.'); }
        else {
            try {
                // Current rate
                $rateRow = dbOne("SELECT rate_per_kg FROM tea_rates WHERE factory_id=? AND effective_date<=? ORDER BY effective_date DESC LIMIT 1",
                    [$factId, "$billYear-$billMonth-28"]);
                $rate = (float)($rateRow['rate_per_kg'] ?? 0);

                // Delivery totals
                $delivTotals = dbOne(
                    "SELECT COALESCE(SUM(gross_weight_kg),0) AS gross, COALESCE(SUM(sack_weight_kg),0) AS sack,
                            COALESCE(SUM(other_deductions),0) AS other_d, COALESCE(SUM(net_weight_kg),0) AS net
                     FROM leaf_deliveries
                     WHERE factory_id=? AND owner_id=? AND MONTH(delivery_date)=? AND YEAR(delivery_date)=?",
                    [$factId, $ownerId, $billMonth, $billYear]
                );
                $netKg      = (float)($delivTotals['net'] ?? 0);
                $grossValue = $netKg * $rate;

                // Fertilizer deductions
                $fertRow = dbOne(
                    "SELECT COALESCE(SUM(total_price),0) AS total FROM fertilizer_distribution
                     WHERE factory_id=? AND owner_id=? AND MONTH(distribution_date)=? AND YEAR(distribution_date)=? AND deduct_from_bill=1",
                    [$factId, $ownerId, $billMonth, $billYear]
                );
                $fertDeduction = (float)($fertRow['total'] ?? 0);

                // Credit items deduction
                $creditRow = dbOne(
                    "SELECT COALESCE(SUM(outstanding_amount),0) AS total FROM owner_credit_items
                     WHERE factory_id=? AND owner_id=? AND status!='paid'",
                    [$factId, $ownerId]
                );
                $creditDeduction = (float)($creditRow['total'] ?? 0);

                // Advance adjustments
                $advRow = dbOne(
                    "SELECT COALESCE(SUM(outstanding_amount),0) AS total FROM owner_cash_advances
                     WHERE factory_id=? AND owner_id=? AND status!='fully_repaid'",
                    [$factId, $ownerId]
                );
                $advDeduction = (float)($advRow['total'] ?? 0);

                $totalDeductions = $fertDeduction + $creditDeduction + $advDeduction;
                $netPayable      = max(0, $grossValue - $totalDeductions);

                // Check existing bill
                $existing = dbOne("SELECT id FROM monthly_bills WHERE factory_id=? AND owner_id=? AND bill_month=? AND bill_year=?",
                    [$factId, $ownerId, $billMonth, $billYear]);

                if ($existing) {
                    dbExec(
                        "UPDATE monthly_bills SET net_weight_kg=?, rate_per_kg=?, gross_tea_value=?, fertilizer_deduction=?,
                         credit_deduction=?, advance_adjustment=?, other_deductions_lkr=0, net_payable=?, amount_paid=COALESCE(amount_paid,0),
                         outstanding_balance=net_payable-COALESCE(amount_paid,0), updated_at=NOW()
                         WHERE id=?",
                        [$netKg, $rate, $grossValue, $fertDeduction, $creditDeduction, $advDeduction, $netPayable, $existing['id']]
                    );
                    $billId = $existing['id'];
                    logAudit('UPDATE', 'monthly_bills', $billId, "Regenerated bill for owner $ownerId month $billMonth/$billYear");
                    flash('success', 'Bill regenerated successfully.');
                } else {
                    $billId = dbExec(
                        "INSERT INTO monthly_bills (factory_id, owner_id, bill_month, bill_year, net_weight_kg, rate_per_kg,
                         gross_tea_value, fertilizer_deduction, credit_deduction, advance_adjustment, other_deductions_lkr,
                         net_payable, amount_paid, outstanding_balance, payment_status, generated_by, generated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?, 'pending', ?, NOW())",
                        [$factId, $ownerId, $billMonth, $billYear, $netKg, $rate, $grossValue,
                         $fertDeduction, $creditDeduction, $advDeduction, $netPayable, $netPayable, $currentUser['id']]
                    );
                    logAudit('CREATE', 'monthly_bills', $billId, "Generated bill for owner $ownerId month $billMonth/$billYear");
                    flash('success', 'Bill generated. Net payable: ' . lkr($netPayable));
                }
            } catch (Exception $e) {
                flash('danger', 'Error generating bill: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/billing.php?factory_id=' . $factId);
        exit();
    }

    // ── Finalize Bill ────────────────────────────────────────
    if ($action === 'finalize') {
        $billId = (int)($_POST['bill_id'] ?? 0);
        dbExec("UPDATE monthly_bills SET is_finalized=1, finalized_by=?, finalized_at=NOW() WHERE id=? AND factory_id=?",
               [$currentUser['id'], $billId, $factId]);
        logAudit('UPDATE', 'monthly_bills', $billId, "Finalized bill #$billId");
        flash('success', 'Bill finalized successfully.');
        header('Location: ' . APP_URL . '/pages/factory/billing.php?factory_id=' . $factId);
        exit();
    }

    // ── Record Payment ───────────────────────────────────────
    if ($action === 'record_payment') {
        $billId   = (int)($_POST['bill_id'] ?? 0);
        $amount   = (float)($_POST['payment_amount'] ?? 0);
        $method   = $_POST['payment_method'] ?? 'cash';
        $ref      = trim($_POST['reference'] ?? '');
        $pDate    = $_POST['payment_date'] ?? date('Y-m-d');
        $notes    = trim($_POST['payment_notes'] ?? '');

        if (!$billId || $amount <= 0) { flash('danger', 'Valid bill and payment amount required.'); }
        else {
            try {
                $bill = dbOne("SELECT * FROM monthly_bills WHERE id=? AND factory_id=?", [$billId, $factId]);
                if (!$bill) throw new Exception('Bill not found.');

                $newPaid  = (float)$bill['amount_paid'] + $amount;
                $newOutst = max(0, (float)$bill['net_payable'] - $newPaid);
                $newSt    = $newOutst <= 0 ? 'paid' : ($newPaid > 0 ? 'partially_paid' : 'pending');

                dbExec(
                    "INSERT INTO payments (factory_id, owner_id, bill_id, amount, payment_date, payment_method, reference_number, notes, recorded_by, created_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())",
                    [$factId, $bill['owner_id'], $billId, $amount, $pDate, $method, $ref, $notes, $currentUser['id']]
                );
                dbExec("UPDATE monthly_bills SET amount_paid=?, outstanding_balance=?, payment_status=? WHERE id=?",
                       [$newPaid, $newOutst, $newSt, $billId]);

                logAudit('CREATE', 'payments', $billId, "Recorded payment " . lkr($amount) . " for bill #$billId");
                flash('success', 'Payment of ' . lkr($amount) . ' recorded successfully.');
            } catch (Exception $e) {
                flash('danger', 'Error: ' . $e->getMessage());
            }
        }
        header('Location: ' . APP_URL . '/pages/factory/billing.php?factory_id=' . $factId);
        exit();
    }
}

// ── Filters ──────────────────────────────────────────────────
$filterYear  = (int)($_GET['year']  ?? date('Y'));
$filterMonth = (int)($_GET['month'] ?? 0);

$billParams = [$factId];
$billFilter = '';
if ($filterMonth) { $billFilter .= ' AND mb.bill_month=?'; $billParams[] = $filterMonth; }
if ($filterYear)  { $billFilter .= ' AND mb.bill_year=?';  $billParams[] = $filterYear;  }

$bills = dbAll(
    "SELECT mb.*, u.name AS owner_name
     FROM monthly_bills mb
     JOIN tea_owners own ON own.id=mb.owner_id
     JOIN users u ON u.id=own.user_id
     WHERE mb.factory_id=? $billFilter
     ORDER BY mb.bill_year DESC, mb.bill_month DESC",
    $billParams
);

// Stats
$totalBills    = count($bills);
$pendingBills  = count(array_filter($bills, fn($b) => $b['payment_status'] === 'pending'));
$partialBills  = count(array_filter($bills, fn($b) => $b['payment_status'] === 'partially_paid'));
$paidBills     = count(array_filter($bills, fn($b) => $b['payment_status'] === 'paid'));

// Owners list for modal
$ownersList = dbAll(
    "SELECT fo.owner_id, u.name, fo.owner_ref_number
     FROM factory_owner fo JOIN tea_owners to2 ON to2.id=fo.owner_id JOIN users u ON u.id=to2.user_id
     WHERE fo.factory_id=? AND fo.status='active' ORDER BY u.name",
    [$factId]
);

$months = ['January','February','March','April','May','June','July','August','September','October','November','December'];
?>

<div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h4><i class="bi bi-file-earmark-text me-2 text-success"></i>Monthly Billing</h4>
    <p class="text-muted">
      <span class="badge bg-success bg-opacity-75"><?= htmlspecialchars($factory['name'] ?? '') ?></span>
      Generate and manage monthly bills for tea owners.
    </p>
  </div>
  <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#generateBillModal">
    <i class="bi bi-plus-lg me-1"></i>Generate Bill
  </button>
</div>

<?php showFlash(); ?>

<!-- Stats -->
<div class="row g-3 mb-4">
  <?php foreach ([
    ['Total Bills',      $totalBills,   'bi-file-text',         'icon-bg-green',  'text-green-dark'],
    ['Pending',          $pendingBills, 'bi-hourglass-split',   'icon-bg-orange', 'text-warning'],
    ['Partially Paid',   $partialBills, 'bi-pie-chart',         'icon-bg-blue',   'text-primary'],
    ['Fully Paid',       $paidBills,    'bi-check-circle-fill', 'icon-bg-teal',   ''],
  ] as [$label,$val,$icon,$bg,$tc]): ?>
  <div class="col-6 col-md-3">
    <div class="card stat-card p-3">
      <div class="d-flex align-items-center gap-3">
        <div class="stat-icon <?= $bg ?>"><i class="bi <?= $icon ?>"></i></div>
        <div>
          <div class="stat-value <?= $tc ?>"><?= $val ?></div>
          <div class="stat-label"><?= $label ?></div>
        </div>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filters -->
<div class="card mb-3">
  <div class="card-body py-2">
    <form method="GET" class="row g-2 align-items-end">
      <input type="hidden" name="factory_id" value="<?= $factId ?>">
      <div class="col-auto">
        <label class="form-label small mb-1">Month</label>
        <select name="month" class="form-select form-select-sm">
          <option value="">All Months</option>
          <?php foreach ($months as $i => $mn): ?>
          <option value="<?= $i+1 ?>" <?= $filterMonth==$i+1?'selected':'' ?>><?= $mn ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-auto">
        <label class="form-label small mb-1">Year</label>
        <select name="year" class="form-select form-select-sm">
          <?php for ($y = date('Y'); $y >= date('Y')-3; $y--): ?>
          <option value="<?= $y ?>" <?= $filterYear==$y?'selected':'' ?>><?= $y ?></option>
          <?php endfor; ?>
        </select>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-funnel me-1"></i>Filter</button>
        <a href="?factory_id=<?= $factId ?>" class="btn btn-sm btn-outline-secondary">Reset</a>
      </div>
    </form>
  </div>
</div>

<!-- Bills Table -->
<div class="card">
  <div class="card-header"><i class="bi bi-table me-2"></i>Bills</div>
  <div class="table-responsive">
    <table class="table table-hover mb-0">
      <thead class="table-light">
        <tr>
          <th>Month/Year</th>
          <th>Owner</th>
          <th class="text-end">Net Wt (kg)</th>
          <th class="text-end">Rate</th>
          <th class="text-end">Gross Value</th>
          <th class="text-end">Deductions</th>
          <th class="text-end">Net Payable</th>
          <th class="text-end">Paid</th>
          <th class="text-end">Outstanding</th>
          <th>Status</th>
          <th class="text-end">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($bills)): ?>
        <tr><td colspan="11" class="text-center text-muted py-4">No bills found.</td></tr>
        <?php endif; ?>
        <?php foreach ($bills as $b):
          $totalDed = $b['fertilizer_deduction'] + $b['credit_deduction'] + $b['advance_adjustment'] + $b['other_deductions_lkr'];
          $stColors = ['pending'=>'warning text-dark','partially_paid'=>'info text-dark','paid'=>'success'];
          $stColor  = $stColors[$b['payment_status']] ?? 'secondary';
        ?>
        <tr>
          <td class="fw-semibold"><?= $months[$b['bill_month']-1] ?> <?= $b['bill_year'] ?></td>
          <td><?= htmlspecialchars($b['owner_name']) ?></td>
          <td class="text-end"><?= number_format($b['net_weight_kg'], 2) ?></td>
          <td class="text-end"><?= lkr($b['rate_per_kg']) ?></td>
          <td class="text-end"><?= lkr($b['gross_tea_value']) ?></td>
          <td class="text-end text-danger"><?= lkr($totalDed) ?></td>
          <td class="text-end fw-bold text-success"><?= lkr($b['net_payable']) ?></td>
          <td class="text-end text-primary"><?= lkr($b['amount_paid']) ?></td>
          <td class="text-end <?= $b['outstanding_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
            <?= lkr($b['outstanding_balance']) ?>
          </td>
          <td><span class="badge bg-<?= $stColor ?>"><?= ucfirst(str_replace('_',' ',$b['payment_status'])) ?></span>
            <?php if ($b['is_finalized']): ?><span class="badge bg-dark ms-1" style="font-size:10px;">Finalized</span><?php endif; ?>
          </td>
          <td class="text-end">
            <div class="d-flex gap-1 justify-content-end">
              <?php if (!$b['is_finalized']): ?>
              <form method="POST" class="d-inline">
                <input type="hidden" name="action" value="finalize">
                <input type="hidden" name="bill_id" value="<?= $b['id'] ?>">
                <button type="submit" class="btn btn-xs btn-outline-dark"
                        onclick="return confirm('Finalize this bill? It cannot be edited after.')" title="Finalize">
                  <i class="bi bi-lock"></i>
                </button>
              </form>
              <?php endif; ?>
              <?php if ($b['payment_status'] !== 'paid'): ?>
              <button class="btn btn-xs btn-outline-success"
                      onclick="openPayModal(<?= $b['id'] ?>, '<?= htmlspecialchars($b['owner_name']) ?>', <?= $b['outstanding_balance'] ?>)"
                      title="Record Payment">
                <i class="bi bi-cash"></i>
              </button>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>

<!-- ═══ Generate Bill Modal ═══ -->
<div class="modal fade" id="generateBillModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="generate">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-file-earmark-text me-2"></i>Generate Bill</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="mb-3">
            <label class="form-label">Owner <span class="text-danger">*</span></label>
            <select name="owner_id" class="form-select" required>
              <option value="">Select Owner</option>
              <?php foreach ($ownersList as $ow): ?>
              <option value="<?= $ow['owner_id'] ?>"><?= htmlspecialchars($ow['name']) ?> (<?= htmlspecialchars($ow['owner_ref_number'] ?? '') ?>)</option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">Month</label>
              <select name="bill_month" class="form-select">
                <?php foreach ($months as $i => $mn): ?>
                <option value="<?= $i+1 ?>" <?= (date('n') == $i+1) ? 'selected' : '' ?>><?= $mn ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label">Year</label>
              <select name="bill_year" class="form-select">
                <?php for ($y = date('Y'); $y >= date('Y')-2; $y--): ?>
                <option value="<?= $y ?>"><?= $y ?></option>
                <?php endfor; ?>
              </select>
            </div>
          </div>
          <div class="alert alert-info mt-3 small">
            <i class="bi bi-info-circle me-1"></i>
            Existing bill for the same owner/month/year will be recalculated.
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-calculator me-1"></i>Generate</button>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- ═══ Record Payment Modal ═══ -->
<div class="modal fade" id="paymentModal" tabindex="-1">
  <div class="modal-dialog">
    <form method="POST">
      <input type="hidden" name="action" value="record_payment">
      <input type="hidden" name="bill_id" id="pay_bill_id">
      <div class="modal-content">
        <div class="modal-header" style="background:linear-gradient(135deg,#1b4332,#2d6a4f);color:#fff;">
          <h5 class="modal-title"><i class="bi bi-cash me-2"></i>Record Payment</h5>
          <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <p class="text-muted small mb-3">Owner: <strong id="pay_owner_name"></strong> | Outstanding: <strong id="pay_outstanding" class="text-danger"></strong></p>
          <div class="row g-3">
            <div class="col-md-6">
              <label class="form-label">Amount (Rs.) <span class="text-danger">*</span></label>
              <input type="number" name="payment_amount" id="pay_amount" class="form-control" min="0.01" step="0.01" required>
            </div>
            <div class="col-md-6">
              <label class="form-label">Payment Date</label>
              <input type="date" name="payment_date" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Method</label>
              <select name="payment_method" class="form-select">
                <option value="cash">Cash</option>
                <option value="bank_transfer">Bank Transfer</option>
                <option value="cheque">Cheque</option>
              </select>
            </div>
            <div class="col-md-6">
              <label class="form-label">Reference</label>
              <input type="text" name="reference" class="form-control" placeholder="Cheque/Transfer ref">
            </div>
            <div class="col-12">
              <label class="form-label">Notes</label>
              <input type="text" name="payment_notes" class="form-control" placeholder="Optional notes">
            </div>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" class="btn btn-success"><i class="bi bi-check me-1"></i>Record Payment</button>
        </div>
      </div>
    </form>
  </div>
</div>

<script>
function openPayModal(billId, ownerName, outstanding) {
  document.getElementById('pay_bill_id').value      = billId;
  document.getElementById('pay_owner_name').textContent   = ownerName;
  document.getElementById('pay_outstanding').textContent  = 'Rs. ' + parseFloat(outstanding).toFixed(2);
  document.getElementById('pay_amount').value        = parseFloat(outstanding).toFixed(2);
  new bootstrap.Modal(document.getElementById('paymentModal')).show();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
