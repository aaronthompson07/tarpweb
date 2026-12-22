<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';
$user = require_login();
$mySets = uniform_sets_for_employee($user);
$rankSets = uniform_sets_for_kind('rank');
$certSets = uniform_sets_for_kind('cert');
$rankLabel = roster_groups()[(string) ($user['group'] ?? '')] ?? 'Your rank';

render_header('Uniform', 'uniform', $user);
?>
<div class="uniform-page">
<section class="page-hero">
  <div class="wrap">
    <p class="eyebrow">Uniform</p>
    <h1>Rank and certification uniforms</h1>
    <?php require dirname(__DIR__) . '/includes/uniform-gender-switch.php'; ?>
  </div>
</section>

<section class="section">
  <div class="wrap wrap-wide">
    <div class="section-head">
      <div>
        <p class="eyebrow">Your uniform</p>
        <h2><?= h($rankLabel) ?></h2>
      </div>
      <p><?= count($mySets) ?> uniform<?= count($mySets) === 1 ? '' : 's' ?></p>
    </div>

    <div class="uniform-stack">
      <?php foreach ($mySets as $set): ?>
        <?php $cardPrefix = 'your-'; ?>
        <?php require dirname(__DIR__) . '/includes/uniform-card.php'; ?>
      <?php endforeach; ?>
      <?php unset($cardPrefix); ?>
    </div>

    <div class="section-head">
      <div>
        <p class="eyebrow">Ranks</p>
        <h2>Uniforms by rank</h2>
      </div>
    </div>
    <div class="chip-row uniform-jump">
      <?php foreach ($rankSets as $set): ?>
        <a class="chip" href="#rank-<?= h($set['target_key']) ?>"><?= h($set['label']) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="uniform-stack">
      <?php foreach ($rankSets as $set): ?>
        <?php require dirname(__DIR__) . '/includes/uniform-card.php'; ?>
      <?php endforeach; ?>
    </div>

    <div class="section-head">
      <div>
        <p class="eyebrow">Certifications</p>
        <h2>Uniforms by certification</h2>
      </div>
    </div>
    <div class="chip-row uniform-jump">
      <?php foreach ($certSets as $set): ?>
        <a class="chip" href="#cert-<?= h($set['target_key']) ?>"><?= h($set['label']) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="uniform-stack">
      <?php foreach ($certSets as $set): ?>
        <?php require dirname(__DIR__) . '/includes/uniform-card.php'; ?>
      <?php endforeach; ?>
    </div>
  </div>
</section>
</div>
<?php
render_footer();
