<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$canSubmit = employee_can_edit_portal($user);
$flash = '';
$error = '';
$existing = feedback_survey_for_employee((int) $user['id']);
$ratingGroups = feedback_rating_questions();
$textQuestions = feedback_text_questions();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    try {
        reject_view_only_write($user);
        save_feedback_survey($user, $_POST);
        $flash = 'Your confidential survey was received. Department Heads can read the answers, and the site does not show who submitted them.';
        $existing = feedback_survey_for_employee((int) $user['id']);
    } catch (RuntimeException $exception) {
        $error = $exception->getMessage();
    }
}

$posted = $error !== '' ? $_POST : [];

render_header('Feedback', 'feedback', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Staff survey</p>
    <h1>Feedback survey</h1>
    <p class="lead">Rate Department Heads and High Command from 1 to 5, with 5 as the best. Then answer the written questions. Department Heads can read the survey. The site does not show who submitted it.</p>
  </div>
</section>

<section class="section">
  <div class="wrap">
    <?php if ($flash): ?><p class="form-status"><?= h($flash) ?></p><?php endif; ?>
    <?php if ($error): ?><p class="form-status error"><?= h($error) ?></p><?php endif; ?>

    <?php if ($existing): ?>
      <div class="panel">
        <p class="eyebrow">Received</p>
        <h2>Your survey is on file</h2>
        <p class="muted">Submitted <?= h(format_stamp((string) $existing['submitted_at'])) ?>. Department Heads can read the answers without seeing your name.</p>
      </div>
    <?php elseif (!$canSubmit): ?>
      <p class="muted">Medical Board can view this page. Survey answers stay with SAMC staff.</p>
    <?php else: ?>
      <form class="panel form" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
        <p class="muted">1 is the lowest score and 5 is the best.</p>

        <?php foreach ($ratingGroups as $group): ?>
          <div class="survey-group">
            <p class="eyebrow"><?= h((string) $group['label']) ?></p>
            <h2><?= h((string) $group['label']) ?></h2>
            <p class="muted"><?= h((string) $group['note']) ?></p>
            <?php foreach ($group['questions'] as $key => $question): ?>
              <fieldset class="survey-question">
                <legend><?= h($question) ?></legend>
                <div class="survey-scale" role="radiogroup" aria-label="<?= h($question) ?>">
                  <?php for ($score = 1; $score <= 5; $score++): ?>
                    <label class="survey-score">
                      <input type="radio" name="<?= h($key) ?>" value="<?= $score ?>" required <?= ((string) ($posted[$key] ?? '') === (string) $score) ? 'checked' : '' ?>>
                      <span><?= $score ?></span>
                    </label>
                  <?php endfor; ?>
                </div>
              </fieldset>
            <?php endforeach; ?>
          </div>
        <?php endforeach; ?>

        <div class="survey-group">
          <p class="eyebrow">Written answers</p>
          <h2>Tell us more</h2>
          <?php foreach ($textQuestions as $key => $question): ?>
            <label><?= h($question) ?>
              <textarea name="<?= h($key) ?>" required maxlength="2000" rows="4"><?= h((string) ($posted[$key] ?? '')) ?></textarea>
            </label>
          <?php endforeach; ?>
        </div>

        <button class="btn btn-primary" type="submit">Submit confidential survey</button>
      </form>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
