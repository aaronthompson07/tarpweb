<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_fto_signoff_view();
$isFto = employee_is_fto($user);
$tracks = fto_tracks();
$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        $applicationId = (string) ($_POST['application_id'] ?? '');
        $application = fto_application_by_id($applicationId);
        if ($application === null) {
            throw new RuntimeException('That certification request was not found.');
        }
        $traineeLog = employee_by_id((int) $application['employee_id']);
        if ($action === 'claim') {
            claim_fto_application($applicationId, $user);
            $flash = 'You claimed this FTO record.';
            audit_log('Claimed FTO record', 'Claimed the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' record for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'release') {
            release_fto_application($applicationId, $user);
            $flash = 'FTO record released.';
            audit_log('Released FTO record', 'Released the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' record for ' . audit_staff_label($traineeLog) . '.');
        } elseif ($action === 'withdraw') {
            if (!employee_can_remove_fto_application($user, $application)) {
                throw new RuntimeException('You cannot remove this certification request.');
            }
            if (empty($_POST['confirm_remove'])) {
                throw new RuntimeException('Confirm that you want to remove this certification request.');
            }
            withdraw_fto_application($applicationId);
            $flash = 'FTO submission removed.';
            audit_log('Removed FTO submission', 'Removed the ' . (string) ($tracks[$application['track']] ?? $application['track']) . ' request for ' . audit_staff_label($traineeLog) . '.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$board = array_values(array_filter(
    fto_applications(),
    static fn(array $application): bool => ($application['status'] ?? '') !== 'withdrawn'
));
usort($board, static fn(array $a, array $b): int => strcmp((string) ($b['submitted_at'] ?? ''), (string) ($a['submitted_at'] ?? '')));

render_header('FTO', 'fto', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Field training</p>
    <h1>FTO sign-off</h1>
    <p class="lead">Review submitted certification requests and sign off each required demonstration.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div>
        <p class="eyebrow">Trainee board</p>
        <h2>Submitted requests</h2>
      </div>
      <p><?php
        if ($isFto) {
            echo 'You can claim a trainee, open the record, add training notes, sign off demonstrated items, or remove a submission.';
        } elseif (employee_is_high_command($user)) {
            echo 'Department Heads can review requests, add training notes, release a claimed trainer, and remove submissions. Sign-offs stay with current FTOs.';
        } else {
            echo 'Medical Board can review requests and checklists. Sign-offs stay with current FTOs.';
        }
      ?></p>
    </div>
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$board): ?>
      <p class="empty-note">No certification requests have been submitted yet.</p>
    <?php else: ?>
      <div class="table-wrap">
        <table class="punch-table">
          <thead>
            <tr>
              <th>Trainee</th>
              <th>Track</th>
              <th>Trainer</th>
              <th>Submitted</th>
              <th>Progress</th>
              <th>Status</th>
              <th>Action</th>
              <?php if ($isFto || employee_is_high_command($user)): ?><th>Remove</th><?php endif; ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($board as $application): ?>
              <?php
                $trainee = employee_by_id((int) $application['employee_id']);
                $progress = fto_progress($application);
              ?>
              <tr>
                <td>
                  <strong><?= h($trainee['name'] ?? 'Unknown') ?></strong><br>
                  <span class="muted"><?= h($trainee ? employee_identifier($trainee) : '—') ?></span>
                </td>
                <td><?= h($tracks[$application['track']] ?? $application['track']) ?></td>
                <td>
                  <?= h(fto_trainer_label($application)) ?>
                  <?php if (employee_can_claim_fto_application($user, $application)): ?>
                    <form method="post" class="fto-claim-inline">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="claim">
                      <input type="hidden" name="application_id" value="<?= h($application['id']) ?>">
                      <button class="btn btn-secondary edit-toggle" type="submit">Claim</button>
                    </form>
                  <?php elseif (employee_can_release_fto_application($user, $application)): ?>
                    <form method="post" class="fto-claim-inline">
                      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                      <input type="hidden" name="action" value="release">
                      <input type="hidden" name="application_id" value="<?= h($application['id']) ?>">
                      <button class="btn btn-secondary edit-toggle" type="submit">Release</button>
                    </form>
                  <?php endif; ?>
                </td>
                <td><?= h(format_stamp($application['submitted_at'] ?? null)) ?></td>
                <td class="hours-cell"><?= h($progress['done'] . ' / ' . $progress['total']) ?></td>
                <td>
                  <span class="duty-pill <?= $progress['complete'] ? 'on' : 'off' ?>">
                    <?= $progress['complete'] ? 'Complete' : 'In training' ?>
                  </span>
                </td>
                <td>
                  <a class="btn btn-secondary edit-toggle" href="fto-trainee.php?id=<?= h($application['id']) ?>">
                    <?= $isFto ? 'Review' : 'View' ?>
                  </a>
                </td>
                <?php if ($isFto || employee_is_high_command($user)): ?>
                  <td>
                    <?php if (employee_can_remove_fto_application($user, $application)): ?>
                      <form method="post" class="fto-remove-inline">
                        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                        <input type="hidden" name="action" value="withdraw">
                        <input type="hidden" name="application_id" value="<?= h($application['id']) ?>">
                        <label class="check-inline">
                          <input type="checkbox" name="confirm_remove" value="1" required>
                          Confirm
                        </label>
                        <button class="btn btn-secondary edit-toggle" type="submit">Remove</button>
                      </form>
                    <?php else: ?>
                      <span class="muted">—</span>
                    <?php endif; ?>
                  </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
