<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$canSubmit = employee_can_edit_portal($user);
$isHighCommand = employee_is_high_command($user);
$flash = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        reject_view_only_write($user);
        $saved = save_department_idea(
            $user,
            (string) ($_POST['title'] ?? ''),
            (string) ($_POST['body'] ?? '')
        );
        $flash = 'Idea submitted. Department Heads can read it, and it stays listed with your name.';
        audit_log('Submitted idea', 'Submitted idea: ' . $saved['title'] . '.');
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$myIdeas = department_ideas_for_employee((int) $user['id']);
$allIdeas = $isHighCommand ? department_ideas_all() : [];
$posted = $error !== '' ? $_POST : [];

render_header('Ideas', 'ideas', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Department ideas</p>
    <h1>Share an idea</h1>
    <p class="lead">Send ideas for the department. You can see the ideas you submitted. Department Heads can see every idea and who submitted it.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if ($canSubmit): ?>
      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <h2>New idea</h2>
        <label>Title
          <input type="text" name="title" required maxlength="190" value="<?= h((string) ($posted['title'] ?? '')) ?>" placeholder="What should we try?">
        </label>
        <label>Idea
          <textarea name="body" required maxlength="4000" rows="6" placeholder="Describe the idea for the department."><?= h((string) ($posted['body'] ?? '')) ?></textarea>
        </label>
        <button class="btn btn-primary" type="submit">Submit idea</button>
      </form>
    <?php else: ?>
      <p class="muted">Medical Board can view this page. Idea submission stays with SAMC staff.</p>
    <?php endif; ?>

    <div class="section-head">
      <div>
        <p class="eyebrow">Your ideas</p>
        <h2>Ideas you submitted</h2>
      </div>
      <p><?= count($myIdeas) ?> submitted</p>
    </div>
    <?php if (!$myIdeas): ?>
      <p class="empty-note">You have not submitted an idea yet.</p>
    <?php else: ?>
      <div class="meeting-stack">
        <?php foreach ($myIdeas as $idea): ?>
          <article class="panel">
            <div class="staff-top">
              <h2><?= h((string) $idea['title']) ?></h2>
              <span class="muted"><?= h(format_stamp((string) $idea['submitted_at'])) ?></span>
            </div>
            <div class="meeting-body"><?= nl2br(h((string) $idea['body'])) ?></div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <?php if ($isHighCommand): ?>
      <div class="section-head">
        <div>
          <p class="eyebrow">Department Heads</p>
          <h2>All department ideas</h2>
        </div>
        <p><?= count($allIdeas) ?> submitted</p>
      </div>
      <?php if (!$allIdeas): ?>
        <p class="empty-note">No ideas have been submitted yet.</p>
      <?php else: ?>
        <div class="meeting-stack">
          <?php foreach ($allIdeas as $idea): ?>
            <article class="panel">
              <div class="staff-top">
                <div>
                  <h2><?= h((string) $idea['title']) ?></h2>
                  <p class="muted"><?= h((string) $idea['employee_name']) ?><?= $idea['callsign'] !== '' ? ' · ' . h((string) $idea['callsign']) : '' ?></p>
                </div>
                <span class="muted"><?= h(format_stamp((string) $idea['submitted_at'])) ?></span>
              </div>
              <div class="meeting-body"><?= nl2br(h((string) $idea['body'])) ?></div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
