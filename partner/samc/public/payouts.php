<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$employeeId = (int) $user['id'];
$monthParam = (string) ($_GET['month'] ?? date('Y-m'));
$monthDate = DateTimeImmutable::createFromFormat('Y-m-d', $monthParam . '-01') ?: new DateTimeImmutable('first day of this month');
$monthKey = $monthDate->format('Y-m');
$prevMonth = $monthDate->modify('-1 month')->format('Y-m');
$nextMonth = $monthDate->modify('+1 month')->format('Y-m');
$bonus = employee_bonus_summary($employeeId, $monthKey);
$submissions = commission_submissions_for_month($employeeId, $monthKey);
$unpaidCommission = 0;
$paidCommission = 0;
foreach ($submissions as $submission) {
    if (!empty($submission['paid']) && !empty($submission['paid_at']) && str_starts_with((string) $submission['paid_at'], $monthKey)) {
        $paidCommission += (int) $submission['earned_cents'];
    } elseif (empty($submission['paid']) && str_starts_with((string) $submission['submitted_at'], $monthKey)) {
        $unpaidCommission += (int) $submission['earned_cents'];
    }
}
$bonusMonthClosed = bonus_month_is_closed($monthKey);
$bonusUnpaid = $bonusMonthClosed && (int) $bonus['bonus'] > 0 && empty($bonus['paid']);
$bonusStatus = 'None due';
if (!$bonusMonthClosed) {
    $bonusStatus = 'Month open';
} elseif ((int) $bonus['bonus'] > 0) {
    $bonusStatus = !empty($bonus['paid']) ? 'Paid' : 'Unpaid';
}

render_header('Payouts', 'payouts', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Payouts</p>
    <h1>Your bonus and commission</h1>
    <p class="lead">This page shows what you earned for the selected month and whether Department Heads have marked it paid.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head month-head">
      <div>
        <p class="eyebrow">Month view</p>
        <h2><?= h(format_month_label($monthKey)) ?></h2>
      </div>
      <div class="month-nav">
        <a class="btn btn-secondary" href="payouts.php?month=<?= h($prevMonth) ?>">Previous month</a>
        <a class="btn btn-secondary" href="payouts.php?month=<?= h($nextMonth) ?>">Next month</a>
      </div>
    </div>

    <div class="stat-row compact four">
      <div class="stat"><strong><?= h(format_bonus_amount((int) $bonus['bonus'])) ?></strong><span>Bonus this month</span></div>
      <div class="stat"><strong><?= h($bonusStatus) ?></strong><span>Bonus status</span></div>
      <div class="stat"><strong><?= h(format_commission_money($unpaidCommission)) ?></strong><span>Unpaid this month</span></div>
      <div class="stat"><strong><?= h(format_commission_money($paidCommission)) ?></strong><span>Paid this month</span></div>
    </div>

    <div class="panel payout-panel">
      <p class="eyebrow">Monthly bonus</p>
      <h2><?= h(format_bonus_amount((int) $bonus['bonus'])) ?></h2>
      <p class="muted"><?= h(number_format((float) $bonus['hours'], 2)) ?> hours and <?= h(number_format((float) $bonus['pt_hours'], 2)) ?> PT hours this month. A bonus needs at least <?= h(number_format((float) $bonus['min_hours'], 2)) ?> hours.</p>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Part</th>
              <th>Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Hours bonus</td>
              <td class="hours-cell"><?= h(format_bonus_amount((int) $bonus['hours_bonus'])) ?></td>
            </tr>
            <tr>
              <td>PT bonus</td>
              <td class="hours-cell"><?= h(format_bonus_amount((int) $bonus['pt_bonus'])) ?></td>
            </tr>
            <tr>
              <td>Employee of the Month</td>
              <td class="hours-cell"><?= h(format_bonus_amount((int) $bonus['eom_bonus'])) ?></td>
            </tr>
          </tbody>
        </table>
      </div>
      <?php if (!$bonusMonthClosed): ?>
        <p class="muted">This month is still open. The bonus can be paid after the month ends.</p>
      <?php elseif ((int) $bonus['bonus'] > 0): ?>
        <p><span class="pay-status <?= !empty($bonus['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($bonus['paid']) ? 'Paid' : 'Unpaid' ?></span>
          <?php if (!empty($bonus['paid']) && !empty($bonus['paid_at'])): ?>
            <span class="muted"> · <?= h(format_stamp((string) $bonus['paid_at'])) ?></span>
          <?php endif; ?>
        </p>
      <?php elseif (empty($bonus['meets_minimum'])): ?>
        <p class="muted">You are under the minimum hours, so no bonus is due yet.</p>
      <?php else: ?>
        <p class="muted">No bonus is due for this month yet.</p>
      <?php endif; ?>
    </div>

    <div class="section-head">
      <div>
        <p class="eyebrow">Commissions</p>
        <h2>Submitted or paid this month</h2>
      </div>
      <a class="btn btn-secondary" href="commissions.php">Open commissions</a>
    </div>
    <?php if (!$submissions): ?>
      <p class="empty-note">No commissions were submitted or paid this month.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Submitted</th>
              <th>Receipts</th>
              <th>Earned</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($submissions as $submission): ?>
              <tr>
                <td><a href="commissions.php?submission=<?= h((string) $submission['id']) ?>"><?= h(format_stamp((string) $submission['submitted_at'])) ?></a></td>
                <td><?= h((string) $submission['receipt_count']) ?></td>
                <td class="hours-cell"><?= h(format_commission_money((int) $submission['earned_cents'])) ?></td>
                <td>
                  <span class="pay-status <?= !empty($submission['paid']) ? 'paid' : 'unpaid' ?>"><?= !empty($submission['paid']) ? 'Paid' : 'Unpaid' ?></span>
                  <?php if (!empty($submission['paid']) && !empty($submission['paid_at'])): ?>
                    <div class="muted pay-when"><?= h(format_stamp((string) $submission['paid_at'])) ?></div>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
    <?php if ($bonusUnpaid || $unpaidCommission > 0): ?>
      <p class="muted">Unpaid amounts stay listed here until Department Heads mark them paid.</p>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
