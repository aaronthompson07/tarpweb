<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$flash = '';
$error = '';
$canSubmit = employee_can_edit_portal($user);
$activeLoa = employee_active_loa($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        if ($action === 'submit') {
            submit_loa_request(
                $user,
                (string) ($_POST['start_date'] ?? ''),
                (string) ($_POST['end_date'] ?? ''),
                (string) ($_POST['reason'] ?? '')
            );
            $flash = 'LOA request submitted. Department Heads will review it in Admin.';
            audit_log('Submitted LOA', 'Submitted an LOA request from ' . (string) ($_POST['start_date'] ?? '') . ' to ' . (string) ($_POST['end_date'] ?? '') . '.');
        } elseif ($action === 'withdraw') {
            withdraw_loa_request($user, (int) ($_POST['request_id'] ?? 0));
            $flash = 'LOA request withdrawn.';
            audit_log('Withdrew LOA', 'Withdrew a pending LOA request.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
        $activeLoa = employee_active_loa($user);
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$requests = loa_requests_for_employee((int) $user['id']);

render_header('LOA', 'loa', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Leave of absence</p>
    <h1>Request an LOA</h1>
    <p class="lead">Submit a start date, end date, and reason. Department Heads review the request in Admin. An approved LOA pauses clock in, clock out, punch edits, commissions, voting, and psych for those dates.</p>
  </div>
</section>

<section class="section">
  <div class="wrap fto-top">
    <?php if ($canSubmit): ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="submit">
      <h2>Submit an LOA</h2>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
      <?php if ($activeLoa): ?>
        <p class="notice"><?= h(loa_restriction_message($user)) ?></p>
      <?php endif; ?>
      <div class="form-row">
        <label>Start date
          <input type="date" name="start_date" required value="<?= h((string) ($_POST['start_date'] ?? '')) ?>">
        </label>
        <label>End date
          <input type="date" name="end_date" required value="<?= h((string) ($_POST['end_date'] ?? '')) ?>">
        </label>
      </div>
      <label>Reason
        <textarea name="reason" required minlength="8" maxlength="2000" placeholder="Explain why you need this leave."><?= h((string) ($_POST['reason'] ?? '')) ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit">Submit LOA</button>
    </form>
    <?php else: ?>
    <div class="panel">
      <h2>View only</h2>
      <p class="muted">Medical Board can view LOA records in Admin. Requests stay with SAMC staff.</p>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="panel">
      <h2>Your LOA requests</h2>
      <?php if (!$requests): ?>
        <p class="muted">You have not submitted an LOA yet.</p>
      <?php else: ?>
        <div class="training-list">
          <?php foreach ($requests as $request): ?>
            <article class="training-card">
              <div class="staff-top">
                <strong><?= h(format_loa_day($request['start_date'])) ?> – <?= h(format_loa_day($request['end_date'])) ?></strong>
                <span class="duty-pill <?= ($request['status'] ?? '') === 'approved' ? 'on' : 'off' ?>">
                  <?= h(loa_status_label((string) $request['status'])) ?>
                </span>
              </div>
              <p><?= h($request['reason']) ?></p>
              <p class="muted">Submitted <?= h(format_stamp($request['submitted_at'] ?? null)) ?></p>
              <?php if (($request['status'] ?? '') === 'pending' && $canSubmit): ?>
                <form method="post" class="form fto-remove">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="withdraw">
                  <input type="hidden" name="request_id" value="<?= h((string) $request['id']) ?>">
                  <button class="btn btn-secondary" type="submit">Withdraw request</button>
                </form>
              <?php endif; ?>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php
render_footer();
