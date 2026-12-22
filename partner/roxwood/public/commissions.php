<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$onLoa = employee_on_loa($user);
$canSubmit = employee_can_edit_portal($user) && !$onLoa;
$flash = '';
$error = '';
$employeeId = (int) $user['id'];
$receiptRowId = (int) ($_GET['receipt'] ?? 0);
$submissionId = (int) ($_GET['submission'] ?? 0);
$editingReceipt = $receiptRowId > 0 ? commission_receipt_by_row($receiptRowId) : null;
if ($editingReceipt && ($editingReceipt['employee_id'] !== $employeeId || $editingReceipt['status'] !== 'draft')) {
    $editingReceipt = null;
    $receiptRowId = 0;
}
$viewSubmission = $submissionId > 0 ? commission_submission_by_id($submissionId) : null;
if ($viewSubmission && (int) $viewSubmission['employee_id'] !== $employeeId) {
    $viewSubmission = null;
    $submissionId = 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        reject_view_only_write($user);
        reject_active_loa($user);
        if ($action === 'save_receipt') {
            $receiptRowId = (int) ($_POST['receipt_row_id'] ?? 0);
            save_commission_draft(
                $employeeId,
                (string) ($_POST['receipt_id'] ?? ''),
                (string) ($_POST['discount_percent'] ?? '0'),
                is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [],
                $receiptRowId
            );
            $flash = $receiptRowId > 0 ? 'Receipt updated.' : 'Receipt added to this commission.';
            audit_log($receiptRowId > 0 ? 'Updated commission receipt' : 'Added commission receipt', trim((string) ($_POST['receipt_id'] ?? '')) !== '' ? 'Receipt ' . trim((string) ($_POST['receipt_id'] ?? '')) . '.' : 'Saved a commission receipt.');
            $editingReceipt = null;
            $receiptRowId = 0;
        } elseif ($action === 'delete_receipt') {
            delete_commission_draft($employeeId, (int) ($_POST['receipt_row_id'] ?? 0));
            $flash = 'Draft receipt removed.';
            audit_log('Removed commission receipt', 'Removed a draft commission receipt.');
            $editingReceipt = null;
            $receiptRowId = 0;
        } elseif ($action === 'submit_commission') {
            $submitted = submit_commission_drafts($employeeId);
            audit_log(
                'Submitted commission',
                'Submitted commission #' . (int) ($submitted['id'] ?? 0) . ' for ' . format_commission_money((int) ($submitted['earned_cents'] ?? 0)) . '.'
            );
            header('Location: commissions.php?submission=' . (int) ($submitted['id'] ?? 0) . '&submitted=1');
            exit;
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
        $receiptRowId = (int) ($_POST['receipt_row_id'] ?? $receiptRowId);
        if ($action === 'save_receipt' && $receiptRowId > 0) {
            $editingReceipt = commission_receipt_by_row($receiptRowId);
        }
    }
}

if (!empty($_GET['submitted'])) {
    $flash = 'Commission submitted.';
}

$items = commission_items_all(true);
$drafts = commission_draft_receipts($employeeId);
$draftTotals = commission_draft_totals($drafts);
$past = commission_submissions_all($employeeId);
$percent = commission_percent();
$quantities = [];
foreach ($items as $item) {
    $quantities[$item['id']] = 0;
}
if ($editingReceipt) {
    foreach ($editingReceipt['items'] as $line) {
        $quantities[$line['item_id']] = $line['quantity'];
    }
}
if ($error !== '' && (string) ($_POST['action'] ?? '') === 'save_receipt') {
    foreach ($items as $item) {
        $quantities[$item['id']] = (int) ($_POST['qty'][$item['id']] ?? 0);
    }
}

