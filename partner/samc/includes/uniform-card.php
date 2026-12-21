<?php
declare(strict_types=1);

/** @var array $set */
$cardId = ($cardPrefix ?? '') . $set['kind'] . '-' . $set['target_key'];
?>
<article class="panel uniform-card" id="<?= h($cardId) ?>">
  <div class="staff-top">
    <div>
      <p class="eyebrow"><?= h($set['kind_label']) ?></p>
      <h2><?= h($set['label']) ?></h2>
    </div>
  </div>
  <?php if ($set['notes'] !== ''): ?>
    <p class="uniform-notes"><?= nl2br(h($set['notes'])) ?></p>
  <?php endif; ?>

  <?php foreach ($set['variants'] as $variant): ?>
    <section class="uniform-variant" data-uniform-gender="<?= h($variant['gender']) ?>">
      <?php if ($variant['photos']): ?>
        <div class="uniform-photo-grid">
          <?php foreach ($variant['photos'] as $photo): ?>
            <figure class="uniform-photo">
              <img src="<?= h($photo['url']) ?>" alt="<?= h($set['label'] . ' ' . $variant['label'] . ' uniform') ?>">
            </figure>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="empty-note">No <?= h(strtolower($variant['label'])) ?> photos have been posted for this uniform yet.</p>
      <?php endif; ?>

      <?php if (uniform_slots_have_values($variant['slots'])): ?>
        <div class="table-wrap">
          <table class="punch-table uniform-slot-table">
            <thead>
              <tr>
                <th>Part</th>
                <th>Category</th>
                <th>Number</th>
                <th>Variant</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach (uniform_body_parts() as $part => $partLabel): ?>
                <?php $slot = is_array($variant['slots'][$part] ?? null) ? $variant['slots'][$part] : uniform_empty_slot(); ?>
                <tr>
                  <td><?= h($partLabel) ?></td>
                  <td><?= h(($slot['category'] ?? '') === '' ? '—' : (string) $slot['category']) ?></td>
                  <td class="hours-cell"><?= h(($slot['number'] ?? '') === '' || ($slot['number'] ?? null) === null ? '—' : (string) $slot['number']) ?></td>
                  <td class="hours-cell"><?= h(($slot['variant'] ?? '') === '' || ($slot['variant'] ?? null) === null ? '—' : (string) $slot['variant']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <p class="empty-note">No <?= h(strtolower($variant['label'])) ?> clothing options have been posted for this uniform yet.</p>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</article>
