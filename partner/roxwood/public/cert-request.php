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

            if (!isset($tracks[$track])) {
                throw new RuntimeException('Choose a training track or certification.');
            }
            if (mb_strlen($statement) < 20) {
                throw new RuntimeException('Write at least 20 characters explaining why you are applying.');
            }
            if (employee_has_certification($user, $track)) {
                throw new RuntimeException('You already hold that certification.');
            }
            if (fto_active_application($employeeId, $track)) {
                throw new RuntimeException('You already have an application on file for that track.');
            }

            store_update('fto.json', static function (array $applications) use ($employeeId, $track, $statement): array {
                $applications[] = [
                    'id' => 'app_' . bin2hex(random_bytes(6)),
                    'employee_id' => $employeeId,
                    'track' => $track,
                    'statement' => $statement,
                    'submitted_at' => (new DateTimeImmutable('now'))->format('Y-m-d\TH:i:s'),
                    'status' => 'in_training',
                    'trainer_id' => 0,
                    'claimed_at' => '',
                    'signoffs' => [],
                    'notes' => [],
                ];
                return $applications;
            });
            $flash = 'Certification request submitted. You are now listed for FTO sign-off.';
            audit_log('Submitted cert request', 'Applied for ' . ($tracks[$track] ?? $track) . '.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$myApplications = array_values(array_filter(
    fto_applications_for_employee($employeeId),
    static fn(array $application): bool => ($application['status'] ?? '') !== 'withdrawn'
));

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
  <div class="wrap fto-top">
    <?php if (employee_can_edit_portal($user)): ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="apply">
      <h2>Submit a certification request</h2>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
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
    <?php else: ?>
    <div class="panel">
      <h2>View only</h2>
      <p class="muted">Medical Board can review certification requests. Applications stay with Roxwood staff.</p>
      <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
      <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>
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
