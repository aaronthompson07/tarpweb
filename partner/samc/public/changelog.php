<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

$patient = current_patient();
$user = current_user();
$identity = staff_google_identity();
if ($patient === null && $user === null && $identity === null) {
    header('Location: index.php');
    exit;
}

$entries = changelog_all();
$version = portal_version();

if ($patient !== null && $user === null && $identity === null) {
    render_patient_header('Change log', $patient);
} else {
    $staff = $user ?? unclaimed_staff_user($identity ?? []);
    render_header('Change log', 'changelog', $staff);
}
?>
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Portal updates</p>
    <h1>Change log</h1>
    <p class="lead">Current version v<?= h($version) ?>. Each entry records what changed and when it went out.</p>
  </div>
</section>

<section class="section">
  <div class="wrap changelog-stack">
    <?php if (!$entries): ?>
      <p class="empty-note">No change log entries have been posted yet.</p>
    <?php else: ?>
      <?php foreach ($entries as $entry): ?>
        <article class="panel changelog-entry">
          <div class="section-head">
            <div>
              <p class="eyebrow">v<?= h($entry['version']) ?></p>
              <h2><?= h($entry['title']) ?></h2>
            </div>
              <p><?= h((new DateTimeImmutable($entry['released_on']))->format('M j, Y')) ?></p>
          </div>
          <p><?= nl2br(h($entry['details'])) ?></p>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</section>
<?php
render_footer();
