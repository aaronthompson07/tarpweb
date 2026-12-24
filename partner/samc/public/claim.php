<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (current_user()) {
    header('Location: dashboard.php');
    exit;
}

$identity = staff_google_identity();
if ($identity === null) {
    header('Location: index.php');
    exit;
}

$linked = employee_by_google((string) $identity['sub'], (string) $identity['email']);
if ($linked !== null && !empty($linked['active'])) {
    $_SESSION['employee_id'] = (int) $linked['id'];
    unset($_SESSION['staff_google']);
    header('Location: dashboard.php');
    exit;
}

$error = '';
$flash = '';
if (!empty($_SESSION['claim_flash'])) {
    $flash = (string) $_SESSION['claim_flash'];
    unset($_SESSION['claim_flash']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        $action = (string) ($_POST['action'] ?? 'claim');
        if ($action === 'cancel_claim') {
            cancel_roster_claim_request($identity);
            audit_log('Cancelled roster claim', 'Cancelled a pending roster claim.');
            $_SESSION['claim_flash'] = 'Claim request cancelled.';
            header('Location: claim.php');
            exit;
        }

        $employeeId = (int) ($_POST['employee_id'] ?? 0);
        $employee = employee_by_id($employeeId);
        if ($employee === null) {
            throw new RuntimeException('That roster person could not be found.');
        }

        if (claim_needs_high_command_approval($employee)) {
            request_roster_claim($employeeId, $identity);
            audit_log('Requested roster claim', 'Requested to claim ' . audit_staff_label($employee) . '.');
            $_SESSION['claim_flash'] = employee_identifier($employee) . ' needs Department Heads approval. Your request is waiting.';
            header('Location: claim.php');
            exit;
        }

        $claimed = claim_roster_employee($employeeId, $identity);
        $_SESSION['employee_id'] = (int) $claimed['id'];
        unset($_SESSION['staff_google']);
        audit_log('Claimed roster spot', 'Claimed ' . audit_staff_label($claimed) . '.', [
            'type' => 'staff',
            'id' => (int) $claimed['id'],
            'name' => (string) $claimed['name'],
            'callsign' => employee_identifier($claimed),
        ]);
        header('Location: dashboard.php');
        exit;
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$groups = roster_groups();
$unclaimed = unclaimed_roster_employees();
$pending = roster_claim_request_for_google((string) $identity['sub'], (string) $identity['email']);
$pendingEmployee = $pending ? employee_by_id((int) $pending['employee_id']) : null;
$user = unclaimed_staff_user($identity);
render_header('Claim roster', 'claim', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff portal</p>
    <h1>Claim your roster spot</h1>
    <p class="lead">You are signed in as <?= h($identity['email']) ?>. Choose the unclaimed roster person that belongs to you. Department Heads have to approve every claim before that Google account is linked. If no Department Head account is linked yet, the first Department Head claim can go through so approvals can start. Staff Roster and SOPs stay open to view while you wait.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if ($pending && $pendingEmployee): ?>
      <div class="panel">
        <h2>Waiting for approval</h2>
        <p>You asked to claim <?= h($pendingEmployee['name']) ?> · <?= h(employee_identifier($pendingEmployee)) ?>. Department Heads have to approve this claim before that callsign is linked to this Google account.</p>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <input type="hidden" name="action" value="cancel_claim">
          <button class="btn btn-secondary" type="submit">Cancel request</button>
        </form>
      </div>
    <?php elseif (!$unclaimed): ?>
      <div class="panel">
        <p>There are no unclaimed roster spots right now. Ask Department Heads to add you to the roster, then come back and claim that person.</p>
      </div>
    <?php else: ?>
      <div class="claim-stack">
        <?php foreach ($groups as $key => $label): ?>
          <?php
            $members = array_values(array_filter(
                $unclaimed,
                static fn(array $employee): bool => ($employee['group'] ?? '') === $key
            ));
            if (!$members) {
                continue;
            }
          ?>
          <section class="panel">
            <h2><?= h($label) ?></h2>
            <div class="claim-grid">
              <?php foreach ($members as $employee): ?>
                <?php $needsApproval = claim_needs_high_command_approval($employee); ?>
                <form method="post" class="claim-card">
                  <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
                  <input type="hidden" name="employee_id" value="<?= h((string) $employee['id']) ?>">
                  <strong><?= h($employee['name']) ?></strong>
                  <span><?= h(employee_identifier($employee)) ?></span>
                  <?php $title = employee_roster_title($employee); ?>
                  <?php if ($title !== ''): ?>
                    <span><?= h($title) ?></span>
                  <?php endif; ?>
                  <?php if ($needsApproval): ?>
                    <span class="muted">Department Heads approval required</span>
                    <button class="btn btn-primary" type="submit">Request this person</button>
                  <?php else: ?>
                    <button class="btn btn-primary" type="submit">Claim this person</button>
                  <?php endif; ?>
                </form>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php render_footer(); ?>