render_header('Commissions', 'commissions', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Commissions</p>
    <h1>Receipts and payout</h1>
    <p class="lead">Add each receipt, keep building the batch, then submit them together. Commission is <?= h(format_commission_percent($percent)) ?> of commissionable sales after the receipt discount.</p>
  </div>
</section>

<section class="section">
  <div class="wrap commission-stack">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    <?php if ($onLoa): ?><p class="notice"><?= h(loa_restriction_message($user)) ?></p><?php endif; ?>

    <?php if ($viewSubmission): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Submitted commission</p>
          <h2><?= h(format_stamp($viewSubmission['submitted_at'])) ?></h2>
        </div>
        <a class="btn btn-secondary" href="commissions.php">Back to commissions</a>
      </div>
      <div class="stat-row compact three">
        <div class="stat"><strong><?= h((string) $viewSubmission['receipt_count']) ?></strong><span>Receipts</span></div>
        <div class="stat"><strong><?= h(format_commission_money((int) $viewSubmission['sales_cents'])) ?></strong><span>Sales after discount</span></div>
        <div class="stat"><strong><?= h(format_commission_money((int) $viewSubmission['earned_cents'])) ?></strong><span>Commission earned</span></div>
      </div>
      <p class="muted">Commission rate on this submission: <?= h(format_commission_percent((float) $viewSubmission['commission_percent'])) ?>.</p>
      <p class="pay-status <?= !empty($viewSubmission['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($viewSubmission['paid']) ? 'Paid' : 'Unpaid' ?><?= !empty($viewSubmission['paid']) && !empty($viewSubmission['paid_at']) ? ' · ' . h(format_stamp((string) $viewSubmission['paid_at'])) : '' ?></p>
      <?php foreach ($viewSubmission['receipts'] as $receipt): ?>
        <section class="panel commission-receipt">
          <div class="section-head">
            <div>
              <h2><?= h($receipt['receipt_id']) ?></h2>
              <p class="muted">Discount <?= h(format_commission_percent((float) $receipt['discount_percent'])) ?></p>
            </div>
            <p class="hours-cell"><?= h(format_commission_money((int) $receipt['earned_cents'])) ?></p>
          </div>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Qty</th>
                  <th>Price</th>
                  <th>Line total</th>
                  <th>Commission</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($receipt['items'] as $line): ?>
                  <tr>
                    <td><?= h($line['item_name']) ?></td>
                    <td><?= h((string) $line['quantity']) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $line['unit_price_cents'])) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $line['line_cents'])) ?></td>
                    <td><?= !empty($line['earns_commission']) ? 'Yes' : 'No' ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <p class="muted">Sales after discount <?= h(format_commission_money((int) $receipt['sales_cents'])) ?> · Commissionable <?= h(format_commission_money((int) $receipt['commissionable_cents'])) ?></p>
        </section>
      <?php endforeach; ?>
    <?php else: ?>
      <?php if ($canSubmit): ?>
        <form class="panel form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="save_receipt">
          <input type="hidden" name="receipt_row_id" value="<?= h((string) ($editingReceipt['id'] ?? 0)) ?>">
          <h2><?= $editingReceipt ? 'Edit receipt' : 'Add a receipt' ?></h2>
          <p class="muted">Receipt IDs must look like LSA 496 909 120 79. The discount starts at 0% and applies to the whole receipt.</p>
          <div class="form-row">
            <label>Receipt ID
              <input type="text" name="receipt_id" required placeholder="LSA 496 909 120 79" value="<?= h($error !== '' && (string) ($_POST['action'] ?? '') === 'save_receipt' ? (string) ($_POST['receipt_id'] ?? '') : (string) ($editingReceipt['receipt_id'] ?? '')) ?>">
            </label>
            <label>Global discount %
              <input type="number" name="discount_percent" min="0" max="100" step="0.01" required value="<?= h($error !== '' && (string) ($_POST['action'] ?? '') === 'save_receipt' ? (string) ($_POST['discount_percent'] ?? '0') : rtrim(rtrim(number_format((float) ($editingReceipt['discount_percent'] ?? 0), 2, '.', ''), '0'), '.')) ?>">
            </label>
          </div>
          <div class="table-wrap">
            <table class="punch-table commission-item-table">
              <thead>
                <tr>
                  <th>Item</th>
                  <th>Price</th>
                  <th>Commission</th>
                  <th>Quantity</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($items as $item): ?>
                  <tr>
                    <td><?= h($item['name']) ?></td>
                    <td class="hours-cell"><?= h(format_commission_money((int) $item['price_cents'])) ?></td>
                    <td><?= !empty($item['earns_commission']) ? 'Yes' : 'No' ?></td>
                    <td>
                      <input type="number" name="qty[<?= h((string) $item['id']) ?>]" min="0" max="999" step="1" value="<?= h((string) ($quantities[$item['id']] ?? 0)) ?>" aria-label="Quantity for <?= h($item['name']) ?>">
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="hero-actions">
            <button class="btn btn-primary" type="submit"><?= $editingReceipt ? 'Save receipt' : 'Add receipt' ?></button>
            <?php if ($editingReceipt): ?>
              <a class="btn btn-secondary" href="commissions.php">Cancel edit</a>
            <?php endif; ?>
          </div>
        </form>
      <?php elseif ($onLoa): ?>
        <p class="muted">Commission receipts are paused while your approved LOA is active.</p>
      <?php else: ?>
        <p class="muted">Medical Board can view commission records. Staff submit receipts from this page.</p>
      <?php endif; ?>

      <div class="section-head">
        <div>
          <p class="eyebrow">Current batch</p>
          <h2>Receipts waiting to submit</h2>
        </div>
      </div>
      <div class="stat-row compact three">
        <div class="stat"><strong><?= h((string) $draftTotals['count']) ?></strong><span>Receipts</span></div>
        <div class="stat"><strong><?= h(format_commission_money((int) $draftTotals['sales_cents'])) ?></strong><span>Sales after discount</span></div>
        <div class="stat"><strong><?= h(format_commission_money((int) $draftTotals['earned_cents'])) ?></strong><span>Estimated commission</span></div>
      </div>
      <?php if (!$drafts): ?>
        <p class="empty-note">No receipts have been added to this commission yet.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="punch-table">
            <thead>
              <tr>
                <th>Receipt ID</th>
                <th>Discount</th>
                <th>Items</th>
                <th>Sales</th>
                <th>Commission</th>
                <th>Action</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($drafts as $receipt): ?>
                <tr>
                  <td><?= h($receipt['receipt_id']) ?></td>
                  <td><?= h(format_commission_percent((float) $receipt['discount_percent'])) ?></td>
                  <td>
                    <?php foreach ($receipt['items'] as $index => $line): ?>
                      <?= $index > 0 ? ', ' : '' ?><?= h($line['item_name']) ?> × <?= h((string) $line['quantity']) ?>
                    <?php endforeach; ?>
                  </td>
                  <td class="hours-cell"><?= h(format_commission_money((int) $receipt['sales_cents'])) ?></td>
                  <td class="hours-cell"><?= h(format_commission_money((int) $receipt['earned_cents'])) ?></td>
                  <td>
                    <?php if ($canSubmit): ?>
                      <a class="btn btn-secondary edit-toggle" href="commissions.php?receipt=<?= h((string) $receipt['id']) ?>">Edit</a>
                      <form method="post" class="commission-inline-form">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="delete_receipt">
                        <input type="hidden" name="receipt_row_id" value="<?= h((string) $receipt['id']) ?>">
                        <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                      </form>
                    <?php else: ?>
                      <span class="muted">View only</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($canSubmit): ?>
          <form method="post" class="commission-submit">
            <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
            <input type="hidden" name="action" value="submit_commission">
            <button class="btn btn-primary" type="submit">Submit all receipts</button>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <div class="section-head">
        <div>
          <p class="eyebrow">History</p>
          <h2>Past submitted commissions</h2>
        </div>
      </div>
      <?php if (!$past): ?>
        <p class="empty-note">No commissions have been submitted yet.</p>
      <?php else: ?>
        <div class="table-wrap">
          <table class="punch-table">
            <thead>
              <tr>
                <th>Submitted</th>
                <th>Receipts</th>
                <th>Sales</th>
                <th>Commission earned</th>
                <th>Status</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($past as $submission): ?>
                <tr>
                  <td><a href="commissions.php?submission=<?= h((string) $submission['id']) ?>"><?= h(format_stamp($submission['submitted_at'])) ?></a></td>
                  <td><?= h((string) $submission['receipt_count']) ?></td>
                  <td class="hours-cell"><?= h(format_commission_money((int) $submission['sales_cents'])) ?></td>
                  <td class="hours-cell"><?= h(format_commission_money((int) $submission['earned_cents'])) ?></td>
                  <td><span class="pay-status <?= !empty($submission['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($submission['paid']) ? 'Paid' : 'Unpaid' ?></span></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
