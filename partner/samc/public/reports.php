<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$isHighCommand = employee_is_high_command($user);
$flash = '';
$error = '';
$report = '';
$corrected = '';
$configured = ai_configured();
$canEdit = employee_can_edit_portal($user);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = (string) ($_POST['action'] ?? '');
    $report = trim((string) ($_POST['report'] ?? ''));

    try {
        reject_view_only_write($user);
        if ($action === 'fix_report') {
            $corrected = gemini_fix_report($report);
            $flash = 'Report corrected.';
            audit_log('Corrected report', 'Ran a staff report through Gemini.');
        } else {
            throw new RuntimeException('Unknown action.');
        }
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

render_header('Reports', 'reports', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff reports</p>
    <h1>Report cleanup</h1>
    <p class="lead">Paste or type a report, then run it through Gemini. The corrected version appears on this page. Names, callsigns, times, and facts stay as written.</p>
  </div>
</section>

<section class="section">
  <div class="wrap report-stack">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if (!$configured): ?>
      <div class="panel">
        <h2>Gemini setup</h2>
        <?php if ($isHighCommand): ?>
          <p class="notice">Gemini is not set up yet. Add the API key in <a href="admin.php?section=ai">Admin → Reports AI</a>.</p>
        <?php else: ?>
          <p class="notice">Gemini is not set up yet. Ask Department Heads to add the API key.</p>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($canEdit): ?>
    <form class="panel form" method="post">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <input type="hidden" name="action" value="fix_report">
      <label>Report
        <textarea class="report-input" name="report" required minlength="20" maxlength="8000" placeholder="Paste or type the report here."><?= h($report) ?></textarea>
      </label>
      <button class="btn btn-primary" type="submit">Fix report</button>
    </form>
    <?php else: ?>
      <div class="panel">
        <h2>View only</h2>
        <p class="muted">Medical Board can open Reports. Running a correction is limited to SAMC staff.</p>
      </div>
    <?php endif; ?>

    <?php if ($corrected !== ''): ?>
      <div class="report-results">
        <article class="panel">
          <h2>Original</h2>
          <pre class="report-text"><?= h($report) ?></pre>
        </article>
        <article class="panel">
          <div class="report-result-head">
            <h2>Corrected</h2>
            <button class="btn btn-secondary" type="button" data-copy-report>Copy corrected report</button>
          </div>
          <pre class="report-text" data-corrected-report><?= h($corrected) ?></pre>
        </article>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
