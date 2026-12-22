<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$months = meeting_note_months();
$monthKey = (string) ($_GET['month'] ?? '');
if ($monthKey !== '' && !preg_match('/^\d{4}-\d{2}$/', $monthKey)) {
    $monthKey = '';
}
$notes = meeting_notes_all($monthKey !== '' ? $monthKey : null);

render_header('Meeting notes', 'meetings', $user);
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Monthly meetings</p>
    <h1>Meeting notes</h1>
    <p class="lead">Read the notes from Roxwood monthly meetings. High Command posts these from Admin.</p>
    <?php if ($months): ?>
      <form class="search-bar" method="get">
        <label class="sr-only" for="meeting-month">Meeting month</label>
        <select id="meeting-month" name="month" onchange="this.form.submit()">
          <option value="">All months</option>
          <?php foreach ($months as $month): ?>
            <option value="<?= h($month) ?>" <?= $month === $monthKey ? 'selected' : '' ?>><?= h(format_month_label($month)) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit">Show notes</button>
      </form>
    <?php endif; ?>
  </div>
</section>

<section class="section">
  <div class="wrap meeting-stack">
    <?php if (!$notes): ?>
      <p class="empty-note">No meeting notes have been posted yet.</p>
    <?php else: ?>
      <?php foreach ($notes as $note): ?>
        <article class="panel meeting-note">
          <div class="staff-top">
            <div>
              <p class="eyebrow"><?= h(format_month_label((string) $note['month_key'])) ?></p>
              <h2><?= h((string) $note['title']) ?></h2>
            </div>
            <span class="muted"><?= h(format_stamp((string) $note['updated_at'])) ?></span>
          </div>
          <p class="muted">Posted by <?= h((string) $note['author_name']) ?><?= $note['author_callsign'] !== '' ? ' · ' . h((string) $note['author_callsign']) : '' ?></p>
          <div class="meeting-body"><?= nl2br(h((string) $note['body'])) ?></div>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
