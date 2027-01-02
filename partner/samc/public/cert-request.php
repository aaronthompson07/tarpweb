<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$employeeId = (int) $user['id'];
$flash = '';
$error = '';
$tracks = fto_tracks();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');

    try {
        reject_view_only_write($user);
        if ($action === 'withdraw') {
            $applicationId = (string) ($_POST['application_id'] ?? '');
            $application = fto_application_by_id($applicationId);
            if ($application === null || (int) ($application['employee_id'] ?? 0) !== $employeeId) {
                throw new RuntimeException('That certification request was not found.');
            }
            if (!employee_can_remove_fto_application($user, $application)) {
                throw new RuntimeException('You cannot withdraw this certification request.');
            }
            if (empty($_POST['confirm_remove'])) {
                throw new RuntimeException('Confirm that you want to withdraw this certification request.');
            }
            withdraw_fto_application($applicationId);
            $flash = 'Certification request withdrawn.';
            audit_log('Withdrew cert request', 'Withdrew the ' . ($tracks[$application['track']] ?? $application['track']) . ' request.');
        } elseif ($action === 'apply') {
            $track = (string) ($_POST['track'] ?? '');
            $statement = trim((string) ($_POST['statement'] ?? ''));
            create_fto_application($employeeId, $track, $statement, $user);
            $flash = 'Certification request submitted. You are now listed for FTO sign-off.';
            audit_log('Submitted cert request', 'Applied for ' . ($tracks[$track] ?? $track) . '.');
        } elseif ($action === 'apply_for') {
            if (!employee_can_submit_cert_request_for_others($user)) {
                throw new RuntimeException('Only Department Heads and High Command can submit a certification request for someone else.');
            }
            $targetId = (int) ($_POST['employee_id'] ?? 0);
            $target = employee_by_id($targetId);
            if ($target === null || empty($target['active'])) {
                throw new RuntimeException('Choose a staff member.');
            }
            if ($targetId === $employeeId) {
                throw new RuntimeException('Use your own certification request form to apply for yourself.');
            }
            $track = (string) ($_POST['track'] ?? '');
            $statement = trim((string) ($_POST['statement'] ?? ''));
            create_fto_application($targetId, $track, $statement, $user);
            $flash = 'Certification request submitted for ' . audit_staff_label($target) . '. They are now listed for FTO sign-off.';
            audit_log('Submitted cert request', 'Submitted a ' . ($tracks[$track] ?? $track) . ' request for ' . audit_staff_label($target) . '.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$myApplications = array_values(array_filter(
    fto_applications_for_employee($employeeId),
    static fn(array $application): bool => ($application['status'] ?? '') !== 'withdrawn'
));
$canSubmitForOthers = employee_can_submit_cert_request_for_others($user);
$staffChoices = $canSubmitForOthers ? cert_request_staff_choices($user) : [];

render_header('Cert Request', 'cert-request', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Certifications</p>
    <h1>Cert Request</h1>
    <p class="lead">Apply for FTO, Surgeon, Psych, Mountain Rescue, Dive Certification, Flight Certification, or Lemon. New CNA staff are registered for Lemon automatically. After you submit, a current FTO signs off each required demonstration.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
  </div>
  <div class="wrap fto-top">
    <?php if (employee_can_edit_portal($user)): ?>
    <div class="cert-request-forms">
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="apply">
      <h2>Submit a certification request</h2>
      <label>Track
        <select name="track" required>
          <option value="">Select a track or certification</option>
          <?php foreach ($tracks as $key => $label): ?>
            <option value="<?= h($key) ?>"><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Why are you applying?
        <textarea name="statement" required minlength="20" placeholder="Describe your experience and why you want this track."></textarea>
      </label>
      <button class="btn btn-primary" type="submit">Submit request</button>
    </form>
    <?php if ($canSubmitForOthers): ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="apply_for">
      <h2>Submit a request for someone else</h2>
      <p class="muted">Department Heads and High Command can open a certification request for another staff member. The request is listed under that person for FTO sign-off.</p>
      <label>Staff member
        <select name="employee_id" required>
          <option value="">Select a staff member</option>
          <?php foreach ($staffChoices as $choice): ?>
            <option value="<?= h((string) $choice['id']) ?>"><?= h($choice['name']) ?><?= employee_identifier($choice) !== '' ? ' · ' . h(employee_identifier($choice)) : '' ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Track
        <select name="track" required>
          <option value="">Select a track or certification</option>
          <?php foreach ($tracks as $key => $label): ?>
            <option value="<?= h($key) ?>"><?= h($label) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label>Why is this staff member applying?
        <textarea name="statement" required minlength="20" placeholder="Describe their experience and why they need this track."></textarea>
      </label>
      <button class="btn btn-primary" type="submit">Submit request for staff member</button>
    </form>
    <?php endif; ?>
    </div>
    <?php else: ?>
    <div class="panel">
      <h2>View only</h2>
      <p class="muted">Medical Board can review certification requests. Applications stay with SAMC staff.</p>
    </div>
    <?php endif; ?>

    <div class="panel">
      <h2>Your training</h2>
      <?php if (!$myApplications): ?>
        <p class="muted">You have not submitted a certification request yet.</p>
      <?php else: ?>
        <div class="training-list">
          <?php foreach ($myApplications as $application): ?>
            <?php $progress = fto_progress($application); ?>
            <article class="training-card">
              <div class="staff-top">
                <strong><?= h($tracks[$application['track']] ?? $application['track']) ?></strong>
                <span class="duty-pill <?= $progress['complete'] ? 'on' : 'off' ?>">
                  <?= $progress['complete'] ? 'Complete' : 'In training' ?>
                </span>
              </div>
              <p><?= h($progress['done']) ?> of <?= h($progress['total']) ?> sign-offs</p>
              <p>Trainer: <?= h(fto_trainer_label($application)) ?></p>
              <a class="btn btn-secondary" href="fto-trainee.php?id=<?= h($application['id']) ?>">View checklist</a>
              <?php if (employee_can_remove_fto_application($user, $application)): ?>
                <form method="post" class="form fto-remove">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="action" value="withdraw">
                  <input type="hidden" name="application_id" value="<?= h($application['id']) ?>">
                  <label class="check-inline">
                    <input type="checkbox" name="confirm_remove" value="1" required>
                    Withdraw this request
                  </label>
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
