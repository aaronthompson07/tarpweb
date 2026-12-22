<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$canSubmit = employee_can_edit_portal($user);
$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    try {
        reject_view_only_write($user);
        if ($action !== 'add_entry') {
            throw new RuntimeException('Unknown action.');
        }
        $saved = add_lottery_entry(
            $user,
            (string) ($_POST['receipt_id'] ?? ''),
            (string) ($_POST['player_name'] ?? ''),
            (string) ($_POST['phone'] ?? ''),
            (string) ($_POST['tickets'] ?? '')
        );
        $flash = 'Lottery entry saved for ' . $saved['player_name'] . ' with ' . $saved['tickets'] . ' ticket' . ($saved['tickets'] === 1 ? '' : 's') . '.';
        audit_log(
            'Added lottery entry',
            'Added lottery receipt ' . $saved['receipt_id'] . ' for ' . $saved['player_name'] . ' with ' . $saved['tickets'] . ' ticket' . ($saved['tickets'] === 1 ? '' : 's') . '.'
        );
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$totals = lottery_totals();
$myEntries = lottery_entries_for_employee((int) $user['id']);
$winner = lottery_current_winner();
$posted = $error !== '' ? $_POST : [];

render_header('Lottery', 'lottery', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Lottery</p>
    <h1>Enter lottery tickets</h1>
    <p class="lead">Record the receipt, player name, in-city phone number, and how many tickets they bought. Each ticket is <?= h(format_lottery_money(lottery_ticket_price())) ?>. Buying 5 tickets gives that player 5 chances in the draw.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="stat-row compact three">
      <div class="stat"><strong><?= h((string) $totals['entries']) ?></strong><span>Open receipts</span></div>
      <div class="stat"><strong><?= h((string) $totals['tickets']) ?></strong><span>Tickets in the draw</span></div>
      <div class="stat"><strong><?= h(format_lottery_money((int) $totals['amount'])) ?></strong><span>Ticket sales</span></div>
    </div>

    <?php if ($winner): ?>
      <div class="eom-banner lottery-banner">
        <p class="eyebrow">Current lottery winner</p>
        <h2><?= h($winner['player_name']) ?></h2>
        <p><?= h($winner['phone']) ?></p>
      </div>
    <?php endif; ?>

    <div class="fto-top lottery-layout">
      <?php if ($canSubmit): ?>
        <form class="panel form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="add_entry">
          <h2>Add a lottery receipt</h2>
          <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
          <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
          <label>Receipt ID
            <input type="text" name="receipt_id" required placeholder="LSA 496 909 120 79" value="<?= h((string) ($posted['receipt_id'] ?? '')) ?>">
          </label>
          <p class="muted">Receipt IDs must look like LSA 496 909 120 79.</p>
          <label>Player name
            <input type="text" name="player_name" required maxlength="120" value="<?= h((string) ($posted['player_name'] ?? '')) ?>">
          </label>
          <label>In-city phone number
            <input type="text" name="phone" required maxlength="30" placeholder="555-0100" value="<?= h((string) ($posted['phone'] ?? '')) ?>">
          </label>
          <label>Tickets purchased
            <input type="number" name="tickets" min="1" max="999" step="1" required value="<?= h((string) ($posted['tickets'] ?? '1')) ?>">
          </label>
          <p class="muted">Each ticket is <?= h(format_lottery_money(lottery_ticket_price())) ?>. The draw uses one chance for each ticket.</p>
          <button class="btn btn-primary" type="submit">Save lottery entry</button>
        </form>
      <?php else: ?>
        <div class="panel">
          <h2>View only</h2>
          <p class="muted">Medical Board can view the lottery. Ticket entry stays with Roxwood staff.</p>
          <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
          <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
        </div>
      <?php endif; ?>

      <section class="panel">
        <h2>Your lottery receipts</h2>
        <?php if (!$myEntries): ?>
          <p class="empty-note">You have not entered any lottery receipts for this draw.</p>
        <?php else: ?>
          <div class="table-wrap">
            <table class="punch-table">
              <thead>
                <tr>
                  <th>Receipt</th>
                  <th>Player</th>
                  <th>Phone</th>
                  <th>Tickets</th>
                  <th>Amount</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($myEntries as $entry): ?>
                  <tr>
                    <td><?= h($entry['receipt_id']) ?></td>
                    <td><?= h($entry['player_name']) ?></td>
                    <td><?= h($entry['phone']) ?></td>
                    <td><?= h((string) $entry['tickets']) ?></td>
                    <td><?= h(format_lottery_money((int) $entry['amount'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </div>
</section>
<?php
render_footer();
