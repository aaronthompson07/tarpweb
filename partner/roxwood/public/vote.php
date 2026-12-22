<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$flash = '';
$error = '';
$monthKey = current_month_key();
$onLoa = employee_on_loa($user);
$canVote = employee_can_vote_eom($user) && !$onLoa;
$existingVote = employee_can_vote_eom($user) ? eom_vote_for_voter((int) $user['id'], $monthKey) : null;
$candidates = $canVote ? eom_candidates_for_voter((int) $user['id']) : [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        reject_view_only_write($user);
        reject_active_loa($user);
        cast_eom_vote($user, (int) ($_POST['candidate_id'] ?? 0), $monthKey);
        $flash = 'Your Employee of the Month vote was saved.';
        $votedForLog = employee_by_id((int) ($_POST['candidate_id'] ?? 0));
        audit_log('Cast EOM vote', 'Voted for ' . audit_staff_label($votedForLog) . ' for Employee of the Month.');
        $existingVote = eom_vote_for_voter((int) $user['id'], $monthKey);
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$votedFor = $existingVote ? employee_by_id((int) $existingVote['candidate_id']) : null;

render_header('Employee of the Month', 'vote', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff vote</p>
    <h1>Employee of the Month</h1>
    <p class="lead">Vote once each month for a fellow Roxwood staff member. You cannot vote for yourself.</p>
  </div>
</section>

<section class="section">
  <div class="wrap vote-stack">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <div class="panel">
      <p class="eyebrow"><?= h(format_month_label($monthKey)) ?></p>
      <h2>Cast your vote</h2>
      <?php if ($onLoa): ?>
        <p class="notice"><?= h(loa_restriction_message($user)) ?></p>
      <?php elseif (!$canVote): ?>
        <p class="muted">Medical Board can view this page. Voting is for Roxwood staff.</p>
      <?php elseif ($existingVote): ?>
        <p class="form-status">You already voted this month<?= $votedFor ? ' for ' . h($votedFor['name']) . ' · ' . h(employee_identifier($votedFor)) : '' ?>.</p>
      <?php elseif (!$candidates): ?>
        <p class="empty-note">There is no one else on the roster to vote for right now.</p>
      <?php else: ?>
        <form class="form" method="post">
          <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
          <label>Staff member
            <select name="candidate_id" required>
              <option value="">Select a staff member</option>
              <?php foreach ($candidates as $candidate): ?>
                <option value="<?= h((string) $candidate['id']) ?>"><?= h($candidate['name']) ?> · <?= h(employee_identifier($candidate)) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <button class="btn btn-primary" type="submit">Submit vote</button>
        </form>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php
render_footer();
